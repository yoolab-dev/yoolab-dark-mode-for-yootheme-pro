<?php

declare(strict_types=1);

namespace DarkMode\Wordpress;

/**
 * Admin notice while YOOtheme Pro is not the active theme: without it the plugin has nothing to
 * extend, and doing nothing in silence looks like a fault. Shown on the Plugins and Themes screens
 * only, where it can be acted on; it goes away once YOOtheme Pro is active.
 *
 * Loaded by path from the main file: the autoloader is only registered when YOOtheme Pro runs.
 */
final class MissingTheme
{
    public static function notice(): void
    {
        $screen = get_current_screen();
        if ($screen === null || !in_array($screen->id, ['plugins', 'themes'], true)) {
            return;
        }
        if (!current_user_can('activate_plugins') && !current_user_can('switch_themes')) {
            return;
        }
        printf(
            '<div class="notice notice-warning"><p>%s</p></div>',
            esc_html__('Yoolab Dark Mode for YOOtheme Pro needs the YOOtheme Pro theme (5.0.60 or newer, sold separately by YOOtheme GmbH). It is not the active theme, so the plugin does nothing for now. Activate YOOtheme Pro to use dark mode.', 'yoolab-dark-mode-for-yootheme-pro'),
        );
    }
}
