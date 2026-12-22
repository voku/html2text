<?php

declare(strict_types=1);

namespace voku\Html2Text;

use voku\helper\UTF8;

/**
 * Class Html2Text
 *
 * Copyright (c) 2005-2007 Jon Abernathy <jon@chuggnutt.com>
 *
 * This script is free software; you can redistribute it and/or modify
 * it under the terms of the GNU General Public License as published by
 * the Free Software Foundation; either version 2 of the License, or
 * (at your option) any later version.
 *
 * The GNU General Public License can be found at
 * http://www.gnu.org/copyleft/gpl.html.
 *
 * This script is distributed in the hope that it will be useful,
 * but WITHOUT ANY WARRANTY; without even the implied warranty of
 * MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE. See the
 * GNU General Public License for more details.
 */
class Html2Text
{
    const OPTION_UPPERCASE = 'optionUppercase';

    const OPTION_LOWERCASE = 'optionLowercase';

    const OPTION_UCFIRST = 'optionUcfirst';

    const OPTION_TITLE = 'optionTitle';

    const OPTION_NONE = 'optionNone';

    /**
     * Lists and blockquotes that are nested deeper than this are not indented any further, because every level needs
     * to convert the text of all its inner levels again. (blockquotes are converted first, so blockquotes in a list
     * have their own limit)
     */
    private const MAX_NESTING_LEVEL = 32;

    /**
     * Placeholder for "&nbsp;" and for every space of an indentation, it is only one byte because nested lists and
     * blockquotes contain a lot of them. (UTF8::clean() removes this character from the input)
     */
    private const SPACE_PLACEHOLDER = "\x1F";

    /**
     * Regex: everything (in one line) up to the closing tag of the current element.
     *
     * This is the same as ".*?", but it does not count against "pcre.backtrack_limit" for every single character.
     */
    private const REGEX_VALUE = '(?:[^<\n]++|<(?!\/\g{element}>))*+';

    /**
     * Regex: one part of the attributes of a tag, a quoted value can contain ">".
     */
    private const REGEX_ATTRIBUTE_PART = '(?:[^>=\n]|=(?:[ ]*(?:"[^"\n]*+"|\'[^\'\n]*+\'))?+)';

    /**
     * Regex: the "alt"- and the "src"-attribute of a tag.
     */
    private const REGEX_ALT = '(?:(?!alt=["\'])' . self::REGEX_ATTRIBUTE_PART . ')*+alt=["\'](?<alt>[^"\'\n]*+)["\']';

    private const REGEX_SRC = '(?:(?!src=["\'])' . self::REGEX_ATTRIBUTE_PART . ')*+src=["\'](?<src>[^"\'\n]*+)["\']';

    /**
     * Contains the HTML content to convert.
     *
     * @var string
     */
    protected $html;

    /**
     * Contains the converted, formatted text.
     *
     * @var string
     */
    protected $text;

    /**
     * List of preg* regular expression patterns to search / replace.
     *
     * @var array<string, string>
     */
    protected static $searchReplaceArray = [
        // Windows carriage return
        "/\r\n/"                                         => "\n",
        // Non-legal carriage return
        "/\r/"                                           => '',
        // Newlines and tabs
        "/[\n\t]+/"                                      => ' ',
        // <head> and </head>
        '/<(?<element>head)(?: [^>]*)?>' . self::REGEX_VALUE . '<\/head>/i' => '',
        // <script>s -- which strip_tags supposedly has problems with
        '/<(?<element>script)(?: [^>]*)?>' . self::REGEX_VALUE . '<\/script>/i' => '',
        // <style>s -- which strip_tags supposedly has problems with
        '/<(?<element>style)(?: [^>]*)?>' . self::REGEX_VALUE . '<\/style>/i' => '',
        // <div>
        '/<div(?: [^>]*)?>/i'                            => "<div>\n",
        // <table> and </table>
        '/(<table(?: [^>]*)?>|<\/table>)/i'              => "\n\n",
        // <tr> and </tr>
        '/(<tr(?: [^>]*)?>|<\/tr>)/i'                    => "\n",
        // <span class="_html2text_ignore">...</span>
        '/<(?<element>span) class="_html2text_ignore">.' . self::REGEX_VALUE . '<\/span>/i' => '',
    ];

    /**
     * List of preg* regular expression patterns to search for
     * and replace using callback function.
     *
     * @var string[]
     */
    protected static $callbackSearch = [
        // <h1> / <h2> / <h3> / <h4> / <h5> / <h6> and </h1> / </h2> / </h3> / </h4> / </h5> / </h6>
        '/<(?<element>h[123456])(?: [^>]*)?>(?<value>' . self::REGEX_VALUE . ')<\/\g{element}>/i',
        // <p> and </p> with surrounding whitespace.
        '/[ ]*<(?<element>p)(?: [^>]*)?>(?<value>(?:[^<]++|<(?!\/p>))*+)<\/\g{element}>[ ]*/i',
        // <li> and </li>
        '/<(?<element>li)(?: [^>]*)?>(?<value>' . self::REGEX_VALUE . ')<\/\g{element}>/i',
        // <li>
        '/<(?<element>li)(?: [^>]*)?>/i',
        // <hr>
        '/<(?<element>hr)(?: [^>]*)?>/i',
        // <b> and </b>
        '/<(?<element>b)(?: [^>]*)?>(?<value>' . self::REGEX_VALUE . ')<\/\g{element}>/i',
        // <strong> and </strong>
        '/<(?<element>strong)(?: [^>]*)?>(?<value>' . self::REGEX_VALUE . ')<\/\g{element}>/i',
        // <dt> and </dt>
        '/<(?<element>dt)(?: [^>]*)?>(?<value>' . self::REGEX_VALUE . ')<\/\g{element}>/i',
        // <dd> and </dd>
        '/<(?<element>dd)(?: [^>]*)?>(?<value>' . self::REGEX_VALUE . ')<\/\g{element}>/i',
        // <th> and </th>
        '/<(?<element>th)(?: [^>]*)?>(?<value>' . self::REGEX_VALUE . ')<\/\g{element}>/i',
        // <td> and </td>
        '/<(?<element>td)(?: [^>]*)?>(?<value>' . self::REGEX_VALUE . ')<\/\g{element}>/i',
        // <a href=""> and </a>
        '/<(?<element>a) [^>]*href=("|\')([^"\']+)\2([^>]*)>(' . self::REGEX_VALUE . ')<\/\g{element}>/i',
        // <i> and </i>
        '/<(?<element>i)(?: [^>]*)?>(?<value>' . self::REGEX_VALUE . ')<\/\g{element}>/i',
        // <em> and </em>
        '/<(?<element>em)(?: [^>]*)?>(?<value>' . self::REGEX_VALUE . ')<\/\g{element}>/i',
        // <ins> and </ins>
        '/<(?<element>ins)(?: [^>]*)?>(?<value>' . self::REGEX_VALUE . ')<\/\g{element}>/i',
        // <del> and </del>
        '/<(?<element>del)(?: [^>]*)?>(?<value>' . self::REGEX_VALUE . ')<\/\g{element}>/i',
        // <code> and </code>
        '/<(?<element>code)(?: [^>]*)?>(?<value>' . self::REGEX_VALUE . ')<\/\g{element}>/i',
        // <br> with leading whitespace after the newline.
        '/<(?<element>br)[^>]*>[ ]*/i',
        // <img alt="" src="">
        '/<(?<element>img)' . self::REGEX_ALT . self::REGEX_SRC . self::REGEX_ATTRIBUTE_PART . '*+>/i',
        // <img src="" alt="">
        '/<(?<element>img)' . self::REGEX_SRC . self::REGEX_ALT . self::REGEX_ATTRIBUTE_PART . '*+>/i',
    ];

    /**
     * List of preg* regular expression patterns to search / replace | helper.
     *
     * @var array
     */
    protected static $helperSearchReplaceArray = [
        // TM symbol in win-1252
        '/&#153;/'  => '™',
        // m-dash in win-1252
        '/&#151;/'  => '—',
        // runs of spaces, post-handling
        '/&nbsp;/i' => self::SPACE_PLACEHOLDER,
        // convert more spaces into one space
        '/[ ]{2,}/' => ' ',
    ];

    /**
     * List of preg* regular expression patterns to search / replace | replace some placeholder at the end.
     *
     * @var array
     */
    protected $endSearchReplaceArray = [
        // replace the image-placeholder-description
        '/\[\[_html2text_image\]\]/' => 'Image: ',
        // replace the link-list-placeholder-description
        '/\[\[_html2text_links\]\]/' => "\n\nLinks:\n------\n",
    ];

    /**
     * List of preg* regular expression patterns to search for in PRE body.
     *
     * @var array
     */
    protected static $preSearchReplaceArray = [
        "/\n/"               => '<br>',
        "/\t/"               => '&nbsp;&nbsp;',
        '/ /'                => '&nbsp;',
        '/<pre(?: [^>]*)?>/' => '',
        '/<\/pre>/'          => '',
    ];

    /**
     * Temporary workspace used during PRE processing.
     *
     * @var string
     */
    protected $preContent = '';

    /**
     * Contains the base URL that relative links should resolve to.
     *
     * @var string
     */
    protected $baseUrl = '';

    /**
     * Indicates whether content in the $html variable has been converted yet.
     *
     * @var bool
     *
     * @see $html, $text
     */
    protected $converted = false;

    /**
     * The number of lists and blockquotes around the content that is currently converted.
     *
     * @var int
     */
    private $nestingLevel = 0;

    /**
     * Contains URL addresses from links to be rendered in plain text.
     *
     * @var array
     *
     * @see buildLinkList()
     */
    protected $linkList = [];

    /**
     * Various configuration options. (able to be set in the constructor)
     *
     * ----------------------
     *
     * do_links:
     *
     * 'none'
     * 'inline' (show links inline)
     * 'markdown' (show links as markdown)
     * 'nextline' (show links on the next line)
     * 'table' (if a table of link URLs should be listed after the text.
     * 'bbcode' (show links as bbcode)
     *
     * ----------------------
     *
     * width:
     *
     * Maximum width of the formatted text, in columns.
     * Set this value to 0 (or less) to ignore word wrapping and not constrain text to a fixed-width column.
     *
     * ----------------------
     *
     * case:
     *
     * e.g.: "SeCtion Title"
     *
     * - uppercase: "SECTION TITLE" // Html2Text::OPTION_UPPERCASE
     * - lowercase: "section title" // Html2Text::OPTION_LOWERCASE
     * - ucfirst: "Section title" // Html2Text::OPTION_UCFIRST
     * - title: "Section Title" // Html2Text::OPTION_TITLE
     * - none: "SeCtion Title"  // Html2Text::OPTION_NONE
     * ---------------------->
     * colon:
     * add a colon at the end "Section Title:"
     * ---------------------->
     *
     * @var array
     */
    protected $options;

    /**
     * @var array
     */
    private static $caseModeMapping = [
        self::OPTION_LOWERCASE => \MB_CASE_LOWER,
        self::OPTION_UPPERCASE => \MB_CASE_UPPER,
        self::OPTION_UCFIRST   => \MB_CASE_LOWER,
        self::OPTION_TITLE     => \MB_CASE_TITLE,
    ];

    /**
     * default options
     *
     * @var array
     */
    private static $defaultOptions = [
        'do_extra_html_decode' => true,
        'do_links'             => 'inline',
        'do_links_ignore'      => 'javascript:|mailto:|#',
        'width'                => 0,
        'elements'             => [
            'h1'               => [
                'case'    => self::OPTION_UPPERCASE,
                'prepend' => "\n\n",
                'append'  => "\n\n",
            ],
            'h2'               => [
                'case'    => self::OPTION_UPPERCASE,
                'prepend' => "\n\n",
                'append'  => "\n\n",
            ],
            'h3'               => [
                'case'    => self::OPTION_UPPERCASE,
                'prepend' => "\n\n",
                'append'  => "\n\n",
            ],
            'h4'               => [
                'case'  => self::OPTION_UPPERCASE,
                'colon' => false,
            ],
            'h5'               => [
                'case'    => self::OPTION_UPPERCASE,
                'prepend' => "\n\n",
                'append'  => "\n\n",
            ],
            'h6'               => [
                'case'    => self::OPTION_UPPERCASE,
                'prepend' => "\n\n",
                'append'  => "\n\n",
            ],
            'th'               => [
                'case'    => self::OPTION_UPPERCASE,
                'prepend' => "\t\t",
                'append'  => "\n",
            ],
            'hr'               => [
                'case'    => self::OPTION_NONE,
                'content' => '-------------------------',
                'prepend' => "\n",
                'append'  => "\n",
            ],
            'strong'           => [
                'case'    => self::OPTION_UPPERCASE,
                'prepend' => '',
                'append'  => '',
            ],
            'b'                => [
                'case'    => self::OPTION_UPPERCASE,
                'prepend' => '',
                'append'  => '',
            ],
            'td'               => [
                'case'    => self::OPTION_NONE,
                'prepend' => '',
                'append'  => "\n",
            ],
            'dt'               => [
                'case'    => self::OPTION_UPPERCASE,
                'prepend' => "\n\n",
                'append'  => "\n",
            ],
            'dd'               => [
                'prepend' => '* ',
                'append'  => "\n",
            ],
            'code'             => [
                'prepend' => "\n\n```",
                'append'  => "```\n\n",
            ],
            'ins'              => [
                'prepend' => '_',
                'append'  => '_',
            ],
            'del'              => [
                'prepend' => '~~',
                'append'  => '~~',
            ],
            'li'               => [
                'prepend' => '* ',
                'append'  => "\n",
            ],
            'li_without_value' => [
                'prepend' => '* ',
                'append'  => '',
            ],
            'i'                => [
                'prepend' => '_',
                'append'  => '_',
            ],
            'em'               => [
                'prepend' => '_',
                'append'  => '_',
            ],
            'pre'              => [
                'prepend' => '',
                'append'  => '',
            ],
        ],
    ];

    /**
     * __construct
     *
     * @param string $html    source HTML
     * @param array  $options set configuration options
     */
    public function __construct(string $html = '', array $options = [])
    {
        $this->html = $html;
        $this->options = \array_replace_recursive(self::$defaultOptions, $options);
    }

    /**
     * Replace the default "\n\nLinks:\n------\n"-prefix for link-lists.
     *
     * @param string $string
     *
     * @return void
     */
    public function setPrefixForLinks(string $string)
    {
        $this->endSearchReplaceArray['/\[\[_html2text_links\]\]/'] = $string;
    }

    /**
     * Replace the default "Image: "-prefix for images.
     *
     * @param string $string
     *
     * @return void
     */
    public function setPrefixForImages(string $string)
    {
        $this->endSearchReplaceArray['/\[\[_html2text_image\]\]/'] = $string;
    }

    /**
     * Set the source HTML.
     *
     * @param string $html HTML source content
     *
     * @return void
     */
    public function setHtml(string $html)
    {
        $this->html = $html;
        $this->converted = false;
    }

    /**
     * Returns the text, converted from HTML.
     *
     * @return string
     */
    public function getText(): string
    {
        if (!$this->converted) {
            $this->convert();
        }

        return $this->text;
    }

    /**
     * Sets a base URL to handle relative links.
     *
     * @param string $baseUrl
     *
     * @return void
     */
    public function setBaseUrl(string $baseUrl)
    {
        $this->baseUrl = $baseUrl;
    }

    /**
     * Convert HTML into Text.
     *
     * @return void
     */
    protected function convert()
    {
        $this->linkList = [];
        $this->nestingLevel = 0;

        $endSearchReplaceArrayKeys = \array_keys($this->endSearchReplaceArray);
        $endSearchReplaceArrayValues = \array_values($this->endSearchReplaceArray);

        // Clean the string from non-UTF8 chars & remove UTF8-BOM & normalize whitespace.
        $text = UTF8::clean($this->html, true, true, false);

        $this->converter($text);

        // Normalize whitespace, once again.
        $text = UTF8::normalize_whitespace($text);

        // Add the link-list, if needed.
        if (\count($this->linkList) > 0) {
            $text .= '[[_html2text_links]]';
            foreach ($this->linkList as $i => $url) {
                $text .= '[' . ($i + 1) . '] ' . $url . "\n";
            }
        }

        // Trim every line.
        $textArray = \explode("\n", $text);
        \array_walk($textArray, function (&$value) {
            $this->trimCallback($value);

            return $value;
        });
        $text = \implode("\n", $textArray);

        // Convert "space"-replacer into space.
        $text = \str_replace(self::SPACE_PLACEHOLDER, ' ', $text);

        // Remove some extra spaces.
        $endSearchReplaceArrayKeys[] = '# +$#m';
        $endSearchReplaceArrayValues[] = '';

        // Normalise empty lines.
        $endSearchReplaceArrayKeys[] = "/\n\s+\n|[\n]{3,}/";
        $endSearchReplaceArrayValues[] = "\n\n";

        // Replace some placeholder at the end.
        $text = \preg_replace(
            $endSearchReplaceArrayKeys,
            $endSearchReplaceArrayValues,
            $text
        ) ?? $text;

        // If max length of line is defined, then use "wordwrap".
        if ($this->options['width'] > 0) {
            $text = UTF8::wordwrap($text, $this->options['width']);
        }

        // Remove leading/ending empty lines.
        $text = \trim($text, "\r\n");

        $this->text = $text;
        $this->converted = true;
    }

    /**
     * @param string $text
     *
     * @return void
     */
    protected function converter(&$text)
    {
        static $helperSearchReplaceArrayKeys = null;
        static $helperSearchReplaceArrayValues = null;
        if ($helperSearchReplaceArrayKeys === null) {
            $helperSearchReplaceArrayKeys = \array_keys(self::$helperSearchReplaceArray);
        }
        if ($helperSearchReplaceArrayValues === null) {
            $helperSearchReplaceArrayValues = \array_values(self::$helperSearchReplaceArray);
        }

        // Convert <BLOCKQUOTE> tags. (before PRE!)
        $this->convertBlockquotes($text);

        // Convert <LIST> tags. (before PRE!)
        $this->convertLists($text);

        // Convert <PRE> tags.
        $this->convertPre($text);

        // (from here on: keep the text, if a regex fails e.g. because of "pcre.backtrack_limit")

        // Collapse space between tags to avoid left over whitespace.
        $text = \preg_replace('/>\s+</', '><', $text) ?? $text;

        // Convert special-chars like "&#39;" into plain-chars like "'".
        if ($this->options['do_extra_html_decode'] === true) {
            $text = \htmlspecialchars_decode($text, \ENT_QUOTES);
        }

        // Run our defined tags search-and-replace.
        foreach (self::$searchReplaceArray as $search => $replace) {
            $text = \preg_replace($search, $replace, $text) ?? $text;
        }

        // Run our defined tags search-and-replace with callback.
        $text = $this->replaceTagsViaCallback($text);

        // Strip any other HTML tags. (there should be no tags in the text, also if the regex fails)
        $text = \preg_replace(
            '/<[\/!]?\w++[^>]*+>|<!--(?:[^-]++|-(?!->))*+-->/',
            '',
            $text
        ) ?? \strip_tags($text);

        // Run our defined entities/characters search-and-replace.
        $text = \preg_replace(
            $helperSearchReplaceArrayKeys,
            $helperSearchReplaceArrayValues,
            $text
        ) ?? $text;

        // Replace known html entities + UTF-8 codepoints.
        $text = UTF8::html_entity_decode($text);

        // Remove empty lines at the beginning and ending of the converted html
        // e.g.: can be produced by e.g. P tag on the beginning or at the ending
        $text = \trim(
            // Normalise empty lines.
            \preg_replace("/\n\s+\n|[\n]{3,}/", "\n\n", $text) ?? $text
        );
    }

    /**
     * Helper function for nested tags.
     *
     * @param string $text    HTML content
     * @param string $tag     HTML tag
     * @param string $find    RegEx
     * @param string $replace RegEx
     *
     * @return void
     */
    private function convertNested(&$text, string $tag, string $find, string $replace)
    {
        $regex = '/<\/*' . $tag . '[^>]*>/i';

        if ($this->nestingLevel >= self::MAX_NESTING_LEVEL) {
            $text = \preg_replace($regex, '<br>', $text) ?? $text;

            return;
        }

        if (!\preg_match_all($regex, $text, $matches, \PREG_OFFSET_CAPTURE)) {
            return;
        }

        // Find the outermost tags, all offsets are in bytes.
        $blocks = [];
        $level = 0;
        $start = 0;
        $bodyStart = 0;
        foreach ($matches[0] as $m) {
            if ($m[0][1] !== '/') {
                if ($level === 0) {
                    $start = $m[1];
                    $bodyStart = $m[1] + \strlen($m[0]);
                }

                ++$level;
            } elseif ($level > 0) {
                // (a closing tag without an opening tag is malformed HTML: go to next tag)
                --$level;

                if ($level === 0) {
                    $blocks[] = [$start, $bodyStart, $m[1], $m[1] + \strlen($m[0])];
                }
            }
        }

        // free the memory, before the inner tags are converted
        unset($matches, $m);

        $result = '';
        $position = 0;
        foreach ($blocks as list($start, $bodyStart, $bodyEnd, $end)) {
            // get tag content
            $body = \substr($text, $bodyStart, $bodyEnd - $bodyStart);

            // set text width
            $pWidth = $this->options['width'];
            if ($this->options['width'] > 0) {
                $this->options['width'] -= 2;
            }

            // convert tag content
            ++$this->nestingLevel;
            $this->converter($body);
            --$this->nestingLevel;

            // add citation markers
            $body = \preg_replace($find, $replace, $body) ?? $body;

            // create PRE block
            $body = '<pre>' . (string)UTF8::htmlspecialchars($body) . '</pre>';

            // re-set text width
            $this->options['width'] = $pWidth;

            // replace content
            $result .= \substr($text, $position, $start - $position) . $body;
            $position = $end;
        }

        $text = $result . \substr($text, $position);
    }

    /**
     * Helper function for UL and OL body conversion.
     *
     * @param string $text HTML content
     *
     * @return void
     */
    protected function convertLists(&$text)
    {
        $this->convertNested($text, '(?:ul|ol|dl)', "/((?:^|\n)>*) ?/", "\\1\t");
    }

    /**
     * Helper function for BLOCKQUOTE body conversion.
     *
     * @param string $text HTML content
     *
     * @return void
     */
    protected function convertBlockquotes(&$text)
    {
        $this->convertNested($text, 'blockquote', "/((?:^|\n)>*) ?/", '\\1> ');
    }

    /**
     * Convert "<pre>"-tags.
     *
     * @param string $text
     *
     * @return void
     */
    protected function convertPre(&$text)
    {
        static $preSearchReplaceArrayKeys = null;
        static $preSearchReplaceArrayValues = null;

        if ($preSearchReplaceArrayKeys === null) {
            $preSearchReplaceArrayKeys = \array_keys(self::$preSearchReplaceArray);
            $preSearchReplaceArrayValues = \array_values(self::$preSearchReplaceArray);
        }

        // Get the content of PRE element.
        while (\preg_match('/<pre[^>]*+>((?:[^<]++|<(?!\/pre>))*+)<\/pre>/i', $text, $matches)) {
            // Replace br tags with newlines to prevent the search-and-replace callback from killing whitespace.
            $this->preContent = (string)\preg_replace('/(<br(?: [^>]*)?>)/i', "\n", $matches[1]);

            // Use options (append, prepend, ...) for the current "pre"-tag.
            $this->preContent = $this->convertElement('<pre>' . $this->preContent . '</pre>', 'pre');

            // Run our defined tags search-and-replace with callback.
            $this->preContent = $this->replaceTagsViaCallback($this->preContent);

            // convert the content
            $this->preContent = \sprintf(
                '<div><br>%s<br></div>',
                \preg_replace($preSearchReplaceArrayKeys, $preSearchReplaceArrayValues, $this->preContent)
            );

            // replace the content
            $text = \str_replace($matches[0], $this->preContent, $text);

            // free some memory
            $this->preContent = '';
        }
    }

    /**
     * Run our defined tags search-and-replace with callback. (keep the text, if a regex fails)
     *
     * @param string $text
     *
     * @return string
     */
    private function replaceTagsViaCallback(string $text): string
    {
        foreach (self::$callbackSearch as $search) {
            $text = \preg_replace_callback($search, [$this, 'pregCallback'], $text) ?? $text;
        }

        return $text;
    }

    /**
     * Callback function for array_walk use.
     *
     * @param string $string
     *
     * @return void
     */
    protected function trimCallback(&$string)
    {
        $string = \trim($string);
    }

    /**
     * Callback function for preg_replace_callback use.
     *
     * @param array $matches PREG matches
     *
     * @return string
     */
    protected function pregCallback(array $matches): string
    {
        // init
        $element = \strtolower($matches['element']);

        switch ($element) {
            case 'p':
                // Replace newlines with spaces.
                $para = \str_replace("\n", ' ', $matches['value']);

                // Add trailing newlines for this paragraph.
                return "\n\n" . $para . "\n\n";
            case 'img':

                $useSrc = (
                    $matches['src']
                    &&
                    \strpos($matches['src'], 'cid:') === false
                    &&
                    (
                        \strpos($matches['src'], 'http://') === 0
                        ||
                        \strpos($matches['src'], 'https://') === 0
                        ||
                        \strpos($matches['src'], '//') === 0
                    )
                );

                if ($useSrc && $matches['alt'] && $matches['src']) {
                    return ' [[_html2text_image]]"' . $matches['alt'] . '" [' . $matches['src'] . '] ';
                }

                if ($matches['alt']) {
                    return ' [[_html2text_image]]"' . $matches['alt'] . '" ';
                }

                return '';
            case 'br':
                return "\n";
            case 'a':

                // override the link method
                $linkOverride = null;
                if (\preg_match('/_html2text_link_(\w+)/', $matches[4], $linkOverrideMatch)) {
                    $linkOverride = $linkOverrideMatch[1];
                }

                // remove spaces in URL (#1487805)
                $url = \str_replace(' ', '', $matches[3]);

                return $this->buildLinkList($url, $matches[5], $linkOverride);
        }

        // h1 - h6
        if (\preg_match('/h[123456]/', $element)) {
            return $this->convertElement($matches['value'], $element);
        }

        // default
        if (\array_key_exists($element, $this->options['elements'])) {
            return $this->convertElement($matches['value'] ?? '', $element);
        }

        return '';
    }

    /**
     * Helper function called by preg_replace() on link replacement.
     *
     * Maintains an internal list of links to be displayed at the end of the
     * text, with numeric indices to the original point in the text they
     * appeared. Also makes an effort at identifying and handling absolute
     * and relative links.
     *
     * @param string      $link    URL of the link
     * @param string      $display Part of the text to associate number with
     * @param string|null $linkOverride
     *
     * @return string
     */
    protected function buildLinkList(string $link, string $display, $linkOverride = null): string
    {
        if ($linkOverride) {
            $linkMethod = $linkOverride;
        } else {
            $linkMethod = $this->options['do_links'];
        }

        // ignored link types
        if (\preg_match('!^(?:' . $this->options['do_links_ignore'] . ')!i', $link)) {
            return $display;
        }

        if ($linkMethod === 'none') {
            return ' ' . $display . ' ';
        }

        if (\preg_match('!^(?:[a-z][a-z0-9.+-]+:)!i', $link)) {
            $url = $link;
        } else {
            $url = $this->baseUrl;
            if (UTF8::substr($link, 0, 1) !== '/') {
                $url .= '/';
            }
            $url .= $link;
        }

        if ($linkMethod === 'table') {
            //
            // table
            //
            if (($index = \array_search($url, $this->linkList, true)) === false) {
                $index = \count($this->linkList);
                $this->linkList[] = $url;
            }

            return ' ' . $display . ' [' . ((int)$index + 1) . '] ';
        }

        if ($linkMethod === 'nextline') {
            // Shorten output when "target url" and "display url" match.
            if ($url === $display) {
                return ' ' . $url . ' ';
            }

            //
            // nextline
            //
            return ' ' . $display . "\n" . '[' . $url . '] ';
        }

        if ($linkMethod === 'markdown') {
            //
            // markdown
            //
            return ' [' . $display . '](' . $url . ') ';
        }

        if ($linkMethod === 'bbcode') {
            //
            // bbcode
            //
            return ' [url=' . $url . ']' . $display . '[/url] ';
        }

        // Shorten output when "target url" and "display url" match.
        if ($url === $display) {
            return ' ' . $url . ' ';
        }

        //
        // inline (default)
        //
        return ' ' . $display . ' [' . $url . '] ';
    }

    /**
     * Get options for the given element.
     *
     * @param string $element
     *
     * @return array|null
     */
    private function getOptionsForElement(string $element)
    {
        // init
        $element = \strtolower($element);

        return $this->options['elements'][$element] ?? null;
    }

    /**
     * @param string $str
     * @param string $element
     *
     * @return string
     */
    private function convertElement(string $str, string $element): string
    {
        $options = null;
        if ($str === '') {
            $options = $this->getOptionsForElement($element . '_without_value');
        }
        if (!$options) {
            $options = $this->getOptionsForElement($element);
        }
        if (!$options) {
            return $str;
        }

        if (isset($options['case']) && $options['case'] != self::OPTION_NONE) {
            $mode = self::$caseModeMapping[$options['case']];

            // string can contain HTML tags
            $chunks = \preg_split('/(<[^>]*>)/', $str, -1, \PREG_SPLIT_NO_EMPTY | \PREG_SPLIT_DELIM_CAPTURE);
            assert(is_array($chunks));

            // convert only the text between HTML tags
            foreach ($chunks as $i => &$chunk) {
                if ($chunk[0] !== '<') {
                    $chunk = UTF8::html_entity_decode($chunk);

                    if ($mode === \MB_CASE_LOWER) {
                        $chunk = UTF8::strtolower($chunk, 'UTF-8', false, null, true);
                    } elseif ($mode === \MB_CASE_UPPER) {
                        $chunk = UTF8::strtoupper($chunk, 'UTF-8', false, null, true);
                    } elseif ($mode === \MB_CASE_TITLE) {
                        $chunk = UTF8::titlecase($chunk, 'UTF-8', false, null, true);
                    }
                }
            }
            unset($chunk);

            $str = \implode($chunks);

            if ($options['case'] == self::OPTION_UCFIRST) {
                $str = UTF8::ucfirst($str);
            }
        }

        if (!empty($options['replace'])) {
            $delimiter = $options['replace'][2] ?? '@';

            $str = (string) \preg_replace($delimiter . $options['replace'][0] . $delimiter, $options['replace'][1], $str);
        }

        if (!empty($options['content'])) {
            $str = $options['content'];
        }

        if (!empty($options['prepend'])) {
            $str = $options['prepend'] . $str;
        }

        if (!empty($options['append'])) {
            $str .= $options['append'];
        }

        return $str;
    }
}
