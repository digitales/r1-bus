<?php

namespace App\Services;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Storage;
use RuntimeException;

/**
 * One JSON object kept in a file on the default disk, cached for a minute.
 */
final readonly class JsonFile
{
    private const CACHE_SECONDS = 60;

    public function __construct(private string $file, private string $cacheKey) {}

    public function read(): array
    {
        return Cache::remember($this->cacheKey, self::CACHE_SECONDS, fn () => $this->load());
    }

    /**
     * @param  callable(array): array  $change
     */
    public function write(callable $change): void
    {
        $data = $change($this->load());

        // No visibility option: the bucket decides that, and R2 rejects it per file.
        if (! Storage::disk()->put($this->file, json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR))) {
            throw new RuntimeException($this->file.' could not be saved.');
        }

        Cache::forget($this->cacheKey);
    }

    /**
     * A file that is there but unreadable must never look like an empty one,
     * or the next write would replace what was saved.
     */
    private function load(): array
    {
        $disk = Storage::disk();

        if (! $disk->exists($this->file)) {
            return [];
        }

        $json = $disk->get($this->file);

        if ($json === null) {
            throw new RuntimeException($this->file.' exists but could not be read.');
        }

        $data = json_decode($json, true);

        if (! is_array($data)) {
            throw new RuntimeException($this->file.' is not valid JSON.');
        }

        return $data;
    }
}
