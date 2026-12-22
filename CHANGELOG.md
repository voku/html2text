# Changelog

### 5.1.1 (2026-12-22)

- fix empty output: if one regex failed (`pcre.backtrack_limit`), then the whole text was lost, e.g. for one element with more than 1 MB of content, for a large inline image or for some broken image tags. The regexes do not run into the limit that easily anymore, and if one still fails, the text is kept
- fix image tags: the text between two images was lost, and the `alt` of one image was combined with the `src` of another one, because the regex did not stop at the end of the tag
- fix the run time and the memory usage for nested lists and blockquotes, e.g. 1000 nested lists took 4.5 seconds and 280 MB. Levels below the 32nd are not indented any further, but their text is always there (with 200 levels, text was lost)
- fix the internal placeholder for spaces, it was visible in the output for some broken HTML

### 5.1.0 (2026-12-17)

- allow "voku/portable-utf8" `^7.0` next to `^6.x` (7.0 requires "voku/portable-ascii" `^3.0`); the tests pass with both

### 5.0.5 (2026-04-24)

- fix uppercase HTML tag handling in `pregCallback`
- improve test coverage to 100% (lines and methods) by adding tests for previously uncovered branches
- modernize CI/CD and test automation (GitHub Actions updates, coverage/phpstan jobs, caching, uploads)
- improve PHPUnit compatibility and configuration for CI (including PHPUnit 9 support and legacy config usage)
- add automated dependency update tooling (Dependabot + Renovate) and general repository maintenance updates


### 5.0.4 (2020-09-20)

- fix errors reported by phpstan


### 5.0.3 (2019-02-05)

- fix string repeat (when html tags are inside other html tags) | thanks @ vibrantBits
- fix ul, ol, dl nested handling | thanks @ on2
- new option for "htmlspecialchars_decode()" usage
- move more regex into regex with options (<hr>, <td>)


### 5.0.2 (2019-01-12)

- use phpcs fixer
- use namespace for tests


### 5.0.1 (2018-10-20)

- fix for PHP 7.3


### 5.0.0 (2017-12-23)

- update "Portable UTF8" from v4 -> v5
  
  -> this is a breaking change without API-changes - but the requirement from 
  "Portable UTF8" has been changed (it no longer requires all polyfills from Symfony)


### 4.0.0 (2017-11-19)
- "php": ">=7.0" 
  * drop support for PHP < 7.0
  * use "strict_types"
  
- removed the legacy construct (take a look at the phpdoc, if needed)  
  
- removed deprecated methods
  * set_base_url() -> setBaseUrl()
  * set_html() -> setHtml()
  * get_text() -> getText() 
  * p() && print_text() -> echo getText()