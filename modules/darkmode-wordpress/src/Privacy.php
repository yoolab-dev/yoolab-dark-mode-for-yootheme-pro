<?php

declare(strict_types=1);

namespace DarkMode\Wordpress;

use DarkMode\Guard;

/** Suggested text for the site's privacy policy (Settings > Privacy > Policy Guide). */
final class Privacy
{
    public static function register(): void
    {
        Guard::run('privacy text', self::suggest(...));
    }

    private static function suggest(): void
    {
        wp_add_privacy_policy_content(
            'Yoolab Dark Mode for YOOtheme Pro',
            '<p><strong class="privacy-policy-tutorial">' . esc_html__('Suggested text:', 'yoolab-dark-mode-for-yootheme-pro') . ' </strong>'
                . esc_html__('When you choose the light or dark look of this site, your browser remembers it (local storage, entry "darkmode"). The choice stays on your device: it is not sent to us or to anyone else. Clearing the browser data for this site removes it.', 'yoolab-dark-mode-for-yootheme-pro') . '</p>',
        );
    }
}
