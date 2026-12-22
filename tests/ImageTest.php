<?php

namespace Html2Text;

use voku\Html2Text\Html2Text;

/**
 * Class ImageTest
 *
 * @internal
 */
final class ImageTest extends \PHPUnit\Framework\TestCase
{
    /**
     * @return array
     */
    public function imageDataProvider()
    {
        return [
            'Without alt tag' => [
                'html'     => '<img src="http://example.com/example.jpg">',
                'expected' => '',
            ],
            'Without alt tag, wrapped in text' => [
                'html'     => 'xx<img src="http://example.com/example.jpg">xx',
                'expected' => 'xxxx',
            ],
            'With alt tag' => [
                'html'     => '<img src="http://example.com/example.jpg" alt="An example image">',
                'expected' => 'Image: "An example image" [http://example.com/example.jpg]',
            ],
            'With alt, and title tags' => [
                'html'     => '<img src="http://example.com/example.jpg" alt="An example image" title="Should be ignored">',
                'expected' => 'Image: "An example image" [http://example.com/example.jpg]',
            ],
            'With alt tag, wrapped in text' => [
                'html'     => 'xx <img src="http://example.com/example.jpg" alt="An example image"> xx',
                'expected' => 'xx Image: "An example image" [http://example.com/example.jpg] xx',
            ],
            'With alt tag, wrapped in text v2' => [
                'html'     => 'xx<img src="http://example.com/example.jpg" alt="An example image">xx',
                'expected' => 'xx Image: "An example image" [http://example.com/example.jpg] xx',
            ],
            'With alt tag, wrapped in tags' => [
                'html'     => '<span>xx</span><img src="http://example.com/example.jpg" alt="An example image"><span>xx</span>',
                'expected' => 'xx Image: "An example image" [http://example.com/example.jpg] xx',
            ],
            'With italics' => [
                'html'     => '<img src="shrek.jpg" alt="the ogrelord" /> Blah <i>blah</i> blah',
                'expected' => 'Image: "the ogrelord" Blah _blah_ blah',
            ],
            'Text between two images' => [
                'html'     => 'one <img src="/a.jpg"> two <img src="/b.jpg" alt="An example image"> three',
                'expected' => 'one two Image: "An example image" three',
            ],
            'Text between two images v2' => [
                'html'     => 'one <img alt="An example image"> two <img src="http://example.com/b.jpg"> three',
                'expected' => 'one two three',
            ],
            'Two images with alt tag' => [
                'html'     => '<img src="http://example.com/a.jpg" alt="A"> and <img alt="B" src="http://example.com/b.jpg">',
                'expected' => 'Image: "A" [http://example.com/a.jpg] and Image: "B" [http://example.com/b.jpg]',
            ],
            'Text that looks like an attribute' => [
                'html'     => '<img src="http://example.com/a.jpg"> Use alt="foo" for every image',
                'expected' => 'Use alt="foo" for every image',
            ],
            'With ">" in the attributes' => [
                'html'     => '<img title="a &gt; b" src="http://example.com/a.jpg" class=\'c > d\' alt="e > f" data-foo="g > h"> text',
                'expected' => 'Image: "e > f" [http://example.com/a.jpg] text',
            ],
            'Attribute name in another attribute' => [
                'html'     => '<img title="alt=" src="http://example.com/a.jpg" alt="An example image">',
                'expected' => 'Image: "An example image" [http://example.com/a.jpg]',
            ],
            'Quotes that are not closed' => [
                'html'     => 'one <img ' . \str_repeat('alt="', 200) . '> two ' . \str_repeat('src="', 200) . ' three',
                'expected' => 'one two ' . \str_repeat('src="', 200) . ' three',
            ],
        ];
    }

    public function testComplexImageTagButWithoutAltContent()
    {
        $html = '<figure id="post-243293" class="align-none media-243293"><img src="https://css-tricks.com/wp-content/uploads/2016/07/giphy-interface.png" alt="" srcset="https://css-tricks.com/wp-content/uploads/2016/07/giphy-interface.png 668w, https://css-tricks.com/wp-content/uploads/2016/07/giphy-interface-239x300.png 239w" sizes="(max-width: 668px) 100vw, 668px"></figure>';
        $expected = '';

        $html = new Html2Text($html);
        $html->setPrefixForImages('Bild: ');

        static::assertSame($expected, $html->getText());
    }

    public function testEditImagePreText()
    {
        $html = new Html2Text("<img id=\"head\" class=\"header\" src=\"imgs/logo.png\" alt=\"This is our cool logo\" />\n    <br/>\n\n    <img id=\"head\" class=\"header\" src=\"imgs/logo.png\" alt='This is our cool logo' data-foo=\"bar\">");
        $html->setPrefixForImages('Bild: ');

        static::assertSame("Bild: \"This is our cool logo\"\nBild: \"This is our cool logo\"", $html->getText());
    }

    public function testManyImagesWithoutAltTag()
    {
        $html = new Html2Text('<h1>Gallery</h1>' . \str_repeat('<a href="#"><img src="/a.jpg" width="100"></a>', 1000) . '<p>The end</p>');

        static::assertSame("GALLERY\n\nThe end", $html->getText());
    }

    /**
     * @dataProvider imageDataProvider
     *
     * @param string $html
     * @param string $expected
     */
    public function testImages($html, $expected)
    {
        $html2text = new Html2Text($html);
        $output = $html2text->getText();

        static::assertSame($expected, $output);
    }

    public function testShowAltText()
    {
        $html = new Html2Text("<img id=\"head\" class=\"header\" src=\"imgs/logo.png\" alt=\"This is our cool logo\" />\n    <br/>\n\n    <img id=\"head\" class=\"header\" src=\"imgs/logo.png\" alt='This is our cool logo' data-foo=\"bar\">");

        static::assertSame("Image: \"This is our cool logo\"\nImage: \"This is our cool logo\"", $html->getText());
    }

    public function testShowAltTextWithUtf8()
    {
        $html = '
    <img src="/img/background.jpg" alt="Computer Keyboard - Głównie JavaScript"/>
    <h1><a href="https://foobar">Głównie JavaScript</a></h1>
    ';

        $expected = "Image: \"Computer Keyboard - Głównie JavaScript\"\n\nGŁÓWNIE JAVASCRIPT [https://foobar]";

        $html = new Html2Text($html);

        static::assertSame($expected, $html->getText());
    }
}
