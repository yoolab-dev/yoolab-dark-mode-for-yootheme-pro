<?php

declare(strict_types=1);

require_once __DIR__ . '/../Support/header-doubles.php';
require_once __DIR__ . '/../Support/yootheme-html.php';

use DarkMode\DarkImages;
use DarkMode\HeaderToggle;
use DarkMode\Listener\LoadDarkImages;
use DarkMode\Listener\LoadHeaderFields;
use DarkMode\Tests\FakeElement;
use YOOtheme\Config;
use YOOtheme\Event;
use YOOtheme\Html\HtmlElement;

// The listeners that wire the core into YOOtheme: the dark image stays off below the YOOtheme minimum, and the header
// fields are exactly what the customizer shows.

const IMAGE_TYPE = [
    'name' => 'image',
    'fields' => ['image' => ['label' => 'Image', 'type' => 'image']],
    'fieldset' => ['default' => ['type' => 'tabs', 'fields' => [['title' => 'Content', 'fields' => ['image', 'link']]]]],
];

describe('dark images', function () {
    it('adds no field to the builder below YOOtheme Pro 5.0.60, or when the version is unknown', function (mixed $version) {
        expect(new LoadDarkImages(new Config(['theme.version' => $version]))->type(IMAGE_TYPE))->toBe(IMAGE_TYPE);
    })->with(['one patch below' => ['5.0.59'], 'the last release with the image flaw' => ['5.0.52'], 'an old line' => ['4.5.33'], 'unknown' => [null], 'empty' => [''], 'not text' => [5]]);

    it('adds the field from 5.0.60 on, exactly as the builder shows it', function (string $version) {
        $type = new LoadDarkImages(new Config(['theme.version' => $version]))->type(IMAGE_TYPE);

        expect($type['fields'])->toBe([
            'image' => ['label' => 'Image', 'type' => 'image'],
            'darkmode_image' => ['label' => 'Dark Mode Image', 'description' => 'Shown instead of the image while the dark scheme is active. Use the same aspect ratio.', 'type' => 'image', 'enable' => 'image'],
        ])->and($type['fieldset']['default']['fields'][0]['fields'])->toBe(['image', 'darkmode_image', 'link']);
    })->with(['the minimum' => ['5.0.60'], 'a later patch' => ['5.0.61'], 'the next line' => ['5.1.0']]);

    it('leaves the image to YOOtheme below the minimum, even when a dark image is set', function (mixed $version) {
        $light = new FakeElement('Image', ['src' => 'images/a.jpg']);
        $params = ['width' => 300];
        $seen = new ArrayObject();
        $listener = new LoadDarkImages(new Config(['theme.version' => $version]));

        $out = DarkImages::within((object) ['props' => ['image' => 'images/a.jpg', 'darkmode_image' => 'images/a-dark.jpg']], fn() => $listener->image($light, $params, function (HtmlElement $element, array $given) use ($seen) {
            $seen[] = [$element, $given];

            return new FakeElement('img', ['src' => '/cache/a.jpg']);
        }));

        expect($seen->getArrayCopy())->toBe([[$light, $params]])->and($out->render())->not->toContain('data-darkmode');
    })->with(['one patch below' => ['5.0.59'], 'unknown' => [null]]);

    it('leaves the image to YOOtheme when the version cannot be read at all', function () {
        $config = new class extends Config {
            public function get(string $key, mixed $default = null): mixed
            {
                throw new RuntimeException('no config');
            }
        };
        // YOOtheme's own image listeners, as they would answer for the light and for the dark image.
        $pipeline = fn(HtmlElement $el) => new FakeElement('img', ['src' => '/cache/' . basename((string) $el->attr('src'))]);
        Event::$pipeline = $pipeline;
        $log = (string) ini_set('error_log', '/dev/null');
        try {
            $out = DarkImages::within((object) ['props' => ['image' => 'images/a.jpg', 'darkmode_image' => 'images/a-dark.jpg']], fn() => new LoadDarkImages($config)->image(
                new FakeElement('Image', ['src' => 'images/a.jpg']),
                [],
                $pipeline,
            ));
            $type = new LoadDarkImages($config)->type(IMAGE_TYPE);
        } finally {
            ini_set('error_log', $log);
        }

        expect($out->render())->toBe('<img src="/cache/a.jpg">')->and($type)->toBe(IMAGE_TYPE);
    });

    it('takes a dark image only when both images are named and differ', function (mixed $light, mixed $dark) {
        expect(DarkImages::frame((object) ['props' => ['image' => $light, 'darkmode_image' => $dark]]))->toBeNull();
    })->with([
        'no light image' => ['', 'images/d.jpg'], 'no dark image' => ['images/a.jpg', ''], 'the same image' => ['images/a.jpg', 'images/a.jpg'],
        'light image is not text' => [5, 'images/d.jpg'], 'dark image is not text' => ['images/a.jpg', ['images/d.jpg']], 'neither set' => [null, null],
    ]);

    it('adds the dark image from the minimum on', function () {
        Event::$pipeline = fn(HtmlElement $el) => new FakeElement('img', ['src' => '/cache/' . basename((string) $el->attr('src'))]);
        $listener = new LoadDarkImages(new Config(['theme.version' => '5.0.60']));

        $out = DarkImages::within((object) ['props' => ['image' => 'images/a.jpg', 'darkmode_image' => 'images/a-dark.jpg']], fn() => $listener->image(
            new FakeElement('Image', ['src' => 'images/a.jpg']),
            [],
            fn(HtmlElement $el) => new FakeElement('img', ['src' => '/cache/' . basename((string) $el->attr('src'))]),
        ));

        expect($out->render())->toContain('data-darkmode-src="/cache/a-dark.jpg"');
    });
});

describe('header fields', function () {
    it('adds the fields to the Header and the Mobile panel of the customizer, each with its own positions', function () {
        $config = new Config([
            'customizer.panels.header.fields' => ['header.layout' => ['label' => 'Layout'], 'header.social' => ['label' => 'Social Icons'], 'header.other' => []],
            'customizer.panels.mobile.fields' => ['mobile.breakpoint' => [], 'mobile.header.social' => [], 'mobile.other' => []],
            'customizer.panels.footer.fields' => ['footer.x' => []],
        ]);
        new LoadHeaderFields($config)->handle();

        expect($config->get('customizer.panels.header.fields'))->toBe([
            'header.layout' => ['label' => 'Layout'],
            'header.social' => ['label' => 'Social Icons'],
            'header.darkmode_toggle' => [
                'label' => 'Color Scheme Toggle',
                'description' => 'Select where the header shows the light/dark toggle (Dark Mode plugin).',
                'type' => 'select',
                'options' => [
                    'Hide' => '', 'Toolbar Left Start' => 'toolbar-left:start', 'Toolbar Left End' => 'toolbar-left:end', 'Toolbar Right Start' => 'toolbar-right:start',
                    'Toolbar Right End' => 'toolbar-right:end', 'Navbar Start' => 'navbar:start', 'Navbar End' => 'navbar:end', 'Header Start' => 'header:start',
                    'Header End' => 'header:end', 'Dialog Start' => 'dialog:start', 'Dialog End' => 'dialog:end',
                ],
            ],
            'header.darkmode_toggle_no_auto' => [
                'type' => 'checkbox',
                'text' => 'Light and dark only (no Auto)',
                'description' => 'Auto follows the visitor\'s operating system. Also applies to the mobile header toggle.',
                'enable' => 'header.darkmode_toggle || mobile.header.darkmode_toggle',
            ],
            'header.other' => [],
        ])->and($config->get('customizer.panels.mobile.fields'))->toBe([
            'mobile.breakpoint' => [],
            'mobile.header.social' => [],
            'mobile.header.darkmode_toggle' => [
                'label' => 'Color Scheme Toggle',
                'description' => 'Select where the mobile header shows the light/dark toggle (Dark Mode plugin).',
                'type' => 'select',
                'options' => [
                    'Hide' => '', 'Navbar Start' => 'navbar-mobile:start', 'Navbar End' => 'navbar-mobile:end', 'Header Start' => 'header-mobile:start',
                    'Header End' => 'header-mobile:end', 'Dialog Start' => 'dialog-mobile:start', 'Dialog End' => 'dialog-mobile:end',
                ],
                'show' => 'mobile.breakpoint',
            ],
            'mobile.other' => [],
        ])->and($config->get('customizer.panels.footer.fields'))->toBe(['footer.x' => []]);
    });

    it('leaves a panel alone that is not there or not a list of fields', function () {
        $config = new Config(['customizer.panels.header.fields' => 'broken']);
        new LoadHeaderFields($config)->handle();

        expect($config->values)->toBe(['customizer.panels.header.fields' => 'broken']);
    });

    it('adds its fields once, and keeps what an owner already has under the same name', function () {
        $mine = ['header.social' => [], 'header.darkmode_toggle' => ['label' => 'Mine']];

        expect(HeaderToggle::addFields($mine, false))->toBe($mine)
            ->and(HeaderToggle::addFields(['header.darkmode_toggle_no_auto' => ['label' => 'Mine']], false))->toHaveKey('header.darkmode_toggle');
    });

    it('takes only a ticked box as "no Auto"', function (mixed $saved, bool $auto) {
        $markup = HeaderToggle::markup($saved, true);

        expect(str_contains($markup, 'darkmode-toggle__icon--auto'))->toBe($auto)
            ->and(str_contains($markup, 'data-darkmode-scheme-only'))->toBe(!$auto);
    })->with([
        'true' => [true, false], 'one' => [1, false], 'one as text' => ['1', false], 'true as text' => ['true', false],
        'never saved' => [null, true], 'false' => [false, true], 'zero' => [0, true], 'two' => [2, true], 'zero as text' => ['0', true], 'another word' => ['yes', true], 'empty' => ['', true],
    ]);

    it('prints the header switch as an icon button in its wrapper, hidden until the script runs', function () {
        $button = '<button type="button" class="uk-icon-button darkmode-toggle__button" data-darkmode-cycle aria-label="Farbschema" title="Farbschema"';

        expect(HeaderToggle::markup(null, false, 'de_DE'))->toStartWith('<div class="darkmode-toggle darkmode-toggle--icon darkmode-toggle--header" data-darkmode-toggle="icon" hidden>' . $button)->toEndWith('</button></div>')
            ->and(HeaderToggle::markup(null, true, 'de_DE'))->toStartWith('<div class="darkmode-toggle darkmode-toggle--icon darkmode-toggle--header" data-darkmode-toggle="icon">' . $button)
            ->and(HeaderToggle::markup(null, true))->toContain('aria-label="Color scheme"');
    });
});
