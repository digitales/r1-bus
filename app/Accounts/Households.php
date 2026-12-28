<?php

namespace App\Accounts;

use App\School\SchoolStore;
use App\Services\BusStore;
use App\Services\JsonFile;
use Illuminate\Support\Facades\Storage;
use InvalidArgumentException;

/**
 * The households on this site. Each keeps its own files, so nothing that reads
 * one can come across another's. The first keeps the files the site had when
 * it was for one household, and the others have a folder each.
 */
final class Households
{
    public const FIRST = 'first';

    private const FOLDER = 'households/';

    /** What each household saves, and the cache keys. */
    private const FILES = [
        'bus.json' => 'bus-store',
        'stops.json' => 'stop-list',
        'trains.json' => 'train-store',
        'reminders.json' => 'reminder-store',
        'school.json' => 'school-store',
    ];

    /** What the site saves for all of them. */
    private const SHARED_FILES = [
        'people.json' => 'people',
        'inbound-addresses.json' => 'inbound-addresses',
    ];

    public function __construct(private People $people, private CurrentHousehold $current) {}

    /**
     * The start of the names of this household's files.
     */
    public static function path(string $id): string
    {
        if ($id === self::FIRST) {
            return '';
        }

        // It becomes part of a path, so nothing but what People makes gets through.
        if (! preg_match('/^[a-z0-9]{16}$/D', $id)) {
            throw new InvalidArgumentException('That is not a household.');
        }

        return self::FOLDER.$id.'/';
    }

    /**
     * @return list<string>
     */
    public function ids(): array
    {
        return array_values(array_unique([self::FIRST, ...array_column($this->people->all(), 'household')]));
    }

    public function withDeviceToken(string $token): ?string
    {
        return $this->withToken($token, fn () => app(BusStore::class)->deviceToken());
    }

    public function withReaderToken(string $token): ?string
    {
        return $this->withToken($token, fn () => app(SchoolStore::class)->savedReaderToken());
    }

    /**
     * Deletes everything saved for a household, and its people's logins.
     */
    public function delete(string $id): void
    {
        if ($id === self::FIRST) {
            throw new InvalidArgumentException('The first household cannot be deleted.');
        }

        $folder = rtrim(self::path($id), '/');
        $this->people->removeHousehold($id);
        app(InboundAddresses::class)->forget($id);
        Storage::disk()->deleteDirectory($folder);

        $this->current->during($id, function () {
            foreach (self::FILES as $file => $cacheKey) {
                (new JsonFile($file, $cacheKey))->forget();
            }
        });
    }

    /**
     * Every saved file with what it is called on the disk. Folders are looked
     * up too, so one left behind by a household that is gone is not missed.
     *
     * @param  callable(JsonFile, string): void  $work
     */
    public function eachFile(callable $work): void
    {
        foreach (self::SHARED_FILES as $file => $cacheKey) {
            $work(new JsonFile($file, $cacheKey, shared: true), $file);
        }

        $folders = array_map(basename(...), Storage::disk()->directories(rtrim(self::FOLDER, '/')));

        foreach (array_unique([...$this->ids(), ...$folders]) as $id) {
            $this->current->during($id, function () use ($id, $work) {
                foreach (self::FILES as $file => $cacheKey) {
                    $work(new JsonFile($file, $cacheKey), self::path($id).$file);
                }
            });
        }
    }

    /**
     * Looks at every household even after a match, so the time taken says
     * nothing. One whose file cannot be read must not stop the others' devices.
     *
     * @param  callable(): ?string  $saved
     */
    private function withToken(string $token, callable $saved): ?string
    {
        $found = null;

        foreach ($this->ids() as $id) {
            $known = rescue(fn () => $this->current->during($id, $saved));

            if (is_string($known) && $known !== '' && hash_equals($known, $token)) {
                $found = $id;
            }
        }

        return $found;
    }
}
