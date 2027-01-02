<?php

namespace App\Accounts;

use App\Enums\DashboardTheme;
use App\Services\JsonFile;
use Illuminate\Support\Str;

/**
 * Everyone who can sign in, in people.json on the default disk. A household
 * has one organiser, who invites and removes the others. The owner runs the
 * site, organises the first household and starts the rest.
 *
 * An invitation is a link that works once, for a few days. Only a hash of it
 * is kept, so reading the file does not let anyone use one.
 *
 * @phpstan-type Person array{id: string, email: string, password: ?string, session_key: string, link: ?string, household: string, organiser: bool, owner: bool, invite: ?array{hash: string, expires_at: int}, theme?: string}
 */
final class People
{
    public const INVITE_DAYS = 3;

    public const MAX_IN_HOUSEHOLD = 10;

    private JsonFile $json;

    public function __construct()
    {
        $this->json = new JsonFile('people.json', 'people', shared: true);
    }

    /**
     * @return array<string, Person> by id
     */
    public function all(): array
    {
        return $this->orEarlier($this->json->read())['people'];
    }

    /**
     * @return Person|null
     */
    public function find(string $id): ?array
    {
        return $this->all()[$id] ?? null;
    }

    /**
     * @return Person|null
     */
    public function withEmail(string $email): ?array
    {
        return array_find($this->all(), fn (array $person) => $this->same($person['email'], $email));
    }

    /**
     * @return list<Person> the organiser first
     */
    public function in(string $household): array
    {
        $people = array_values(array_filter($this->all(), fn (array $person) => $person['household'] === $household));
        usort($people, fn (array $a, array $b) => [$b['organiser'], $a['email']] <=> [$a['organiser'], $b['email']]);

        return $people;
    }

    /**
     * @return Person|null
     */
    public function owner(): ?array
    {
        return array_find($this->all(), fn (array $person) => $person['owner']);
    }

    /**
     * Set the owner's login. False when someone else has that address.
     */
    public function setOwner(string $email, string $passwordHash): bool
    {
        return $this->change(function (array $people) use ($email, $passwordHash) {
            $owner = array_find($people, fn (array $person) => $person['owner'])
                ?? $this->newPerson($email, Households::FIRST, organiser: true, owner: true);

            if ($this->taken($people, $email, $owner['id'])) {
                return null;
            }

            $people[$owner['id']] = ['email' => $email, 'password' => $passwordHash, 'session_key' => Str::random(20)] + $owner;

            return $people;
        });
    }

    /**
     * Add someone to a household, or start a new one with them as its
     * organiser. Returns the invitation, or null when the address is in use or
     * the household is full.
     */
    public function invite(string $email, ?string $household = null): ?string
    {
        $token = Str::random(48);

        $added = $this->change(function (array $people) use ($email, $household, $token) {
            $size = count(array_filter($people, fn (array $person) => $person['household'] === $household));

            if ($this->taken($people, $email) || $size >= self::MAX_IN_HOUSEHOLD) {
                return null;
            }

            $person = $this->newPerson($email, $household ?? $this->newId(), organiser: $household === null);
            $people[$person['id']] = ['invite' => $this->invitation($token)] + $person;

            return $people;
        });

        return $added ? $token : null;
    }

    /**
     * A new invitation for someone already here, who forgot their password or
     * let the last one run out. Their old password works until they use it.
     */
    public function inviteAgain(string $id): ?string
    {
        $token = Str::random(48);

        $changed = $this->change(function (array $people) use ($id, $token) {
            if (! isset($people[$id])) {
                return null;
            }

            $people[$id]['invite'] = $this->invitation($token);

            return $people;
        });

        return $changed ? $token : null;
    }

    /**
     * @return Person|null
     */
    public function invited(string $token): ?array
    {
        return $this->invitedIn($this->all(), $token);
    }

    /**
     * Use up an invitation. Ends every login the person had. Returns their id,
     * or null when it was used or ran out meanwhile.
     */
    public function accept(string $token, string $passwordHash): ?string
    {
        $id = null;

        $this->change(function (array $people) use ($token, $passwordHash, &$id) {
            $id = $this->invitedIn($people, $token)['id'] ?? null;

            if ($id === null) {
                return null;
            }

            $people[$id] = ['password' => $passwordHash, 'session_key' => Str::random(20), 'invite' => null] + $people[$id];

            return $people;
        });

        return $id;
    }

    /**
     * The end of the address of this person's dashboard, made the first time.
     */
    public function link(string $id): string
    {
        if ($this->find($id)['link'] ?? null) {
            return $this->find($id)['link'];
        }

        $this->change(function (array $people) use ($id) {
            $people[$id]['link'] ??= Str::random(40);

            return $people;
        });

        return $this->find($id)['link'];
    }

    public function saveTheme(string $id, DashboardTheme $theme): void
    {
        $this->change(function (array $people) use ($id, $theme) {
            if (! isset($people[$id])) {
                return null;
            }

            $people[$id]['theme'] = $theme->value;

            return $people;
        });
    }

    /**
     * Sign someone out of every browser.
     */
    public function endSessions(string $id): void
    {
        $this->change(function (array $people) use ($id) {
            if (! isset($people[$id])) {
                return null;
            }

            $people[$id]['session_key'] = Str::random(20);

            return $people;
        });
    }

    public function remove(string $id): void
    {
        $this->change(fn (array $people) => array_filter($people, fn (array $person) => $person['id'] !== $id));
    }

    public function removeHousehold(string $household): void
    {
        $this->change(fn (array $people) => array_filter($people, fn (array $person) => $person['household'] !== $household));
    }

    /**
     * Returns whether anything was saved. A change of null leaves it as it was.
     *
     * @param  callable(array<string, Person>): ?array<string, Person>  $change
     */
    private function change(callable $change): bool
    {
        $changed = false;

        $this->json->write(function (array $data) use ($change, &$changed) {
            $people = $change($this->orEarlier($data)['people']);
            $changed = $people !== null;

            return $changed ? ['people' => $people] + $data : $data;
        });

        return $changed;
    }

    /**
     * Before other people could sign in, the one login was kept in bus.json.
     * Used until the first change here.
     */
    private function orEarlier(array $data): array
    {
        if (isset($data['people'])) {
            return $data;
        }

        $admin = (new JsonFile('bus.json', 'bus-store', shared: true))->read()['admin'] ?? null;

        if (! is_array($admin) || ! is_string($admin['email'] ?? null) || ! is_string($admin['password'] ?? null)) {
            return ['people' => []] + $data;
        }

        return ['people' => ['owner' => [
            'id' => 'owner',
            'password' => $admin['password'],
            'session_key' => (string) ($admin['session_key'] ?? ''),
            // Made and saved the first time someone asks for it.
            'link' => null,
        ] + $this->newPerson($admin['email'], Households::FIRST, organiser: true, owner: true)]] + $data;
    }

    private function newPerson(string $email, string $household, bool $organiser = false, bool $owner = false): array
    {
        return [
            'id' => $this->newId(),
            'email' => $email,
            'password' => null,
            'session_key' => Str::random(20),
            'link' => Str::random(40),
            'household' => $household,
            'organiser' => $organiser,
            'owner' => $owner,
            'invite' => null,
        ];
    }

    private function newId(): string
    {
        return Str::lower(Str::random(16));
    }

    private function invitation(string $token): array
    {
        return ['hash' => hash('sha256', $token), 'expires_at' => now()->addDays(self::INVITE_DAYS)->getTimestamp()];
    }

    private function invitedIn(array $people, string $token): ?array
    {
        $hash = hash('sha256', $token);

        return array_find($people, fn (array $person) => $person['invite'] !== null
            && hash_equals($person['invite']['hash'], $hash)
            && $person['invite']['expires_at'] > now()->getTimestamp());
    }

    private function taken(array $people, string $email, ?string $exceptId = null): bool
    {
        return array_any($people, fn (array $person) => $person['id'] !== $exceptId && $this->same($person['email'], $email));
    }

    private function same(string $a, string $b): bool
    {
        return strcasecmp($a, $b) === 0;
    }
}
