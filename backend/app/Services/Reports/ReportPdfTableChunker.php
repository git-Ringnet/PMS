<?php

namespace App\Services\Reports;

use DOMDocument;
use DOMElement;

/** Splits rendered tables without regex size limits or cutting through rowspans. */
class ReportPdfTableChunker
{
    public function split(string $html, int $chunkSize = 150): string
    {
        if ($chunkSize < 1) {
            throw new \InvalidArgumentException('PDF table chunk size must be positive.');
        }
        $document = new DOMDocument('1.0', 'UTF-8');
        $previous = libxml_use_internal_errors(true);
        try {
            $loaded = $document->loadHTML('<?xml encoding="UTF-8">'.$html, LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING);
        } finally {
            libxml_clear_errors();
            libxml_use_internal_errors($previous);
        }
        if (! $loaded) {
            return $html;
        }
        $tables = iterator_to_array($document->getElementsByTagName('table'));
        $changed = false;
        foreach ($tables as $table) {
            // A nested table is handled on its own; never mistake its rows for outer rows.
            if ($table->getElementsByTagName('table')->length > 0) {
                continue;
            }
            $rows = [];
            foreach ($table->childNodes as $child) {
                if ($child instanceof DOMElement && strtolower($child->tagName) === 'tbody') {
                    foreach ($child->childNodes as $row) {
                        if ($row instanceof DOMElement && strtolower($row->tagName) === 'tr') {
                            $rows[] = $row;
                        }
                    }
                } elseif ($child instanceof DOMElement && strtolower($child->tagName) === 'tr') {
                    $rows[] = $child;
                }
            }
            if (count($rows) <= $chunkSize * 2) {
                continue;
            }
            $chunks = [];
            $chunk = [];
            $blockedUntil = -1;
            foreach ($rows as $index => $row) {
                $chunk[] = $row;
                foreach ($row->childNodes as $cell) {
                    if ($cell instanceof DOMElement && in_array(strtolower($cell->tagName), ['td', 'th'], true)) {
                        $span = $cell->hasAttribute('rowspan') ? (int) $cell->getAttribute('rowspan') : 1;
                        $blockedUntil = max($blockedUntil, $span === 0 ? count($rows) - 1 : $index + max(1, $span) - 1);
                    }
                }
                if (count($chunk) >= $chunkSize && $index >= $blockedUntil) {
                    $chunks[] = $chunk;
                    $chunk = [];
                }
            }
            if ($chunk !== []) {
                $chunks[] = $chunk;
            }
            if (count($chunks) < 2) {
                continue;
            }
            foreach ($chunks as $index => $chunkRows) {
                $copy = $table->cloneNode(false);
                foreach ($table->childNodes as $child) {
                    if (! $child instanceof DOMElement) {
                        continue;
                    }
                    $tag = strtolower($child->tagName);
                    if (in_array($tag, ['colgroup', 'thead'], true) || ($tag === 'caption' && $index === 0)) {
                        $copy->appendChild($child->cloneNode(true));
                    }
                }
                $bodies = new \SplObjectStorage();
                foreach ($chunkRows as $row) {
                    $parent = $row->parentNode;
                    if ($parent instanceof DOMElement && strtolower($parent->tagName) === 'tbody') {
                        if (! $bodies->contains($parent)) {
                            $body = $parent->cloneNode(false);
                            $copy->appendChild($body);
                            $bodies[$parent] = $body;
                        }
                        $bodies[$parent]->appendChild($row->cloneNode(true));
                    } else {
                        $copy->appendChild($row->cloneNode(true));
                    }
                }
                if ($index === count($chunks) - 1) {
                    foreach ($table->childNodes as $child) {
                        if ($child instanceof DOMElement && strtolower($child->tagName) === 'tfoot') {
                            $copy->appendChild($child->cloneNode(true));
                        }
                    }
                }
                $table->parentNode->insertBefore($copy, $table);
            }
            $table->parentNode->removeChild($table);
            $changed = true;
        }
        if (! $changed) {
            return $html;
        }
        foreach (iterator_to_array($document->childNodes) as $node) {
            if ($node->nodeType === XML_PI_NODE) {
                $document->removeChild($node);
            }
        }
        return $document->saveHTML() ?: $html;
    }
}
