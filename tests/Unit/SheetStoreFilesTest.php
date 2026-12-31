<?php

declare(strict_types=1);

require_once __DIR__ . '/../Support/temp-dir.php';

use DarkMode\InvalidSheet;
use DarkMode\Scheme;
use DarkMode\SheetStore;
use DarkMode\State;

// The files of the store: their names, the right-to-left twin, what is checked before anything is written, and what removal leaves.

const STORE_SHEET = "/* YOOtheme Pro v5.0.60 compiled on 2026-12-10T00:00:00+00:00 */\nhtml{background:#fff}";

/** Rules both styles share: without them a colour diff is not smaller than the sheet, and buildDiff refuses that. */
function storeShared(): string
{
    $css = '';
    for ($i = 0; $i < 200; ++$i) {
        $css .= ".uk-shared-{$i}{margin:{$i}px;display:block}";
    }

    return $css;
}

/**
 * A main sheet and an alternate one in which $count colour pairs are harder to read.
 *
 * @return array{0: string, 1: string}
 */
function manyPairs(int $count): array
{
    [$main, $alt] = [STORE_SHEET, STORE_SHEET];
    for ($i = 0; $i < $count; ++$i) {
        $main .= ".t{$i}{color:#000;background:#fff}";
        $alt .= sprintf('.t%d{color:#%2$02x%2$02x%2$02x;background:#111}', $i, 0x20 + $i);
    }

    return [$main, $alt];
}

/** The names of the files in a folder, sorted. */
function filesIn(string $dir): array
{
    $names = array_values(array_diff((array) scandir($dir), ['.', '..']));
    sort($names);

    return $names;
}

beforeEach(function () {
    $this->dir = tempDir();
    $this->files = $this->dir . '/uploads/darkmode';
    $this->store = new SheetStore($this->dir . '/css', $this->files, 'https://example.test/uploads/darkmode/', '/css');
    $this->main = STORE_SHEET . storeShared();
    $this->dark = STORE_SHEET . 'html{background:#111}' . storeShared();
    file_put_contents($this->dir . '/css/theme.7.css', $this->main);
    file_put_contents($this->dir . '/css/theme.7.rtl.css', $this->main . 'html{direction:rtl}');
});
afterEach(fn() => removeDir($this->dir));

it('names each file after the theme, the kind and the direction', function () {
    expect($this->store->basePath(7))->toBe($this->dir . '/css/theme.7.css')
        ->and($this->store->basePath(7, true))->toBe($this->dir . '/css/theme.7.rtl.css')
        ->and($this->store->altPath(7))->toBe($this->files . '/theme.7.alt.css')
        ->and($this->store->altPath(7, true))->toBe($this->files . '/theme.7.alt.rtl.css')
        ->and($this->store->diffPath(7))->toBe($this->files . '/theme.7.alt.diff.css')
        ->and($this->store->diffPath(7, true))->toBe($this->files . '/theme.7.alt.diff.rtl.css')
        ->and($this->store->altUrl(7))->toBe('https://example.test/uploads/darkmode/theme.7.alt.css')
        ->and($this->store->altUrl(7, true))->toBe('https://example.test/uploads/darkmode/theme.7.alt.rtl.css');
});

it('writes exactly the files of one capture, in a folder others can read but not write', function () {
    $before = umask(0o022);
    try {
        $state = $this->store->captureCompiled(7, Scheme::Light, 'Dark', $this->dark, $this->dark . 'html{direction:rtl}', new DateTimeImmutable());
    } finally {
        umask($before);
    }

    expect(filesIn($this->files))->toBe(['theme.7.alt.css', 'theme.7.alt.rtl.css'])
        ->and(fileperms($this->files) & 0o777)->toBe(0o755)
        ->and(filesIn($this->dir))->toBe(['css', 'uploads'])
        ->and(filesIn($this->dir . '/css'))->toBe(['theme.7.css', 'theme.7.rtl.css'])
        ->and($this->store->sheetUrl($state))->toStartWith('https://example.test/uploads/darkmode/theme.7.alt.css')
        ->and($this->store->sheetUrl($state, true))->toStartWith('https://example.test/uploads/darkmode/theme.7.alt.rtl.css');
});

it('checks the right-to-left sheet as strictly as the other one, before it writes either', function (string $rtl, string $message) {
    expect(fn() => $this->store->captureCompiled(7, Scheme::Light, 'Dark', $this->dark, $rtl, new DateTimeImmutable()))
        ->toThrow(InvalidSheet::class, $message)
        ->and(is_dir($this->files))->toBeFalse();
})->with([
    'no header' => ['html{direction:rtl}', 'header comment missing'],
    'markup' => [STORE_SHEET . '</style>', 'markup'],
    'fonts from Google' => [STORE_SHEET . '@import url(https://fonts.googleapis.com/css2?family=Inter);', 'Google Fonts'],
]);

it('counts a scheme with a right-to-left sheet as present only while both files are there', function () {
    $state = $this->store->captureCompiled(7, Scheme::Light, 'Dark', $this->dark, $this->dark . 'html{direction:rtl}', new DateTimeImmutable());
    expect($this->store->has($state))->toBeTrue();

    unlink($this->store->altPath(7, true));
    expect($this->store->has($state))->toBeFalse();

    $this->store->captureCompiled(7, Scheme::Light, 'Dark', $this->dark, $this->dark . 'html{direction:rtl}', new DateTimeImmutable());
    unlink($this->store->altPath(7));
    expect($this->store->has($state))->toBeFalse();
});

it('removes every file of a scheme, the colour diffs and the right-to-left twins too', function () {
    $state = $this->store->buildDiff($this->store->captureCompiled(7, Scheme::Light, 'Dark', $this->dark, $this->dark . 'html{direction:rtl}', new DateTimeImmutable()));
    expect(filesIn($this->files))->toBe(['theme.7.alt.css', 'theme.7.alt.diff.css', 'theme.7.alt.diff.rtl.css', 'theme.7.alt.rtl.css'])
        ->and($state->lightweight)->toBeTrue();

    $this->store->clear(7);

    expect(filesIn($this->files))->toBe([])->and($this->store->has($state))->toBeFalse();
});

it('drops the colour diffs of the capture before, the right-to-left one too', function () {
    $this->store->buildDiff($this->store->captureCompiled(7, Scheme::Light, 'Dark', $this->dark, $this->dark . 'html{direction:rtl}', new DateTimeImmutable()));
    $this->store->captureCompiled(7, Scheme::Light, 'Darker', $this->dark . 'a{color:#eee}', null, new DateTimeImmutable());

    expect(filesIn($this->files))->toBe(['theme.7.alt.css']);
});

it('builds no colour diff against a main style that is not a YOOtheme sheet', function () {
    $state = $this->store->captureCompiled(7, Scheme::Light, 'Dark', $this->dark, null, new DateTimeImmutable());
    file_put_contents($this->dir . '/css/theme.7.css', 'html{background:#fff}' . storeShared());

    expect(fn() => $this->store->buildDiff($state))->toThrow(InvalidSheet::class, 'header comment missing')
        ->and(filesIn($this->files))->toBe(['theme.7.alt.css']);
});

describe('a contrast check while the main style is still the captured one', function () {
    it('is refused when both files are the same, whatever the stored hash says', function () {
        $this->store->captureCompiled(7, Scheme::Light, 'Dark', $this->main, null, new DateTimeImmutable());
        $state = new State(Scheme::Light, 7, 'Dark', '2026-12-10T12:00:00+00:00', hash('sha256', 'something else'), hash('sha256', 'the base'), false);

        expect((string) file_get_contents($this->store->altPath(7)))->toBe($this->main)
            ->and($state->isSameAsBase(hash('sha256', $this->main)))->toBeFalse()
            ->and(fn() => $this->store->contrast($state))->toThrow(InvalidSheet::class, 'still the captured one');
    });

    it('is refused when the stored hash is the main style\'s, though the copy differs by its rewritten addresses', function () {
        $main = $this->main . '@font-face{src:url(../fonts/a.woff2)}';
        file_put_contents($this->dir . '/css/theme.7.css', $main);
        $state = $this->store->capture(7, Scheme::Light, 'Dark', new DateTimeImmutable());

        expect((string) file_get_contents($this->store->altPath(7)))->not->toBe($main)
            ->and(fn() => $this->store->contrast($state))->toThrow(InvalidSheet::class, 'still the captured one');
    });

    it('answers at most twenty groups unless asked otherwise, and counts them all', function () {
        [$main, $alt] = manyPairs(25);
        file_put_contents($this->dir . '/css/theme.7.css', $main);
        $state = $this->store->captureCompiled(7, Scheme::Light, 'Dark', $alt, null, new DateTimeImmutable());

        expect($this->store->contrast($state)['groups'])->toHaveCount(20)
            ->and($this->store->contrast($state)['total'])->toBe(25)
            ->and($this->store->contrast($state, 1000)['groups'])->toHaveCount(25);
    });
});
