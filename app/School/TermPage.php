<?php

namespace App\School;

use App\Exceptions\LookupFailed;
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
        $host = parse_url($url, PHP_URL_HOST);

        // Only public websites: never an address inside the server's own network.
        if (! preg_match('#^https?://#i', $url) || ! is_string($host) || ! preg_match('/\.[a-z]{2,}$/i', $host) || preg_match('/\.(local|internal|localhost)$/i', $host)) {
            throw new LookupFailed('That is not a link to a website.');
        }

        try {
            $response = Http::timeout(8)->withUserAgent('Mozilla/5.0 (compatible; TermDates/1.0)')->get($url);
        } catch (ConnectionException) {
            throw new LookupFailed("Could not reach {$host}. Try again in a moment.");
        }

        if ($response->failed()) {
            throw new LookupFailed("{$host} answered {$response->status()} instead of showing its term dates.");
        }

        return str_contains($response->header('Content-Type'), 'html')
            ? HTMLDocument::createFromString($response->body(), LIBXML_NOERROR)
            : null;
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
