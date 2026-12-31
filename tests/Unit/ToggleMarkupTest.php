<?php

declare(strict_types=1);

require_once __DIR__ . '/../Support/header-doubles.php';
require_once __DIR__ . '/../Support/temp-dir.php';

use DarkMode\Assets;
use DarkMode\Toggle;
use YOOtheme\Metadata;

// The whole markup of the switch, attribute by attribute: its name, role and state are what a screen reader and the keyboard get.

/** The markup with each icon cut down to a mark, and how many icons there were. */
function withoutIcons(string $markup): string
{
    return (string) preg_replace('~<svg width="20" height="20" viewBox="0 0 20 20" aria-hidden="true" focusable="false">.*?</svg>~', '<svg/>', $markup);
}

it('prints the icon button with its name, the labels for the script and one hidden icon per choice', function () {
    expect(withoutIcons(Toggle::fromProps([])->markup()))->toBe(
        '<button type="button" class="uk-icon-button darkmode-toggle__button" data-darkmode-cycle aria-label="Color scheme" title="Color scheme"'
        . ' data-label-group="Color scheme" data-label-light="Light" data-label-dark="Dark" data-label-auto="Auto">'
        . '<span class="darkmode-toggle__icon darkmode-toggle__icon--light"><svg/></span>'
        . '<span class="darkmode-toggle__icon darkmode-toggle__icon--dark"><svg/></span>'
        . '<span class="darkmode-toggle__icon darkmode-toggle__icon--auto"><svg/></span>'
        . '</button>',
    );
});

it('prints the icon button for light and dark only, and says so to the script', function () {
    expect(withoutIcons(Toggle::fromProps(['show_auto' => false])->markup()))->toBe(
        '<button type="button" class="uk-icon-button darkmode-toggle__button" data-darkmode-cycle data-darkmode-scheme-only aria-label="Color scheme" title="Color scheme"'
        . ' data-label-group="Color scheme" data-label-light="Light" data-label-dark="Dark">'
        . '<span class="darkmode-toggle__icon darkmode-toggle__icon--light"><svg/></span>'
        . '<span class="darkmode-toggle__icon darkmode-toggle__icon--dark"><svg/></span>'
        . '</button>',
    );
});

it('prints the three choices as a radio group that Tab enters at the first one', function () {
    $button = '<button type="button" role="radio" aria-checked="false" tabindex="%s" class="uk-button uk-button-default uk-button-small darkmode-toggle__option" data-darkmode-pref="%s"><svg/><span class="darkmode-toggle__label">%s</span></button>';

    expect(withoutIcons(Toggle::fromProps(['variant' => 'segmented'])->markup()))->toBe(
        '<div class="uk-button-group" role="radiogroup" aria-label="Color scheme">'
        . sprintf($button, '0', 'light', 'Light') . sprintf($button, '-1', 'dark', 'Dark') . sprintf($button, '-1', 'auto', 'Auto')
        . '</div>',
    );
});

it('names each choice by aria-label when its text is hidden', function () {
    $button = '<button type="button" role="radio" aria-checked="false" tabindex="%s" class="uk-button uk-button-default uk-button-small darkmode-toggle__option" data-darkmode-pref="%s" aria-label="%3$s" title="%3$s"><svg/></button>';

    expect(withoutIcons(Toggle::fromProps(['variant' => 'segmented', 'show_labels' => false, 'show_auto' => false])->markup()))->toBe(
        '<div class="uk-button-group" role="radiogroup" aria-label="Color scheme">' . sprintf($button, '0', 'light', 'Light') . sprintf($button, '-1', 'dark', 'Dark') . '</div>',
    );
});

it('gives every choice its own icon, hidden from screen readers and out of the tab order', function () {
    $markup = Toggle::fromProps(['variant' => 'segmented'])->markup();
    preg_match_all('~<svg width="20" height="20" viewBox="0 0 20 20" aria-hidden="true" focusable="false">(.*?)</svg>~', $markup, $icons);

    expect($icons[1])->toHaveCount(3)->and(array_unique($icons[1]))->toHaveCount(3)->and(substr_count($markup, '<svg'))->toBe(3);
});

it('reads the language from the start of the locale, in any case, and English when it has none', function (string $locale, string $group) {
    expect(Toggle::fromProps([], $locale)->labels['group'])->toBe($group);
})->with([
    'no locale' => ['', 'Color scheme'], 'capitals' => ['DE', 'Farbschema'], 'capitals with a region' => ['PT_BR', 'Esquema de cores'],
    'hyphen' => ['pt-BR', 'Esquema de cores'], 'underscore' => ['nl_NL', 'Kleurenschema'], 'only a region' => ['_DE', 'Color scheme'], 'not listed' => ['ja', 'Color scheme'],
]);

it('takes the language of the page for every label, in all seven languages', function (string $locale, array $labels) {
    expect(Toggle::fromProps([], $locale)->labels)->toBe($labels);
})->with([
    ['en', ['group' => 'Color scheme', 'light' => 'Light', 'dark' => 'Dark', 'auto' => 'Auto']],
    ['de', ['group' => 'Farbschema', 'light' => 'Hell', 'dark' => 'Dunkel', 'auto' => 'Automatisch']],
    ['es', ['group' => 'Esquema de color', 'light' => 'Claro', 'dark' => 'Oscuro', 'auto' => 'Automático']],
    ['fr', ['group' => 'Thème de couleur', 'light' => 'Clair', 'dark' => 'Sombre', 'auto' => 'Automatique']],
    ['it', ['group' => 'Schema di colori', 'light' => 'Chiaro', 'dark' => 'Scuro', 'auto' => 'Automatico']],
    ['nl', ['group' => 'Kleurenschema', 'light' => 'Licht', 'dark' => 'Donker', 'auto' => 'Automatisch']],
    ['pt', ['group' => 'Esquema de cores', 'light' => 'Claro', 'dark' => 'Escuro', 'auto' => 'Automático']],
]);

it('cuts the spaces around a label the owner wrote', function () {
    $toggle = Toggle::fromProps(['label_group' => "  Appearance \n", 'label_dark' => ' Night ', 'label_light' => '   ', 'label_auto' => 5]);

    expect($toggle->labels)->toBe(['group' => 'Appearance', 'light' => 'Light', 'dark' => 'Night', 'auto' => 'Auto'])
        ->and($toggle->auto)->toBeTrue()
        ->and($toggle->prefs())->toBe(['light', 'dark', 'auto']);
});

describe('the files of the switch', function () {
    beforeEach(function () {
        $this->dir = tempDir();
        file_put_contents($this->dir . '/toggle.css', '.darkmode-toggle{}');
        file_put_contents($this->dir . '/toggle.js', '// script');
    });
    afterEach(fn() => removeDir($this->dir));

    it('registers the style and the deferred script, each with a version from its content', function () {
        $metadata = new Metadata();
        Assets::register($metadata, $this->dir);

        expect($metadata->set)->toBe([
            'style:darkmode-toggle' => ['href' => $this->dir . '/toggle.css', 'version' => hash('crc32b', '.darkmode-toggle{}')],
            'script:darkmode-toggle' => ['src' => $this->dir . '/toggle.js', 'defer' => true, 'version' => hash('crc32b', '// script')],
        ]);
    });

    it('gives the version 0 to a file it cannot read', function () {
        expect(Assets::version($this->dir . '/missing.css'))->toBe('0');
    });
});
