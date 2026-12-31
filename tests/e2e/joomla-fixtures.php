<?php

// Joomla e2e fixtures, run inside the Joomla container: php joomla-fixtures.php <mode>
//   reset     - remove captured files and state; (re)create the toggle test article
//   synthetic - reset, then write a small synthetic alternate sheet and its state
//   lowcontrast - synthetic, plus two text colours that are unreadable on its dark page
//   darkimages - synthetic, plus image/panel elements with a dark image (generated JPEG/SVG files)
//   header    - synthetic, plus the native header option: Navbar End (desktop) and Navbar End (mobile)
//   everything - darkimages and header in one, for faults.py and works.py
//   lightweight - synthetic on top of the site's real main sheet (see fixtures.php)
//   a11y      - keeps what is captured, sets the header option and gives the article ordinary content (see fixtures.php)
//   oldgenerated - reset, then a scheme generated from the main style by the installed plugin's own core and stored
//               the way 0.12.0 stored it (no generation), nothing dismissed; plus a second Super User and a user of
//               the group Administrator, who may edit plugins but not this one's schemes (see fixtures.php)
//   multistyle - reset, then add a second YOOtheme style (a copy of the default one, with its
//               compiled sheet) and capture the synthetic sheet for that second style only
//   cleanup   - remove files, state and the test article; check the plugin row in
// Uses the site's default YOOtheme template style. Prints JSON with the theme id and article URL.
// The synthetic sheet is not YOOtheme code (header + a few known colours); see fixtures.php.

require '/var/www/html/configuration.php';

$mode = $argv[1] ?? 'reset';
$c = new JConfig();
$db = new mysqli($c->host, $c->user, $c->password, $c->db);
$p = $c->dbprefix;
$root = '/var/www/html';

$themeId = (int) $db->query("SELECT id FROM {$p}template_styles WHERE client_id = 0 AND template = 'yootheme' ORDER BY home DESC, id LIMIT 1")->fetch_row()[0];

// A second style left by an earlier multistyle run: row, compiled sheets and captured files.
const SECOND_TITLE = 'YOOtheme - darkmode e2e second style';
$stmt = $db->prepare("SELECT id FROM {$p}template_styles WHERE client_id = 0 AND title = ?");
$title = SECOND_TITLE;
$stmt->bind_param('s', $title);
$stmt->execute();
foreach ($stmt->get_result()->fetch_all() as [$oldId]) {
    $oldId = (int) $oldId;
    foreach (array_merge(glob("{$root}/templates/yootheme/css/theme.{$oldId}{,.rtl}.css", GLOB_BRACE) ?: [], glob("{$root}/images/darkmode/theme.{$oldId}.alt*.css") ?: []) as $file) {
        unlink($file);
    }
    $db->query("DELETE FROM {$p}template_styles WHERE id = {$oldId}");
}

// Files and state (state lives in the plugin row's custom_data, see JoomlaPlatform).
if ($mode !== 'a11y') {
    foreach (glob("{$root}/images/darkmode/theme.{$themeId}.alt*.css") ?: [] as $file) {
        unlink($file);
    }
    $db->query("UPDATE {$p}extensions SET custom_data = '', checked_out = NULL, checked_out_time = NULL WHERE type = 'plugin' AND folder = 'system' AND element = 'darkmode'");
}

// The other users of the oldgenerated mode: there only, gone with every other mode. Group 8 is Super Users, 7 Administrator.
const E2E_USERS = ['darkmode-e2e-admin' => 8, 'darkmode-e2e-editor' => 7];
foreach (E2E_USERS as $login => $group) {
    $stmt = $db->prepare("SELECT id FROM {$p}users WHERE username = ?");
    $stmt->bind_param('s', $login);
    $stmt->execute();
    $userId = (int) ($stmt->get_result()->fetch_row()[0] ?? 0);
    if ($userId && $mode !== 'oldgenerated') {
        $db->query("DELETE FROM {$p}user_usergroup_map WHERE user_id = {$userId}");
        $db->query("DELETE FROM {$p}session WHERE userid = {$userId}");
        $db->query("DELETE FROM {$p}users WHERE id = {$userId}");
    } elseif (!$userId && $mode === 'oldgenerated') {
        $email = "{$login}@example.test";
        $hash = password_hash('yootheme-local-123', PASSWORD_BCRYPT);
        $now = gmdate('Y-m-d H:i:s');
        $stmt = $db->prepare("INSERT INTO {$p}users (name, username, email, password, block, sendEmail, registerDate, activation, params, resetCount, otpKey, otep, requireReset, authProvider)
            VALUES (?, ?, ?, ?, 0, 0, ?, '', '{}', 0, '', '', 0, '')");
        $stmt->bind_param('sssss', $login, $login, $email, $hash, $now);
        $stmt->execute();
        $db->query("INSERT INTO {$p}user_usergroup_map (user_id, group_id) VALUES ({$db->insert_id}, {$group})");
    }
}

// Test article with both toggle variants, stored like YOOtheme's PageController does.
$alias = 'darkmode-e2e-toggle';
$stmt = $db->prepare("DELETE FROM {$p}content WHERE alias = ?");
$stmt->bind_param('s', $alias);
$stmt->execute();

// Generated test images for the darkimages mode (see darkImageNodes in fixtures.php).
$imageDir = "{$root}/images/darkmode-e2e";
foreach (glob("{$imageDir}/*") ?: [] as $file) {
    unlink($file);
}
if (is_dir($imageDir)) {
    rmdir($imageDir);
}

$url = null;
if ($mode !== 'cleanup') {
    $el = static fn(string $type, array $props): array => ['type' => $type, 'props' => $props];
    $layout = ['type' => 'layout', 'version' => '5.0.56', 'children' => [[
        'type' => 'section', 'props' => new stdClass(), 'children' => [[
            'type' => 'row', 'children' => [['type' => 'column', 'props' => new stdClass(), 'children' => [
                $el('darkmode_toggle', ['variant' => 'icon', 'id' => 'e2e-icon']),
                $el('darkmode_toggle', ['variant' => 'segmented', 'show_labels' => true, 'id' => 'e2e-segmented', 'label_light' => 'Claro']),
                ...(in_array($mode, ['darkimages', 'everything'], true) ? darkImageNodes($el, $imageDir, 'images/darkmode-e2e') : []),
            ]]],
        ]],
    ], ...($mode === 'a11y' ? ordinaryNodes($el) : [])]];
    $fulltext = '<!-- ' . json_encode($layout, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) . ' -->';
    $intro = '<p>Dark Mode e2e.</p>';
    $now = gmdate('Y-m-d H:i:s');
    $stmt = $db->prepare("INSERT INTO {$p}content
        (title, alias, introtext, `fulltext`, state, catid, created, created_by, modified, publish_up,
         images, urls, attribs, metakey, metadesc, metadata, access, language, version)
        VALUES ('Dark Mode e2e toggle', ?, ?, ?, 1, 2, ?, 0, ?, ?, '{}', '{}', '{}', '', '', '{}', 1, '*', 1)");
    $stmt->bind_param('ssssss', $alias, $intro, $fulltext, $now, $now, $now);
    $stmt->execute();
    $url = "/index.php?option=com_content&view=article&id={$db->insert_id}&catid=2";
}

// Captures the synthetic sheet for one style: file plus state in the plugin row.
$synthetic = static function (int $id, string $extra = '', bool $onMain = false) use ($db, $p, $root): void {
    $main = $onMain ? (string) preg_replace('~^/\*.*?\*/\s*~s', '', (string) file_get_contents("{$root}/templates/yootheme/css/theme.{$id}.css")) . "\n" : '';
    $css = "/* YOOtheme Pro v0.0.0 compiled on 2026-12-10T00:00:00+00:00 (darkmode e2e fixture) */\n"
        . $main . "html{background:#101214;color:#e6e6e6}\n.uk-section-default{background:#101214}\n" . $extra;
    @mkdir("{$root}/images/darkmode", 0o755, true);
    file_put_contents("{$root}/images/darkmode/theme.{$id}.alt.css", $css);
    // The fixture runs as root; the plugin (www-data) must be able to write next to these files.
    @chown("{$root}/images/darkmode", 'www-data');
    @chown("{$root}/images/darkmode/theme.{$id}.alt.css", 'www-data');
    $hash = hash('sha256', $css);
    $state = ['states' => [(string) $id => [
        'base' => 'light', 'theme_id' => $id, 'style' => 'e2e-synthetic',
        'captured_at' => gmdate(DATE_ATOM), 'alt_hash' => $hash, 'base_hash_at_capture' => $hash, 'has_rtl' => false,
    ]]];
    $json = json_encode($state, JSON_UNESCAPED_SLASHES);
    $stmt = $db->prepare("UPDATE {$p}extensions SET custom_data = ? WHERE type = 'plugin' AND folder = 'system' AND element = 'darkmode'");
    $stmt->bind_param('s', $json);
    $stmt->execute();
};

if (in_array($mode, ['synthetic', 'darkimages', 'header', 'everything'], true)) {
    $synthetic($themeId);
}

if ($mode === 'lightweight') {
    $synthetic($themeId, '', true);
}

if ($mode === 'lowcontrast') {
    $synthetic($themeId, ".uk-text-emphasis{color:#151515}\n.uk-text-muted{color:#202020!important}\n");
}

if ($mode === 'oldgenerated') {
    // The installed plugin's core needs no Joomla: today's generator writes the sheet (the hint follows the state alone),
    // and the state loses the one field 0.12.0 did not store.
    defined('_JEXEC') || define('_JEXEC', 1); // the files of a Joomla package end the request without it
    spl_autoload_register(static function (string $class) use ($root): void {
        if (str_starts_with($class, 'DarkMode\\')) {
            require "{$root}/plugins/system/darkmode/modules/darkmode/src/" . str_replace('\\', '/', substr($class, 9)) . '.php';
        }
    });
    $store = new DarkMode\SheetStore("{$root}/templates/yootheme/css", "{$root}/images/darkmode", '/images/darkmode', '/templates/yootheme/css');
    $state = $store->generate($themeId, new DateTimeImmutable());
    // The fixture runs as root; the plugin (www-data) must be able to write next to these files.
    foreach (["{$root}/images/darkmode", ...(glob("{$root}/images/darkmode/theme.{$themeId}.alt*.css") ?: [])] as $path) {
        chown($path, 'www-data');
    }
    $json = json_encode(['states' => [(string) $themeId => array_diff_key($state->toArray(), ['generation' => 0])]], JSON_UNESCAPED_SLASHES);
    $stmt = $db->prepare("UPDATE {$p}extensions SET custom_data = ? WHERE type = 'plugin' AND folder = 'system' AND element = 'darkmode'");
    $stmt->bind_param('s', $json);
    $stmt->execute();
}

$secondId = null;
if ($mode === 'multistyle') {
    $title = SECOND_TITLE;
    $stmt = $db->prepare("INSERT INTO {$p}template_styles (template, client_id, home, title, inheritable, parent, params)
        SELECT template, client_id, '0', ?, inheritable, parent, params FROM {$p}template_styles WHERE id = ?");
    $stmt->bind_param('si', $title, $themeId);
    $stmt->execute();
    $secondId = (int) $db->insert_id;
    // Its own compiled sheet, as YOOtheme writes it on save: a copy with one known difference.
    $css = (string) file_get_contents("{$root}/templates/yootheme/css/theme.{$themeId}.css");
    file_put_contents("{$root}/templates/yootheme/css/theme.{$secondId}.css", $css . "\n.uk-section-default{background:#fafafa}\n");
    @chown("{$root}/templates/yootheme/css/theme.{$secondId}.css", 'www-data');
    $synthetic($secondId, '', true); // on its real sheet: lightweight mode needs a diff smaller than the full sheet
}

// Native header option: set only in header mode, removed by every other mode (style params "config").
$params = json_decode((string) $db->query("SELECT params FROM {$p}template_styles WHERE id = {$themeId}")->fetch_row()[0], true) ?: [];
$config = json_decode((string) ($params['config'] ?? '{}'), true) ?: [];
$before = $config;
unset($config['header']['darkmode_toggle'], $config['header']['darkmode_toggle_no_auto'], $config['mobile']['header']['darkmode_toggle']);
if (in_array($mode, ['header', 'everything', 'a11y'], true)) {
    $config['header']['darkmode_toggle'] = 'navbar:end';
    $config['mobile']['header']['darkmode_toggle'] = 'navbar-mobile:end';
}
if ($config !== $before) {
    $params['config'] = json_encode($config, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    $json = json_encode($params, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    $stmt = $db->prepare("UPDATE {$p}template_styles SET params = ? WHERE id = ?");
    $stmt->bind_param('si', $json, $themeId);
    $stmt->execute();
}

$extensionId = (int) $db->query("SELECT extension_id FROM {$p}extensions WHERE type = 'plugin' AND folder = 'system' AND element = 'darkmode'")->fetch_row()[0];
echo json_encode(['mode' => $mode, 'theme_id' => $themeId, 'second_id' => $secondId, 'extension_id' => $extensionId, 'toggle_url' => $url]), "\n";

// Same as ordinaryNodes in fixtures.php (kept in sync by hand).
function ordinaryNodes(callable $node): array
{
    $text = '<p>Text with <a href="/">a link</a>, <span class="uk-text-muted">muted text</span>, <span class="uk-text-meta">meta text</span>,'
        . ' <strong class="uk-text-emphasis">emphasis</strong>, <span class="uk-label">a label</span> and'
        . ' <input class="uk-input uk-form-width-medium" type="text" aria-label="A field" value="typed text">.</p>';
    $sections = [];
    foreach (['default', 'muted', 'primary', 'secondary'] as $style) {
        $sections[] = ['type' => 'section', 'props' => ['style' => $style], 'children' => [['type' => 'row', 'children' => [['type' => 'column', 'props' => new stdClass(), 'children' => [
            $node('headline', ['content' => "Section {$style}", 'title_element' => 'h2']),
            $node('text', ['content' => $text]),
            $node('button', []) + ['children' => array_map(static fn(string $kind): array => $node('button_item', ['content' => "Button {$kind}", 'link' => '/', 'button_style' => $kind]), ['default', 'primary', 'secondary', 'danger', 'text'])],
            ...array_map(static fn(string $kind): array => $node('panel', ['title' => "Card {$kind}", 'meta' => 'Meta text', 'content' => 'Text of the card.', 'link' => '/', 'panel_style' => "card-{$kind}"]), ['default', 'primary', 'secondary']),
        ]]]]]];
    }

    return $sections;
}

// Same as darkImageNodes in fixtures.php (kept in sync by hand; the two scripts run in different containers).
function darkImageNodes(callable $node, string $dir, string $rel): array
{
    @mkdir($dir, 0o755, true);
    foreach (['light' => [250, 240, 200], 'dark' => [20, 30, 60]] as $name => $rgb) {
        $im = imagecreatetruecolor(1600, 800);
        imagefill($im, 0, 0, imagecolorallocate($im, ...$rgb));
        imagejpeg($im, "{$dir}/hero-{$name}.jpg", 80);
    }
    file_put_contents("{$dir}/logo-dark.svg", '<svg xmlns="http://www.w3.org/2000/svg" width="400" height="200"><rect width="400" height="200" fill="#123"/></svg>');
    @chown($dir, 'www-data');

    return [
        $node('image', ['image' => "{$rel}/hero-light.jpg", 'darkmode_image' => "{$rel}/hero-dark.jpg", 'image_alt' => 'e2e-jpg', 'image_width' => 800, 'image_height' => 400]),
        $node('image', ['image' => "{$rel}/hero-light.jpg", 'darkmode_image' => "{$rel}/logo-dark.svg", 'image_alt' => 'e2e-svg']),
        $node('panel', ['title' => 'e2e panel', 'image' => "{$rel}/hero-light.jpg", 'darkmode_image' => "{$rel}/hero-dark.jpg", 'image_alt' => 'e2e-panel', 'image_width' => 400]),
        $node('image', ['image' => "{$rel}/hero-light.jpg", 'image_alt' => 'e2e-plain', 'image_width' => 200]),
    ];
}
