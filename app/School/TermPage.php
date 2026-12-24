<?php

namespace App\School;

use App\Exceptions\LookupFailed;
use App\Services\HostLookup;
use Carbon\CarbonImmutable;
use Dom\Element;
use Dom\HTMLDocument;
use GuzzleHttp\Psr7\Exception\MalformedUriException;
use GuzzleHttp\Psr7\Uri;
use GuzzleHttp\Psr7\UriResolver;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;

/**
 * The words on a term dates page. Many councils keep each school year on a page
 * of its own, so links to this year's and next year's are followed too.
 */
final class TermPage
{
    private const MAX_REDIRECTS = 4;

    public function __construct(private HostLookup $hosts) {}

    /**
     * @return array<string, string> the text of each page read, by address
     *
     * @throws LookupFailed
     */
    public function read(string $url): array
    {
        $document = $this->fetch($url) ?? throw new LookupFailed('That link is not a web page. PDFs cannot be read, so look for a page that lists the dates.');
        $links = $this->yearLinks($document, $url);
        $pages = [];

        foreach ($links as $link) {
            $year = $this->fetch($link);

            if ($year !== null) {
                $pages[$link] = $this->text($year);
            }
        }

        // Last, so the year pages survive when the text is cut to length.
        return $pages + [$url => $this->text($document)];
    }

    /**
     * The 1 August before this school year's first term.
     */
    public static function yearStart(): CarbonImmutable
    {
        $now = CarbonImmutable::now(config('bus.timezone'));

        return $now->setDate($now->month >= 8 ? $now->year : $now->year - 1, 8, 1)->startOfDay();
    }

    /**
     * Null when the address holds something other than a web page.
     */
    private function fetch(string $url): ?HTMLDocument
    {
        // Followed here one at a time, so that each address is checked.
        for ($redirects = 0; ; $redirects++) {
            $host = (string) parse_url($url, PHP_URL_HOST);

            try {
                $response = Http::timeout(8)
                    ->withUserAgent('Mozilla/5.0 (compatible; TermDates/1.0)')
                    ->withOptions(['allow_redirects' => false, 'curl' => [CURLOPT_RESOLVE => [$this->publicAddress($url)]]])
                    ->get($url);
            } catch (ConnectionException) {
                throw new LookupFailed("Could not reach {$host}. Try again in a moment.");
            }

            if (! $response->redirect()) {
                break;
            }

            if ($redirects === self::MAX_REDIRECTS) {
                throw new LookupFailed("{$host} kept sending us to another address.");
            }

            try {
                $url = (string) UriResolver::resolve(new Uri($url), new Uri($response->header('Location')));
            } catch (MalformedUriException) {
                throw new LookupFailed("{$host} sent us to an address that does not work.");
            }
        }

        if ($response->failed()) {
            throw new LookupFailed("{$host} answered {$response->status()} instead of showing its term dates.");
        }

        return str_contains($response->header('Content-Type'), 'html')
            ? HTMLDocument::createFromString($response->body(), LIBXML_NOERROR)
            : null;
    }

    /**
     * Only public websites: never an address inside the server's own network.
     * The answer tells curl to use the address checked here, because asking
     * again could give another one.
     *
     * @throws LookupFailed
     */
    private function publicAddress(string $url): string
    {
        $parts = parse_url($url) ?: [];
        $scheme = strtolower($parts['scheme'] ?? '');
        $host = $parts['host'] ?? '';
        $port = ['http' => 80, 'https' => 443][$scheme] ?? null;

        if ($port === null || ($parts['port'] ?? $port) !== $port || isset($parts['user']) || ! preg_match('/^[a-z0-9.-]+\.[a-z][a-z0-9-]*[a-z0-9]$/i', $host)) {
            throw new LookupFailed('That is not a link to a website.');
        }

        $addresses = $this->hosts->addresses($host);

        if ($addresses === []) {
            throw new LookupFailed("Could not find {$host}. Check the link.");
        }

        foreach ($addresses as $address) {
            if (filter_var($address, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4 | FILTER_FLAG_GLOBAL_RANGE) === false) {
                throw new LookupFailed('That is not a link to a public website.');
            }
        }

        return "{$host}:{$port}:".implode(',', $addresses);
    }

    /**
     * @return list<string>
     */
    private function yearLinks(HTMLDocument $document, string $url): array
    {
        $year = self::yearStart()->year;
        $base = new Uri($url);
        $links = [];

        foreach ([$year, $year + 1] as $start) {
            // "2026 to 2027", "2026/27", "2026-2027"
            $pattern = '/'.$start.'\D{1,6}(20)?'.($start + 1 - 2000).'(?!\d)/';

            foreach ($document->querySelectorAll('a[href]') as $anchor) {
                $href = $anchor->getAttribute('href');

                if (! preg_match($pattern, $anchor->textContent.' '.rawurldecode($href))) {
                    continue;
                }

                try {
                    $link = UriResolver::resolve($base, new Uri($href))->withFragment('');
                } catch (MalformedUriException) {
                    continue;
                }

                if ($link->getHost() === $base->getHost() && ! str_ends_with(strtolower($link->getPath()), '.pdf') && (string) $link !== (string) $base->withFragment('')) {
                    $links[] = (string) $link;

                    break;
                }
            }
        }

        return array_values(array_unique($links));
    }

    private function text(HTMLDocument $document): string
    {
        $root = $document->querySelector('main, [role=main]') ?? $document->body;

        if ($root === null) {
            return '';
        }

        foreach ($root->querySelectorAll('script, style, noscript, nav, header, footer, form, svg') as $noise) {
            $noise->remove();
        }

        // Keep table cells and lines apart, or dates run into each other.
        foreach ($root->querySelectorAll('td, th') as $cell) {
            $cell->append(' | ');
        }

        foreach ($root->querySelectorAll('p, li, tr, h1, h2, h3, h4, h5, h6, div, br, dt, dd, caption') as $block) {
            /** @var Element $block */
            $block->after("\n");
        }

        return Str::of($root->textContent)
            ->replaceMatches('/[^\S\n]+/u', ' ')
            ->replaceMatches('/\s*\n\s*/u', "\n")
            ->trim()
            ->toString();
    }
}
