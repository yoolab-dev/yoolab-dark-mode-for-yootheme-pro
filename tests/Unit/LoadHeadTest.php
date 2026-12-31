<?php

declare(strict_types=1);

require_once __DIR__ . '/../Support/header-doubles.php';
require_once __DIR__ . '/../Support/capture-doubles.php';
require_once __DIR__ . '/../Support/temp-dir.php';

use DarkMode\Listener\LoadHead;
use DarkMode\Scheme;
use DarkMode\SheetStore;
use DarkMode\Tests\RecordingPlatform;
use YOOtheme\Config;
use YOOtheme\Metadata;
use YOOtheme\View\MetadataObject;

const HEAD_SHEET = "/* YOOtheme Pro v5.0.60 compiled on 2026-12-10T00:00:00+00:00 */\nhtml{background:#fff}";

/** The metadata after the listener ran: YOOtheme has registered its own sheet before, as on a real page. */
function head(RecordingPlatform $platform, array $config = [], bool $themeSheet = true): Metadata
{
    $metadata = new Metadata();
    if ($themeSheet) {
        $metadata->objects['style:theme'] = new MetadataObject(['href' => '/css/theme.1.css', 'version' => 'abc']);
    }
    (new LoadHead(new Config($config + ['theme.id' => 1]), $metadata, $platform))->handle();

    return $metadata;
}

beforeEach(function () {
    $this->dir = tempDir();
    $this->store = new SheetStore($this->dir . '/css', $this->dir . '/store', 'https://example.test/store/', '/css');
    file_put_contents($this->dir . '/css/theme.1.css', HEAD_SHEET);
    file_put_contents($this->dir . '/css/theme.1.rtl.css', HEAD_SHEET . 'html{direction:rtl}');
    $this->platform = new RecordingPlatform($this->store);
    $this->platform->state = $this->store->captureCompiled(1, Scheme::Light, 'Dark', HEAD_SHEET . 'html{background:#111}', HEAD_SHEET . 'html{background:#111;direction:rtl}', new DateTimeImmutable());
});
afterEach(fn() => removeDir($this->dir));

it('pairs YOOtheme\'s sheet with the alternate one and adds the script that picks, before anything is painted', function () {
    $set = head($this->platform)->set;

    expect(array_keys($set))->toBe(['style:theme', 'style:darkmode-alt', 'script:darkmode-head', 'style:darkmode-logo'])
        ->and($set['style:theme'])->toBe(['id' => 'darkmode-base', 'media' => '(prefers-color-scheme: light)', 'data-scheme' => 'light', 'href' => '/css/theme.1.css', 'version' => 'abc'])
        ->and($set['style:darkmode-alt']['href'])->toBe($this->store->sheetUrl($this->platform->state, false))
        ->and($set['style:darkmode-alt']['href'])->not->toContain('rtl')
        ->and($set['style:darkmode-alt']['version'])->toBe($this->platform->state->version())
        ->and($set['style:darkmode-alt'])->not->toHaveKey('data-mode')
        ->and($set['script:darkmode-head'])->toContain('darkmode')->not->toContain('/*')
        ->and($set['style:darkmode-logo']['href'])->toBe(dirname(__DIR__, 2) . '/modules/darkmode/assets/logo.css')
        ->and(is_file($set['style:darkmode-logo']['href']))->toBeTrue()
        ->and($set['style:darkmode-logo']['version'])->toBe(hash_file('crc32b', $set['style:darkmode-logo']['href']));
});

it('serves the right-to-left sheet only on a right-to-left page that has one', function (array $config, bool $captured, bool $expected) {
    if (!$captured) {
        $this->platform->state = $this->store->captureCompiled(1, Scheme::Light, 'Dark', HEAD_SHEET . 'html{background:#111}', null, new DateTimeImmutable());
    }
    $href = head($this->platform, $config)->set['style:darkmode-alt']['href'];

    expect($href)->toBe($this->store->sheetUrl($this->platform->state, $expected))
        ->and(str_contains($href, 'rtl'))->toBe($expected);
})->with([
    'right-to-left page, sheet captured' => [['~theme.direction' => 'rtl'], true, true],
    'right-to-left page, no such sheet' => [['~theme.direction' => 'rtl'], false, false],
    'left-to-right page' => [['~theme.direction' => 'ltr'], true, false],
]);

it('says when the colour diff is served instead of the whole sheet', function () {
    $css = '';
    for ($i = 0; $i < 200; ++$i) {
        $css .= ".uk-shared-{$i}{margin:{$i}px;display:block}";
    }
    file_put_contents($this->dir . '/css/theme.1.css', HEAD_SHEET . $css);
    $this->platform->state = $this->store->buildDiff($this->store->captureCompiled(1, Scheme::Light, 'Dark', HEAD_SHEET . 'html{background:#111}' . $css, null, new DateTimeImmutable()));
    $set = head($this->platform)->set;

    expect($this->store->usesDiff($this->platform->state))->toBeTrue()
        ->and($set['style:darkmode-alt']['data-mode'])->toBe('diff')
        ->and($set['style:theme']['media'])->toBe('all');
});

it('leaves the page as it is', function (Closure $arrange, array $config, bool $themeSheet) {
    $arrange->call($this);

    expect(head($this->platform, $config, $themeSheet)->set)->toBe([]);
})->with([
    'in the customizer, which previews the style being edited' => [fn() => null, ['app.isCustomizer' => true], true],
    'without a captured scheme' => [fn() => $this->platform->state = null, [], true],
    'when the captured file is gone' => [fn() => unlink($this->store->altPath(1)), [], true],
    'when the scheme belongs to another theme' => [fn() => null, ['theme.id' => 2], true],
    'when YOOtheme registered no sheet' => [fn() => null, [], false],
]);
