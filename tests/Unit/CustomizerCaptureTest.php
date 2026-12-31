<?php

declare(strict_types=1);

require_once __DIR__ . '/../Support/header-doubles.php';
require_once __DIR__ . '/../Support/capture-doubles.php';
require_once __DIR__ . '/../Support/temp-dir.php';

use DarkMode\CustomizerCapture;
use DarkMode\Scheme;
use DarkMode\SheetStore;
use DarkMode\SheetValidator;
use DarkMode\State;
use DarkMode\Tests\FakeUpload;
use DarkMode\Tests\RecordingPlatform;
use YOOtheme\Config;
use YOOtheme\Http\Request;
use YOOtheme\Http\Response;
use YOOtheme\Metadata;
use YOOtheme\Theme\Styler\StyleFontLoader;

const MAIN_SHEET = "/* YOOtheme Pro v5.0.60 compiled on 2026-12-10T00:00:00+00:00 */\nhtml{background:#fff;color:#222}a{color:#1e87f0}";
const POSTED = 'html{background:#111;color:#eee}a{color:#6cf}';
const IMPORT = "@import url('https://fonts.googleapis.com/css2?family=Inter');";

/** What the route answers for an upload: the response, and the platform to look at afterwards. */
function capture(RecordingPlatform $platform, ?object $upload, array $params = [], ?StyleFontLoader $fonts = null): Response
{
    return CustomizerCapture::capture(new Request($params, $upload), new Response(), new Config(['theme.id' => 1, 'theme.version' => '5.0.60']), $platform, $fonts ?? new StyleFontLoader());
}

/** Where the settings are, as the panel names it: Joomla's menu once another test of this process has loaded Joomla's doubles. */
function adminPage(): string
{
    return defined('_JEXEC') ? 'System \u2192 Plugins \u2192 System - Yoolab Dark Mode for YOOtheme Pro' : 'Appearance \u2192 Dark Mode';
}

beforeEach(function () {
    $this->dir = tempDir();
    $this->store = new SheetStore($this->dir . '/css', $this->dir . '/store', 'https://example.test/store/', '/css');
    $this->platform = new RecordingPlatform($this->store);
    $this->config = new Config(['theme.id' => 1, 'theme.version' => '5.0.60']);
    file_put_contents($this->dir . '/css/theme.1.css', MAIN_SHEET);
});
afterEach(fn() => removeDir($this->dir));

describe('capture route', function () {
    it('stores the posted style as the alternate scheme, under a header of its own', function () {
        $response = capture($this->platform, FakeUpload::of(['css' => POSTED, 'rtl' => POSTED . 'html{direction:rtl}']), ['base' => 'light', 'style' => 'Dark blue']);

        $alt = (string) file_get_contents($this->store->altPath(1));
        expect($response->status)->toBe(200)
            ->and($response->json)->toBe(['state' => ['style' => 'Dark blue', 'capturedAt' => $this->platform->saved[0]->capturedAt, 'base' => 'light', 'lightweight' => false, 'rtl' => true, 'generated' => false, 'generateAgain' => false]])
            ->and($alt)->toMatch('~^/\* YOOtheme Pro v5\.0\.60 compiled on \d{4}-\d\d-\d\dT\d\d:\d\d:\d\d\+00:00 \(captured by Dark Mode\) \*/\n' . preg_quote(POSTED, '~') . '$~')
            ->and((string) file_get_contents($this->store->altPath(1, true)))->toEndWith('html{direction:rtl}')
            ->and($this->platform->saved)->toHaveCount(1)
            ->and($this->platform->saved[0]->themeId)->toBe(1)
            ->and($this->platform->saved[0]->base)->toBe(Scheme::Light)
            ->and($this->platform->saved[0]->isPaired())->toBeTrue() // the main style on disk stays the base
            ->and($this->platform->saved[0]->baseHashAtCapture)->toBe(hash('sha256', MAIN_SHEET))
            ->and(new DateTimeImmutable($this->platform->saved[0]->capturedAt)->getOffset())->toBe(0)
            ->and($this->platform->logged)->toBe([['INFO', 'captured', ['source' => 'customizer', 'theme_id' => 1, 'style' => 'Dark blue', 'base' => 'light', 'alt_hash' => $this->platform->saved[0]->version()]]]);
    });

    it('keeps no right-to-left sheet when none was posted', function (mixed $rtl) {
        $response = capture($this->platform, FakeUpload::of(['css' => POSTED, 'rtl' => $rtl]), ['base' => 'dark']);

        expect($response->status)->toBe(200)
            ->and($response->json['state']['rtl'])->toBeFalse()
            ->and($response->json['state']['base'])->toBe('dark')
            ->and(is_file($this->store->altPath(1, true)))->toBeFalse();
    })->with(['absent' => [null], 'empty' => [''], 'not a string' => [['x']]]);

    it('refuses a visitor without the right to capture, before it reads anything', function () {
        $this->platform->can = false;
        $response = capture($this->platform, FakeUpload::of(['css' => POSTED]));

        expect($response->status)->toBe(403)
            ->and($response->json)->toBe(['message' => 'Insufficient User Rights.'])
            ->and($this->platform->saved)->toBe([])
            ->and($this->platform->logged)->toBe([])
            ->and(is_dir($this->dir . '/store'))->toBeFalse();
    });

    it('answers 400 and stores nothing for an upload it cannot use', function (?object $upload, string $message) {
        $response = capture($this->platform, $upload);

        expect($response->status)->toBe(400)
            ->and($response->json)->toBe(['message' => $message])
            ->and($this->platform->saved)->toBe([])
            ->and(is_dir($this->dir . '/store'))->toBeFalse()
            ->and($this->platform->logged)->toBe([['WARN', 'capture_rejected', ['source' => 'customizer', 'theme_id' => 1, 'reason' => $message]]]);
    })->with([
        'no file' => [null, 'No stylesheet received, or it is too large.'],
        'failed upload' => [fn() => new FakeUpload(base64_encode('{"css":"a{}"}'), UPLOAD_ERR_PARTIAL), 'No stylesheet received, or it is too large.'],
        'one byte too large' => [fn() => new FakeUpload(base64_encode('{"css":"a{}"}'), UPLOAD_ERR_OK, 6 * SheetValidator::MAX_BYTES + 1), 'No stylesheet received, or it is too large.'],
        'not base64' => [fn() => new FakeUpload('{"css":"a{}"}'), 'The customizer sent no compiled stylesheet.'],
        'base64 with a stray character' => [fn() => new FakeUpload('!' . base64_encode('{"css":"a{color:red}"}')), 'The customizer sent no compiled stylesheet.'],
        'not JSON' => [fn() => new FakeUpload(base64_encode('a{color:red}')), 'The customizer sent no compiled stylesheet.'],
        'JSON without a map' => [fn() => new FakeUpload(base64_encode('"a{}"')), 'The customizer sent no compiled stylesheet.'],
        'no css' => [fn() => FakeUpload::of(['rtl' => POSTED]), 'The customizer sent no compiled stylesheet.'],
        'empty css' => [fn() => FakeUpload::of(['css' => '']), 'The customizer sent no compiled stylesheet.'],
        'css is not text' => [fn() => FakeUpload::of(['css' => ['a{}']]), 'The customizer sent no compiled stylesheet.'],
        'blank css' => [fn() => FakeUpload::of(['css' => " \n"]), 'The stylesheet is empty.'],
        'markup' => [fn() => FakeUpload::of(['css' => POSTED . '</style><script>x()</script>']), 'The stylesheet contains markup.'],
        'markup in the right-to-left sheet' => [fn() => FakeUpload::of(['css' => POSTED, 'rtl' => POSTED . '<script>']), 'The stylesheet contains markup.'],
        'a header of its own' => [fn() => FakeUpload::of(['css' => MAIN_SHEET]), 'The posted stylesheet already carries a compiled-file header; it was not produced by the customizer.'],
        'a header in the right-to-left sheet' => [fn() => FakeUpload::of(['css' => POSTED, 'rtl' => "\n " . MAIN_SHEET]), 'The posted stylesheet already carries a compiled-file header; it was not produced by the customizer.'],
    ]);

    it('takes an upload of exactly the largest size', function () {
        $upload = new FakeUpload(base64_encode((string) json_encode(['css' => POSTED])), UPLOAD_ERR_OK, 6 * SheetValidator::MAX_BYTES);

        expect(capture($this->platform, $upload)->status)->toBe(200);
    });

    it('takes an upload whose size the server does not tell', function () {
        $upload = new class (base64_encode((string) json_encode(['css' => POSTED]))) {
            public function __construct(private readonly string $body) {}

            public function getStream(): string
            {
                return $this->body;
            }

            public function getSize(): ?int
            {
                return null;
            }

            public function getError(): int
            {
                return UPLOAD_ERR_OK;
            }
        };

        expect(capture($this->platform, $upload)->status)->toBe(200);
    });

    it('shows the style name back as one line of plain text, at most 100 characters', function (mixed $posted, string $shown) {
        $response = capture($this->platform, FakeUpload::of(['css' => POSTED]), ['style' => $posted]);

        expect($response->json['state']['style'])->toBe($shown)->and($this->platform->saved[0]->style)->toBe($shown);
    })->with([
        'markup' => ['<b>Dark</b><script>alert(1)</script> blue', 'Darkalert(1) blue'],
        'several lines' => ["  Dark\n\tblue \r\n night ", 'Dark blue night'],
        'too long' => [str_repeat('é', 150), str_repeat('é', 100)],
        'not text' => [['Dark'], ''],
        'absent' => [null, ''],
    ]);

    it('reads the main scheme from the request and falls back to light', function (mixed $posted, Scheme $base) {
        capture($this->platform, FakeUpload::of(['css' => POSTED]), ['base' => $posted]);

        expect($this->platform->saved[0]->base)->toBe($base);
    })->with(['dark' => ['dark', Scheme::Dark], 'light' => ['light', Scheme::Light], 'unknown' => ['auto', Scheme::Light], 'absent' => [null, Scheme::Light]]);

    it('replaces the Google Fonts of the posted style by the local copy YOOtheme downloads', function () {
        $fonts = new StyleFontLoader([IMPORT, 'https://fonts.googleapis.com/css2?family=Inter'], "@font-face{font-family:Inter;src:url(../fonts/inter-a.woff2) format('woff2')}");
        $response = capture($this->platform, FakeUpload::of(['css' => IMPORT . POSTED, 'rtl' => IMPORT . POSTED]), [], $fonts);

        expect($response->status)->toBe(200)
            ->and($fonts->asked)->toBe([['https://fonts.googleapis.com/css2?family=Inter', '~theme/css'], ['https://fonts.googleapis.com/css2?family=Inter', '~theme/css']]);
        foreach ([false, true] as $rtl) {
            expect((string) file_get_contents($this->store->altPath(1, $rtl)))
                ->toContain("@font-face{font-family:Inter;src:url(/css/../fonts/inter-a.woff2) format('woff2')}" . POSTED)
                ->not->toContain('fonts.googleapis.com');
        }
    });

    it('does not ask for fonts when the style has none from Google', function () {
        $fonts = new StyleFontLoader([IMPORT, 'https://fonts.googleapis.com/css2?family=Inter'], 'x');
        capture($this->platform, FakeUpload::of(['css' => POSTED]), [], $fonts);

        expect($fonts->asked)->toBe([])->and((string) file_get_contents($this->store->altPath(1)))->toEndWith("\n" . POSTED);
    });

    it('captures nothing when the fonts cannot be made local, rather than sending visitors to Google', function (string|Exception|null $local) {
        $fonts = new StyleFontLoader([IMPORT, 'https://fonts.googleapis.com/css2?family=Inter'], $local);
        $response = capture($this->platform, FakeUpload::of(['css' => IMPORT . POSTED]), [], $fonts);

        $message = 'The Google Fonts of this style could not be downloaded to your server, so nothing was captured. Try again later.';
        expect($response->status)->toBe(500)
            ->and($response->json)->toBe(['message' => $message])
            ->and($this->platform->saved)->toBe([])
            ->and(is_dir($this->dir . '/store'))->toBeFalse()
            ->and($this->platform->logged)->toBe([['ERROR', 'capture_failed', ['source' => 'customizer', 'theme_id' => 1, 'reason' => $message]]]);
    })->with(['the download fails' => [new Exception('timeout')], 'nothing comes back' => [null], 'an empty answer' => ['']]);

    it('refuses a style whose local copy still points at Google', function () {
        $fonts = new StyleFontLoader([IMPORT, 'https://fonts.googleapis.com/css2?family=Inter'], '@font-face{src:url(https://fonts.gstatic.com/s/inter/a.woff2)}');
        $response = capture($this->platform, FakeUpload::of(['css' => IMPORT . POSTED]), [], $fonts);

        expect($response->status)->toBe(400)
            ->and($response->json['message'])->toContain('Google Fonts')
            ->and($this->platform->saved)->toBe([])
            ->and($this->platform->events())->toBe(['WARN capture_rejected']);
    });

    it('answers 500 when the store cannot be written', function () {
        file_put_contents($this->dir . '/store', 'a file where the folder should be');
        $response = capture($this->platform, FakeUpload::of(['css' => POSTED]));

        expect($response->status)->toBe(500)
            ->and($response->json['message'])->toContain('Unable to')
            ->and($this->platform->saved)->toBe([])
            ->and($this->platform->events())->toBe(['ERROR capture_failed']);
    });
});

describe('generate route', function () {
    it('generates the opposite scheme from the main style on disk', function () {
        $response = CustomizerCapture::generate(new Response(), $this->config, $this->platform);

        expect($response->status)->toBe(200)
            ->and($response->json['state'])->toMatchArray(['style' => State::GENERATED, 'base' => 'light', 'generated' => true, 'rtl' => false, 'lightweight' => false])
            ->and($this->platform->saved)->toHaveCount(1)
            ->and($this->store->has($this->platform->saved[0]))->toBeTrue()
            ->and(new DateTimeImmutable($this->platform->saved[0]->capturedAt)->getOffset())->toBe(0)
            ->and($this->platform->logged)->toBe([['INFO', 'generated', ['source' => 'customizer', 'theme_id' => 1, 'base' => 'light', 'alt_hash' => $this->platform->saved[0]->version()]]]);
    });

    it('refuses a visitor without the right to capture', function () {
        $this->platform->can = false;
        $response = CustomizerCapture::generate(new Response(), $this->config, $this->platform);

        expect($response->status)->toBe(403)
            ->and($response->json)->toBe(['message' => 'Insufficient User Rights.'])
            ->and($this->platform->saved)->toBe([])
            ->and($this->platform->logged)->toBe([])
            ->and(is_dir($this->dir . '/store'))->toBeFalse();
    });

    it('answers 400 when there is no usable main style', function () {
        unlink($this->dir . '/css/theme.1.css');
        $response = CustomizerCapture::generate(new Response(), $this->config, $this->platform);

        $message = 'No compiled YOOtheme stylesheet at theme.1.css. Save a style in the customizer first.';
        expect($response->status)->toBe(400)
            ->and($response->json)->toBe(['message' => $message])
            ->and($this->platform->saved)->toBe([])
            ->and($this->platform->logged)->toBe([['WARN', 'generate_rejected', ['source' => 'customizer', 'theme_id' => 1, 'reason' => $message]]]);
    });

    it('answers 500 when the store cannot be written', function () {
        file_put_contents($this->dir . '/store', 'a file where the folder should be');
        $response = CustomizerCapture::generate(new Response(), $this->config, $this->platform);

        expect($response->status)->toBe(500)
            ->and($response->json['message'])->toContain('Unable to')
            ->and($this->platform->saved)->toBe([])
            ->and($this->platform->logged)->toBe([['ERROR', 'generate_failed', ['source' => 'customizer', 'theme_id' => 1, 'reason' => $response->json['message']]]]);
    });
});

describe('contrast route', function () {
    it('answers the pairs the alternate scheme makes harder to read, and which scheme that is', function () {
        $dir = dirname(__DIR__) . '/fixtures';
        file_put_contents($this->dir . '/css/theme.1.css', MAIN_SHEET . file_get_contents("{$dir}/contrast-main.css"));
        $this->platform->state = $this->store->captureCompiled(1, Scheme::Light, 'Dark', MAIN_SHEET . file_get_contents("{$dir}/contrast-alt.css"), null, new DateTimeImmutable());

        $response = CustomizerCapture::contrast(new Response(), $this->config, $this->platform);

        expect($response->status)->toBe(200)
            ->and($response->json['alt'])->toBe('dark')
            ->and($response->json['total'])->toBeGreaterThan(0)
            ->and(count($response->json['groups']))->toBeLessThanOrEqual(10)->toBeGreaterThan(0)
            ->and($this->platform->logged)->toBe([['INFO', 'contrast_checked', ['source' => 'customizer', 'theme_id' => 1, 'pairs' => $response->json['total']]]]);
    });

    it('answers the ten pairs that are hardest to read and counts them all', function () {
        [$main, $alt] = [MAIN_SHEET, MAIN_SHEET];
        for ($i = 0; $i < 12; ++$i) {
            $main .= ".t{$i}{color:#000;background:#fff}";
            $alt .= sprintf('.t%d{color:#%2$02x%2$02x%2$02x;background:#111}', $i, 0x20 + $i);
        }
        file_put_contents($this->dir . '/css/theme.1.css', $main);
        $this->platform->state = $this->store->captureCompiled(1, Scheme::Light, 'Dark', $alt, null, new DateTimeImmutable());

        $response = CustomizerCapture::contrast(new Response(), $this->config, $this->platform);

        expect($response->json['groups'])->toHaveCount(10)->and($response->json['total'])->toBe(12);
    });

    it('refuses a visitor without the right to capture', function () {
        $this->platform->can = false;
        $this->platform->state = $this->store->captureCompiled(1, Scheme::Light, 'Dark', MAIN_SHEET . POSTED, null, new DateTimeImmutable());
        $response = CustomizerCapture::contrast(new Response(), $this->config, $this->platform);

        expect($response->status)->toBe(403)
            ->and($response->json)->toBe(['message' => 'Insufficient User Rights.'])
            ->and($this->platform->logged)->toBe([]);
    });

    it('answers 400 when there is no alternate scheme, or its file is gone', function (bool $captured) {
        if ($captured) {
            $this->platform->state = $this->store->captureCompiled(1, Scheme::Light, 'Dark', MAIN_SHEET . POSTED, null, new DateTimeImmutable());
            unlink($this->store->altPath(1));
        }
        $response = CustomizerCapture::contrast(new Response(), $this->config, $this->platform);

        expect($response->status)->toBe(400)
            ->and($response->json)->toBe(['message' => 'Capture or generate an alternate scheme first.'])
            ->and($this->platform->logged)->toBe([]);
    })->with(['never captured' => [false], 'file removed' => [true]]);

    it('answers 400 while the main style is still the captured one', function () {
        $this->platform->state = $this->store->capture(1, Scheme::Light, 'Dark', new DateTimeImmutable());
        $response = CustomizerCapture::contrast(new Response(), $this->config, $this->platform);

        expect($response->status)->toBe(400)
            ->and($response->json['message'])->toContain('still the captured one')
            ->and($this->platform->events())->toBe(['WARN contrast_rejected'])
            ->and($this->platform->logged[0][2])->toBe(['source' => 'customizer', 'theme_id' => 1, 'reason' => $response->json['message']]);
    });
});

describe('customizer panel', function () {
    it('adds the panel, its data and its script for someone who may capture', function () {
        $this->platform->state = new State(Scheme::Dark, 1, 'Night </script><b>', '2026-12-10T12:00:00+00:00', str_repeat('a', 64), str_repeat('b', 64), true);
        $metadata = new Metadata();
        (new CustomizerCapture($this->config, $metadata, $this->platform))->handle();

        expect($this->config->get('customizer.sections.settings.fields.settings.items.darkmode'))->toBe('Dark Mode')
            ->and($this->config->get('customizer.panels.darkmode'))->toBe(['title' => 'Dark Mode', 'width' => 400, 'fields' => ['_darkmode_capture' => ['type' => 'darkmode-capture']]])
            ->and($metadata->set['script:darkmode-customizer'])->toBe(['src' => dirname(__DIR__, 2) . '/modules/darkmode/src/../assets/customizer.js', 'type' => 'module'])
            ->and(is_file($metadata->set['script:darkmode-customizer']['src']))->toBeTrue()
            // Inline in a <script>: no character of the style name may end the element.
            ->and($metadata->set['script:darkmode-customizer-data'])->toBe('window.darkmodeCustomizer = {"state":{"style":"Night \u003C/script\u003E\u003Cb\u003E","capturedAt":"2026-12-10T12:00:00+00:00","base":"dark","lightweight":false,"rtl":true,"generated":false,"generateAgain":false},"page":"' . adminPage() . '"};');
    });

    it('says so when nothing is captured yet', function () {
        $metadata = new Metadata();
        (new CustomizerCapture($this->config, $metadata, $this->platform))->handle();

        expect($metadata->set['script:darkmode-customizer-data'])->toBe('window.darkmodeCustomizer = {"state":null,"page":"' . adminPage() . '"};');
    });

    it('adds nothing for someone who may not capture', function () {
        $this->platform->can = false;
        $metadata = new Metadata();
        (new CustomizerCapture($this->config, $metadata, $this->platform))->handle();

        expect($metadata->set)->toBe([])->and($this->config->values)->toBe(['theme.id' => 1, 'theme.version' => '5.0.60']);
    });
});
