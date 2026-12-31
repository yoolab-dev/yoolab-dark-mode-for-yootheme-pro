<?php

declare(strict_types=1);

use DarkMode\ColorRemap;

// The colour maths of the generated scheme, against values worked out apart from this code: the notations CSS allows, the
// WCAG luminance and OKLCH of known colours (as published for the sRGB primaries), and what is written back.

describe('reading a colour', function () {
    it('reads every notation CSS allows', function (string $token, array $rgba) {
        $read = ColorRemap::parse($token);

        expect($read)->toHaveCount(4);
        foreach ($rgba as $i => $value) {
            expect($read[$i])->toBeFloat()->toEqualWithDelta($value, 1e-9);
        }
    })->with([
        'white' => ['white', [255, 255, 255, 1]],
        'black' => ['black', [0, 0, 0, 1]],
        'a name in capitals, spaces around' => [" White\n", [255, 255, 255, 1]],
        'three digits' => ['#abc', [170, 187, 204, 1]],
        'four digits' => ['#abcd', [170, 187, 204, 221 / 255]],
        'six digits' => ['#1a2b3c', [26, 43, 60, 1]],
        'six digits in capitals' => ['#ABCDEF', [171, 205, 239, 1]],
        'eight digits' => ['#11223380', [17, 34, 51, 128 / 255]],
        'rgb with commas' => ['rgb(10, 20, 30)', [10, 20, 30, 1]],
        'rgb with spaces inside the brackets' => ['rgb( 10 , 20 , 30 )', [10, 20, 30, 1]],
        'rgb with a slash and a percentage' => ['rgb(10 20 30 / 50%)', [10, 20, 30, 0.5]],
        'rgba with a fraction' => ['rgba(10,20,30,.25)', [10, 20, 30, 0.25]],
        'rgb in percentages' => ['rgb(50%, 0%, 100%)', [127.5, 0, 255, 1]],
        'rgb out of range' => ['rgb(300, -5, 30)', [255, 0, 30, 1]],
        'alpha above one' => ['rgba(10,20,30,2)', [10, 20, 30, 1]],
        'alpha below zero' => ['rgba(10,20,30,-1)', [10, 20, 30, 0]],
        'alpha as a percentage above one hundred' => ['rgba(10,20,30,150%)', [10, 20, 30, 1]],
        'hsl red' => ['hsl(0, 100%, 50%)', [255, 0, 0, 1]],
        'hsl green' => ['hsl(120, 100%, 50%)', [0, 255, 0, 1]],
        'hsl blue' => ['hsl(240, 100%, 50%)', [0, 0, 255, 1]],
        'hsl with spaces inside the brackets' => ['hsl( 30 , 100% , 50% )', [255, 127.5, 0, 1]],
        'hsl in degrees, with a slash' => ['hsl(210deg 50% 40% / 0.5)', [51, 102, 153, 0.5]],
        'hsla, saturation out of range' => ['hsla(0, 150%, 50%, 0.3)', [255, 0, 0, 0.3]],
        'hsl, lightness out of range' => ['hsl(0, 100%, 150%)', [255, 255, 255, 1]],
    ]);

    it('leaves alone what is not a colour it can work out', function (string $token) {
        expect(ColorRemap::parse($token))->toBeNull();
    })->with([
        'five digits' => ['#12345'], 'seven digits' => ['#1234567'], 'two digits' => ['#12'], 'not hexadecimal' => ['#ggg'],
        'rgb with two numbers' => ['rgb(10, 20)'], 'rgb with a name' => ['rgb(1, 2, x)'], 'rgb with a variable' => ['rgb(var(--c), 2, 3)'],
        'hsl with two numbers' => ['hsl(0, 100%)'], 'hsl with a name' => ['hsl(x, 1%, 1%)'], 'hsl with a variable in last place' => ['hsl(1, 1%, var(--l))'],
        'another name' => ['red'], 'a name within a word' => ['whitesmoke'], 'nothing' => [''],
    ]);
});

describe('writing a colour', function () {
    it('writes an opaque colour as six digits and a translucent one as rgba()', function (array $rgba, string $written) {
        expect(ColorRemap::format($rgba))->toBe($written);
    })->with([
        'white' => [[255.0, 255.0, 255.0, 1.0], '#ffffff'],
        'rounded to whole numbers' => [[26.4, 43.5, 59.6, 1.0], '#1a2c3c'],
        'small numbers keep two digits' => [[1.0, 2.0, 3.0, 1.0], '#010203'],
        'out of range' => [[300.0, -5.0, 0.0, 1.0], '#ff0000'],
        'alpha above one counts as opaque' => [[10.0, 20.0, 30.0, 1.2], '#0a141e'],
        'translucent' => [[10.0, 20.0, 30.0, 0.5], 'rgba(10, 20, 30, 0.5)'],
        'translucent, out of range' => [[255.6, -0.4, 300.0, 0.25], 'rgba(255, 0, 255, 0.25)'],
        'alpha to three places' => [[0.0, 0.0, 0.0, 0.12345], 'rgba(0, 0, 0, 0.123)'],
        'alpha rounded up' => [[0.0, 0.0, 0.0, 0.3336], 'rgba(0, 0, 0, 0.334)'],
        'fully transparent' => [[0.0, 0.0, 0.0, 0.0], 'rgba(0, 0, 0, 0)'],
    ]);
});

describe('luminance and OKLCH', function () {
    it('gives the WCAG luminance of known colours', function (array $rgb, float $luminance) {
        expect(ColorRemap::luminance([...$rgb, 1.0]))->toEqualWithDelta($luminance, 5e-8);
    })->with([
        'white' => [[255.0, 255.0, 255.0], 1.0],
        'black' => [[0.0, 0.0, 0.0], 0.0],
        'red' => [[255.0, 0.0, 0.0], 0.2126],
        'green' => [[0.0, 255.0, 0.0], 0.7152],
        'blue' => [[0.0, 0.0, 255.0], 0.0722],
        'mid grey' => [[128.0, 128.0, 128.0], 0.2158605],
        'orange' => [[255.0, 136.0, 0.0], 0.3886832],
        'the last value on the straight part of the curve' => [[10.0, 10.0, 10.0], 0.0030353],
        'the first value on the curved part' => [[11.0, 11.0, 11.0], 0.0033465],
    ]);

    it('gives the OKLCH of known colours and keeps the alpha', function (array $rgb, float $l, float $c, ?float $h) {
        [$L, $C, $H, $a] = ColorRemap::toOklch([...$rgb, 0.4]);

        expect($L)->toEqualWithDelta($l, 1e-6)->and($C)->toEqualWithDelta($c, 1e-6)->and($a)->toBe(0.4);
        if ($h !== null) {
            expect($H)->toEqualWithDelta($h, 1e-4);
        }
    })->with([
        'red' => [[255.0, 0.0, 0.0], 0.627955, 0.257683, 29.2339],
        'green' => [[0.0, 255.0, 0.0], 0.866440, 0.294827, 142.4953],
        'blue' => [[0.0, 0.0, 255.0], 0.452014, 0.313214, -95.9480],
        'orange' => [[255.0, 136.0, 0.0], 0.744202, 0.181171, 56.4585],
        'navy' => [[30.0, 60.0, 120.0], 0.368823, 0.108823, -97.5979],
        'white, which has no hue' => [[255.0, 255.0, 255.0], 1.0, 0.0, null],
        'mid grey, which has no hue' => [[128.0, 128.0, 128.0], 0.599871, 0.0, null],
        'black' => [[0.0, 0.0, 0.0], 0.0, 0.0, null],
    ]);

    it('comes back from OKLCH to the colour it started from', function (array $rgb) {
        $back = ColorRemap::fromOklch(ColorRemap::toOklch([...$rgb, 0.7]));

        expect($back[0])->toEqualWithDelta($rgb[0], 0.02)
            ->and($back[1])->toEqualWithDelta($rgb[1], 0.02)
            ->and($back[2])->toEqualWithDelta($rgb[2], 0.02)
            ->and($back[3])->toBe(0.7);
    })->with([
        'red' => [[255.0, 0.0, 0.0]], 'green' => [[0.0, 255.0, 0.0]], 'blue' => [[0.0, 0.0, 255.0]], 'yellow' => [[255.0, 255.0, 0.0]],
        'cyan' => [[0.0, 255.0, 255.0]], 'magenta' => [[255.0, 0.0, 255.0]], 'orange' => [[255.0, 136.0, 0.0]], 'navy' => [[30.0, 60.0, 120.0]],
        'white' => [[255.0, 255.0, 255.0]], 'mid grey' => [[128.0, 128.0, 128.0]], 'near black' => [[3.0, 2.0, 1.0]], 'black' => [[0.0, 0.0, 0.0]],
    ]);

    it('brings a colour no screen can show back into range, keeping its hue and lightness', function () {
        $shown = ColorRemap::fromOklch([0.6, 0.4, 29.2339, 1.0]); // red's hue, far more chroma than sRGB has
        [$l, $c, $h] = ColorRemap::toOklch($shown);

        foreach ([0, 1, 2] as $i) {
            expect($shown[$i])->toBeGreaterThanOrEqual(-0.2)->toBeLessThanOrEqual(255.2);
        }
        expect($l)->toEqualWithDelta(0.6, 0.002)
            ->and($h)->toEqualWithDelta(29.2339, 0.5)
            ->and($c)->toBeLessThan(0.4)->toBeGreaterThan(0.2); // as much chroma as fits: red at this lightness has about 0.246
    });
});

describe('remapping a sheet', function () {
    it('turns a light page dark and a dark page light, around a page luminance of 0.18', function (string $background, bool $light) {
        expect(ColorRemap::isLight("html{background:{$background}}"))->toBe($light);
    })->with([
        'white' => ['#fff', true], 'black' => ['#000', false], 'just above (#777 is 0.184)' => ['#777777', true], 'just below (#757575 is 0.178)' => ['#757575', false],
    ]);

    it('takes the page background from the html rule, and white when there is none it can read', function (string $css, bool $light) {
        expect(ColorRemap::isLight($css))->toBe($light);
    })->with([
        'background-color' => ['html{background-color:#111}', false],
        'spaces and line breaks' => ["html {\n  color: #fff;\n  background :  #111 ;\n}", false],
        'after another rule' => ['body{background:#fff}html{background:#111}', false],
        'the last html rule that has one' => ['html{background:#111}body{margin:0}html{background:#fff}body{margin:0}html{color:#222}', true],
        'the last one, the other way round' => ['html{background:#fff}body{margin:0}html{background:#111}', false],
        'an html rule right after another html rule' => ['html{color:#fff}html{background:#111}', false],
        'three html rules in a row' => ['html{background:#111}html{background:#fff}html{background:#111}', false],
        'a comment is not a rule' => ['/* html{background:#111} */html{background:#fff}', true],
        'another element whose name ends the same' => ['.xhtml{background:#111}', true],
        'no html rule' => ['body{background:#111}', true],
        'a variable' => ['html{background:var(--page)}', true],
        'nothing' => ['', true],
    ]);

    it('maps the page background of a light sheet to the dark surface, and back', function () {
        $dark = ColorRemap::remap('html{background:#fff;color:#000}');
        $light = ColorRemap::remap('html{background:#000;color:#fff}');

        expect($dark['css'])->toBe('html{background:#121212;color:#ffffff}')
            ->and($dark['stats'])->toBe(['colors' => 2, 'changed' => 2, 'kept' => 0])
            ->and($light['css'])->toBe('html{background:#ffffff;color:#000000}');
    });

    it('gives each grey the same contrast against the new page as it had against the old one', function () {
        // Worked out apart from this code: ratio = (L1 + 0.05) / (L2 + 0.05) against a white page (L = 1) and against the dark
        // surface (L = 0.18 cubed), then the grey of that luminance. A sheet that names no page background counts as white.
        expect(ColorRemap::remap('.a{color:#000}.b{color:#222}.c{color:#666}.d{color:#767676}.e{color:#999}.f{color:#ccc}.g{color:#eee}.h{color:#fff}')['css'])
            ->toBe('.a{color:#ffffff}.b{color:#ececec}.c{color:#8e8e8e}.d{color:#7d7d7d}.e{color:#5d5d5d}.f{color:#383838}.g{color:#202020}.h{color:#121212}')
            ->and(ColorRemap::remap("html{\n  background : #000 ;\n}.a{color:#000}.b{color:#222}.c{color:#666}.e{color:#999}.f{color:#ccc}.h{color:#fff}")['css'])
            ->toBe("html{\n  background : #ffffff ;\n}.a{color:#ffffff}.b{color:#e0e0e0}.c{color:#868686}.e{color:#565656}.f{color:#313131}.h{color:#000000}");
    });

    it('keeps a dark translucent shadow and counts it, but remaps an opaque or a light one', function () {
        $out = ColorRemap::remap('html{background:#fff}.a{box-shadow:0 1px 2px rgba(0,0,0,.2), 0 0 1px #000, 0 0 3px rgba(255,255,255,.5);text-shadow:0 1px rgba(20,20,20,.5);-webkit-box-shadow:0 0 1px rgba(0,0,0,.1);filter:drop-shadow(0 0 2px rgba(0,0,0,.3));color:rgba(0,0,0,.2)}');

        expect($out['css'])
            ->toContain('box-shadow:0 1px 2px rgba(0,0,0,.2), 0 0 1px #ffffff, 0 0 3px rgba(18, 18, 18, 0.5);')
            ->toContain('text-shadow:0 1px rgba(20,20,20,.5);')
            ->toContain('-webkit-box-shadow:0 0 1px rgba(0,0,0,.1);')
            ->toContain('filter:drop-shadow(0 0 2px rgba(0,0,0,.3));')
            ->toContain('color:rgba(255, 255, 255, 0.2)}')
            ->and($out['stats'])->toBe(['colors' => 8, 'changed' => 4, 'kept' => 4]);
    });

    it('keeps a shadow darker than a lightness of 0.35 and remaps a lighter one', function () {
        // OKLCH lightness: #333 is 0.321, #3d3d3d is 0.361.
        $out = ColorRemap::remap('html{background:#fff}.a{box-shadow:0 0 1px rgba(51,51,51,.5), 0 0 1px rgba(61,61,61,.5)}')['css'];

        expect($out)->toContain('rgba(51,51,51,.5), 0 0 1px rgba(')->not->toContain('rgba(61,61,61,.5)');
    });
});
