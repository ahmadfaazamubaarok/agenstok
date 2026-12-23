<?php

namespace App\Libraries;

/**
 * Renderer Markdown ke HTML yang aman (tanpa raw HTML / anti-XSS)
 * sekaligus menghasilkan Daftar Isi (TOC) otomatis dari heading H2 & H3
 * dan estimasi waktu baca.
 */
class ArticleRenderer
{
    /**
     * @return array{html: string, toc: list<array{level: int, id: string, text: string}>, reading_minutes: int}
     */
    public function render(string $input): array
    {
        $text = str_replace(["\r\n", "\r"], "\n", trim($input));
        if ($text === '') {
            return ['html' => '', 'toc' => [], 'reading_minutes' => 1];
        }

        if ($this->isHtml($text)) {
            return $this->renderSanitizedHtml($text);
        }

        return $this->renderMarkdown($text);
    }

    public function isHtml(string $text): bool
    {
        return (bool) preg_match('/<(p|h[1-6]|ul|ol|li|div|blockquote|pre|figure|table|br|strong|em|img)\b[^>]*>/i', $text);
    }

    /**
     * Siapkan konten untuk dimuat ke editor visual WYSIWYG (hapus anchor '#' pada heading).
     */
    public function toEditorHtml(string $input): string
    {
        $text = trim($input);
        if ($text === '') {
            return '';
        }

        $rendered = $this->render($text)['html'];
        $rendered = preg_replace('/<a\s+class="docs-anchor"[^>]*>#<\/a>/i', '', $rendered) ?? $rendered;

        return trim($rendered);
    }

    /**
     * Sanitasi HTML dari editor visual WYSIWYG dengan allowlist ketat (anti-XSS),
     * sekaligus membangun Daftar Isi (TOC) otomatis dari heading H2/H3.
     *
     * @return array{html: string, toc: list<array{level: int, id: string, text: string}>, reading_minutes: int}
     */
    private function renderSanitizedHtml(string $rawHtml): array
    {
        if (! class_exists(\DOMDocument::class)) {
            $safe    = strip_tags($rawHtml, '<p><br><h2><h3><h4><strong><b><em><i><u><s><del><ul><ol><li><blockquote><pre><code><a><img><figure><figcaption><table><thead><tbody><tr><th><td><hr>');
            $minutes = $this->estimateReadingMinutes($safe);

            return ['html' => $safe, 'toc' => [], 'reading_minutes' => $minutes];
        }

        $doc = new \DOMDocument('1.0', 'UTF-8');
        $prevErr = libxml_use_internal_errors(true);
        $doc->loadHTML(
            '<?xml encoding="UTF-8"><div id="__docs_root__">' . $rawHtml . '</div>',
            LIBXML_HTML_NOIMPLIED | LIBXML_HTML_NODEFDTD
        );
        libxml_clear_errors();
        libxml_use_internal_errors($prevErr);

        $root = $doc->getElementById('__docs_root__');
        if (! $root instanceof \DOMElement) {
            return ['html' => $this->esc(strip_tags($rawHtml)), 'toc' => [], 'reading_minutes' => 1];
        }

        $toc     = [];
        $usedIds = [];
        $this->sanitizeNode($root, $doc, $toc, $usedIds);

        $out = '';
        foreach ($root->childNodes as $child) {
            $out .= $doc->saveHTML($child);
        }

        $minutes = max(1, (int) ceil(str_word_count(strip_tags($out)) / 200));

        return [
            'html'            => trim($out),
            'toc'             => $toc,
            'reading_minutes' => $minutes,
        ];
    }

    /**
     * @param list<array{level: int, id: string, text: string}> $toc
     * @param array<string, int> $usedIds
     */
    private function sanitizeNode(\DOMNode $parent, \DOMDocument $doc, array &$toc, array &$usedIds): void
    {
        static $allowedTags = [
            'p', 'br', 'h1', 'h2', 'h3', 'h4', 'strong', 'b', 'em', 'i', 'u', 's', 'del',
            'ul', 'ol', 'li', 'blockquote', 'pre', 'code', 'a', 'img', 'figure', 'figcaption',
            'table', 'thead', 'tbody', 'tr', 'th', 'td', 'hr', 'div', 'span',
        ];
        static $dropWithContent = ['script', 'style', 'iframe', 'object', 'embed', 'svg', 'math', 'form', 'input', 'button', 'textarea', 'select'];

        $children = [];
        foreach ($parent->childNodes as $child) {
            $children[] = $child;
        }

        foreach ($children as $node) {
            if ($node->nodeType === XML_COMMENT_NODE) {
                $parent->removeChild($node);
                continue;
            }
            if (! $node instanceof \DOMElement) {
                continue;
            }

            $tag = strtolower($node->tagName);

            if (in_array($tag, $dropWithContent, true)) {
                $parent->removeChild($node);
                continue;
            }

            // Rekursi dulu ke anak-anaknya
            $this->sanitizeNode($node, $doc, $toc, $usedIds);

            if (! in_array($tag, $allowedTags, true)) {
                // Unwrap tag tidak dikenal, pertahankan isinya
                while ($node->firstChild) {
                    $parent->insertBefore($node->firstChild, $node);
                }
                $parent->removeChild($node);
                continue;
            }

            // Hapus atribut berbahaya (semua on*, style, dll kecuali class yang aman)
            $safeClass = '';
            if ($node->hasAttribute('class')) {
                $rawClasses = preg_split('/\s+/', trim($node->getAttribute('class'))) ?: [];
                $kept       = [];
                foreach ($rawClasses as $cls) {
                    if (preg_match('/^docs-[a-z0-9-]+$/', $cls) || preg_match('/^language-[a-z0-9_-]+$/', $cls)) {
                        $kept[] = $cls;
                    }
                }
                $safeClass = implode(' ', $kept);
            }

            $href  = $tag === 'a' ? $this->sanitizeUrl($node->getAttribute('href'), false) : '';
            $src   = $tag === 'img' ? $this->sanitizeUrl($node->getAttribute('src'), true) : '';
            $alt   = $tag === 'img' ? $node->getAttribute('alt') : '';
            $title = $tag === 'img' ? $node->getAttribute('title') : '';

            // Ambil ukuran lebar aman (hanya persentase 20%-100%) sebelum atribut dibersihkan
            $safeWidthPct = null;
            if ($tag === 'figure' || $tag === 'img') {
                if ($node->hasAttribute('style') && preg_match('/width\s*:\s*(\d{2,3})\s*%/i', $node->getAttribute('style'), $wm)) {
                    $pct = (int) $wm[1];
                    if ($pct >= 20 && $pct <= 100) {
                        $safeWidthPct = $pct;
                    }
                } elseif ($node->hasAttribute('data-width')) {
                    $pct = (int) $node->getAttribute('data-width');
                    if ($pct >= 20 && $pct <= 100) {
                        $safeWidthPct = $pct;
                    }
                }
            }

            // Bersihkan semua atribut lama
            while ($node->attributes->length > 0) {
                $node->removeAttributeNode($node->attributes->item(0));
            }

            if ($tag === 'img') {
                if ($src === '') {
                    $parent->removeChild($node);
                    continue;
                }
                $node->setAttribute('src', $src);
                $node->setAttribute('alt', $alt);
                if ($title !== '') {
                    $node->setAttribute('title', $title);
                }
                $node->setAttribute('loading', 'lazy');
                $node->setAttribute('class', trim($safeClass . ' docs-inline-img'));
                if ($safeWidthPct !== null) {
                    $node->setAttribute('style', 'width: ' . $safeWidthPct . '%;');
                    $node->setAttribute('data-width', (string) $safeWidthPct);
                }
                continue;
            }

            if ($tag === 'a') {
                if ($href !== '') {
                    $node->setAttribute('href', $href);
                    if (preg_match('#^https?://#i', $href)) {
                        $node->setAttribute('target', '_blank');
                        $node->setAttribute('rel', 'noopener noreferrer');
                    }
                }
                continue;
            }

            if (in_array($tag, ['h1', 'h2', 'h3', 'h4'], true)) {
                $textContent = trim($node->textContent ?? '');
                $targetTag   = $tag === 'h1' ? 'h2' : $tag;
                $level       = (int) substr($targetTag, 1);

                $el = $tag === 'h1' ? $doc->createElement('h2') : $node;
                if ($tag === 'h1') {
                    while ($node->firstChild) {
                        $el->appendChild($node->firstChild);
                    }
                    $parent->replaceChild($el, $node);
                }

                if ($textContent !== '') {
                    $anchor = $this->uniqueSlug($textContent, $usedIds);
                    $el->setAttribute('id', $anchor);
                    $el->setAttribute('class', 'docs-heading docs-h' . $level);

                    if ($level === 2 || $level === 3) {
                        $toc[] = [
                            'level' => $level,
                            'id'    => $anchor,
                            'text'  => $textContent,
                        ];
                    }

                    $anchorEl = $doc->createElement('a', '#');
                    $anchorEl->setAttribute('class', 'docs-anchor');
                    $anchorEl->setAttribute('href', '#' . $anchor);
                    $anchorEl->setAttribute('aria-label', 'Tautan ke bagian ini');
                    $el->appendChild($anchorEl);
                }
                continue;
            }

            if ($tag === 'blockquote' && $safeClass === '') {
                $safeClass = 'docs-blockquote';
            } elseif ($tag === 'pre' && $safeClass === '') {
                $safeClass = 'docs-code-block';
            } elseif ($tag === 'figure') {
                if (! str_contains($safeClass, 'docs-figure')) {
                    $safeClass = trim('docs-figure ' . $safeClass);
                }
                if ($safeWidthPct !== null) {
                    $node->setAttribute('style', 'width: ' . $safeWidthPct . '%;');
                    $node->setAttribute('data-width', (string) $safeWidthPct);
                }
            } elseif ($tag === 'table' && $safeClass === '') {
                $safeClass = 'docs-table';
            } elseif ($tag === 'ul' && $safeClass === '') {
                $safeClass = 'docs-list';
            } elseif ($tag === 'ol' && $safeClass === '') {
                $safeClass = 'docs-list docs-list--ordered';
            } elseif ($tag === 'hr' && $safeClass === '') {
                $safeClass = 'docs-hr';
            }

            if ($safeClass !== '') {
                $node->setAttribute('class', $safeClass);
            }
        }
    }

    /**
     * @return array{html: string, toc: list<array{level: int, id: string, text: string}>, reading_minutes: int}
     */
    private function renderMarkdown(string $text): array
    {

        $lines    = explode("\n", $text);
        $count    = count($lines);
        $html     = [];
        $toc      = [];
        $usedIds  = [];
        $i        = 0;

        while ($i < $count) {
            $line = $lines[$i];

            // Baris kosong
            if (trim($line) === '') {
                $i++;
                continue;
            }

            // Fenced code block ```lang
            if (preg_match('/^```([a-zA-Z0-9_-]*)\s*$/', trim($line), $m)) {
                $lang = strtolower($m[1]);
                $code = [];
                $i++;
                while ($i < $count && ! preg_match('/^```\s*$/', trim($lines[$i]))) {
                    $code[] = $lines[$i];
                    $i++;
                }
                $i++; // lewati penutup ```
                $langAttr = $lang !== '' ? ' class="language-' . $this->esc($lang) . '"' : '';
                $html[]   = '<pre class="docs-code-block"><code' . $langAttr . '>' . $this->esc(implode("\n", $code)) . '</code></pre>';
                continue;
            }

            // Horizontal rule
            if (preg_match('/^\s*(?:---+|\*\*\*+|___+)\s*$/', $line)) {
                $html[] = '<hr class="docs-hr">';
                $i++;
                continue;
            }

            // Heading (# .. ####)
            if (preg_match('/^(#{1,4})\s+(.+?)\s*#*$/', $line, $m)) {
                $level   = strlen($m[1]);
                $rawText = trim($m[2]);
                // Normalisasi H1 di dalam isi artikel menjadi H2 agar H1 tetap milik judul artikel
                $tagLevel = $level === 1 ? 2 : $level;
                $anchor   = $this->uniqueSlug($rawText, $usedIds);
                $rendered = $this->renderInline($rawText);

                if ($tagLevel === 2 || $tagLevel === 3) {
                    $toc[] = [
                        'level' => $tagLevel,
                        'id'    => $anchor,
                        'text'  => strip_tags($rendered),
                    ];
                }

                $html[] = sprintf(
                    '<h%d id="%s" class="docs-heading docs-h%d">%s<a class="docs-anchor" href="#%s" aria-label="Tautan ke bagian ini">#</a></h%d>',
                    $tagLevel,
                    $anchor,
                    $tagLevel,
                    $rendered,
                    $anchor,
                    $tagLevel
                );
                $i++;
                continue;
            }

            // Standalone image line: ![caption](url)
            if (preg_match('/^!\[([^\]]*)\]\(([^)\s]+)(?:\s+"([^"]*)")?\)\s*$/', trim($line), $m)) {
                $renderedFig = $this->renderFigure($m[1], $m[2], $m[3] ?? '');
                if ($renderedFig !== '') {
                    $html[] = $renderedFig;
                }
                $i++;
                continue;
            }

            // Blockquote / Callout (> ...)
            if (preg_match('/^>\s?(.*)$/', $line)) {
                $quoteLines = [];
                while ($i < $count && preg_match('/^>\s?(.*)$/', $lines[$i], $qm)) {
                    $quoteLines[] = $qm[1];
                    $i++;
                }
                $first      = $quoteLines[0] ?? '';
                $calloutCls = 'docs-blockquote';
                if (preg_match('/^\*\*(Info|Catatan|Tips|Perhatian|Peringatan|Penting):?\*\*\s*/i', $first, $cm)) {
                    $kind = strtolower($cm[1]);
                    $calloutCls = match ($kind) {
                        'tips'                        => 'docs-callout docs-callout--tip',
                        'perhatian', 'peringatan', 'penting' => 'docs-callout docs-callout--warn',
                        default                       => 'docs-callout docs-callout--info',
                    };
                }
                $inner = implode('<br>', array_map(fn ($l) => $this->renderInline($l), $quoteLines));
                $html[] = '<blockquote class="' . $calloutCls . '">' . $inner . '</blockquote>';
                continue;
            }

            // Tabel Markdown sederhana (header | --- | rows)
            if (str_contains($line, '|') && ($i + 1 < $count) && preg_match('/^\s*\|?(?:\s*:?-{2,}:?\s*\|)+\s*:?-{2,}:?\s*\|?\s*$/', $lines[$i + 1])) {
                $headers = $this->splitTableRow($line);
                $i += 2; // lewati header dan separator
                $rows = [];
                while ($i < $count && trim($lines[$i]) !== '' && str_contains($lines[$i], '|')) {
                    $rows[] = $this->splitTableRow($lines[$i]);
                    $i++;
                }
                $thead = '<thead><tr>' . implode('', array_map(fn ($c) => '<th>' . $this->renderInline($c) . '</th>', $headers)) . '</tr></thead>';
                $tbody = '<tbody>';
                foreach ($rows as $row) {
                    $tbody .= '<tr>';
                    foreach ($headers as $idx => $_) {
                        $tbody .= '<td>' . $this->renderInline($row[$idx] ?? '') . '</td>';
                    }
                    $tbody .= '</tr>';
                }
                $tbody .= '</tbody>';
                $html[] = '<div class="docs-table-wrap"><table class="docs-table">' . $thead . $tbody . '</table></div>';
                continue;
            }

            // Unordered list (- atau *)
            if (preg_match('/^\s*[-*+]\s+(.+)$/', $line)) {
                $items = [];
                while ($i < $count && preg_match('/^\s*[-*+]\s+(.+)$/', $lines[$i], $lm)) {
                    $items[] = '<li>' . $this->renderInline($lm[1]) . '</li>';
                    $i++;
                }
                $html[] = '<ul class="docs-list">' . implode('', $items) . '</ul>';
                continue;
            }

            // Ordered list (1. ...)
            if (preg_match('/^\s*\d+\.\s+(.+)$/', $line)) {
                $items = [];
                while ($i < $count && preg_match('/^\s*\d+\.\s+(.+)$/', $lines[$i], $lm)) {
                    $items[] = '<li>' . $this->renderInline($lm[1]) . '</li>';
                    $i++;
                }
                $html[] = '<ol class="docs-list docs-list--ordered">' . implode('', $items) . '</ol>';
                continue;
            }

            // Paragraf biasa (gabungkan baris berurutan sampai baris kosong atau blok baru)
            $paraLines = [];
            while ($i < $count) {
                $cur = $lines[$i];
                if (
                    trim($cur) === ''
                    || preg_match('/^```/', trim($cur))
                    || preg_match('/^(#{1,4})\s+/', $cur)
                    || preg_match('/^>\s?/', $cur)
                    || preg_match('/^\s*[-*+]\s+/', $cur)
                    || preg_match('/^\s*\d+\.\s+/', $cur)
                    || preg_match('/^\s*(?:---+|\*\*\*+|___+)\s*$/', $cur)
                    || preg_match('/^!\[([^\]]*)\]\(([^)\s]+)/', trim($cur))
                ) {
                    break;
                }
                $paraLines[] = trim($cur);
                $i++;
            }

            if ($paraLines !== []) {
                $html[] = '<p>' . $this->renderInline(implode(' ', $paraLines)) . '</p>';
            } else {
                $html[] = '<p>' . $this->renderInline(trim($line)) . '</p>';
                $i++;
            }
        }

        $plainWords = str_word_count(strip_tags(implode(' ', $html)));
        $minutes    = max(1, (int) ceil($plainWords / 200));

        return [
            'html'            => implode("\n", $html),
            'toc'             => $toc,
            'reading_minutes' => $minutes,
        ];
    }

    public function estimateReadingMinutes(string $markdown): int
    {
        $words = str_word_count(preg_replace('/[#*_`>\[\]\(\)!|-]+/', ' ', $markdown) ?? '');

        return max(1, (int) ceil($words / 200));
    }

    private function renderInline(string $text): string
    {
        $placeholders = [];
        $keep = function (string $html) use (&$placeholders): string {
            $key = "\x00TOKEN" . count($placeholders) . "\x00";
            $placeholders[$key] = $html;

            return $key;
        };

        // 1. Inline code `...`
        $text = preg_replace_callback('/`([^`]+)`/', function ($m) use ($keep) {
            return $keep('<code class="docs-inline-code">' . $this->esc($m[1]) . '</code>');
        }, $text) ?? $text;

        // 2. Inline image ![alt](url)
        $text = preg_replace_callback('/!\[([^\]]*)\]\(([^)\s]+)(?:\s+"([^"]*)")?\)/', function ($m) use ($keep) {
            $url = $this->sanitizeUrl($m[2], true);
            if ($url === '') {
                return $this->esc($m[1]);
            }
            $alt = $this->esc($m[1]);
            $title = isset($m[3]) && $m[3] !== '' ? ' title="' . $this->esc($m[3]) . '"' : '';

            return $keep('<img class="docs-inline-img" src="' . $this->esc($url) . '" alt="' . $alt . '"' . $title . ' loading="lazy">');
        }, $text) ?? $text;

        // 3. Link [text](url)
        $text = preg_replace_callback('/\[([^\]]+)\]\(([^)\s]+)\)/', function ($m) use ($keep) {
            $url = $this->sanitizeUrl($m[2], false);
            $label = $this->esc($m[1]);
            if ($url === '') {
                return $label;
            }
            $isExt = (bool) preg_match('#^https?://#i', $url);
            $extra = $isExt ? ' target="_blank" rel="noopener noreferrer"' : '';

            return $keep('<a href="' . $this->esc($url) . '"' . $extra . '>' . $label . '</a>');
        }, $text) ?? $text;

        // Escape sisa teks agar anti-XSS
        $text = $this->esc($text);

        // Bold & italic
        $text = preg_replace('/\*\*([^*]+)\*\*/', '<strong>$1</strong>', $text) ?? $text;
        $text = preg_replace('/__([^_]+)__/', '<strong>$1</strong>', $text) ?? $text;
        $text = preg_replace('/(?<!\*)\*([^*]+)\*(?!\*)/', '<em>$1</em>', $text) ?? $text;
        $text = preg_replace('/(?<!\w)_([^_]+)_(?!\w)/u', '<em>$1</em>', $text) ?? $text;
        $text = preg_replace('/~~([^~]+)~~/', '<del>$1</del>', $text) ?? $text;

        // Kembalikan placeholder
        if ($placeholders !== []) {
            $text = strtr($text, $placeholders);
        }

        return $text;
    }

    private function renderFigure(string $alt, string $rawUrl, string $title): string
    {
        $url = $this->sanitizeUrl($rawUrl, true);
        if ($url === '') {
            return '';
        }

        $safeAlt   = $this->esc($alt);
        $safeTitle = $title !== '' ? ' title="' . $this->esc($title) . '"' : '';
        $caption   = trim($alt) !== '' ? '<figcaption>' . $safeAlt . '</figcaption>' : '';

        return '<figure class="docs-figure"><img src="' . $this->esc($url) . '" alt="' . $safeAlt . '"' . $safeTitle . ' loading="lazy">' . $caption . '</figure>';
    }

    private function sanitizeUrl(string $url, bool $isImage): string
    {
        $url = trim($url);
        if ($url === '' || preg_match('/^(javascript|vbscript|data):/i', $url)) {
            return '';
        }

        if ($isImage) {
            return ArticleImageService::isSafeImageUrl($url) ? $url : '';
        }

        if (str_starts_with($url, '/') || str_starts_with($url, '#') || preg_match('#^https?://#i', $url)) {
            return $url;
        }

        return '';
    }

    /**
     * @return list<string>
     */
    private function splitTableRow(string $line): array
    {
        $trimmed = trim($line);
        $trimmed = trim($trimmed, '|');

        return array_map('trim', explode('|', $trimmed));
    }

    /**
     * @param array<string, int> $usedIds
     */
    private function uniqueSlug(string $text, array &$usedIds): string
    {
        $slug = strtolower(trim(strip_tags($text)));
        $slug = preg_replace('/[^a-z0-9\s-]/', '', $slug) ?? '';
        $slug = preg_replace('/[\s-]+/', '-', trim($slug)) ?? '';
        if ($slug === '') {
            $slug = 'bagian';
        }

        if (! isset($usedIds[$slug])) {
            $usedIds[$slug] = 1;

            return $slug;
        }

        $usedIds[$slug]++;

        return $slug . '-' . $usedIds[$slug];
    }

    private function esc(string $value): string
    {
        return htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }
}
