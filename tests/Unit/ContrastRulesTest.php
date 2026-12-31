<?php

declare(strict_types=1);

use DarkMode\ContrastReport;

// The rules of the contrast check on small sheets, against WCAG ratios worked out apart from this code:
// #777 on white is 4.478, #767676 is 4.542, #949494 is 3.034, #959595 is 2.995, white on #1e87f0 is 3.634.

const LIGHT_PAGE = 'html{background:#fff;color:#222}';
const DARK_PAGE = 'html{background:#111;color:#eee}';

it('asks 4.5:1 of text and 3:1 of headings, and passes only at or above', function () {
    $report = ContrastReport::report(LIGHT_PAGE . '.a{color:#777}.b{color:#767676}h1{color:#949494}h2{color:#959595}.btn{color:#fff;background:#1e87f0}');

    expect($report)->toBe([
        'pageBg' => '#ffffff',
        'baseText' => '#222222',
        'dark' => false,
        'pairs' => [
            ['selector' => 'html', 'fg' => '#222222', 'bg' => '#ffffff', 'ratio' => 15.91, 'min' => 4.5, 'pass' => true, 'source' => 'rule'],
            ['selector' => '.a', 'fg' => '#777777', 'bg' => '#ffffff', 'ratio' => 4.48, 'min' => 4.5, 'pass' => false, 'source' => 'on page'],
            ['selector' => '.b', 'fg' => '#767676', 'bg' => '#ffffff', 'ratio' => 4.54, 'min' => 4.5, 'pass' => true, 'source' => 'on page'],
            ['selector' => 'h1', 'fg' => '#949494', 'bg' => '#ffffff', 'ratio' => 3.03, 'min' => 3.0, 'pass' => true, 'source' => 'on page'],
            ['selector' => 'h2', 'fg' => '#959595', 'bg' => '#ffffff', 'ratio' => 3.0, 'min' => 3.0, 'pass' => false, 'source' => 'on page'],
            ['selector' => '.btn', 'fg' => '#ffffff', 'bg' => '#1e87f0', 'ratio' => 3.63, 'min' => 4.5, 'pass' => false, 'source' => 'rule'],
        ],
    ]);
});

it('takes a white page and black text when the sheet names neither', function (string $css, string $page, string $text, bool $dark) {
    $report = ContrastReport::report($css);

    expect($report['pageBg'])->toBe($page)->and($report['baseText'])->toBe($text)->and($report['dark'])->toBe($dark);
})->with([
    'nothing named' => ['.a{margin:0}', '#ffffff', '#000000', false],
    'background-color' => ['html{background-color:#111;color:#eee}', '#111111', '#eeeeee', true],
    'only the text' => ['html{color:#333}', '#ffffff', '#333333', false],
    'the later rule wins' => ['html{background:#111}html{background:#fff}', '#ffffff', '#000000', false],
]);

it('lays a translucent colour over what is behind it before it measures', function () {
    $pairs = ContrastReport::report(LIGHT_PAGE . '.a{color:rgba(0,0,0,.5)}.card{background:#000}.card .t{color:rgba(255,255,255,.5)}')['pairs'];

    // Half black over white and half white over black are both the grey 127.5: 3.98:1 on white, 5.28:1 on black.
    expect(array_slice($pairs, 1))->toBe([
        ['selector' => '.a', 'fg' => '#808080', 'bg' => '#ffffff', 'ratio' => 3.98, 'min' => 4.5, 'pass' => false, 'source' => 'on page'],
        ['selector' => '.card .t', 'fg' => '#808080', 'bg' => '#000000', 'ratio' => 5.28, 'min' => 4.5, 'pass' => true, 'source' => 'on .card'],
    ]);
});

it('reports what the alternate sheet makes fail, and what it makes more than half a point worse', function () {
    // On white: #000 21, #888 3.54, #999 2.85. On #111: #555 2.53, #444 1.94, #5b5b5b 2.78, #ccc 11.76, #333 1.49.
    $main = LIGHT_PAGE . '.pass{color:#000}.far{color:#888}.near{color:#999}.fine{color:#000}.little{color:#888}';
    $alt = DARK_PAGE . '.pass{color:#555}.far{color:#444}.near{color:#555}.fine{color:#ccc}.little{color:#5b5b5b}.added{color:#333}';

    expect(ContrastReport::regressions($main, $alt))->toBe([
        ['selector' => '.added', 'fg' => '#333333', 'bg' => '#111111', 'ratio' => 1.49, 'min' => 4.5, 'pass' => false, 'source' => 'on page', 'main' => null, 'kind' => 'new'],
        ['selector' => '.far', 'fg' => '#444444', 'bg' => '#111111', 'ratio' => 1.94, 'min' => 4.5, 'pass' => false, 'source' => 'on page', 'main' => 3.54, 'kind' => 'worse'],
        ['selector' => '.pass', 'fg' => '#555555', 'bg' => '#111111', 'ratio' => 2.53, 'min' => 4.5, 'pass' => false, 'source' => 'on page', 'main' => 21.0, 'kind' => 'new'],
        // 3.54 to 2.78 is 0.76 worse: told. ".near" goes from 2.85 to 2.53, less than half a point: the site had that already.
        ['selector' => '.little', 'fg' => '#5b5b5b', 'bg' => '#111111', 'ratio' => 2.78, 'min' => 4.5, 'pass' => false, 'source' => 'on page', 'main' => 3.54, 'kind' => 'worse'],
    ]);
});

it('groups the pairs by their two colours, keeps three places as examples and counts the rest', function () {
    [$main, $alt] = [LIGHT_PAGE, DARK_PAGE];
    foreach (['a', 'b', 'c', 'd', 'e'] as $name) {
        $main .= ".{$name}{color:#000}";
        $alt .= ".{$name}{color:#555}";
    }
    $alt .= '.z{color:#333}';

    expect(ContrastReport::check($main, $alt))->toBe([
        'groups' => [
            ['fg' => '#333333', 'bg' => '#111111', 'ratio' => 1.49, 'main' => null, 'min' => 4.5, 'kind' => 'new', 'count' => 1, 'examples' => ['.z']],
            ['fg' => '#555555', 'bg' => '#111111', 'ratio' => 2.53, 'main' => 21.0, 'min' => 4.5, 'kind' => 'new', 'count' => 5, 'examples' => ['.a', '.b', '.c']],
        ],
        'total' => 2,
    ])->and(ContrastReport::check($main, $alt, 1))->toMatchArray(['total' => 2])
        ->and(ContrastReport::check($main, $alt, 1)['groups'])->toHaveCount(1)
        ->and(ContrastReport::check($main, $alt, 1)['groups'][0]['fg'])->toBe('#333333');
});

it('reports nothing for what only shows in print, in a state, on an icon or in a context it cannot see', function () {
    $pairs = ContrastReport::report(LIGHT_PAGE . '@media print{.p{color:#eee}}.a:hover{color:#eee}.b:focus{color:#eee}.c::placeholder{color:#eee}.uk-icon{color:#eee}.uk-light .x{color:#eee}.uk-checkbox{color:#eee}')['pairs'];

    expect(array_column($pairs, 'selector'))->toBe(['html']);
});

it('pairs text with the surface it sits on, and lets a surface inherit the text colours it does not set', function () {
    // Worked out apart from this code. On #1e87f0: #fff 3.63, #222 4.38, #333 3.48. On #222: #1e87f0 4.38, #999 5.58, #333 1.26.
    // Half of #1e87f0 over white is #8fc3f8, and white on it is 1.86.
    $css = LIGHT_PAGE . 'a{color:#1e87f0}.uk-text-muted{color:#999}.uk-card-primary{background:#1e87f0}.uk-card-primary .uk-text-muted{color:#fff}'
        . '.uk-section-secondary{background:#222}.uk-button-primary{background:rgba(30,135,240,.5);color:#fff}.uk-card-hover:hover{background:#000}'
        . '.x{color:#111;background:linear-gradient(#000,#fff)}.y{color:#111;background-image:url(a.png)}.z{color:#333 !important;background:transparent}';

    $pairs = [];
    foreach (ContrastReport::report($css)['pairs'] as $p) {
        $pairs[$p['selector']] = [$p['fg'], $p['bg'], $p['ratio'], $p['pass'], $p['source']];
    }

    expect($pairs)->toBe([
        'html' => ['#222222', '#ffffff', 15.91, true, 'rule'],
        'a' => ['#1e87f0', '#ffffff', 3.63, false, 'on page'],
        '.uk-text-muted' => ['#999999', '#ffffff', 2.85, false, 'on page'],
        '.uk-card-primary .uk-text-muted' => ['#ffffff', '#1e87f0', 3.63, false, 'on .uk-card-primary'],
        '.uk-button-primary' => ['#ffffff', '#8fc3f8', 1.86, false, 'rule'],
        '.z' => ['#333333', '#ffffff', 12.63, true, 'on page'],
        '.uk-card-primary (text)' => ['#222222', '#1e87f0', 4.38, false, 'inherits'],
        '.uk-card-primary a' => ['#1e87f0', '#1e87f0', 1.0, false, 'inherits'],
        '.uk-card-primary .z' => ['#333333', '#1e87f0', 3.48, false, 'inherits'],
        '.uk-section-secondary (text)' => ['#222222', '#222222', 1.0, false, 'inherits'],
        '.uk-section-secondary a' => ['#1e87f0', '#222222', 4.38, false, 'inherits'],
        '.uk-section-secondary .uk-text-muted' => ['#999999', '#222222', 5.58, true, 'inherits'],
        '.uk-section-secondary .z' => ['#333333', '#222222', 1.26, false, 'inherits'],
    ]);
});

it('looks inside :where() and :is() for the surface a text sits on', function () {
    $css = LIGHT_PAGE . '.uk-card-primary{background:#1e87f0}:where(.uk-card-primary) .t{color:#fff}:where(.uk-card-primary:not(.uk-card-hover)) > .u{color:#fff}'
        . '.v :is(.uk-card-primary) .w{color:#fff}.x:where(.y):is(.uk-card-primary) .z{color:#fff}:where(.elsewhere) .t{color:#999}';

    $pairs = [];
    foreach (ContrastReport::report($css)['pairs'] as $p) {
        $pairs[$p['selector']] = [$p['fg'], $p['bg'], $p['ratio'], $p['source']];
    }

    expect(array_diff_key($pairs, ['html' => 1, '.uk-card-primary (text)' => 1]))->toBe([
        ':where(.uk-card-primary) .t' => ['#ffffff', '#1e87f0', 3.63, 'on .uk-card-primary'],
        ':where(.uk-card-primary:not(.uk-card-hover)) > .u' => ['#ffffff', '#1e87f0', 3.63, 'on .uk-card-primary'],
        '.v :is(.uk-card-primary) .w' => ['#ffffff', '#1e87f0', 3.63, 'on .uk-card-primary'],
        '.x:where(.y):is(.uk-card-primary) .z' => ['#ffffff', '#1e87f0', 3.63, 'on .uk-card-primary'],
        ':where(.elsewhere) .t' => ['#999999', '#ffffff', 2.85, 'on page'],
    ]);
});

it('lays a translucent colour over its surface channel by channel', function () {
    // Half of rgb(240,120,60) over rgb(32,64,128) is rgb(136,92,94), 1.78:1 against it; a quarter over rgb(200,220,240) is rgb(210,195,195), 1.21:1.
    $pairs = ContrastReport::report(LIGHT_PAGE . '.uk-card-primary{background:#204080}.uk-card-primary .t{color:rgba(240,120,60,.5)}.uk-tile-muted{background:#c8dcf0}.uk-tile-muted .t{color:rgba(240,120,60,.25)}')['pairs'];
    $found = [];
    foreach ($pairs as $p) {
        if (str_ends_with($p['selector'], ' .t')) {
            $found[$p['selector']] = [$p['fg'], $p['bg'], $p['ratio']];
        }
    }

    expect($found)->toBe(['.uk-card-primary .t' => ['#885c5e', '#204080', 1.78], '.uk-tile-muted .t' => ['#d2c3c3', '#c8dcf0', 1.21]]);
});

it('lays a see-through surface over the surface it is inside of, not over the page', function () {
    // Worked out apart from this code. Half white over #222 is the grey 144.5 (#919191): white on it is 3.17:1. Half black over that is the
    // grey 72.25 (#484848): white on it is 9.11:1 and #222 on it is 1.75:1. Over the white page the card would be white: 1:1 for white text.
    $css = LIGHT_PAGE . '.uk-section-secondary{background:#222}.uk-card-default{background:rgba(255,255,255,.5)}'
        . '.uk-section-secondary .uk-card-default .t{color:#fff}.uk-section-secondary .uk-card-default .btn{color:#fff;background:rgba(0,0,0,.5)}'
        . '.uk-section-secondary .uk-card-default .uk-tile-muted{background:rgba(0,0,0,.5)}.uk-card-default .u{color:#fff}'
        . '.uk-section-secondary .uk-card-primary{background:rgba(0,0,0,.5)}.uk-card-primary{background:rgba(255,255,255,.5)}';

    $pairs = [];
    foreach (ContrastReport::report($css)['pairs'] as $p) {
        $pairs[$p['selector']] = [$p['fg'], $p['bg'], $p['ratio'], $p['source']];
    }

    expect(array_intersect_key($pairs, array_flip([
        '.uk-section-secondary .uk-card-default .t', '.uk-section-secondary .uk-card-default .btn',
        '.uk-section-secondary .uk-card-default .uk-tile-muted (text)', '.uk-card-default .u', '.uk-card-default (text)',
        '.uk-section-secondary .uk-card-primary (text)',
    ])))->toBe([
        '.uk-section-secondary .uk-card-default .t' => ['#ffffff', '#919191', 3.17, 'on .uk-card-default'],
        '.uk-section-secondary .uk-card-default .btn' => ['#ffffff', '#484848', 9.11, 'rule on .uk-card-default'],
        '.uk-card-default .u' => ['#ffffff', '#ffffff', 1.0, 'on .uk-card-default'],
        '.uk-card-default (text)' => ['#222222', '#ffffff', 15.91, 'inherits'],
        '.uk-section-secondary .uk-card-default .uk-tile-muted (text)' => ['#222222', '#484848', 1.75, 'inherits'],
        // A container that is see-through itself lies over what is behind it, not over its own colour elsewhere in the sheet:
        // half black over #222 is #111, and #222 on it is 1.19:1.
        '.uk-section-secondary .uk-card-primary (text)' => ['#222222', '#111111', 1.19, 'inherits'],
    ]);
});

it('looks behind an element whose rule sets its own background to nothing', function (string $nothing) {
    // White is 15.91:1 on #222 and 1.07:1 on #f7f7f7, the background the button has elsewhere in the sheet.
    $css = LIGHT_PAGE . '.uk-button-default{background:#f7f7f7;color:#222}.uk-section-secondary{background:#222}'
        . ".uk-section-secondary .uk-button-default.uk-active{{$nothing};color:#fff}.uk-button-default.x{{$nothing};color:#222}"
        . ".uk-light .uk-button-default.y{{$nothing};color:#fff}.uk-section-secondary .uk-button-default.z{color:#fff}";

    $pairs = [];
    foreach (ContrastReport::report($css)['pairs'] as $p) {
        if (str_contains($p['selector'], '.uk-button-default.')) {
            $pairs[$p['selector']] = [$p['fg'], $p['bg'], $p['ratio'], $p['source']];
        }
    }

    // ".y" is inside a context whose background the sheet does not have: nothing to measure. ".z" keeps the button's own background.
    expect($pairs)->toBe([
        '.uk-section-secondary .uk-button-default.uk-active' => ['#ffffff', '#222222', 15.91, 'on .uk-section-secondary'],
        '.uk-button-default.x' => ['#222222', '#ffffff', 15.91, 'on page'],
        '.uk-section-secondary .uk-button-default.z' => ['#ffffff', '#f7f7f7', 1.07, 'on .uk-button-default'],
    ]);
})->with(['background-color:transparent', 'background:transparent', 'background-color:rgba(0,0,0,0)', 'background-color:rgba(255,255,255,0)', 'background:none', 'background:0 0', 'background:NONE']);

it('measures a see-through background of its own only where the sheet names what is behind it', function () {
    // A tenth of white over #1e87f0 is #3593f2, and white on it is 3.18:1; over an inverse context alone there is nothing to lay it over.
    $css = LIGHT_PAGE . '.uk-card-primary{background:#1e87f0}.uk-light .a{background:rgba(255,255,255,.1);color:#fff}.uk-light .b{background:#333;color:#fff}'
        . '.uk-card-primary .uk-light .c{background:rgba(255,255,255,.1);color:#fff}';

    $pairs = [];
    foreach (ContrastReport::report($css)['pairs'] as $p) {
        if (str_contains($p['selector'], '.uk-light')) {
            $pairs[$p['selector']] = [$p['fg'], $p['bg'], $p['ratio'], $p['source']];
        }
    }

    expect($pairs)->toBe([
        '.uk-light .b' => ['#ffffff', '#333333', 12.63, 'rule'],
        '.uk-card-primary .uk-light .c' => ['#ffffff', '#3593f2', 3.18, 'rule on .uk-card-primary'],
    ]);
});
