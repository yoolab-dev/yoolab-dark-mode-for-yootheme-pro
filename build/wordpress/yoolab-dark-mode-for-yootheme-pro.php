<?php
/**
 * Plugin Name: Yoolab Dark Mode for YOOtheme Pro
 * Plugin URI: https://github.com/yoolab-dev/yoolab-dark-mode-for-yootheme-pro
 * Description: Flash-free light/dark scheme switching for YOOtheme Pro, using a second style designed in the YOOtheme customizer.
 * Version: {{VERSION}}
 * Author: Yoolab
 * Author URI: https://yoolab.dev
 * License: MIT
 * License URI: https://opensource.org/license/mit
 * Text Domain: yoolab-dark-mode-for-yootheme-pro
 * Requires at least: 6.4
 * Requires PHP: 8.3
 */

defined('ABSPATH') || exit();

use DarkMode\Wordpress\MissingTheme;
use DarkMode\Wordpress\OlderCopy;
use YOOtheme\Application;

// Loaded by path, not by the autoloader: it must work while YOOtheme Pro is inactive, and no older
// copy of this plugin (folders "darkmode" and "dark-mode-for-yootheme-pro") has a class of that name.
require_once __DIR__ . '/modules/darkmode-wordpress/src/OlderCopy.php';

OlderCopy::keepDataWhenDeleted();

// Both copies must never run at once (same classes, same hooks): this one waits until the older one
// is deactivated, and says so in the admin.
if (OlderCopy::active() !== null) {
    add_action('admin_notices', [OlderCopy::class, 'notice']);

    return;
}

// Based on the YOOtheme Starter Plugin entry file (MIT, see NOTICE).
add_action('after_setup_theme', function () {
    // YOOtheme Pro is not the active theme: stay inert, and say why in the admin.
    if (!class_exists(Application::class, false)) {
        if (is_admin()) {
            require_once __DIR__ . '/modules/darkmode-wordpress/src/MissingTheme.php';
            add_action('admin_notices', [MissingTheme::class, 'notice']);
        }

        return;
    }

    require __DIR__ . '/vendor/autoload.php';

    Application::getInstance()->load(__DIR__ . '/modules/*/bootstrap.php');
}, 20);
