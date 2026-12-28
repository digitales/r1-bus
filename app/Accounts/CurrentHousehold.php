<?php

namespace App\Accounts;

use Illuminate\Support\Facades\Auth;
use LogicException;

/**
 * Whose saved data this request may read and change: the household of the
 * person signed in, or the one a device's token belongs to. With neither there
 * is no answer, so a missed check fails instead of showing someone's data.
 */
final class CurrentHousehold
{
    private ?string $chosen = null;

    public function id(): string
    {
        return $this->chosen
            ?? Auth::user()?->household
            ?? throw new LogicException('Nothing says whose data this is.');
    }

    /**
     * For the rest of this request, whoever is signed in.
     */
    public function use(?string $id): void
    {
        $this->chosen = $id;
    }

    /**
     * @template T
     *
     * @param  callable(): T  $work
     * @return T
     */
    public function during(string $id, callable $work): mixed
    {
        $before = $this->chosen;
        $this->chosen = $id;

        try {
            return $work();
        } finally {
            $this->chosen = $before;
        }
    }
}
