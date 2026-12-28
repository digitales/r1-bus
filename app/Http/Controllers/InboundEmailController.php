<?php

namespace App\Http\Controllers;

use App\Accounts\CurrentHousehold;
use App\Accounts\InboundAddresses;
use App\School\SchoolInbox;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Throwable;

/**
 * Where the email worker posts a parsed email.
 */
class InboundEmailController extends Controller
{
    public function __invoke(Request $request, SchoolInbox $inbox, InboundAddresses $addresses, CurrentHousehold $current): JsonResponse
    {
        $secret = (string) config('school.inbound_secret');

        abort_if($secret === '' || ! hash_equals($secret, (string) $request->bearerToken()), 401);

        $email = $request->validate([
            'message_id' => ['required', 'string', 'max:998'],
            'to' => ['nullable', 'string', 'max:320'],
            'envelope_from' => ['nullable', 'string', 'max:320'],
            'from' => ['nullable', 'string', 'max:320'],
            'subject' => ['nullable', 'string', 'max:998'],
            'text' => ['nullable', 'string', 'max:200000'],
            'date' => ['nullable', 'string', 'max:100'],
            'attachments' => ['nullable', 'integer', 'min:0'],
            'files' => ['nullable', 'array', 'max:5'],
            'files.*.name' => ['required', 'string', 'max:255'],
            'files.*.type' => ['required', 'in:pdf,docx'],
            'files.*.content' => ['required', 'string'],
            'verified' => ['nullable', 'array:from,envelope_from'],
            'verified.*' => ['boolean:strict'],
        ]);

        $household = $addresses->household($email['to'] ?? null);

        // The worker knows this answer and sends the email back.
        if ($household === null) {
            return response()->json(['status' => 'unknown_address'], 404);
        }

        $current->use($household);

        $incoming = [
            'message_id' => $email['message_id'],
            'from' => $email['from'] ?? '',
            'envelope_from' => $email['envelope_from'] ?? '',
            // The worker sends null when Cloudflare gave it no answer.
            'verified' => $email['verified'] ?? null,
            'subject' => $email['subject'] ?? '',
            'text' => $email['text'] ?? '',
            'sent_at' => $this->sentAt($email['date'] ?? null),
            'attachments' => $email['attachments'] ?? 0,
            'files' => $email['files'] ?? [],
        ];

        // Counted apart, so neither strangers nor another household can use up the school's share.
        $kind = in_array($inbox->check($incoming), ['confirmed', 'unchecked'], true) ? 'known' : 'other';
        abort_unless(RateLimiter::attempt("inbound:{$household}:{$kind}", config('school.max_emails_a_minute'), fn () => true), 429);

        $saved = $inbox->receive($incoming);

        return response()->json(['status' => $saved['status']], 202);
    }

    private function sentAt(?string $date): int
    {
        try {
            return $date === null ? now()->getTimestamp() : CarbonImmutable::parse($date)->getTimestamp();
        } catch (Throwable) {
            return now()->getTimestamp();
        }
    }
}
