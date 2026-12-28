<?php

namespace App\School;

use App\Accounts\CurrentHousehold;
use App\Accounts\InboundAddresses;
use Illuminate\Support\Facades\RateLimiter;

/**
 * Hands an email that came in to the household it was sent to.
 */
final class InboundDelivery
{
    public function __construct(
        private InboundAddresses $addresses,
        private CurrentHousehold $current,
        private SchoolInbox $inbox,
    ) {}

    /**
     * What became of it, or null when nobody has the address.
     *
     * @param  array<string, mixed>  $incoming  as SchoolInbox takes it
     */
    public function deliver(?string $to, array $incoming): ?string
    {
        $household = $this->addresses->household($to);

        if ($household === null) {
            return null;
        }

        $this->current->use($household);

        // Counted apart, so neither strangers nor another household can use up the school's share.
        $kind = in_array($this->inbox->check($incoming), ['confirmed', 'unchecked'], true) ? 'known' : 'other';
        abort_unless(RateLimiter::attempt("inbound:{$household}:{$kind}", config('school.max_emails_a_minute'), fn () => true), 429);

        return $this->inbox->receive($incoming)['status'];
    }
}
