<?php

namespace App\Postmark;

use App\Documents\HtmlText;
use Carbon\CarbonImmutable;
use Illuminate\Support\Str;
use Throwable;

/**
 * An email as Postmark's inbound webhook sends it.
 */
final class InboundMessage
{
    private const MAX_FILES = 5;

    private const MAX_FILE_BYTES = 4 * 1024 * 1024;

    private const FILE_TYPES = [
        'pdf' => 'application/pdf',
        'docx' => 'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
    ];

    public function __construct(private array $payload) {}

    /**
     * Where it may have been sent, the real delivery address first. After a
     * redirect only the To line still has the household's address. A sender can
     * write anything there, but not a household's random part without knowing it.
     *
     * @return list<string>
     */
    public function recipients(): array
    {
        $named = [...$this->list('ToFull'), ...$this->list('CcFull'), ...$this->list('BccFull')];
        $tagged = array_filter(array_map(fn (array $to) => $this->text($to['Email'] ?? null), $named), fn (string $to) => str_contains($to, '+'));

        return [$this->text($this->payload['OriginalRecipient'] ?? null), ...array_slice(array_values($tagged), 0, 20)];
    }

    /**
     * As SchoolInbox takes it.
     *
     * @return array<string, mixed>
     */
    public function toIncoming(): array
    {
        $headers = $this->list('Headers');
        $from = $this->text($this->payload['FromFull']['Email'] ?? $this->payload['From'] ?? null);
        $envelope = SenderAuthentication::envelopeSender($headers);
        $files = $this->list('Attachments');

        return [
            // The sender's own id, so one sent to two addresses is still one email.
            'message_id' => $this->header('message-id') ?: $this->text($this->payload['MessageID'] ?? null),
            'from' => Str::limit($from, 320, ''),
            'envelope_from' => Str::limit($envelope ?? '', 320, ''),
            // Never null: an email Postmark says nothing about counts as not confirmed.
            'verified' => ['from' => SenderAuthentication::passes($headers, $from), 'envelope_from' => $envelope !== null],
            'subject' => Str::limit($this->text($this->payload['Subject'] ?? null), 998, ''),
            'text' => $this->text($this->payload['TextBody'] ?? null) ?: HtmlText::read($this->text($this->payload['HtmlBody'] ?? null)),
            'sent_at' => $this->sentAt(),
            // Pictures in the text have a ContentID. So do real files from some mail apps.
            'attachments' => count(array_filter($files, fn (array $file) => blank($file['ContentID'] ?? null) || $this->type($file) !== null)),
            'files' => $this->readable($files),
        ];
    }

    /**
     * Out-of-office answers and the like. "auto-generated" is let through,
     * because school mailing systems put it on real newsletters.
     */
    public function isAutoReply(): bool
    {
        return str_starts_with(strtolower($this->header('auto-submitted')), 'auto-replied')
            || strtolower($this->header('precedence')) === 'auto_reply'
            || preg_match('/^\s*(automatic reply|auto[- ]?reply|out of (the )?office)\b/i', $this->text($this->payload['Subject'] ?? null)) === 1;
    }

    /**
     * The PDF and Word files, as many as fit. The limit is on all of them together.
     *
     * @return list<array{name: string, type: string, content: string}>
     */
    private function readable(array $files): array
    {
        $readable = [];
        $room = self::MAX_FILE_BYTES;

        foreach ($files as $file) {
            $type = $this->type($file);
            $content = $this->text($file['Content'] ?? null);
            $size = intdiv(strlen($content) * 3, 4);

            if ($type !== null && $size > 0 && $size <= $room && count($readable) < self::MAX_FILES) {
                $room -= $size;
                $readable[] = ['name' => Str::limit($this->text($file['Name'] ?? null), 200, '') ?: 'attachment', 'type' => $type, 'content' => $content];
            }
        }

        return $readable;
    }

    private function type(array $file): ?string
    {
        $mime = strtolower(trim(Str::before($this->text($file['ContentType'] ?? null), ';')));
        $extension = strtolower(pathinfo($this->text($file['Name'] ?? null), PATHINFO_EXTENSION));

        return array_find_key(self::FILE_TYPES, fn (string $known, string $type) => $mime === $known || $extension === $type);
    }

    private function sentAt(): int
    {
        try {
            return CarbonImmutable::parse(Str::limit($this->text($this->payload['Date'] ?? null), 100, ''))->getTimestamp();
        } catch (Throwable) {
            return now()->getTimestamp();
        }
    }

    private function header(string $name): string
    {
        $header = array_find($this->list('Headers'), fn (array $header) => strtolower($this->text($header['Name'] ?? null)) === $name);

        return trim($this->text($header['Value'] ?? null));
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function list(string $key): array
    {
        $items = $this->payload[$key] ?? null;

        return is_array($items) ? array_values(array_filter($items, is_array(...))) : [];
    }

    private function text(mixed $value): string
    {
        return is_string($value) ? $value : '';
    }
}
