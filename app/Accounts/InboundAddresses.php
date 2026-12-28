<?php

namespace App\Accounts;

use App\Services\JsonFile;
use Illuminate\Support\Str;

/**
 * The address each household forwards its emails to, such as
 * school+random@example.com. The random part says whose an email is, so it is
 * kept like a password. The site takes them all in through one address.
 */
final class InboundAddresses
{
    private JsonFile $json;

    public function __construct(private Households $households, private CurrentHousehold $current)
    {
        $this->json = new JsonFile('inbound-addresses.json', 'inbound-addresses', shared: true);
    }

    /**
     * This household's address, made the first time, or null while the site has none to give.
     */
    public function current(): ?string
    {
        $shared = trim((string) config('school.inbound_address'));

        if (! str_contains($shared, '@')) {
            return null;
        }

        $tag = $this->tags()[$this->current->id()] ?? $this->save(fn (?string $tag) => $tag ?? $this->random());

        return Str::beforeLast($shared, '@').'+'.$tag.'@'.Str::afterLast($shared, '@');
    }

    /**
     * Gives this household a new address. The old one stops working at once.
     */
    public function replace(): void
    {
        $this->save(fn () => $this->random());
    }

    public function forget(string $household): void
    {
        $this->json->write(function (array $data) use ($household) {
            unset($data['tags'][$household]);

            return $data;
        });
    }

    /**
     * Whose email this is, by the address it was sent to. Null means nobody's.
     */
    public function household(?string $to): ?string
    {
        $name = Str::beforeLast(strtolower(trim((string) $to)), '@');

        if (! str_contains($name, '+')) {
            // From before households had addresses. Only safe to guess while there is one household.
            return $this->households->ids() === [Households::FIRST] ? Households::FIRST : null;
        }

        $tag = Str::after($name, '+');
        $tags = $this->tags();
        $found = null;

        foreach ($this->households->ids() as $id) {
            if ($tag !== '' && hash_equals($tags[$id] ?? '', $tag)) {
                $found = $id;
            }
        }

        return $found;
    }

    /**
     * @param  callable(?string): string  $change
     */
    private function save(callable $change): string
    {
        $id = $this->current->id();
        $tag = '';

        $this->json->write(function (array $data) use ($id, $change, &$tag) {
            $data['tags'][$id] = $tag = $change($data['tags'][$id] ?? null);

            return $data;
        });

        return $tag;
    }

    /**
     * Lower case, because mail servers may change the case on the way.
     */
    private function random(): string
    {
        return Str::lower(Str::random(20));
    }

    /**
     * @return array<string, string> by household
     */
    private function tags(): array
    {
        return $this->json->read()['tags'] ?? [];
    }
}
