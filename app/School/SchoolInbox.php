<?php

namespace App\School;

use App\Accounts\CurrentHousehold;
use App\Accounts\People;
use App\Documents\FileText;
use App\Exceptions\ExtractionFailed;

/**
 * Takes an email in, and has the model read it.
 *
 * Statuses: "ignored" came from an unknown or unconfirmed sender and was not
 * sent to the model, "failed" can be tried again, "review" is waiting for approval and
 * "approved" is on the reader.
 */
final class SchoolInbox
{
    public function __construct(
        private SchoolStore $store,
        private EmailExtractor $extractor,
        private FileText $files,
        private People $people,
        private CurrentHousehold $household,
    ) {}

    /**
     * "verified" says which of the two addresses the mail servers vouched for,
     * and is null when nobody checked. Trusted means the admin put it in, so
     * the sender list does not apply.
     *
     * "attachments" counts them all, and "files" are the ones in base64 that may
     * have words in them.
     *
     * @param  array{message_id: string, from: string, envelope_from: string, verified: ?array{from?: bool, envelope_from?: bool}, subject: string, text: string, sent_at: int, attachments: int, files?: list<array{name: string, type: string, content: string}>}  $incoming
     */
    public function receive(array $incoming, bool $trusted = false): array
    {
        $id = substr(sha1($incoming['message_id']), 0, 16);

        $check = $trusted ? null : $this->check($incoming);
        $read = $trusted || in_array($check, ['confirmed', 'unchecked'], true);
        $existing = $this->store->email($id);

        // An email can claim any id, so one that was not read never blocks one that can be.
        if ($existing !== null && ! ($read && $existing['status'] === 'ignored')) {
            return $existing;
        }

        $limit = config($read ? 'school.max_email_characters' : 'school.max_ignored_characters');

        $email = [
            'id' => $id,
            'from' => $incoming['from'],
            'envelope_from' => $incoming['envelope_from'],
            'sender_check' => $check,
            'subject' => $incoming['subject'],
            'text' => mb_substr($incoming['text'], 0, $limit),
            'cut' => mb_strlen($incoming['text']) > $limit,
            'sent_at' => $incoming['sent_at'],
            'received_at' => now()->getTimestamp(),
            'attachments' => $incoming['attachments'],
            'status' => $read ? 'failed' : 'ignored',
            'problem' => $read ? 'Reading it did not finish.' : null,
            'extraction' => null,
        ];

        // Kept before the model is called, so a failure never loses the email.
        $this->store->saveEmail($email);

        return $read ? $this->read($this->withFiles($email, $incoming['files'] ?? [])) : $email;
    }

    /**
     * Adds the words in its files to the end of the email, so they are read,
     * checked and deleted with it. The files themselves are not kept. Only for
     * senders who are allowed, because opening a file takes trust and time.
     */
    private function withFiles(array $email, array $files): array
    {
        $room = config('school.max_attachment_characters');

        foreach ($files as $file) {
            $text = $this->files->read((string) base64_decode($file['content']), $file['type']);

            if ($text === null || $room <= 0) {
                continue;
            }

            $name = trim(preg_replace('/[\s\p{C}]+/u', ' ', $file['name']) ?? '');
            $email['text'] .= "\n\nAttachment: {$name}\n\n".mb_substr($text, 0, $room);
            $email['cut'] = $email['cut'] || mb_strlen($text) > $room;
            $email['attachments'] = max(0, $email['attachments'] - 1);
            $room -= mb_strlen($text);
        }

        return $email;
    }

    /**
     * "unknown" is not on the sender list, "unconfirmed" is on it but may be
     * someone pretending, "confirmed" is on it and vouched for, and
     * "unchecked" is on it but came without the mail servers' checks.
     */
    public function check(array $incoming): string
    {
        $settings = $this->store->settings();
        $allowed = array_filter(['from', 'envelope_from'], fn (string $which) => $settings?->allowsSender($incoming[$which]) || $this->isFromHousehold($incoming[$which]));

        return match (true) {
            $allowed === [] => 'unknown',
            $incoming['verified'] === null => 'unchecked',
            array_any($allowed, fn (string $which) => ($incoming['verified'][$which] ?? false) === true) => 'confirmed',
            default => 'unconfirmed',
        };
    }

    /**
     * People forward from the address they sign in with. One who has not
     * accepted their invitation has not shown that the address is theirs.
     */
    private function isFromHousehold(string $address): bool
    {
        return array_any(
            $this->people->in($this->household->id()),
            fn (array $person) => $person['password'] !== null && strcasecmp($person['email'], trim($address)) === 0,
        );
    }

    public function read(array $email): array
    {
        $before = $email['status'];

        try {
            $email = ['status' => 'review', 'problem' => null, 'extraction' => $this->extractor->extract($email)] + $email;
        } catch (ExtractionFailed $exception) {
            $email = ['status' => 'failed', 'problem' => $exception->getMessage()] + $email;
        }

        // The model takes a while. An email deleted or approved meanwhile stays that way.
        return $this->store->replaceEmail($email, $before);
    }
}
