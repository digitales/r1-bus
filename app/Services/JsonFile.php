<?php

namespace App\Services;

use App\Accounts\CurrentHousehold;
use App\Accounts\Households;
use Illuminate\Contracts\Cache\LockTimeoutException;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Storage;
use RuntimeException;

/**
 * One JSON object kept in a file on the default disk, cached for a minute. A
 * lock keeps two changes made at once from undoing each other.
 *
 * The file and what is cached are encrypted with APP_KEY, and only decrypted
 * for whoever asks. A file from before that is read as it is, and encrypted the
 * next time it is saved.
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
        if (is_string($cached = Cache::get($this->cacheKey()))) {
            return $this->open($cached);
        }

        // Under the lock, or a change saved between loading and caching would
        // be hidden for a minute.
        try {
            return $this->open($this->locked(fn () => Cache::remember($this->cacheKey(), self::CACHE_SECONDS, $this->load(...))));
        } catch (LockTimeoutException) {
            return $this->open($this->load());
        }
    }

    /**
     * @param  callable(array): array  $change
     */
    public function write(callable $change): void
    {
        $this->locked(function () use ($change) {
            $this->save(Crypt::encryptString($this->encode($change($this->open($this->load())))));
        });
    }

    /**
     * Save the file again as it is, encrypted with today's key or, to go back
     * to a release from before encryption, not at all. False when there is none.
     */
    public function rewrite(bool $encrypt = true): bool
    {
        return $this->locked(function () use ($encrypt) {
            if (! Storage::disk()->exists($this->path())) {
                return false;
            }

            $data = $this->open($this->load());
            $contents = $encrypt ? Crypt::encryptString($this->encode($data)) : $this->encode($data);

            if ($this->open($contents) !== $data) {
                throw new RuntimeException($this->file.' would not have been the same, so it was left alone.');
            }

            $this->save($contents);

            return true;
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

    private function save(string $contents): void
    {
        // No visibility option: the bucket decides that, and R2 rejects it per file.
        if (! Storage::disk()->put($this->path(), $contents)) {
            throw new RuntimeException($this->file.' could not be saved.');
        }

        Cache::forget($this->cacheKey());
    }

    /**
     * What the file holds, still encrypted. A file that is there but unreadable
     * must never look like an empty one, or the next write would replace what
     * was saved.
     */
    private function load(): string
    {
        $disk = Storage::disk();

        if (! $disk->exists($this->path())) {
            return '[]';
        }

        return $disk->get($this->path())
            ?? throw new RuntimeException($this->file.' exists but could not be read.');
    }

    private function open(string $contents): array
    {
        // Encrypted text is base64, so it never starts like JSON.
        if (! preg_match('/^\s*[{\[]/', $contents)) {
            try {
                $contents = Crypt::decryptString($contents);
            } catch (DecryptException $exception) {
                throw new RuntimeException($this->file.' could not be decrypted. Check that APP_KEY is the key it was saved with.', previous: $exception);
            }
        }

        $data = json_decode($contents, true);

        if (! is_array($data)) {
            throw new RuntimeException($this->file.' is not valid JSON.');
        }

        return $data;
    }

    private function encode(array $data): string
    {
        return json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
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
