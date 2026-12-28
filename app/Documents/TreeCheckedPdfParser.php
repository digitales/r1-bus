<?php

namespace App\Documents;

use RuntimeException;
use Smalot\PdfParser\Document;
use Smalot\PdfParser\Pages;
use Smalot\PdfParser\Parser;

/**
 * The PDF parser, refusing a page tree that reaches the same node twice. The
 * package walks the tree recursively with no cycle check, during parsing as
 * well as in getText(), so a node listed as its own child runs PHP out of
 * memory, which no catch block can handle.
 */
final class TreeCheckedPdfParser extends Parser
{
    /**
     * The parent's method, unchanged apart from the Document it fills: the
     * parent creates that itself, with no way to pass one in.
     */
    public function parseContent(string $content): Document
    {
        [$xref, $data] = $this->rawDataParser->parseData($content);

        if (isset($xref['trailer']['encrypt']) && $this->getConfig()->getIgnoreEncryption() === false) {
            throw new RuntimeException('Secured pdf file are currently not supported.');
        }

        if (empty($data)) {
            throw new RuntimeException('Object list not found. Possible secured file.');
        }

        $document = $this->document();
        $this->objects = [];

        foreach ($data as $id => $structure) {
            $this->parseObject($id, $structure, $document);
            unset($data[$id]);
        }

        $document->setTrailer($this->parseTrailer($xref['trailer'], $document));
        $document->setObjects($this->objects);

        return $document;
    }

    private function document(): Document
    {
        return new class extends Document
        {
            public function getPages()
            {
                $catalogues = $this->getObjectsByType('Catalog');
                $root = $catalogues === [] ? null : reset($catalogues)->get('Pages');

                foreach ($root instanceof Pages ? [$root] : $this->getObjectsByType('Pages') as $tree) {
                    $this->ensureNoNodeRepeats($tree);
                }

                return parent::getPages();
            }

            private function ensureNoNodeRepeats(mixed $root): void
            {
                $pending = [$root];
                $seen = [];

                while ($pending !== []) {
                    $node = array_pop($pending);

                    if (! $node instanceof Pages) {
                        continue;
                    }

                    if (isset($seen[spl_object_id($node)])) {
                        throw new RuntimeException('The PDF page tree is not a tree.');
                    }

                    $seen[spl_object_id($node)] = true;
                    array_push($pending, ...array_values($node->getPages()));
                }
            }
        };
    }
}
