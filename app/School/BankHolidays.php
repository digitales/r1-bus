<?php

namespace App\School;

use App\Exceptions\LookupFailed;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;

/**
 * England's bank holidays, from GOV.UK.
 */
final class BankHolidays
{
    private const URL = 'https://www.gov.uk/bank-holidays.json';

    private const CACHE_KEY = 'bank-holidays';

    /**
     * @return array<string, string> names by date
     *
     * @throws LookupFailed
     */
    public function all(): array
    {
        $known = Cache::get(self::CACHE_KEY);

        // An empty list is a failure remembered by names(), so ask again.
        if ($known) {
            return $known;
        }

        try {
            $events = Http::timeout(5)->get(self::URL)->json('england-and-wales.events');
        } catch (ConnectionException) {
            $events = null;
        }

        if (! is_array($events) || $events === []) {
            throw new LookupFailed('Could not get the bank holidays from GOV.UK. Try again in a moment.');
        }

        $names = array_column($events, 'title', 'date');
        Cache::put(self::CACHE_KEY, $names, now()->addWeek());

        return $names;
    }

    /**
     * The same for a page that can do without them. A failure is remembered
     * for a while, so the page does not wait for GOV.UK every time.
     *
     * @return array<string, string>
     */
    public function names(): array
    {
        if (Cache::has(self::CACHE_KEY)) {
            return Cache::get(self::CACHE_KEY);
        }

        try {
            return $this->all();
        } catch (LookupFailed) {
            Cache::put(self::CACHE_KEY, [], now()->addMinutes(10));

            return [];
        }
    }
}
