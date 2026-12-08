<?php

namespace App\Services\Cetak;

use DOMDocument;
use DOMElement;
use DOMNode;

/**
 * Keeps only the formatting the template editor produces (paragraphs,
 * headings, lists, tables, bold and the like, alignment and indent classes)
 * and drops everything else: scripts, links, images, event handlers and
 * inline styles. A template is typed by LPPM staff and shown again in the
 * editor and its preview, so nothing in it may run.
 */
class PembersihHtml
{
    private const TAG = [
        'p', 'br', 'strong', 'b', 'em', 'i', 'u', 's', 'sub', 'sup', 'span', 'div',
        'h1', 'h2', 'h3', 'h4', 'ol', 'ul', 'li', 'blockquote', 'hr',
        'table', 'thead', 'tbody', 'tfoot', 'tr', 'td', 'th', 'colgroup', 'col',
    ];

    /** Tags whose content goes with them. */
    private const BUANG_ISI = ['script', 'style', 'iframe', 'object', 'embed', 'template', 'noscript', 'svg', 'math', 'head', 'title'];

    public function bersihkan(string $html): string
    {
        if (trim($html) === '') {
            return '';
        }

        $dom = new DOMDocument;
        $lama = libxml_use_internal_errors(true);
        $dom->loadHTML('<?xml encoding="UTF-8"><div id="akar">'.$html.'</div>', LIBXML_HTML_NOIMPLIED | LIBXML_HTML_NODEFDTD | LIBXML_NONET);
        libxml_clear_errors();
        libxml_use_internal_errors($lama);

        $akar = $dom->getElementById('akar');
        if ($akar === null) {
            return '';
        }
        $this->bersihkanAnak($akar);

        $hasil = '';
        foreach ($akar->childNodes as $anak) {
            $hasil .= $dom->saveHTML($anak);
        }

        return trim($hasil);
    }

    private function bersihkanAnak(DOMNode $induk): void
    {
        foreach (iterator_to_array($induk->childNodes) as $node) {
            if ($node->nodeType === XML_TEXT_NODE) {
                continue;
            }
            if (! $node instanceof DOMElement) {
                $induk->removeChild($node);

                continue;
            }

            $tag = strtolower($node->tagName);
            if (in_array($tag, self::BUANG_ISI, true)) {
                $induk->removeChild($node);

                continue;
            }

            $this->bersihkanAnak($node);

            if (! in_array($tag, self::TAG, true)) {
                // Unknown wrapper (a link, a font tag): keep its text, drop the tag.
                while ($node->firstChild) {
                    $induk->insertBefore($node->firstChild, $node);
                }
                $induk->removeChild($node);

                continue;
            }

            foreach (iterator_to_array($node->attributes) as $atribut) {
                $nama = strtolower($atribut->name);
                $nilai = $atribut->value;
                $boleh = match ($nama) {
                    'class' => $this->kelasSah($nilai),
                    'colspan', 'rowspan' => ctype_digit($nilai) && (int) $nilai <= 20 ? $nilai : null,
                    'data-row' => preg_match('/^[a-z0-9-]{1,40}$/i', $nilai) ? $nilai : null,
                    default => null,
                };
                if ($boleh === null || $boleh === '') {
                    $node->removeAttribute($atribut->name);
                } elseif ($boleh !== $nilai) {
                    $node->setAttribute($atribut->name, $boleh);
                }
            }
        }
    }

    /**
     * Only the editor's own classes: alignment, indent and size.
     */
    private function kelasSah(string $kelas): string
    {
        return implode(' ', array_filter(preg_split('/\s+/', trim($kelas)),
            fn ($k) => (bool) preg_match('/^ql-(align-(center|right|justify)|indent-[1-8]|size-(small|large|huge))$/', $k)));
    }
}
