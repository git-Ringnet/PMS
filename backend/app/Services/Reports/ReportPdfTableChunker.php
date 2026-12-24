<?php

namespace App\Services\Reports;

use DOMDocument;
use DOMElement;

/** Splits rendered tables without regex size limits, cutting rowspans, or orphaning group headers. */
class ReportPdfTableChunker
{
    public const DEFAULT_CHUNK_SIZE = 150;

    public const DEFAULT_THRESHOLD = 300;

    private const GROUP_HEADER_CLASSES = [
        'pms-group-header',
        'pms-subgroup-header',
        'pms-subsubgroup-header',
        'pms-subsubgroup-note',
    ];

    private const GROUP_HEADER_ROLES = [
        'group-header',
        'subgroup-header',
        'subsubgroup-header',
        'subsubgroup-note',
    ];

    public function split(string $html, int $chunkSize = self::DEFAULT_CHUNK_SIZE): string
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
            $rowCount = count($rows);
            if ($rowCount <= $chunkSize * 2) {
                continue;
            }

            // Precompute cumulative rowspan end index so splits never bisect a vertical rowspan.
            $activeSpanEnd = [];
            $blockedUntil = -1;
            foreach ($rows as $index => $row) {
                foreach ($row->childNodes as $cell) {
                    if ($cell instanceof DOMElement && in_array(strtolower($cell->tagName), ['td', 'th'], true)) {
                        $span = $cell->hasAttribute('rowspan') ? (int) $cell->getAttribute('rowspan') : 1;
                        $blockedUntil = max($blockedUntil, $span === 0 ? $rowCount - 1 : $index + max(1, $span) - 1);
                    }
                }
                $activeSpanEnd[$index] = $blockedUntil;
            }

            $chunks = [];
            $chunkStart = 0;
            $index = 0;
            while ($index < $rowCount) {
                $currentLen = $index - $chunkStart + 1;
                if ($currentLen >= $chunkSize && $activeSpanEnd[$index] <= $index && $index < $rowCount - 1) {
                    $splitAt = $index;
                    // Walk split backward past trailing group-header rows so a chunk never ends with an orphan header.
                    while (
                        $splitAt > $chunkStart
                        && $this->isGroupHeaderRow($rows[$splitAt])
                        && $activeSpanEnd[$splitAt - 1] <= $splitAt - 1
                    ) {
                        $splitAt--;
                    }

                    // Only emit a split if the resulting chunk does not consist solely of group headers.
                    if (! ($splitAt === $chunkStart && $this->isGroupHeaderRow($rows[$splitAt]))) {
                        $chunks[] = array_slice($rows, $chunkStart, $splitAt - $chunkStart + 1);
                        $chunkStart = $splitAt + 1;
                        $index = $chunkStart;
                        continue;
                    }
                }
                $index++;
            }

            if ($chunkStart < $rowCount) {
                $chunks[] = array_slice($rows, $chunkStart);
            }
            if (count($chunks) < 2) {
                continue;
            }

            $lastIndex = count($chunks) - 1;
            foreach ($chunks as $chunkIndex => $chunkRows) {
                /** @var DOMElement $copy */
                $copy = $table->cloneNode(false);
                if ($chunkIndex > 0 && $copy->hasAttribute('id')) {
                    $copy->removeAttribute('id');
                }
                if ($chunkIndex > 0) {
                    $this->appendClass($copy, 'pms-pdf-chunk-continuation');
                    $this->appendInlineStyle($copy, 'margin-top: 0 !important; margin-bottom: 0 !important;');
                } elseif ($chunkIndex < $lastIndex) {
                    $this->appendInlineStyle($copy, 'margin-bottom: 0 !important;');
                }

                foreach ($table->childNodes as $child) {
                    if (! $child instanceof DOMElement) {
                        continue;
                    }
                    $tag = strtolower($child->tagName);
                    if (in_array($tag, ['colgroup', 'thead'], true) || ($tag === 'caption' && $chunkIndex === 0)) {
                        $clonedSection = $child->cloneNode(true);
                        if ($chunkIndex > 0 && $clonedSection instanceof DOMElement) {
                            $this->stripIdsRecursively($clonedSection);
                        }
                        $copy->appendChild($clonedSection);
                    }
                }
                $bodies = new \SplObjectStorage();
                foreach ($chunkRows as $row) {
                    $parent = $row->parentNode;
                    if ($parent instanceof DOMElement && strtolower($parent->tagName) === 'tbody') {
                        if (! $bodies->contains($parent)) {
                            /** @var DOMElement $body */
                            $body = $parent->cloneNode(false);
                            if ($chunkIndex > 0 && $body->hasAttribute('id')) {
                                $body->removeAttribute('id');
                            }
                            $copy->appendChild($body);
                            $bodies[$parent] = $body;
                        }
                        $bodies[$parent]->appendChild($row->cloneNode(true));
                    } else {
                        $copy->appendChild($row->cloneNode(true));
                    }
                }
                if ($chunkIndex === $lastIndex) {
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

    private function isGroupHeaderRow(DOMElement $row): bool
    {
        $role = strtolower(trim($row->getAttribute('data-pms-row-role')));
        if ($role !== '' && in_array($role, self::GROUP_HEADER_ROLES, true)) {
            return true;
        }

        $classes = preg_split('/\s+/', trim($row->getAttribute('class'))) ?: [];
        foreach ($classes as $class) {
            if (in_array($class, self::GROUP_HEADER_CLASSES, true)) {
                return true;
            }
        }

        return false;
    }

    private function appendClass(DOMElement $element, string $className): void
    {
        $existing = trim($element->getAttribute('class'));
        $tokens = $existing === '' ? [] : (preg_split('/\s+/', $existing) ?: []);
        if (! in_array($className, $tokens, true)) {
            $tokens[] = $className;
            $element->setAttribute('class', implode(' ', $tokens));
        }
    }

    private function appendInlineStyle(DOMElement $element, string $css): void
    {
        $existing = rtrim(trim($element->getAttribute('style')), ';');
        $prefix = $existing !== '' ? $existing.'; ' : '';
        $element->setAttribute('style', $prefix.$css);
    }

    private function stripIdsRecursively(DOMElement $element): void
    {
        if ($element->hasAttribute('id')) {
            $element->removeAttribute('id');
        }
        foreach ($element->childNodes as $child) {
            if ($child instanceof DOMElement) {
                $this->stripIdsRecursively($child);
            }
        }
    }
}
