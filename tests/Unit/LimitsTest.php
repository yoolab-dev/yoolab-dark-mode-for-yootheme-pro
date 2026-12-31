<?php

declare(strict_types=1);

use DarkMode\CssUrls;
use DarkMode\InvalidSheet;
use DarkMode\Scheme;
use DarkMode\SheetValidator;
use DarkMode\State;
use DarkMode\Typed;

// The exact limits and fallbacks of the small parts every other class leans on. One step to either side of each is checked.

const LIMITS_SHEET = "/* YOOtheme Pro v5.0.60 compiled on 2026-12-10T00:00:00+00:00 */\nhtml{background:#fff}";

describe('SheetValidator limits', function () {
    it('takes a sheet of exactly two mebibytes and refuses one byte more', function () {
        $largest = LIMITS_SHEET . str_repeat(' ', SheetValidator::MAX_BYTES - strlen(LIMITS_SHEET));

        expect(SheetValidator::MAX_BYTES)->toBe(2097152)->and(strlen($largest))->toBe(2097152);
        SheetValidator::validate($largest);
        SheetValidator::validatePosted(str_repeat('a', SheetValidator::MAX_BYTES));
        expect(fn() => SheetValidator::validate($largest . ' '))->toThrow(InvalidSheet::class, 'The stylesheet is larger than 2097152 bytes.')
            ->and(fn() => SheetValidator::validatePosted(str_repeat('a', SheetValidator::MAX_BYTES + 1)))->toThrow(InvalidSheet::class, 'The stylesheet is larger than 2097152 bytes.');
    });

    it('wants the header of a file on disk at its very first byte', function () {
        expect(fn() => SheetValidator::validate("\n" . LIMITS_SHEET))->toThrow(InvalidSheet::class, 'header comment missing');
    });

    it('refuses a posted sheet that hides a header behind white space', function () {
        expect(fn() => SheetValidator::validatePosted(" \n\t" . LIMITS_SHEET))->toThrow(InvalidSheet::class, 'compiled-file header');
    });

    it('takes a posted sheet that only names the header further down', function () {
        SheetValidator::validatePosted('a{color:red}' . LIMITS_SHEET);
        expect(true)->toBeTrue();
    });
});

describe('Typed', function () {
    it('reads a number, and counts anything else as 0', function (mixed $value, int $expected) {
        expect(Typed::int($value))->toBe($expected);
    })->with([
        'int' => [7, 7], 'numeric text' => ['42', 42], 'float' => [4.9, 4], 'negative' => ['-3', -3],
        'text' => ['abc', 0], 'empty' => ['', 0], 'null' => [null, 0], 'array' => [[5], 0], 'true' => [true, 0],
    ]);

    it('reads text, and counts anything else as empty', function (mixed $value, string $expected) {
        expect(Typed::string($value))->toBe($expected);
    })->with([
        'text' => ['abc', 'abc'], 'int' => [5, '5'], 'float' => [1.5, '1.5'], 'true' => [true, '1'],
        'an object that can be text' => [new class {
            public function __toString(): string
            {
                return 'from an object';
            }
        }, 'from an object'],
        'any other object' => [new stdClass(), ''], 'array' => [['a'], ''], 'null' => [null, ''],
    ]);

    it('reads a map from an array or an object, and counts anything else as empty', function () {
        expect(Typed::map((object) ['id' => 3, 'title' => 'Fuse']))->toBe(['id' => 3, 'title' => 'Fuse'])
            ->and(Typed::map(['a' => 1]))->toBe(['a' => 1])
            ->and(Typed::map('text'))->toBe([])
            ->and(Typed::map(null))->toBe([]);
    });
});

describe('State limits', function () {
    it('versions the full sheet by its own hash and the colour diff by both hashes, in that order', function () {
        [$alt, $base] = [hash('sha256', 'alt'), hash('sha256', 'base')];
        $full = new State(Scheme::Light, 1, 'Dark', '2026-12-10T12:00:00+00:00', $alt, $base, false);

        expect($full->version())->toBe(substr($alt, 0, 8))
            ->and($full->with(lightweight: true)->version())->toBe(substr(hash('sha256', $alt . $base), 0, 8))
            ->and(strlen($full->with(lightweight: true)->version()))->toBe(8);
    });

    it('stores every field under its own name', function () {
        $state = new State(Scheme::Dark, 9, 'Night', '2026-12-10T12:00:00+00:00', str_repeat('a', 64), str_repeat('b', 64), true, true, 3);

        expect($state->toArray())->toBe([
            'base' => 'dark', 'theme_id' => 9, 'style' => 'Night', 'captured_at' => '2026-12-10T12:00:00+00:00',
            'alt_hash' => str_repeat('a', 64), 'base_hash_at_capture' => str_repeat('b', 64), 'has_rtl' => true, 'lightweight' => true,
            'generation' => 3,
        ]);
    });

    it('reads a stored option with fields missing or of the wrong type as empty and off', function (array $extra, string $style, string $capturedAt, bool $rtl, bool $lightweight) {
        $state = State::fromArray($extra + ['theme_id' => 1, 'alt_hash' => str_repeat('a', 64), 'base_hash_at_capture' => str_repeat('b', 64)]);

        expect($state)->not->toBeNull()
            ->and($state->style)->toBe($style)
            ->and($state->capturedAt)->toBe($capturedAt)
            ->and($state->hasRtl)->toBe($rtl)
            ->and($state->lightweight)->toBe($lightweight)
            ->and($state->base)->toBe(Scheme::Light);
    })->with([
        'nothing more' => [[], '', '', false, false],
        'wrong types' => [['style' => 5, 'captured_at' => ['x'], 'has_rtl' => 1, 'lightweight' => 'yes'], '', '', false, false],
        'all there' => [['style' => 'Night', 'captured_at' => '2026', 'has_rtl' => true, 'lightweight' => true], 'Night', '2026', true, true],
    ]);
});

describe('CssUrls limits', function () {
    it('leaves an empty url() as it is', function () {
        expect(CssUrls::absolutize('a{background:url()}b{background:url("")}c{background:url(x.png)}', '/css'))
            ->toBe('a{background:url()}b{background:url("")}c{background:url(/css/x.png)}');
    });

    it('rewrites every reference, however many there are', function () {
        expect(CssUrls::absolutize(str_repeat('a{background:url(x.png)}', 3), '/css'))->toBe(str_repeat('a{background:url(/css/x.png)}', 3));
    });
});
