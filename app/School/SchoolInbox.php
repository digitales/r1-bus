<?php

namespace App\School;

use App\Exceptions\ExtractionFailed;

/**
 * Takes an email in, and has the model read it.
 *
 * Statuses: "ignored" came from an unknown sender and was not sent to the
 * model, "failed" can be tried again, "review" is waiting for approval and
 * "approved" is on the reader.
 */
final class SchoolInbox
{
    public function __construct(private SchoolStore $store, private EmailExtractor $extractor) {}

    /**
     * @param  array{message_id: string, senders: list<string>, subject: string, text: string, sent_at: int, attachments: int}  $incoming
     */
    public function receive(array $incoming): array
    {
        $id = substr(sha1($incoming['message_id']), 0, 16);

        if ($existing = $this->store->email($id)) {
            return $existing;
        }

        $email = [
            'id' => $id,
            'from' => $incoming['senders'][0] ?? '',
            'subject' => $incoming['subject'],
            'text' => $incoming['text'],
            'sent_at' => $incoming['sent_at'],
            'received_at' => now()->getTimestamp(),
            'attachments' => $incoming['attachments'],
            'status' => 'ignored',
            'problem' => null,
            'extraction' => null,
        ];

        // Kept before the model is called, so a failure never loses the email.
        $this->store->saveEmail($email);

        return $this->store->settings()?->allowsSender(...$incoming['senders'])
            ? $this->read($email)
            : $email;
    }

    public function read(array $email): array
    {
        try {
            $email = ['status' => 'review', 'problem' => null, 'extraction' => $this->extractor->extract($email)] + $email;
        } catch (ExtractionFailed $exception) {
            $email = ['status' => 'failed', 'problem' => $exception->getMessage()] + $email;
        }

        $this->store->saveEmail($email);

        return $email;
    }
}
