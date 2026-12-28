<?php

namespace App\Http\Controllers;

use App\School\InboundDelivery;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Throwable;

/**
 * Where the email worker posts a parsed email.
 */
class InboundEmailController extends Controller
{
    public function __invoke(Request $request, InboundDelivery $delivery): JsonResponse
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

        $status = $delivery->deliver($email['to'] ?? null, $incoming);

        // The worker knows the first answer and sends the email back.
        return $status === null
            ? response()->json(['status' => 'unknown_address'], 404)
            : response()->json(['status' => $status], 202);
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
