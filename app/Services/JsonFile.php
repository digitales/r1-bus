<?php

namespace App\Services;

use App\Accounts\CurrentHousehold;
use App\Accounts\Households;
use Illuminate\Contracts\Cache\LockTimeoutException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Storage;
use RuntimeException;

/**
 * One JSON object kept in a file on the default disk, cached for a minute. A
 * lock keeps two changes made at once from undoing each other.
 *
 * Every household has its own copy of the file. A shared one belongs to the site.
 */
final readonly class JsonFile
{
    private const CACHE_SECONDS = 60;

    /** Longer than a slow save, so the lock only runs out if the server died. */
    private const LOCK_SECONDS = 60;

    private const WAIT_SECONDS = 10;

    public function __construct(private string $file, private string $cacheKey, private bool $shared = false) {}

    public function read(): array
    {
        if (is_array($cached = Cache::get($this->cacheKey()))) {
            return $cached;
        }

        // Under the lock, or a change saved between loading and caching would
        // be hidden for a minute.
        try {
            return $this->locked(fn () => Cache::remember($this->cacheKey(), self::CACHE_SECONDS, $this->load(...)));
        } catch (LockTimeoutException) {
            return $this->load();
        }
    }

    /**
     * @param  callable(array): array  $change
     */
    public function write(callable $change): void
    {
        $this->locked(function () use ($change) {
            $data = $change($this->load());

            // No visibility option: the bucket decides that, and R2 rejects it per file.
            if (! Storage::disk()->put($this->path(), json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR))) {
                throw new RuntimeException($this->file.' could not be saved.');
            }

            Cache::forget($this->cacheKey());
        });
    }

    /**
     * Forget what is cached, for a file that was deleted.
     */
    public function forget(): void
    {
        Cache::forget($this->cacheKey());
    }

    /**
     * @throws LockTimeoutException
     */
    private function locked(callable $work): mixed
    {
        return Cache::lock($this->cacheKey().':lock', self::LOCK_SECONDS)->block(self::WAIT_SECONDS, $work);
    }

    /**
     * A file that is there but unreadable must never look like an empty one,
     * or the next write would replace what was saved.
     */
    private function load(): array
    {
        $disk = Storage::disk();

        if (! $disk->exists($this->path())) {
            return [];
        }

        $json = $disk->get($this->path());

        if ($json === null) {
            throw new RuntimeException($this->file.' exists but could not be read.');
        }

        $data = json_decode($json, true);

        if (! is_array($data)) {
            throw new RuntimeException($this->file.' is not valid JSON.');
        }

        return $data;
    }

    private function path(): string
    {
        return $this->folder().$this->file;
    }

    /**
     * The folder is in the key too, or one household would be given what was
     * cached for another.
     */
    private function cacheKey(): string
    {
        return $this->folder().$this->cacheKey;
    }

    private function folder(): string
    {
        return $this->shared ? '' : Households::path(app(CurrentHousehold::class)->id());
    }
}
