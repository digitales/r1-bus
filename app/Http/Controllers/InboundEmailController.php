<?php

namespace App\Http\Controllers;

use App\School\SchoolInbox;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Throwable;

/**
 * Where the email worker posts a parsed email.
 */
class InboundEmailController extends Controller
{
    public function __invoke(Request $request, SchoolInbox $inbox): JsonResponse
    {
        $secret = (string) config('school.inbound_secret');

        abort_if($secret === '' || ! hash_equals($secret, (string) $request->bearerToken()), 401);

        $email = $request->validate([
            'message_id' => ['required', 'string', 'max:998'],
            'envelope_from' => ['nullable', 'string', 'max:320'],
            'from' => ['nullable', 'string', 'max:320'],
            'subject' => ['nullable', 'string', 'max:998'],
            'text' => ['nullable', 'string', 'max:200000'],
            'date' => ['nullable', 'string', 'max:100'],
            'attachments' => ['nullable', 'integer', 'min:0'],
        ]);

        $saved = $inbox->receive([
            'message_id' => $email['message_id'],
            'senders' => array_values(array_filter([$email['from'] ?? null, $email['envelope_from'] ?? null])),
            'subject' => $email['subject'] ?? '',
            'text' => $email['text'] ?? '',
            'sent_at' => $this->sentAt($email['date'] ?? null),
            'attachments' => $email['attachments'] ?? 0,
        ]);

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
