<?php

use App\Libraries\ArticleRenderer;
use CodeIgniter\Test\CIUnitTestCase;

/**
 * @internal
 */
final class ArticleRendererTest extends CIUnitTestCase
{
    public function testUnderscoreInsideWordIsNotItalic(): void
    {
        $html = (new ArticleRenderer())->render('Izin stock_in_out dan _miring_, juga __tebal__.')['html'];

        $this->assertStringContainsString('stock_in_out', $html);
        $this->assertStringContainsString('<em>miring</em>', $html);
        $this->assertStringContainsString('<strong>tebal</strong>', $html);
    }

    /**
     * @dataProvider provideDangerousInputIsNeutralised
     */
    public function testDangerousInputIsNeutralised(string $input): void
    {
        $doc = new DOMDocument();
        @$doc->loadHTML('<?xml encoding="utf-8"?><div>' . (new ArticleRenderer())->render($input)['html'] . '</div>');

        $xpath = new DOMXPath($doc);
        $this->assertSame(0, $xpath->query('//script | //iframe | //svg | //style')->length);
        foreach ($xpath->query('//@*') as $attr) {
            $this->assertStringStartsNotWith('on', strtolower($attr->nodeName));
            if (in_array($attr->nodeName, ['href', 'src'], true)) {
                $this->assertDoesNotMatchRegularExpression('/^\s*(javascript|data|vbscript):/i', $attr->nodeValue);
            }
        }
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function provideDangerousInputIsNeutralised(): iterable
    {
        yield 'script html' => ['<p>Halo</p><script>alert(1)</script>'];
        yield 'atribut event' => ['<p onclick="alert(1)">Halo</p><img src="x" onerror="alert(1)">'];
        yield 'tautan javascript' => ['<p><a href="javascript:alert(1)">klik</a></p>'];
        yield 'javascript dengan tab' => ["<p><a href=\"java\tscript:alert(1)\">klik</a></p>"];
        yield 'iframe dan svg' => ['<p>x</p><iframe src="https://evil.test"></iframe><svg onload="alert(1)"></svg>'];
        yield 'markdown tautan' => ['[klik](javascript:alert(1)) dan ![x](data:text/html;base64,AAAA)'];
        yield 'markdown html mentah' => ['Teks <script>alert(1)</script>'];
    }
}
