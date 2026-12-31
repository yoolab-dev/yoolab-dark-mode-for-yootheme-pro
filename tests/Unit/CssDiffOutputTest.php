<?php

declare(strict_types=1);

use DarkMode\CssDiff;
use DarkMode\Scheme;

// The whole text of the colour diff for small sheets: its first line, the scope in front of every selector, and how the
// parser reads what Less writes (quotes, brackets, nested at-rules, comments).

const DARK_HEAD = "/* Yoolab Dark Mode for YOOtheme Pro: lightweight dark scheme (generated) */\n";
const NOT_LIGHT = 'html:not([data-color-scheme="light"])';

it('writes one line of its own, then each changed colour under the scope of the other scheme', function () {
    expect(CssDiff::build('a{color:#000;margin:0}', 'a{color:#fff;margin:1px}', Scheme::Dark))->toBe(DARK_HEAD . NOT_LIGHT . " a{color:#fff}\n")
        ->and(CssDiff::build('a{color:#fff}', 'a{color:#000}', Scheme::Light))
        ->toBe("/* Yoolab Dark Mode for YOOtheme Pro: lightweight light scheme (generated) */\nhtml:not([data-color-scheme=\"dark\"]) a{color:#000}\n");
});

it('puts the scope in the place of html or :root, and in front of everything else', function (string $selector, string $scoped) {
    expect(CssDiff::build("{$selector}{color:#000}", "{$selector}{color:#fff}", Scheme::Dark))->toBe(DARK_HEAD . $scoped . "{color:#fff}\n");
})->with([
    'html' => ['html', NOT_LIGHT],
    ':root' => [':root', NOT_LIGHT],
    'html with a class' => ['html.x b', NOT_LIGHT . '.x b'],
    'html with a descendant' => ['html body', NOT_LIGHT . ' body'],
    'html with a child' => ['html>body', NOT_LIGHT . '>body'],
    'html with an attribute' => ['html[dir=rtl] a', NOT_LIGHT . '[dir=rtl] a'],
    ':root with a pseudo-class' => [':root:lang(de) a', NOT_LIGHT . ':lang(de) a'],
    'an element whose name only starts with html' => ['htmlx', NOT_LIGHT . ' htmlx'],
    'a class' => ['.uk-card', NOT_LIGHT . ' .uk-card'],
]);

it('keeps every property that carries a colour and no other', function () {
    $colour = ['color', 'background', 'background-color', 'background-image', 'border-color', 'border-top-color', 'border-right-color', 'border-bottom-color',
        'border-left-color', 'border', 'border-top', 'border-right', 'border-bottom', 'border-left', 'box-shadow', 'text-shadow', 'outline-color', 'outline', 'fill',
        'stroke', 'text-decoration-color', 'caret-color', 'column-rule-color', 'accent-color', '-webkit-text-fill-color', '-webkit-text-stroke-color', '--uk-inverse'];
    $other = ['margin', 'padding', 'font-size', 'opacity', 'display', 'width', 'transition', 'background-size', 'border-width', 'border-radius', '--uk-other'];
    $sheet = fn(string $value): string => implode('', array_map(fn(string $p): string => ".a{{$p}:{$value}}", [...$colour, ...$other]));

    $diff = CssDiff::build($sheet('x'), $sheet('y'), Scheme::Dark);

    expect($diff)->toBe(DARK_HEAD . NOT_LIGHT . ' .a{' . implode(';', array_map(fn(string $p): string => "{$p}:y", $colour)) . "}\n");
});

it('reads property names in any case and with spaces, and drops a declaration without a value', function () {
    expect(CssDiff::build('a , b{ COLOR : #000 ; }', " a ,\n b { COLOR : #fff ; ; background : ; : red }", Scheme::Dark))
        ->toBe(DARK_HEAD . NOT_LIGHT . ' a,' . NOT_LIGHT . " b{color:#fff}\n");
});

it('keeps the at-rules around a rule, nested as they were, and goes on after them', function () {
    $base = '@supports (display:grid){@media print{a{color:#000}}}c{color:#000}@media (min-width:960px){d{color:#000}e{color:#000;fill:#000}}';
    $alt = '@supports (display:grid){@media print{a{color:#111}}}c{color:#222}@media (min-width:960px){d{color:#333}e{color:#333;fill:#444}}';

    expect(CssDiff::build($base, $alt, Scheme::Dark))->toBe(
        DARK_HEAD
        . "@supports (display:grid){\n@media print{\n" . NOT_LIGHT . " a{color:#111}\n}\n}\n"
        . NOT_LIGHT . " c{color:#222}\n"
        . "@media (min-width:960px){\n" . NOT_LIGHT . " d{color:#333}\n" . NOT_LIGHT . " e{color:#333;fill:#444}\n}\n",
    );
});

it('skips keyframes and font faces whole, however deep their brackets go, and reads on after them', function () {
    $base = '@keyframes k{0%{color:#000}to{color:#111}}@-webkit-keyframes k{0%{color:#000}}@font-face{font-family:x;src:url(a.woff2)}b{color:#000}';
    $alt = '@keyframes k{0%{color:#fff}to{color:#eee}}@-webkit-keyframes k{0%{color:#fff}}@font-face{font-family:y;src:url(b.woff2)}b{color:#fff}@charset "utf-8";c{color:#ccc}';

    expect(CssDiff::build($base, $alt, Scheme::Dark))->toBe(DARK_HEAD . NOT_LIGHT . ' b{color:#fff}' . "\n" . NOT_LIGHT . " c{color:#ccc}\n");
});

it('does not take a bracket, a comma or a semicolon inside quotes or round brackets for the end of anything', function () {
    $base = 'a[title="x{y},z;"]{color:#000}b:after{content:"\"}";color:#000}c:not(.d, .e){color:#000}f{background:url("data:image/svg+xml;charset=utf-8,<svg/>")}g{content:\'}\';color:#000}';
    $alt = 'a[title="x{y},z;"]{color:#fff}b:after{content:"\"}";color:#fff}c:not(.d, .e){color:#fff}f{background:url("data:image/svg+xml;charset=utf-8,<svg fill=\'red\'/>")}g{content:\'}\';color:#fff}';

    expect(CssDiff::build($base, $alt, Scheme::Dark))->toBe(
        DARK_HEAD
        . NOT_LIGHT . ' a[title="x{y},z;"],' . NOT_LIGHT . ' b:after,' . NOT_LIGHT . " c:not(.d, .e){color:#fff}\n"
        . NOT_LIGHT . " f{background:url(\"data:image/svg+xml;charset=utf-8,<svg fill='red'/>\")}\n"
        . NOT_LIGHT . " g{color:#fff}\n",
    );
});

it('reads nothing out of a comment', function () {
    expect(CssDiff::build('a{color:#000}', "/* a{color:red} */a{color:#000}/* b{color:red}\n */", Scheme::Dark))->toBe('')
        ->and(CssDiff::build('a{color:#000}', 'a{color:/* old */#fff}', Scheme::Dark))->toBe(DARK_HEAD . NOT_LIGHT . " a{color:#fff}\n");
});

it('gives a selector only one browser knows a rule of its own, so the others keep theirs', function () {
    expect(CssDiff::build('a::-moz-selection,b,c{color:#000}', 'a::-moz-selection,b,c{color:#fff}', Scheme::Dark))
        ->toBe(DARK_HEAD . NOT_LIGHT . " a::-moz-selection{color:#fff}\n" . NOT_LIGHT . ' b,' . NOT_LIGHT . " c{color:#fff}\n");
});

it('reads a sheet that ends in the middle of a rule without going on for ever', function (string $alt, string $diff) {
    expect(CssDiff::build('a{color:#000}', $alt, Scheme::Dark))->toBe($diff);
})->with([
    'no closing bracket' => ['a{color:#fff', DARK_HEAD . NOT_LIGHT . " a{color:#fff}\n"],
    'an open at-rule' => ['@media print{a{color:#fff}', DARK_HEAD . "@media print{\n" . NOT_LIGHT . " a{color:#fff}\n}\n"],
    'an open keyframes rule' => ['a{color:#fff}@keyframes k{0%{color:#111}', DARK_HEAD . NOT_LIGHT . " a{color:#fff}\n"],
    'an open quote' => ['a{color:#fff}b{content:"', DARK_HEAD . NOT_LIGHT . " a{color:#fff}\n"],
    'one closing bracket too many' => ['a{color:#fff}}b{color:#eee}', DARK_HEAD . NOT_LIGHT . " a{color:#fff}\n" . NOT_LIGHT . " b{color:#eee}\n"],
]);
