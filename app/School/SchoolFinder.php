<?php

namespace App\School;

use App\Exceptions\LookupFailed;
use Dom\HTMLDocument;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;

/**
 * Finds a school on the Department for Education's register, and the page
 * where its council publishes term dates. There is no national list of term
 * dates: GOV.UK only says which council page to read.
 */
final class SchoolFinder
{
    private const REGISTER = 'https://get-information-schools.service.gov.uk';

    /** The register never suggests more than this, closed schools included. */
    public const MOST_SUGGESTED = 10;

    private const GOV_UK = 'https://www.gov.uk';

    /**
     * Open schools in England whose name matches. The register only says where
     * a school is when another has the same name.
     *
     * @return array{schools: list<array{urn: int, name: string, place: string}>, more: bool}
     *
     * @throws LookupFailed
     */
    public function search(string $name): array
    {
        $response = $this->get(self::REGISTER.'/Search/Suggest', ['text' => $name], 'the schools register');
        $found = $response->json();

        if ($response->failed() || ! is_array($found)) {
            throw new LookupFailed('The schools register is not answering. Try again in a moment.');
        }

        $schools = [];

        foreach ($found as $school) {
            if (isset($school['urn'], $school['name']) && ! ($school['closed'] ?? false)) {
                $schools[] = [
                    'urn' => (int) $school['urn'],
                    'name' => (string) $school['name'],
                    'place' => implode(', ', array_filter([$school['addressCityOrTown'] ?? '', $school['addressPostCode'] ?? ''])),
                ];
            }
        }

        return ['schools' => $schools, 'more' => count($found) >= self::MOST_SUGGESTED];
    }

    /**
     * Where a school is, and its website, from its page on the register.
     *
     * @return array{address: string, postcode: string, website: ?string}
     *
     * @throws LookupFailed
     */
    public function details(int $urn): array
    {
        $response = $this->get(self::REGISTER."/Establishments/Establishment/Details/{$urn}", [], 'the schools register');
        $document = HTMLDocument::createFromString($response->body(), LIBXML_NOERROR);
        $address = '';

        // The first address is the school's. Any later one is its owner's.
        foreach ($response->successful() ? $document->querySelectorAll('dt') : [] as $label) {
            if (trim($label->textContent) === 'Address') {
                $address = Str::squish($label->nextElementSibling?->textContent ?? '');

                break;
            }
        }

        if (! preg_match('/[A-Z]{1,2}\d[A-Z\d]? ?\d[A-Z]{2}$/', $address, $postcode)) {
            throw new LookupFailed('The schools register did not give an address for this school. Try again in a moment.');
        }

        $website = $document->querySelector('#website-value a[href]')?->getAttribute('href');

        return [
            'address' => $address,
            'postcode' => $postcode[0],
            'website' => is_string($website) && preg_match('#^https?://#i', $website) ? $website : null,
        ];
    }

    /**
     * The council's own page for the area the postcode is in.
     *
     * @throws LookupFailed
     */
    public function termPage(string $postcode): string
    {
        // Redirects to the council, or lists addresses when the postcode is in more than one.
        $slug = $this->get(self::GOV_UK.'/api/local-authority', ['postcode' => $postcode], 'GOV.UK')->json('local_authority.slug');

        if (! is_string($slug)) {
            throw new LookupFailed('GOV.UK could not match this school to one council. Paste a link to its term dates instead.');
        }

        $response = $this->get(self::GOV_UK.'/school-term-holiday-dates/'.rawurlencode($slug), [], 'GOV.UK');
        $link = $response->successful()
            ? HTMLDocument::createFromString($response->body(), LIBXML_NOERROR)->querySelector('#get-started a[href]')?->getAttribute('href')
            : null;

        if (! is_string($link) || ! preg_match('#^https?://#i', $link)) {
            throw new LookupFailed('GOV.UK has no term dates link for this council. Paste a link to them instead.');
        }

        return $link;
    }

    private function get(string $url, array $query, string $name): Response
    {
        try {
            return Http::timeout(8)->get($url, $query);
        } catch (ConnectionException) {
            throw new LookupFailed("Could not reach {$name}. Try again in a moment.");
        }
    }
}
