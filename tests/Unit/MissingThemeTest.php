<?php

declare(strict_types=1);

require_once __DIR__ . '/../Support/wp-doubles.php';

use DarkMode\Wordpress\MissingTheme;

/** @param list<string> $caps */
function missingThemeNotice(?string $screen, array $caps): string
{
    wpReset(sys_get_temp_dir(), ['screen' => $screen, 'caps' => $caps]);
    ob_start();
    MissingTheme::notice();

    return (string) ob_get_clean();
}

describe('MissingTheme', function () {
    it('names the missing theme on the screens where it can be activated', function (string $screen, string $cap) {
        expect(missingThemeNotice($screen, [$cap]))->toContain('notice-warning')->toContain('needs the YOOtheme Pro theme');
    })->with([['plugins', 'activate_plugins'], ['themes', 'switch_themes']]);

    it('stays out of every other admin screen', function (?string $screen) {
        expect(missingThemeNotice($screen, ['activate_plugins', 'switch_themes']))->toBe('');
    })->with(['dashboard', 'edit-post', null]);

    it('is not shown to users who cannot act on it', function () {
        expect(missingThemeNotice('plugins', []))->toBe('');
    });
});
