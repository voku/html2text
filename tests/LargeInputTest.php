<?php

namespace voku\Html2Text\tests;

use voku\Html2Text\Html2Text;

/**
 * Class LargeInputTest
 *
 * The text may not get lost and the conversion may not need a lot of memory, only because the input is large or
 * because the tags are deeply nested.
 *
 * @internal
 */
final class LargeInputTest extends \PHPUnit\Framework\TestCase
{
    /**
     * @return array
     */
    public function longContentDataProvider(): array
    {
        return [
            'h1'                  => ['<h1>%s</h1>'],
            'p'                   => ['<p>%s</p>'],
            'p without end tag'   => ['<p>%s'],
            'ul'                  => ['<ul><li>one</li><li>%s</li></ul>'],
            'li without end tag'  => ['<ul><li>one<li>%s</ul>'],
            'b'                   => ['<b>%s</b>'],
            'i'                   => ['<i>%s</i>'],
            'td'                  => ['<table><tr><td>%s</td></tr></table>'],
            'a'                   => ['<a href="http://example.com/">%s</a>'],
            'code'                => ['<code>%s</code>'],
            'pre'                 => ['<pre>%s</pre>'],
            'blockquote'          => ['<blockquote>%s</blockquote>'],
            'comment'             => ['one <!-- %s --> two'],
            'style'               => ['one <style>%s</style> two'],
            'script'              => ['one <script>%s</script> two'],
            'image'               => ['one <img src="data:image/png;base64,%s" alt="two">'],
            'image, alt first'    => ['one <img alt="two" src="data:image/png;base64,%s">'],
            'image without alt'   => ['one <img src="data:image/png;base64,%s"> two'],
            'image in a p'        => ['<p>one <img src="data:image/png;base64,%s" alt="two"></p>'],
        ];
    }

    /**
     * @dataProvider longContentDataProvider
     *
     * @param string $html
     */
    public function testLongContent(string $html)
    {
        $html = '<p>Before</p>' . $html . '<p>After</p>';
        $long = \str_repeat('word', 300000);

        $expected = (new Html2Text(\str_replace('%s', 'word', $html)))->getText();
        $actual = (new Html2Text(\str_replace('%s', $long, $html)))->getText();

        static::assertStringStartsWith('Before', $expected);
        static::assertStringEndsWith('After', $expected);

        // (do not compare the long strings, the message for a failed assertion would be too large)
        $actual = \str_replace([$long, \strtoupper($long)], ['word', 'WORD'], $actual);
        static::assertSame($expected, \substr($actual, 0, 1000));
    }

    public function testTextIsKeptIfRegexFails()
    {
        $html = '<p>start ' . \str_repeat('<b>x</b> ', 500) . '<!-- ' . \str_repeat('- ', 500) . '--> <u>end</u></p>';

        // The limit is only changed for the converter, because "UTF8::clean()" uses regexes as well.
        $html2text = new class($html) extends Html2Text {
            protected function converter(&$text)
            {
                $limit = (string) \ini_get('pcre.backtrack_limit');
                \ini_set('pcre.backtrack_limit', '100');

                try {
                    parent::converter($text);
                } finally {
                    \ini_set('pcre.backtrack_limit', $limit);
                }
            }
        };
        $text = $html2text->getText();

        static::assertStringStartsWith('start', $text);
        static::assertStringEndsWith('end', $text);
        static::assertSame(500, \substr_count(\strtolower($text), 'x'));
        static::assertStringNotContainsString('<', $text);
    }

    /**
     * @return array
     */
    public function nestedTagsDataProvider(): array
    {
        return [
            'ul'         => ['<ul><li>', '</li></ul>', '  ', '* '],
            'ol'         => ['<ol><li>', '</li></ol>', '  ', '* '],
            'dl'         => ['<dl>', '</dl>', '  ', ''],
            'blockquote' => ['<blockquote>', '</blockquote>', '>', ''],
        ];
    }

    /**
     * @dataProvider nestedTagsDataProvider
     *
     * @param string $open
     * @param string $close
     * @param string $indentation
     * @param string $prefix
     */
    public function testDeeplyNestedTags(string $open, string $close, string $indentation, string $prefix)
    {
        $html = '';
        $expected = [];
        for ($i = 1; $i <= 300; ++$i) {
            $html .= $open . 'level ' . $i;

            // deeper levels are not indented any further
            $expected[] = \str_repeat($indentation, \min($i, 32)) . $prefix . 'level ' . $i;
        }
        $html .= \str_repeat($close, 300);

        $lines = [];
        foreach (\explode("\n", (new Html2Text($html))->getText()) as $line) {
            if (\strpos($line, 'level') !== false) {
                // (there are additional spaces between the last ">" and the text)
                $lines[] = \preg_replace('/^(>+) +/', '$1', $line);
            }
        }

        static::assertSame($expected, $lines);
    }

    public function testMemoryUsageOfDeeplyNestedTags()
    {
        $html = \str_repeat('<ul>', 1000) . 'text' . \str_repeat('</ul>', 1000);

        $before = \memory_get_peak_usage();
        $text = (new Html2Text($html))->getText();

        static::assertSame('text', \trim($text));
        static::assertLessThan(30 * 1024 * 1024, \memory_get_peak_usage() - $before);
    }

    public function testPlaceholderForSpacesIsNotVisible()
    {
        $html2text = new Html2Text('<pre><h2>Title <ul>one&nbsp;two</ul></h2>');

        static::assertStringNotContainsString('html2text', \strtolower($html2text->getText()));
    }
}
