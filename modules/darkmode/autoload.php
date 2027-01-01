<?php

declare(strict_types=1);

// Loaded by the plugin's entry files inside WordPress or Joomla only.
if (!defined('ABSPATH')) {
    defined('_JEXEC') || exit;
}

// The packages have no third-party code, so this replaces Composer's vendor/ folder.
$darkmode_loader = static function (string $class): void {
    // Longest prefix first: DarkMode\ would also match DarkMode\Joomla\.
    foreach (['DarkMode\\Wordpress\\' => 'darkmode-wordpress', 'DarkMode\\Joomla\\' => 'darkmode-joomla', 'DarkMode\\' => 'darkmode'] as $prefix => $module) {
        if (str_starts_with($class, $prefix)) {
            $file = dirname(__DIR__) . "/{$module}/src/" . str_replace('\\', '/', substr($class, strlen($prefix))) . '.php';
            if (is_file($file)) {
                require_once $file;
            }

            return;
        }
    }
};
spl_autoload_register($darkmode_loader);

// All of it or nothing: an update that stopped halfway leaves files out or cuts them short, and a missing part must not be
// found out in the middle of a page. The entry files catch this and leave the site to YOOtheme.
try {
    (static function (): void {
        $joomla = defined('_JEXEC');
        $classes = [
            'DarkMode\\' => ['Assets', 'ColorRemap', 'ContrastReport', 'ContrastView', 'CssDiff', 'CssUrls', 'CustomizerCapture', 'DarkImages', 'Guard', 'HeadTags', 'HeaderToggle', 'InvalidSheet', 'Listener\\LoadDarkImages', 'Listener\\LoadHead', 'Listener\\LoadHeaderFields', 'LogLevel', 'Platform', 'Runtime', 'Scheme', 'SeeThroughText', 'SheetStore', 'SheetValidator', 'State', 'Surfaces', 'Texts', 'Toggle', 'Translations', 'Typed'],
            ...($joomla
                ? ['DarkMode\\Joomla\\' => ['Admin', 'HeaderModules', 'JoomlaPlatform']]
                : ['DarkMode\\Wordpress\\' => ['HeadScript', 'HeaderItem', 'MissingTheme', 'OlderCopy', 'Privacy', 'SettingsPage', 'WordpressPlatform']]),
        ];
        foreach ($classes as $namespace => $names) {
            foreach ($names as $name) {
                class_exists($namespace . $name) || interface_exists($namespace . $name) || throw new RuntimeException("Missing file: {$name}.php");
            }
        }
        // YOOtheme or Joomla load these while they build a page, where nothing of ours could catch a parse error. Their last line
        // says they are whole.
        $parts = ['/darkmode/elements/darkmode_toggle/element.php', '/darkmode/elements/darkmode_toggle/templates/template.php', '/darkmode/elements/darkmode_toggle/templates/content.php', ...($joomla ? ['/darkmode-joomla/src/Field/StylesField.php'] : [])];
        foreach ($parts as $name) {
            $file = dirname(__DIR__) . $name;
            is_file($file) && str_ends_with(rtrim((string) file_get_contents($file)), '// end') || throw new RuntimeException('Missing file or part of it: ' . basename($name));
        }
        foreach (['darkmode', $joomla ? 'darkmode-joomla' : 'darkmode-wordpress'] as $module) {
            $file = dirname(__DIR__) . "/{$module}/bootstrap.php";
            // Requiring a missing file ends the request; no catch would see it.
            is_file($file) && is_array(require $file) || throw new RuntimeException("Missing file: {$module}/bootstrap.php");
        }
    })();
} catch (Throwable $e) {
    // Joomla builds the plugin's options form by itself: with the classes out of reach it shows an empty field, not an error.
    spl_autoload_unregister($darkmode_loader);

    throw $e;
}
