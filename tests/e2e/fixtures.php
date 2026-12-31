<?php

// e2e fixtures, run with `wp eval-file` inside the lab (no declare(strict_types): eval-file
// rejects it). First argument:
//   reset     - remove state and files; (re)create the toggle test page
//   synthetic - reset, then capture a small synthetic alternate sheet through SheetStore
//   lowcontrast - synthetic, plus two text colours that are unreadable on its dark page
//   darkimages - synthetic, plus image/panel elements with a dark image (generated JPEG/SVG files)
//   header    - synthetic, plus the native header option: Navbar End (desktop) and Navbar End (mobile)
//   everything - darkimages and header in one, for faults.py and works.py
//   lightweight - synthetic on top of the site's real main sheet, as a captured style is: the diff
//               must transfer less than the full sheet, which a few-rule sheet never does
//   a11y      - keeps what is captured (the suite before left a real second style, or a generated one), sets the
//               header option and gives the page ordinary content in the theme's four section styles
//   oldgenerated - reset, then a scheme generated from the main style and stored the way 0.12.0 stored it (no
//               generation), nothing dismissed; plus a second administrator and an editor, who may not change the
//               plugin's settings (darkmode-e2e-admin, darkmode-e2e-editor)
//   cleanup   - remove state, files and the toggle test page (leaves the site as found)
//
// The synthetic sheet is not YOOtheme code: a YOOtheme-style header plus a few known colours the
// browser checks assert on. Pixel fidelity of real styles was measured in ../../spike/.

use DarkMode\Platform;
use DarkMode\Scheme;
use DarkMode\SheetStore;
use YOOtheme\Config;

use function YOOtheme\app;

$mode = $args[0] ?? 'reset';
$platform = app(Platform::class);
$themeId = (int) app(Config::class)->get('theme.id');

if ($mode !== 'a11y') {
    $platform->store()->clear($themeId);
    $platform->clearState($themeId);
    // The hint to generate again: not dismissed. By name: upgrade.sh runs this file with 0.12.0, whose classes do not know it.
    delete_option('yoolab_darkmode_dismissed_generation');
}

// The other users of the oldgenerated mode: there only, gone with every other mode.
const E2E_USERS = ['darkmode-e2e-admin' => 'administrator', 'darkmode-e2e-editor' => 'editor'];
require_once ABSPATH . 'wp-admin/includes/user.php';
foreach (array_keys(E2E_USERS) as $login) {
    $user = get_user_by('login', $login);
    if ($user && $mode !== 'oldgenerated') {
        wp_delete_user($user->ID);
    }
}

// Test page with both toggle variants (builder layout JSON in post_content, as YOOtheme stores it).
$slug = 'darkmode-e2e-toggle';
$existing = get_page_by_path($slug, OBJECT, 'page');
if ($existing) {
    wp_delete_post($existing->ID, true);
}

// Generated test images (solid colours, not real artwork) for the darkimages mode.
$uploads = wp_upload_dir(null, false);
$imageDir = $uploads['basedir'] . '/darkmode-e2e';
foreach (glob("{$imageDir}/*") ?: [] as $file) {
    unlink($file);
}
if (is_dir($imageDir)) {
    rmdir($imageDir);
}

if ($mode !== 'cleanup') {
    $node = static fn(string $type, array $props = [], array $children = []): array => array_filter(['type' => $type, 'props' => (object) $props, 'children' => $children], static fn($v) => $v !== []);
    $layout = $node('layout', [], [$node('section', ['style' => 'default'], [$node('row', [], [$node('column', [], [
        $node('darkmode_toggle', ['variant' => 'icon', 'id' => 'e2e-icon']),
        $node('darkmode_toggle', ['variant' => 'segmented', 'show_labels' => true, 'id' => 'e2e-segmented', 'label_light' => 'Claro']),
        ...(in_array($mode, ['darkimages', 'everything'], true) ? darkImageNodes($node, $imageDir, 'wp-content/uploads/darkmode-e2e') : []),
    ])])]), ...($mode === 'a11y' ? ordinaryNodes($node) : [])]);
    $id = wp_insert_post([
        'post_type' => 'page',
        'post_name' => $slug,
        'post_title' => 'Dark Mode e2e toggle',
        'post_status' => 'publish',
        'post_content' => wp_slash('<!-- ' . wp_json_encode($layout) . ' -->'),
    ], true);
    if (is_wp_error($id)) {
        fwrite(STDERR, 'insert failed: ' . $id->get_error_message() . "\n");
        exit(1);
    }
}

if (in_array($mode, ['synthetic', 'lowcontrast', 'darkimages', 'header', 'everything', 'lightweight'], true)) {
    $src = sys_get_temp_dir() . '/darkmode-e2e-' . bin2hex(random_bytes(4));
    mkdir($src);
    file_put_contents(
        "{$src}/theme.{$themeId}.css",
        "/* YOOtheme Pro v0.0.0 compiled on 2026-12-10T00:00:00+00:00 (darkmode e2e fixture) */\n"
        . ($mode === 'lightweight' ? mainSheetBody(get_template_directory() . "/css/theme.{$themeId}.css") : '')
        . "html{background:#101214;color:#e6e6e6}\n.uk-section-default{background:#101214}\n"
        . ($mode === 'lowcontrast' ? ".uk-text-emphasis{color:#151515}\n.uk-text-muted{color:#202020!important}\n" : ''),
    );

    $uploads = wp_upload_dir(null, false);
    $store = new SheetStore($src, $uploads['basedir'] . '/darkmode', $uploads['baseurl'] . '/darkmode', '/wp-content/themes/yootheme/css');
    $platform->saveState($store->capture($themeId, Scheme::Light, 'e2e-synthetic', new DateTimeImmutable()));

    unlink("{$src}/theme.{$themeId}.css");
    rmdir($src);
}

if ($mode === 'oldgenerated') {
    // Today's generator writes the sheet (the hint follows the state alone); the state loses the one field 0.12.0 did not store.
    $state = $platform->store()->generate($themeId, new DateTimeImmutable());
    update_option('yoolab_darkmode', array_diff_key($state->toArray(), ['generation' => 0]), true);
    foreach (E2E_USERS as $login => $role) {
        if (!get_user_by('login', $login)) {
            $made = wp_insert_user(['user_login' => $login, 'user_pass' => 'yootheme-local-123', 'user_email' => "{$login}@example.test", 'role' => $role]);
            if (is_wp_error($made)) {
                fwrite(STDERR, "user {$login}: " . $made->get_error_message() . "\n");
                exit(1);
            }
        }
    }
}

// Native header option: set only in header mode, removed by every other mode (YOOtheme's theme config).
$config = json_decode((string) get_theme_mod('config', '{}'), true) ?: [];
$before = $config;
unset($config['header']['darkmode_toggle'], $config['header']['darkmode_toggle_no_auto'], $config['mobile']['header']['darkmode_toggle']);
if (in_array($mode, ['header', 'everything', 'a11y'], true)) {
    $config['header']['darkmode_toggle'] = 'navbar:end';
    $config['mobile']['header']['darkmode_toggle'] = 'navbar-mobile:end';
}
if ($config !== $before) {
    set_theme_mod('config', json_encode($config, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE));
}

echo json_encode(['mode' => $mode, 'theme_id' => $themeId, 'state' => $platform->state($themeId)?->toArray()]), "\n";

/**
 * Writes the test images and returns the builder nodes that use them: a JPEG with a JPEG dark image,
 * the same light JPEG with an SVG dark image (two elements sharing one light image), and a panel.
 * Also used by joomla-fixtures.php (same code, kept in sync by hand).
 */
function darkImageNodes(callable $node, string $dir, string $rel): array
{
    @mkdir($dir, 0o755, true);
    foreach (['light' => [250, 240, 200], 'dark' => [20, 30, 60]] as $name => $rgb) {
        $im = imagecreatetruecolor(1600, 800);
        imagefill($im, 0, 0, imagecolorallocate($im, ...$rgb));
        imagejpeg($im, "{$dir}/hero-{$name}.jpg", 80);
    }
    file_put_contents("{$dir}/logo-dark.svg", '<svg xmlns="http://www.w3.org/2000/svg" width="400" height="200"><rect width="400" height="200" fill="#123"/></svg>');

    return [
        $node('image', ['image' => "{$rel}/hero-light.jpg", 'darkmode_image' => "{$rel}/hero-dark.jpg", 'image_alt' => 'e2e-jpg', 'image_width' => 800, 'image_height' => 400]),
        $node('image', ['image' => "{$rel}/hero-light.jpg", 'darkmode_image' => "{$rel}/logo-dark.svg", 'image_alt' => 'e2e-svg']),
        $node('panel', ['title' => 'e2e panel', 'image' => "{$rel}/hero-light.jpg", 'darkmode_image' => "{$rel}/hero-dark.jpg", 'image_alt' => 'e2e-panel', 'image_width' => 400]),
        $node('image', ['image' => "{$rel}/hero-light.jpg", 'image_alt' => 'e2e-plain', 'image_width' => 200]),
    ];
}

/**
 * Ordinary content for the a11y mode, once in each section style of the theme: a heading, text with a link and the text
 * colours, a label, a field, the button styles and the card styles. Also in joomla-fixtures.php (kept in sync by hand).
 */
function ordinaryNodes(callable $node): array
{
    $text = '<p>Text with <a href="/">a link</a>, <span class="uk-text-muted">muted text</span>, <span class="uk-text-meta">meta text</span>,'
        . ' <strong class="uk-text-emphasis">emphasis</strong>, <span class="uk-label">a label</span> and'
        . ' <input class="uk-input uk-form-width-medium" type="text" aria-label="A field" value="typed text">.</p>';
    $sections = [];
    foreach (['default', 'muted', 'primary', 'secondary'] as $style) {
        $sections[] = $node('section', ['style' => $style], [$node('row', [], [$node('column', [], [
            $node('headline', ['content' => "Section {$style}", 'title_element' => 'h2']),
            $node('text', ['content' => $text]),
            $node('button', [], array_map(static fn(string $kind): array => $node('button_item', ['content' => "Button {$kind}", 'link' => '/', 'button_style' => $kind]), ['default', 'primary', 'secondary', 'danger', 'text'])),
            ...array_map(static fn(string $kind): array => $node('panel', ['title' => "Card {$kind}", 'meta' => 'Meta text', 'content' => 'Text of the card.', 'link' => '/', 'panel_style' => "card-{$kind}"]), ['default', 'primary', 'secondary']),
        ])])]);
    }

    return $sections;
}

/** The site's compiled main sheet without its "YOOtheme Pro … compiled" header comment. */
function mainSheetBody(string $path): string
{
    return (string) preg_replace('~^/\*.*?\*/\s*~s', '', (string) file_get_contents($path)) . "\n";
}
