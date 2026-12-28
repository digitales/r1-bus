<?php

namespace App\Documents;

use Dom\Element;
use Dom\HTMLDocument;
use Illuminate\Support\Str;

/**
 * The words in HTML, with a line for each block and the cells of a table kept apart.
 */
final class HtmlText
{
    private const MAX_CHARACTERS = 1_000_000;

    public static function read(string $html): string
    {
        $body = HTMLDocument::createFromString(mb_scrub(mb_substr($html, 0, self::MAX_CHARACTERS)), LIBXML_NOERROR, 'UTF-8')->body;

        return $body === null ? '' : self::of($body);
    }

    /**
     * Changes the element, so only for a document that is not used again.
     */
    public static function of(Element $root): string
    {
        foreach ($root->querySelectorAll('script, style, noscript, svg') as $noise) {
            $noise->remove();
        }

        // Keep table cells and lines apart, or dates run into each other.
        foreach ($root->querySelectorAll('td, th') as $cell) {
            $cell->append(' | ');
        }

        foreach ($root->querySelectorAll('p, li, tr, h1, h2, h3, h4, h5, h6, div, br, dt, dd, caption') as $block) {
            /** @var Element $block */
            $block->after("\n");
        }

        return Str::of($root->textContent)
            ->replaceMatches('/[^\S\n]+/u', ' ')
            ->replaceMatches('/\s*\n\s*/u', "\n")
            ->trim()
            ->toString();
    }
}
