<?php

declare(strict_types=1);

// The Joomla package ships build/joomla/autoload.php instead of Composer's vendor/. A separate PHP
// process loads it: here Composer already knows the classes.
it('autoloads every core and Joomla class, and ignores other names', function () {
    $root = dirname(__DIR__, 2);
    $dir = sys_get_temp_dir() . '/darkmode-autoload-' . bin2hex(random_bytes(6));
    mkdir($dir);
    copy($root . '/build/joomla/autoload.php', $dir . '/autoload.php');
    symlink($root . '/modules', $dir . '/modules');

    $code = <<<'PHP'
        define('_JEXEC', 1);
        require $argv[1] . '/autoload.php';
        echo json_encode([
            class_exists('DarkMode\CssDiff'),
            class_exists('DarkMode\Listener\LoadHead'),
            interface_exists('DarkMode\Platform'),
            class_exists('DarkMode\Joomla\HeaderModules'),
            class_exists('DarkMode\Missing'),
            class_exists('DarkModeOther\CssDiff'),
        ]);
        PHP;

    try {
        exec(escapeshellarg(PHP_BINARY) . ' -r ' . escapeshellarg($code) . ' -- ' . escapeshellarg($dir), $output, $status);
    } finally {
        unlink($dir . '/modules');
        unlink($dir . '/autoload.php');
        rmdir($dir);
    }

    expect($status)->toBe(0)
        ->and(implode("\n", $output))->toBe('[true,true,true,true,false,false]');
});
