<?php

namespace App\Postmark;

/**
 * Whether Postmark authenticated an inbound message's From domain. The
 * From header alone is trivially forged, and verified senders are matched
 * on it, so a forged message could reach the model. Either is
 * enough: a valid DKIM signature from the author's domain (DKIM_VALID_AU in
 * Postmark's SpamAssassin X-Spam-Tests), or an SPF pass for the mailfrom
 * identity with an envelope sender in the From domain.
 *
 * A legitimate message carries exactly one of each header, the one Postmark
 * adds, so a header that appears more than once means the sender planted a
 * copy and it isn't trusted at all. Received-SPF is parsed into its
 * key=value pairs, so text inside another value (the sender-chosen helo
 * name) can't pose as the envelope sender.
 */
final class SenderAuthentication
{
    /**
     * @param  list<array<array-key, mixed>>  $headers  Postmark's Headers list of {Name, Value}
     */
    public static function passes(array $headers, string $fromAddress): bool
    {
        $fromDomain = strtolower(substr(strrchr($fromAddress, '@') ?: '', 1));

        if ($fromDomain === '') {
            return false;
        }

        return self::dkimAligned($headers) || self::spfAligned($headers, $fromDomain);
    }

    /**
     * @param  list<array<array-key, mixed>>  $headers
     */
    private static function dkimAligned(array $headers): bool
    {
        $spamTests = self::onlyHeader($headers, 'x-spam-tests');

        return $spamTests !== null
            && in_array('DKIM_VALID_AU', array_map('trim', explode(',', strtoupper($spamTests))), true);
    }

    /**
     * @param  list<array<array-key, mixed>>  $headers
     */
    private static function spfAligned(array $headers, string $fromDomain): bool
    {
        $envelopeDomain = strtolower(substr(strrchr(self::envelopeSender($headers) ?? '', '@') ?: '', 1));

        return $envelopeDomain !== '' && self::aligned($envelopeDomain, $fromDomain);
    }

    /**
     * The address it was sent through, or null unless SPF vouches for it.
     *
     * @param  list<array<array-key, mixed>>  $headers
     */
    public static function envelopeSender(array $headers): ?string
    {
        $receivedSpf = self::onlyHeader($headers, 'received-spf');

        if ($receivedSpf === null || ! str_starts_with(strtolower(ltrim($receivedSpf)), 'pass')) {
            return null;
        }

        $pairs = self::spfPairs($receivedSpf);

        if ($pairs === null || ($pairs['identity'] ?? null) !== 'mailfrom' || ($pairs['envelope-from'] ?? '') === '') {
            return null;
        }

        return $pairs['envelope-from'];
    }

    /**
     * The key=value pairs of a Received-SPF value (RFC 7208 section 9.1),
     * keys lower-cased and angle brackets stripped, or null when a key repeats: a
     * second envelope-from or identity can only have come from a value the
     * sender controls. Splits only on a ';' outside quotes, so a quoted local
     * part in the envelope sender (`"a@victim.example;x"@evil.example`) stays
     * one value, and returns null for unbalanced quotes or a segment that
     * isn't a pair.
     *
     * @return array<string, string>|null
     */
    private static function spfPairs(string $receivedSpf): ?array
    {
        if (substr_count($receivedSpf, '"') % 2 !== 0) {
            return null;
        }

        $pairs = [];

        foreach (preg_split('/;(?=(?:[^"]*"[^"]*")*[^"]*$)/', $receivedSpf) ?: [] as $segment) {
            if (trim($segment) === '') {
                continue;
            }

            if (preg_match('/([A-Za-z][A-Za-z0-9_.-]*)=(.*)$/', trim($segment), $matches) !== 1) {
                return null;
            }

            $key = strtolower($matches[1]);

            if (array_key_exists($key, $pairs)) {
                return null;
            }

            $pairs[$key] = trim($matches[2], " \t\"<>");
        }

        return $pairs;
    }

    /**
     * The value of a header that appears exactly once, or null when it is
     * missing or repeated.
     *
     * @param  list<array<array-key, mixed>>  $headers
     */
    private static function onlyHeader(array $headers, string $name): ?string
    {
        $values = [];

        foreach ($headers as $header) {
            if (strtolower((string) ($header['Name'] ?? '')) === $name) {
                $values[] = (string) ($header['Value'] ?? '');
            }
        }

        return count($values) === 1 ? $values[0] : null;
    }

    private static function aligned(string $envelopeDomain, string $fromDomain): bool
    {
        return $envelopeDomain === $fromDomain
            || str_ends_with($envelopeDomain, '.'.$fromDomain)
            || (str_contains($envelopeDomain, '.') && str_ends_with($fromDomain, '.'.$envelopeDomain));
    }
}
