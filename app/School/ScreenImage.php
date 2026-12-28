<?php

namespace App\School;

use GdImage;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Crypt;

/**
 * Draws the school screens as a picture. The reader's own text is black only and
 * stops at 30 pixels, so a black bar or a large title has to come from here.
 *
 * The picture leaves out the reader's bottom line, which the reader draws itself
 * because it also says when the reader is offline.
 */
final class ScreenImage
{
    public const WIDTH = 480;

    public const HEIGHT = 720;

    private const MARGIN = 20;

    private const RIGHT = self::WIDTH - self::MARGIN;

    private const HEADER = 60;

    private const TEXT_X = 112;

    /** Height of the line between two parts, with the space around it. */
    private const RULE = 28;

    /** Kept for the dates while the topics are sized. */
    private const DATES_ROOM = 170;

    /** Largest text across the page, largest at half width, lines of detail. The first that fits is used. */
    private const LEVELS = [[46, 27, 3], [36, 27, 2], [28, 25, 1], [24, 25, 0]];

    private GdImage $image;

    private int $black;

    private int $white;

    private bool $measuring = false;

    /** Height of one train. */
    private const TRAIN = 98;

    /** @var array<string, int> */
    private array $widths = [];

    /**
     * @param  array<string, mixed>  $screen  what ScreenBuilder returns
     * @param  bool  $keepTrains  for made-up trains, which stay the same
     * @return string|null a PNG, or null for buses, which the reader counts down itself, and on a server that cannot draw text
     */
    public function png(array $screen, bool $keepTrains = false): ?string
    {
        if (($screen['mode'] ?? null) === 'buses' || ($screen['buses'] ?? []) !== [] || ! function_exists('imagettftext')) {
            return null;
        }

        // Real ones differ almost every time, so there is no use in keeping them.
        if (! $keepTrains && ($screen['trains'] ?? []) !== []) {
            return $this->draw($screen);
        }

        // Drawing takes a moment, and most requests ask for the picture they had before.
        $drawn = Arr::only($screen, ['mode', 'heading', 'subheading', 'trains', 'rows', 'topics', 'modules', 'message', 'source']);
        $key = 'screen-image:'.hash_hmac('sha256', serialize($drawn).filemtime(__FILE__), (string) config('app.key'));

        // Encrypted, because it is a picture of what the encrypted files say.
        return Crypt::decryptString(Cache::remember($key, now()->addDay(), fn () => Crypt::encryptString($this->draw($drawn))));
    }

    private function draw(array $screen): string
    {
        $this->image = imagecreate(self::WIDTH, self::HEIGHT);
        $this->white = imagecolorallocate($this->image, 255, 255, 255);
        $this->black = imagecolorallocate($this->image, 0, 0, 0);

        $idle = ($screen['mode'] ?? null) === 'idle';
        $y = $this->header($screen['heading'], $idle ? '' : (string) $screen['subheading']);

        if ($idle) {
            $y = $this->paragraph(self::MARGIN, $y + 8, $screen['subheading'], 34, true, self::RIGHT - self::MARGIN, 4) + 14;
        }

        if ($screen['message'] ?? null) {
            $y = $this->paragraph(self::MARGIN, $y, $screen['message'], 22, false, self::RIGHT - self::MARGIN, 3) + 14;
        }

        $source = $screen['source'] ?? null;

        if (($screen['trains'] ?? []) === []) {
            $this->modules($screen, $y, self::HEIGHT - ($source ? 30 : 6));
        }

        foreach ($screen['trains'] ?? [] as $index => $train) {
            $this->train($train, $y + $index * self::TRAIN, $index > 0);
        }

        if ($source) {
            $this->textRight(self::RIGHT, self::HEIGHT - 24, $source, 16);
        }

        return $this->encode();
    }

    private function header(string $heading, string $aside): int
    {
        $this->box(0, 0, self::WIDTH, self::HEADER);
        $room = self::RIGHT - self::MARGIN;
        $asideWidth = 0;

        if ($aside !== '') {
            $aside = $this->shorten($aside, 19, false, 230);
            $asideWidth = $this->width($aside, 19, false) + 16;
            $this->textRight(self::RIGHT, 21, $aside, 19, $this->white);
        }

        $size = $this->fit($heading, 27, 20, $room - $asideWidth);
        $this->text(self::MARGIN, intdiv(self::HEADER - $size, 2), $this->shorten($heading, $size, true, $room - $asideWidth), $size, true, $this->white);

        return self::HEADER + 18;
    }

    /**
     * A row of the station board. Anything but on time is white on black.
     */
    private function train(array $train, int $y, bool $rule): void
    {
        if ($rule) {
            $this->box(self::MARGIN, $y - 8, self::RIGHT - self::MARGIN, 2);
        }

        $this->text(self::MARGIN, $y, $train['time'], 42, true);

        if ($train['cancelled']) {
            $this->box(self::MARGIN - 4, $y + 22, $this->width($train['time'], 42, true) + 8, 4);
        }

        $width = $this->width($train['status'], 24, true);

        if (! $train['on_time']) {
            $this->box(self::RIGHT - $width - 20, $y + 3, $width + 20, 38);
        }

        $this->text(self::RIGHT - $width - ($train['on_time'] ? 0 : 10), $y + 9, $train['status'], 24, true, $train['on_time'] ? null : $this->white);

        $detail = $train['detail'] === '' ? '' : $this->width($train['detail'], 20, false) + 16;
        $this->textRight(self::RIGHT, $y + 54, $train['detail'], 20);
        $this->text(self::MARGIN, $y + 54, $this->shorten($train['destination'], 20, false, self::RIGHT - self::MARGIN - (int) $detail), 20);
    }

    private function modules(array $screen, int $y, int $bottom): void
    {
        $topics = array_column($screen['topics'] ?? [], null, 'key');
        $dates = $screen['rows'] ?? [];
        $bands = $this->bands(($screen['modules'] ?? []) ?: ScreenLayout::from(null)->shown(), $topics, $dates !== []);
        $words = array_filter($bands, fn (array $band) => $band !== [ScreenLayout::DATES]);
        $level = 0;

        $height = function (array $bands) use ($topics, &$level) {
            $this->measuring = true;
            $total = array_sum(array_map(fn (array $band) => $this->topics($band, $topics, 0, $level) + self::RULE, $bands));
            $this->measuring = false;

            return $total;
        };

        while ($level < count(self::LEVELS) - 1 && $height($words) > $bottom - $y - ($dates === [] ? 0 : self::DATES_ROOM)) {
            $level++;
        }

        foreach ($bands as $index => $band) {
            if ($index > 0) {
                $y = $this->rule($y);
            }

            $y = $band === [ScreenLayout::DATES]
                ? $this->dates(($screen['mode'] ?? null) === 'day' || ($topics === [] && ($screen['message'] ?? null) === null) ? 'To remember' : 'Dates', $dates, $y, $bottom - $height(array_slice($bands, $index + 1)))
                : $this->topics($band, $topics, $y, $level);
        }
    }

    /**
     * What goes on each line: two half-width topics, or one of anything. A half
     * with no neighbour gets the whole width.
     *
     * @return list<list<string>>
     */
    private function bands(array $modules, array $topics, bool $dates): array
    {
        $bands = [];
        $open = false;

        foreach ($modules as $module) {
            if (! isset($topics[$module['id']]) && ! ($dates && $module['id'] === ScreenLayout::DATES)) {
                continue;
            }

            if ($open && $module['half']) {
                $bands[array_key_last($bands)][] = $module['id'];
                $open = false;
            } else {
                $bands[] = [$module['id']];
                $open = $module['half'];
            }
        }

        return $bands;
    }

    /**
     * @param  list<string>  $band  one topic, or two side by side
     */
    private function topics(array $band, array $topics, int $y, int $level): int
    {
        [$wide, $narrow, $details] = self::LEVELS[$level];

        if (count($band) === 1) {
            return $this->topic($topics[$band[0]], self::MARGIN, $y, self::RIGHT - self::MARGIN, $wide, (int) ($wide * 0.7), 2, $details);
        }

        $middle = intdiv(self::WIDTH, 2);
        $bottom = max(
            $this->topic($topics[$band[0]], self::MARGIN, $y, $middle - self::MARGIN - 14, $narrow, $narrow - 5, 1, $details),
            $this->topic($topics[$band[1]], $middle + 16, $y, self::RIGHT - $middle - 16, $narrow, $narrow - 5, 1, $details),
        );
        $this->box($middle, $y, 2, $bottom - $y);

        return $bottom;
    }

    private function topic(array $topic, int $x, int $y, int $room, int $largest, int $smallest, int $lines, int $details): int
    {
        $this->text($x, $y, mb_strtoupper($topic['label']), 15, true);
        $size = $largest;

        // Smaller text before an extra line, or before a word is wider than its column.
        while ($size > $smallest && (count($this->wrap($topic['text'], $size, true, $room)) > $lines || $this->widestWord($topic['text'], $size) > $room)) {
            $size--;
        }

        $y = $this->paragraph($x, $y + 24, $topic['text'], $size, true, $room, 3);

        if ($details > 0 && ($topic['detail'] ?? null)) {
            $y = $this->paragraph($x, $y + 2, $topic['detail'], 19, false, $room, $details);
        }

        return $y;
    }

    /**
     * Everything if it fits, then without the small print, then without the last
     * ordinary rows. An early finish or a closure is never the one left out.
     *
     * @param  list<array{label: string, text: string, detail?: ?string, style: string}>  $rows
     */
    private function dates(string $title, array $rows, int $y, int $bottom): int
    {
        $this->text(self::MARGIN, $y, mb_strtoupper($title), 15, true);
        $y += 26;
        $room = $bottom - $y;
        $height = fn (array $rows) => array_sum(array_map($this->rowHeight(...), $rows));

        if ($height($rows) > $room) {
            $rows = array_map(fn (array $row) => ['detail' => null] + $row, $rows);
        }

        $left = 0;

        while (count($rows) > 1 && $height($rows) > $room - ($left > 0 ? 28 : 0)) {
            $ordinary = array_filter($rows, fn (array $row) => $row['style'] !== 'alert');
            unset($rows[array_key_last($ordinary ?: $rows)]);
            $left++;
        }

        foreach ($rows as $row) {
            $this->row($row, $y);
            $y += $this->rowHeight($row);
        }

        if ($left > 0) {
            $this->text(self::TEXT_X, $y + 4, "and {$left} more", 17);
            $y += 28;
        }

        return $y;
    }

    private function rowHeight(array $row): int
    {
        $lines = count($this->wrap($row['text'], 22, $row['style'] !== 'plain', self::RIGHT - self::TEXT_X, 2));
        $details = ($row['detail'] ?? null) ? count($this->wrap($row['detail'], 17, false, self::RIGHT - self::TEXT_X, 2)) : 0;

        return $lines * $this->lineHeight(22) + $details * $this->lineHeight(17) + ($row['style'] === 'alert' ? 18 : 8);
    }

    private function row(array $row, int $y): void
    {
        $ink = $this->black;

        if ($row['style'] === 'alert') {
            $this->box(10, $y, self::WIDTH - 20, $this->rowHeight($row) - 6);
            $ink = $this->white;
            $y += 6;
        }

        $this->text(self::MARGIN, $y, $this->shorten($row['label'], 22, true, self::TEXT_X - self::MARGIN - 6), 22, true, $ink);
        $y = $this->paragraph(self::TEXT_X, $y, $row['text'], 22, $row['style'] !== 'plain', self::RIGHT - self::TEXT_X, 2, $ink);

        if ($row['detail'] ?? null) {
            $this->paragraph(self::TEXT_X, $y, $row['detail'], 17, false, self::RIGHT - self::TEXT_X, 2, $ink);
        }
    }

    private function rule(int $y): int
    {
        $this->box(self::MARGIN, $y + 12, self::RIGHT - self::MARGIN, 2);

        return $y + self::RULE;
    }

    private function box(int $x, int $y, int $width, int $height): void
    {
        if ($this->measuring) {
            return;
        }

        imagefilledrectangle($this->image, $x, $y, $x + $width - 1, $y + $height - 1, $this->black);
    }

    private function paragraph(int $x, int $y, string $text, int $size, bool $bold, int $room, int $lines, ?int $ink = null): int
    {
        foreach ($this->wrap($text, $size, $bold, $room, $lines) as $line) {
            $this->text($x, $y, $line, $size, $bold, $ink);
            $y += $this->lineHeight($size);
        }

        return $y;
    }

    private function lineHeight(int $size): int
    {
        return (int) round($size * 1.25);
    }

    /**
     * $y is the top of the line. A negative colour turns smoothing off: the
     * screen is black and white, and grey edges come out as speckles.
     */
    private function text(int $x, int $y, string $text, int $size, bool $bold = false, ?int $ink = null): void
    {
        if ($this->measuring) {
            return;
        }

        imagettftext($this->image, $size * 0.75, 0, $x, $y + (int) round($size * 0.95), -($ink ?? $this->black), $this->font($bold), $this->printable($text));
    }

    private function textRight(int $right, int $y, string $text, int $size, ?int $ink = null): void
    {
        $this->text($right - $this->width($text, $size, false), $y, $text, $size, false, $ink);
    }

    private function width(string $text, int $size, bool $bold): int
    {
        return $this->widths[$size.($bold ? 'b' : 'm').$text] ??= $this->measure($text, $size, $bold);
    }

    private function measure(string $text, int $size, bool $bold): int
    {
        $box = imagettfbbox($size * 0.75, 0, $this->font($bold), $this->printable($text));

        return $box[2] - min(0, $box[0]);
    }

    private function widestWord(string $text, int $size): int
    {
        return max(array_map(fn (string $word) => $this->width($word, $size, true), explode(' ', $text)));
    }

    private function fit(string $text, int $size, int $smallest, int $room): int
    {
        while ($size > $smallest && $this->width($text, $size, true) > $room) {
            $size--;
        }

        return $size;
    }

    /**
     * @return list<string>
     */
    private function wrap(string $text, int $size, bool $bold, int $room, int $most = PHP_INT_MAX): array
    {
        $lines = [];
        $line = '';

        foreach (preg_split('/\s+/u', trim($text)) as $word) {
            $longer = $line === '' ? $word : "{$line} {$word}";

            if ($line === '' || $this->width($longer, $size, $bold) <= $room) {
                $line = $longer;

                continue;
            }

            $lines[] = $line;
            $line = $word;
        }

        $lines[] = $line;

        if (count($lines) > $most) {
            $lines = array_slice($lines, 0, $most);
            $lines[$most - 1] .= '…';
        }

        return array_map(fn (string $line) => $this->shorten($line, $size, $bold, $room), $lines);
    }

    private function shorten(string $text, int $size, bool $bold, int $room): string
    {
        if ($this->width($text, $size, $bold) <= $room) {
            return $text;
        }

        $text = rtrim($text, '…');

        while ($text !== '' && $this->width($text.'…', $size, $bold) > $room) {
            $text = mb_substr($text, 0, -1);
        }

        return rtrim($text).'…';
    }

    /**
     * The font has no emoji, and would draw each one as an empty box. A degree
     * sign counts as the same kind of symbol, but the font has that.
     */
    private function printable(string $text): string
    {
        return preg_replace('/(?!°)[\p{So}\x{FE0F}\x{200D}\x{1F3FB}-\x{1F3FF}]/u', '', $text) ?? $text;
    }

    private function font(bool $bold): string
    {
        return resource_path($bold ? 'fonts/Inter-Bold.ttf' : 'fonts/Inter-Medium.ttf');
    }

    /**
     * An 8-bit grey PNG, the kind other apps are known to show full size on the
     * lock screen. GD would write this one with a palette.
     */
    private function encode(): string
    {
        $rows = '';

        for ($y = 0; $y < self::HEIGHT; $y++) {
            $rows .= "\0";

            for ($x = 0; $x < self::WIDTH; $x++) {
                $rows .= imagecolorat($this->image, $x, $y) === $this->black ? "\0" : "\xFF";
            }
        }

        $chunk = fn (string $type, string $data) => pack('N', strlen($data)).$type.$data.pack('N', crc32($type.$data));

        return "\x89PNG\r\n\x1a\n"
            .$chunk('IHDR', pack('NNCCCCC', self::WIDTH, self::HEIGHT, 8, 0, 0, 0, 0))
            .$chunk('IDAT', gzcompress($rows, 9))
            .$chunk('IEND', '');
    }
}
