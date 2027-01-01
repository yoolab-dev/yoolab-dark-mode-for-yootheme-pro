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
 * Domain Path: /languages
 * Requires at least: 7.2
 * Requires PHP: 8.4
 * Update URI: https://github.com/yoolab-dev/yoolab-dark-mode-for-yootheme-pro
 */

defined('ABSPATH') || exit();

use DarkMode\Guard;
use DarkMode\Wordpress\MissingTheme;
use DarkMode\Wordpress\OlderCopy;
use YOOtheme\Application;

// WordPress reads the .mo file of the exact language only: German (formal), Mexican Spanish and the like get ours.
add_filter('load_textdomain_mofile', static function ($file, $domain) {
    if ($domain !== 'yoolab-dark-mode-for-yootheme-pro' || !is_string($file) || is_file($file) || preg_match('/-(de|es|pt)_\w+\.mo$/D', $file, $language) !== 1) {
        return $file;
    }

    return __DIR__ . '/languages/yoolab-dark-mode-for-yootheme-pro-' . ['de' => 'de_DE', 'es' => 'es_ES', 'pt' => 'pt_BR'][$language[1]] . '.mo';
}, 10, 2);

// First and on its own, so a release that breaks can still be replaced from the dashboard. Not in a WordPress.org build.
if (is_file(__DIR__ . '/modules/darkmode-wordpress/src/Updates.php')) {
    require_once __DIR__ . '/modules/darkmode-wordpress/src/Updates.php';
    (new \DarkMode\Wordpress\Updates(
        plugin_basename(__FILE__),
        'https://github.com/yoolab-dev/yoolab-dark-mode-for-yootheme-pro',
        'yoolab-dark-mode-for-yootheme-pro',
        'Yoolab Dark Mode for YOOtheme Pro',
    ))->register();
}

try {
    // Requiring a missing file ends the request; no catch would see it.
    foreach (['modules/darkmode-wordpress/src/OlderCopy.php', 'modules/darkmode/autoload.php'] as $darkmode_file) {
        is_file(__DIR__ . '/' . $darkmode_file) || throw new \RuntimeException('Missing file: ' . basename($darkmode_file));
    }

    // Loaded by path, before the autoloader: no older copy of this plugin (folders "darkmode" and
    // "dark-mode-for-yootheme-pro") has a class of that name, and the other classes would clash with its own.
    require_once __DIR__ . '/modules/darkmode-wordpress/src/OlderCopy.php';

    // Both copies must never run at once (same classes, same hooks): this one waits until the older one
    // is deactivated, and says so in the admin.
    if (OlderCopy::active() !== null) {
        add_action('admin_notices', [OlderCopy::class, 'notice']);

        return;
    }

    require_once __DIR__ . '/modules/darkmode/autoload.php';
    OlderCopy::keepDataWhenDeleted();
} catch (\Throwable $e) {
    // A damaged installation, an interrupted update for example: the site goes on without the plugin. Uses none of its files.
    error_log('darkmode ' . json_encode(['event' => 'failed', 'level' => 'error', 'where' => 'boot', 'error' => $e::class, 'message' => $e->getMessage(), 'at' => basename($e->getFile()) . ':' . $e->getLine()], JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE)); // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log -- structured ERROR line
    add_action('admin_notices', static function (): void {
        if (current_user_can('activate_plugins')) {
            printf(
                '<div class="notice notice-error"><p>%s</p></div>',
                esc_html__('Yoolab Dark Mode could not start. Your site shows its main style only until the plugin works again; your schemes are kept. The PHP error log has the reason; installing the plugin again usually repairs it.', 'yoolab-dark-mode-for-yootheme-pro'),
            );
        }
    });

    return;
}

// Based on the YOOtheme Starter Plugin entry file (MIT, see NOTICE).
add_action('after_setup_theme', static function (): void {
    // YOOtheme Pro is not the active theme: stay inert, and say why in the admin.
    if (!class_exists(Application::class, false)) {
        if (is_admin()) {
            add_action('admin_notices', [MissingTheme::class, 'notice']);
        }

        return;
    }

    Guard::run('boot', static fn() => Application::getInstance()->load(__DIR__ . '/modules/*/bootstrap.php'));
}, 20);
