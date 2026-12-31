<?php

declare(strict_types=1);

use DarkMode\ColorRemap;
use DarkMode\ContrastReport;
use DarkMode\SeeThroughText;

// See-through text of a generated scheme. The generated sheets are written out as ColorRemap writes them, and the alphas
// are worked out apart from this code, with WCAG 2 ratios and the alpha mix of a browser. A ratio is taken twice: with
// the exact mix, and with the mix rounded to whole channel steps, as a screen shows it and axe measures it. The main
// text counts at the higher of the two; the alpha is the lowest one, in thousandths, at which the lower of the two
// reaches that for the mapped text on the mapped surface.
//   white 40 % on #242427 is 3.69:1, shown 3.71:1; #121212 on #e9e9ed has 2.53:1 at 40 % and needs 53.3 %
//   white 40 % on #303033 is 3.47:1, shown 3.48:1; #121212 on #d7d7db needs 52.7 %
//   white 70 % on #242427 is 8.27:1;               #121212 on #e9e9ed has 6.39:1 at 70 % and needs 77.7 %
//   white 50 % on #111 is 5.33:1;                  #121212 on #fff has 3.52:1 at 50 % and needs 62.5 %
//   white 40 % on #000 is 3.66:1;                  #121212 on #fff needs 51.3 %
//   black 50 % on white is 3.98:1;                 white 50 % on #121212 has 5.32:1: nothing to do

const SEE_THROUGH_MAIN = 'html{background:#fff;color:#222}.uk-section-secondary{background:#242427}.uk-section-primary{background:#303033}';
const SEE_THROUGH_GENERATED = 'html{background:#121212;color:#ececec}.uk-section-secondary{background:#e9e9ed}.uk-section-primary{background:#d7d7db}';

it('raises the alpha of see-through text until it is as far from its surface as in the main style, and nothing else', function () {
    $main = SEE_THROUGH_MAIN . '.uk-section-secondary .m{color:rgba(255,255,255,.4)}.uk-section-primary .m{color:rgba(255,255,255,.4)}'
        . '.uk-section-secondary .n{color:rgba(255,255,255,.7)}.card{background:#111}.card .t{color:rgba(255,255,255,.5)}.a{color:rgba(0,0,0,.5)}';
    $generated = SEE_THROUGH_GENERATED . '.uk-section-secondary .m{color:rgba(18, 18, 18, 0.4)}.uk-section-primary .m{color:rgba(18, 18, 18, 0.4)}'
        . '.uk-section-secondary .n{color:rgba(18, 18, 18, 0.7)}.card{background:#ffffff}.card .t{color:rgba(18, 18, 18, 0.5)}.a{color:rgba(255, 255, 255, 0.5)}';

    $kept = SeeThroughText::keep($main, $generated);

    expect($kept)->toBe(
        SEE_THROUGH_GENERATED . '.uk-section-secondary .m{color:rgba(18, 18, 18, 0.533)}.uk-section-primary .m{color:rgba(18, 18, 18, 0.527)}'
        . '.uk-section-secondary .n{color:rgba(18, 18, 18, 0.777)}.card{background:#ffffff}.card .t{color:rgba(18, 18, 18, 0.625)}.a{color:rgba(255, 255, 255, 0.5)}',
    )
        ->and(array_column(ContrastReport::regressions($main, $generated), 'ratio', 'selector'))->toBe([
            '.uk-section-primary .m' => 2.46, '.uk-section-secondary .m' => 2.53, '.card .t' => 3.52,
        ])
        ->and(ContrastReport::regressions($main, $kept))->toBe([]);
});

it('is what ColorRemap and this pass write together for such a sheet', function () {
    $main = SEE_THROUGH_MAIN . '.uk-section-secondary .m{color:rgba(255,255,255,.4)}';

    expect(SeeThroughText::keep($main, ColorRemap::remap($main)['css']))->toBe(SEE_THROUGH_GENERATED . '.uk-section-secondary .m{color:rgba(18, 18, 18, 0.533)}');
});

it('corrects the first rule of a sheet like any other', function () {
    $main = '.uk-section-secondary .m{color:rgba(255,255,255,.4)}' . SEE_THROUGH_MAIN;

    expect(SeeThroughText::keep($main, '.uk-section-secondary .m{color:rgba(18, 18, 18, 0.4)}' . SEE_THROUGH_GENERATED))
        ->toBe('.uk-section-secondary .m{color:rgba(18, 18, 18, 0.533)}' . SEE_THROUGH_GENERATED);
});

it('takes the surface that asks for most when several selectors share one declaration', function (string $selectors) {
    $main = SEE_THROUGH_MAIN . ".k{background:#000}{$selectors}{color:rgba(255,255,255,.4)}";
    $generated = SEE_THROUGH_GENERATED . ".k{background:#ffffff}{$selectors}{color:rgba(18, 18, 18, 0.4)}";

    // Alone, the three ask for 52.7 %, 53.3 % and 51.3 %.
    expect(SeeThroughText::keep($main, $generated))->toBe(SEE_THROUGH_GENERATED . ".k{background:#ffffff}{$selectors}{color:rgba(18, 18, 18, 0.533)}");
})->with([
    'the one that asks for most last' => ['.uk-section-primary .m,.k .m,.uk-section-secondary .m'],
    'first' => ['.uk-section-secondary .m,.uk-section-primary .m,.k .m'],
    'in the middle, with spaces' => ['.k .m , .uk-section-secondary .m , .uk-section-primary .m'],
]);

it('reads a see-through colour in every notation the remap reads', function (string $colour) {
    $main = SEE_THROUGH_MAIN . ".uk-section-secondary .m{color:{$colour}}";

    expect(SeeThroughText::keep($main, SEE_THROUGH_GENERATED . '.uk-section-secondary .m{color:rgba(18, 18, 18, 0.4)}'))
        ->toBe(SEE_THROUGH_GENERATED . '.uk-section-secondary .m{color:rgba(18, 18, 18, 0.533)}');
})->with(['rgba(255,255,255,.4)', 'rgba(255, 255, 255, 0.4)', 'rgb(255 255 255 / 40%)', '#fff6', '#ffffff66', '#FFFFFF66', 'hsla(0,0%,100%,.4)']);

it('leaves alone what is opaque, what is invisible and what the remap did not bring closer to its surface', function (string $was, string $now) {
    $main = SEE_THROUGH_MAIN . ".uk-section-secondary .m{color:{$was}}";
    $generated = SEE_THROUGH_GENERATED . ".uk-section-secondary .m{color:{$now}}";

    expect(SeeThroughText::keep($main, $generated))->toBe($generated);
})->with([
    // On #e9e9ed, #777 has 3.68:1 where white on #242427 had 15.48:1: an opaque colour is the remap's business alone.
    'opaque' => ['#fff', '#777'],
    'opaque, written with an alpha of 1' => ['rgba(255,255,255,1)', 'rgba(119, 119, 119, 0.5)'],
    'invisible' => ['rgba(255,255,255,0)', 'rgba(18, 18, 18, 0)'],
    'as far as before, to the thousandth' => ['rgba(255,255,255,.4)', 'rgba(18, 18, 18, 0.533)'],
    'further than before' => ['rgba(255,255,255,.4)', 'rgba(18, 18, 18, 0.6)'],
    'further than before, in a spelling of its own' => ['rgba(255,255,255,.4)', 'rgba(18,18,18,.6)'],
    'not a colour it can read' => ['var(--muted)', 'var(--muted)'],
    'not a colour it can read in the main sheet' => ['var(--muted)', 'rgba(18, 18, 18, 0.4)'],
    'not a colour it can read in the generated sheet' => ['rgba(255,255,255,.4)', 'var(--muted)'],
    'inherit' => ['inherit', 'inherit'],
]);

it('asks for a thousandth more when the text is a thousandth short', function () {
    $main = SEE_THROUGH_MAIN . '.uk-section-secondary .m{color:rgba(255,255,255,.4)}';

    expect(SeeThroughText::keep($main, SEE_THROUGH_GENERATED . '.uk-section-secondary .m{color:rgba(18, 18, 18, 0.532)}'))
        ->toBe(SEE_THROUGH_GENERATED . '.uk-section-secondary .m{color:rgba(18, 18, 18, 0.533)}');
});

it('makes the text opaque when even that is not as far as before', function () {
    // White at 98 % on black is 20.12:1; #121212 on white is 18.73:1 at most.
    $main = 'html{background:#fff}.k{background:#000}.k .t{color:rgba(255,255,255,.98)}';

    expect(SeeThroughText::keep($main, 'html{background:#121212}.k{background:#ffffff}.k .t{color:rgba(18, 18, 18, 0.98)}'))
        ->toBe('html{background:#121212}.k{background:#ffffff}.k .t{color:#121212}');
});

it('leaves text alone where the sheet does not say what is behind it', function (string $rule, string $mapped) {
    $main = SEE_THROUGH_MAIN . $rule;
    $generated = SEE_THROUGH_GENERATED . $mapped;

    expect(SeeThroughText::keep($main, $generated))->toBe($generated);
})->with([
    'an inverse context on its own' => ['.uk-light .m{color:rgba(255,255,255,.4)}', '.uk-light .m{color:rgba(18, 18, 18, 0.4)}'],
    'a gradient of its own' => [
        '.uk-section-secondary .m{color:rgba(255,255,255,.4);background-image:linear-gradient(#000,#111)}',
        '.uk-section-secondary .m{color:rgba(18, 18, 18, 0.4);background-image:linear-gradient(#ffffff,#ffffff)}',
    ],
    'an image of its own' => [
        '.uk-section-secondary .m{color:rgba(255,255,255,.4);background:url(a.png)}',
        '.uk-section-secondary .m{color:rgba(18, 18, 18, 0.4);background:url(a.png)}',
    ],
]);

it('measures text on a background of its own against that background, and leaves the other colours of the rule alone', function () {
    // White at 10 % over #222 is the grey 56.1; white at 70 % on it is 6.67:1. #121212 at 10 % over #ececec is the grey 214.2, and
    // #121212 on it has 5.84:1 at 70 % and needs 74.3 %.
    $main = 'html{background:#fff;color:#222}.uk-section-secondary{background:#222}'
        . '.uk-section-secondary .uk-button-default{background-color:rgba(255,255,255,.1);color:rgba(255,255,255,.7);border-color:rgba(255,255,255,.4);outline-color:rgba(255,255,255,.4)}';
    $generated = 'html{background:#121212;color:#ececec}.uk-section-secondary{background:#ececec}'
        . '.uk-section-secondary .uk-button-default{background-color:rgba(18, 18, 18, 0.1);color:rgba(18, 18, 18, 0.7);border-color:rgba(18, 18, 18, 0.4);outline-color:rgba(18, 18, 18, 0.4)}';

    expect(SeeThroughText::keep($main, $generated))->toBe(
        'html{background:#121212;color:#ececec}.uk-section-secondary{background:#ececec}'
        . '.uk-section-secondary .uk-button-default{background-color:rgba(18, 18, 18, 0.1);color:rgba(18, 18, 18, 0.743);border-color:rgba(18, 18, 18, 0.4);outline-color:rgba(18, 18, 18, 0.4)}',
    );
});

it('keeps !important, the spelling of the declaration and every other declaration of the rule', function () {
    $main = SEE_THROUGH_MAIN . ".uk-section-secondary .m{margin:0;Color : rgba(255,255,255,.4) !important;\n  -webkit-text-fill-color:rgba(255,255,255,.4);color:rgba(255,255,255,.7)}";
    $generated = SEE_THROUGH_GENERATED . ".uk-section-secondary .m{margin:0;Color : rgba(18, 18, 18, 0.4) !important;\n  -webkit-text-fill-color:rgba(18, 18, 18, 0.4);color:rgba(18, 18, 18, 0.7)}";

    expect(SeeThroughText::keep($main, $generated))->toBe(
        SEE_THROUGH_GENERATED . ".uk-section-secondary .m{margin:0;Color : rgba(18, 18, 18, 0.533) !important;\n  -webkit-text-fill-color:rgba(18, 18, 18, 0.4);color:rgba(18, 18, 18, 0.777)}",
    );
});

it('does not take a data URI or a comment for declarations', function () {
    $uri = 'url("data:image/svg+xml;charset=UTF-8,%3Csvg style=\'color:rgba(255,255,255,.4);fill:%23fff\'%3E%3C/svg%3E")';
    $main = SEE_THROUGH_MAIN . ".uk-section-secondary .m{-webkit-mask-image:{$uri};/* color:rgba(255,255,255,.9); */color:rgba(255,255,255,.4);cursor:url(a;color:b.cur),auto}"
        . '.uk-section-secondary .n{color:/* muted */rgba(255,255,255,.4)}';
    $generated = SEE_THROUGH_GENERATED . ".uk-section-secondary .m{-webkit-mask-image:{$uri};/* color:rgba(18, 18, 18, 0.9); */color:rgba(18, 18, 18, 0.4);cursor:url(a;color:b.cur),auto}"
        . '.uk-section-secondary .n{color:/* muted */rgba(18, 18, 18, 0.4)}';

    expect(SeeThroughText::keep($main, $generated))->toBe(
        SEE_THROUGH_GENERATED . ".uk-section-secondary .m{-webkit-mask-image:{$uri};/* color:rgba(18, 18, 18, 0.9); */color:rgba(18, 18, 18, 0.533);cursor:url(a;color:b.cur),auto}"
        . '.uk-section-secondary .n{color:/* muted */rgba(18, 18, 18, 0.533)}',
    );
});

it('corrects text inside a media query, and not what is only printed or part of an animation or a font', function () {
    $rules = fn(string $colour): string => "@media (min-width:960px){.uk-section-secondary .m{color:{$colour}}}@media print{.uk-section-secondary .m{color:{$colour}}}"
        . "@keyframes k{from{color:{$colour}}to{color:{$colour}}}@font-face{font-family:a;color:{$colour}}@media screen{@media print{.uk-section-secondary .m{color:{$colour}}}}"
        . "/* a comment */ @supports (display:grid){.uk-section-secondary .m{color:{$colour}}}\n /* print */ @media print{.uk-section-secondary .m{color:{$colour}}}";

    expect(SeeThroughText::keep(SEE_THROUGH_MAIN . $rules('rgba(255,255,255,.4)'), SEE_THROUGH_GENERATED . $rules('rgba(18, 18, 18, 0.4)')))->toBe(
        SEE_THROUGH_GENERATED . '@media (min-width:960px){.uk-section-secondary .m{color:rgba(18, 18, 18, 0.533)}}@media print{.uk-section-secondary .m{color:rgba(18, 18, 18, 0.4)}}'
        . '@keyframes k{from{color:rgba(18, 18, 18, 0.4)}to{color:rgba(18, 18, 18, 0.4)}}@font-face{font-family:a;color:rgba(18, 18, 18, 0.4)}'
        . '@media screen{@media print{.uk-section-secondary .m{color:rgba(18, 18, 18, 0.4)}}}'
        . "/* a comment */ @supports (display:grid){.uk-section-secondary .m{color:rgba(18, 18, 18, 0.533)}}\n /* print */ @media print{.uk-section-secondary .m{color:rgba(18, 18, 18, 0.4)}}",
    );
});

it('counts a colour set for the whole page on the page and in every container that inherits it', function (string $containers, string $mapped, string $alpha) {
    // A dark main style. White at 40 % is 3.82:1 on the page (#111), 3.42:1 on #333 and 3.80:1 on #1b1b1b. In the generated
    // light scheme, #111111 at 40 % needs 52.4 % on the page (#fff), 52.4 % on #d3d3d3 and 53.1 % on #f4f4f4.
    $main = 'html{background:#111;color:#eee}.muted{color:rgba(255,255,255,.4)}' . $containers;
    $generated = 'html{background:#ffffff;color:#202020}.muted{color:rgba(17, 17, 17, 0.4)}' . $mapped;

    expect(SeeThroughText::keep($main, $generated))->toBe("html{background:#ffffff;color:#202020}.muted{color:rgba(17, 17, 17, {$alpha})}" . $mapped);
})->with([
    'no container: the page decides' => ['', '', '0.524'],
    'a container that asks for less' => ['.uk-card-default{background:#333}', '.uk-card-default{background:#d3d3d3}', '0.524'],
    'a container that asks for more' => ['.uk-card-default{background:#333}.uk-tile-muted{background:#1b1b1b}', '.uk-card-default{background:#d3d3d3}.uk-tile-muted{background:#f4f4f4}', '0.531'],
    'a container that sets the colour itself' => [
        '.uk-tile-muted{background:#1b1b1b}.uk-tile-muted .muted{color:#fff}', '.uk-tile-muted{background:#f4f4f4}.uk-tile-muted .muted{color:#111111}', '0.524',
    ],
    'containers the two sheets do not both name' => ['.uk-card-default{background:#333}.uk-tile-muted{background:#1b1b1b}', '.uk-card-default{background:#d3d3d3}.uk-tile-muted{background:var(--tile)}', '0.524'],
]);

it('counts a surface only where the text can be read on it in the main style, at 3:1 or more', function (string $selector, string $was, string $now, string $kept) {
    // A light main style and its dark section (#242427 -> #e9e9ed). ".uk-section-secondary .m" names the section; ".a" is a colour
    // for the whole page, which the section inherits: on the page itself it gains.
    $main = SEE_THROUGH_MAIN . "{$selector}{color:{$was}}";

    expect(SeeThroughText::keep($main, SEE_THROUGH_GENERATED . "{$selector}{color:{$now}}"))->toBe(SEE_THROUGH_GENERATED . "{$selector}{color:{$kept}}");
})->with([
    'named, 3.71:1: as far as before' => ['.uk-section-secondary .m', 'rgba(255,255,255,.4)', 'rgba(18, 18, 18, 0.4)', 'rgba(18, 18, 18, 0.533)'],
    'inherited, 3.71:1: as far as before' => ['.a', 'rgba(255,255,255,.4)', 'rgba(18, 18, 18, 0.4)', 'rgba(18, 18, 18, 0.533)'],
    // Counted, each of the next two would ask for 42.6 %.
    'named, 2.70:1' => ['.uk-section-secondary .m', 'rgba(255,255,255,.3)', 'rgba(18, 18, 18, 0.3)', 'rgba(18, 18, 18, 0.3)'],
    'inherited, 2.70:1' => ['.a', 'rgba(255,255,255,.3)', 'rgba(18, 18, 18, 0.3)', 'rgba(18, 18, 18, 0.3)'],
    // Counted, it would ask for 99.3 %: muted text almost opaque on the whole page, to keep a pair of 1.21:1 nobody can read.
    'dark text that the dark section inherits, 1.21:1' => ['.a', 'rgba(0,0,0,.5)', 'rgba(255, 255, 255, 0.5)', 'rgba(255, 255, 255, 0.5)'],
]);

it('gives the generated sheet back as it is when the two sheets do not have the same rules, or hold no text colour', function (string $main, string $generated) {
    expect(SeeThroughText::keep($main, $generated))->toBe($generated);
})->with([
    'a rule more' => [
        SEE_THROUGH_MAIN . '.uk-section-secondary .m{color:rgba(255,255,255,.4)}',
        SEE_THROUGH_GENERATED . '.x{margin:0}.uk-section-secondary .m{color:rgba(18, 18, 18, 0.4)}',
    ],
    'a rule less' => [
        SEE_THROUGH_MAIN . '.x{margin:0}.uk-section-secondary .m{color:rgba(255,255,255,.4)}',
        SEE_THROUGH_GENERATED . '.uk-section-secondary .m{color:rgba(18, 18, 18, 0.4)}',
    ],
    'no text colour' => ['html{background:#fff}.a{background-color:rgba(0,0,0,.4);border-color:rgba(0,0,0,.4)}', 'html{background:#121212}.a{background-color:rgba(255, 255, 255, 0.4);border-color:rgba(255, 255, 255, 0.4)}'],
    'nothing' => ['', ''],
]);

it('leaves readable text at least as far from its surface as in the main style, for every mix of colour, alpha and surface', function (string $page, int $worse, int $raised) {
    $surfaces = ['#000', '#111', '#242427', '#303033', '#1e87f0', '#8b0000', '#ffd700', '#f8f8f8', '#fff'];
    $texts = ['#ffffff', '#000000', '#1e87f0', '#e44e56', '#ffd700'];
    $main = "html{background:{$page}}";
    foreach ($surfaces as $i => $surface) {
        $main .= ".s{$i}{background:{$surface}}";
        foreach ($texts as $j => $text) {
            foreach ([1, 3, 5, 7, 9] as $tenths) {
                $main .= ".s{$i} .t{$j}a{$tenths}{color:rgba(" . implode(',', array_map(hexdec(...), str_split(substr($text, 1), 2))) . ",.{$tenths})}";
            }
        }
    }
    $generated = ColorRemap::remap($main)['css'];
    $kept = SeeThroughText::keep($main, $generated);
    $pairs = fn(string $css): array => array_column(ContrastReport::report($css)['pairs'], null, 'selector');
    [$was, $plain, $now] = [$pairs($main), $pairs($generated), $pairs($kept)];

    $count = ['pairs' => 0, 'readable' => 0, 'worse without the pass' => 0, 'under 4.5:1 without the pass' => 0, 'raised' => 0];
    $wrong = [];
    foreach ($was as $selector => $pair) {
        $count['pairs']++;
        preg_match('/' . preg_quote($selector, '/') . '\\{color:([^}]*)\\}/', $kept, $colour);
        if ($pair['ratio'] < 3.0) {
            // Not readable in the main style: as the remap wrote it.
            if ($now[$selector] !== $plain[$selector]) {
                $wrong[] = $selector;
            }

            continue;
        }
        $count['readable']++;
        $count['worse without the pass'] += (int) ($plain[$selector]['ratio'] < $pair['ratio']);
        $count['under 4.5:1 without the pass'] += (int) ($pair['pass'] && !$plain[$selector]['pass']);
        $count['raised'] += (int) ($now[$selector]['ratio'] > $plain[$selector]['ratio']);
        // As far as before, or opaque where even that is not as far (the remap's own limit, as for an opaque colour).
        if (($now[$selector]['ratio'] < $pair['ratio'] && !str_starts_with($colour[1], '#')) || ($pair['pass'] && !$now[$selector]['pass'])) {
            $wrong[] = $selector;
        }
    }

    expect($wrong)->toBe([])
        ->and($count)->toBe(['pairs' => 225, 'readable' => 56, 'worse without the pass' => $worse, 'under 4.5:1 without the pass' => 7, 'raised' => $raised]);
    // On the dark page one text more is raised than the contrast check calls worse: it is closer only as a screen shows it.
})->with(['a light page' => ['#fff', 45, 45], 'a dark page' => ['#111', 43, 44]]);

it('leaves the reference sheets of the remap as they are', function (string $name) {
    $dir = dirname(__DIR__) . '/fixtures';
    [$main, $expected] = [(string) file_get_contents("{$dir}/{$name}.css"), (string) file_get_contents("{$dir}/{$name}.expected.css")];

    expect(SeeThroughText::keep($main, $expected))->toBe($expected);
})->with(['remap-light', 'remap-dark']);
