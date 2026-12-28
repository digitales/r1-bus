<?php

namespace App\Documents;

use RuntimeException;
use Smalot\PdfParser\Config;
use Throwable;
use XMLReader;
use ZipArchive;

/**
 * The words in a PDF or Word file. Such files can be made to use up all the
 * memory, so both kinds are held to a size once unpacked. A scan has no words.
 */
final class FileText
{
    private const MAX_UNPACKED_BYTES = 8 * 1024 * 1024;

    private const WORD = 'http://schemas.openxmlformats.org/wordprocessingml/2006/main';

    /**
     * Null when there is nothing in it that can be read.
     */
    public function read(string $bytes, string $type): ?string
    {
        try {
            $text = match ($type) {
                'pdf' => $this->pdf($bytes),
                'docx' => $this->docx($bytes),
            };
        } catch (Throwable) {
            return null;
        }

        $text = mb_scrub($text);
        $text = preg_replace(['/[^\S\n]+/u', '/ *\n */', '/\n{3,}/'], [' ', "\n", "\n\n"], $text) ?? '';

        return trim($text) === '' ? null : trim($text);
    }

    private function pdf(string $bytes): string
    {
        $config = new Config;
        $config->setDecodeMemoryLimit(self::MAX_UNPACKED_BYTES);
        $config->setRetainImageContent(false);

        return (new TreeCheckedPdfParser([], $config))->parseContent($bytes)->getText();
    }

    private function docx(string $bytes): string
    {
        $path = tempnam(sys_get_temp_dir(), 'docx');
        $zip = new ZipArchive;

        try {
            file_put_contents($path, $bytes);

            if ($zip->open($path, ZipArchive::RDONLY) !== true) {
                throw new RuntimeException('Not a Word file.');
            }

            // Stops at the limit whatever size the file claims to be.
            $xml = $zip->getFromName('word/document.xml', self::MAX_UNPACKED_BYTES + 1);
            $zip->close();
        } finally {
            @unlink($path);
        }

        // Word never writes a DOCTYPE. One is only there to pull in other files or to blow up in size.
        if ($xml === false || strlen($xml) > self::MAX_UNPACKED_BYTES || stripos($xml, '<!DOCTYPE') !== false) {
            throw new RuntimeException('Not a Word file that can be read.');
        }

        return $this->words($xml);
    }

    /**
     * Every paragraph on its own line, and the cells of a table row on one.
     */
    private function words(string $xml): string
    {
        $reader = XMLReader::fromString($xml, null, LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING);
        $text = '';
        $cells = 0;
        $skip = null;

        while ($reader->read()) {
            // Word writes a text box twice, the second time for old versions.
            if ($reader->localName === 'Fallback' && ! $reader->isEmptyElement) {
                $skip = $reader->nodeType === XMLReader::ELEMENT ? $reader->depth : null;
            }

            if ($skip !== null || $reader->namespaceURI !== self::WORD) {
                continue;
            }

            $end = $reader->nodeType === XMLReader::END_ELEMENT;

            $text .= match (true) {
                ! $end && $reader->localName === 't' => $reader->readString(),
                ! $end && $reader->localName === 'tab' => ' ',
                ! $end && $reader->localName === 'br' => "\n",
                $end && $reader->localName === 'p' => $cells > 0 ? ' ' : "\n",
                $end && $reader->localName === 'tc' => '| ',
                $end && $reader->localName === 'tr' => "\n",
                default => '',
            };

            if ($reader->localName === 'tc' && ! $reader->isEmptyElement) {
                $cells += $end ? -1 : 1;
            }
        }

        return $text;
    }
}
