<?php

declare(strict_types=1);

/**
 * Loads a copy of the modules in a PHP process of its own (here Composer already knows the classes).
 *
 * @param (callable(string): void)|null $damage gets the copy's folder
 */
function boots(string $cms, ?callable $damage = null): string
{
    $root = dirname(__DIR__, 2);
    $dir = sys_get_temp_dir() . '/darkmode-autoload-' . bin2hex(random_bytes(6));
    mkdir($dir);
    exec('cp -R ' . escapeshellarg($root . '/modules') . ' ' . escapeshellarg($dir));
    // Joomla installs its own module only, and WordPress its own.
    exec('rm -r ' . escapeshellarg($dir . '/modules/darkmode-' . ($cms === '_JEXEC' ? 'wordpress' : 'joomla')));
    if ($damage !== null) {
        $damage($dir . '/modules');
    }

    $code = <<<'PHP'
        define($argv[1], 1);
        try {
            require $argv[2] . '/modules/darkmode/autoload.php';
            echo json_encode([class_exists('DarkMode\Listener\LoadHead'), interface_exists('DarkMode\Platform'), class_exists('DarkMode\Missing'), class_exists('DarkModeOther\CssDiff')]);
        } catch (Throwable $e) {
            // Joomla looks for our settings field by itself: a loader left behind would hand it a broken file.
            echo $e::class . (spl_autoload_functions() ? ' and the loader stays' : '');
        }
        PHP;
    try {
        exec(escapeshellarg(PHP_BINARY) . ' -d display_errors=0 -d error_log=/dev/null -r ' . escapeshellarg($code) . ' -- ' . $cms . ' ' . escapeshellarg($dir), $output);
    } finally {
        exec('rm -r ' . escapeshellarg($dir));
    }

    return implode("\n", $output);
}

it('loads the whole plugin and ignores other names', function (string $cms) {
    expect(boots($cms))->toBe('[true,true,false,false]');
})->with(['ABSPATH', '_JEXEC']);

it('refuses a damaged installation before anything runs', function (string $cms) {
    $files = [];
    $modules = dirname(__DIR__, 2) . '/modules';
    foreach (['darkmode', $cms === '_JEXEC' ? 'darkmode-joomla' : 'darkmode-wordpress'] as $module) {
        /** @var SplFileInfo $file */
        foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator("{$modules}/{$module}", FilesystemIterator::SKIP_DOTS)) as $file) {
            // The update notice stands alone; the autoloader is the one that checks.
            if ($file->getExtension() === 'php' && !in_array($file->getBasename(), ['Updates.php', 'autoload.php'], true)) {
                $files[] = substr($file->getPathname(), strlen($modules));
            }
        }
    }
    expect(count($files))->toBeGreaterThan(25);
    foreach ($files as $name) {
        expect(boots($cms, fn(string $dir) => unlink($dir . $name)))->toBe('RuntimeException', "without {$name}");
        $half = static function (string $dir) use ($name): void {
            $code = (string) file_get_contents($dir . $name);
            file_put_contents($dir . $name, substr($code, 0, intdiv(strlen($code), 2)));
        };
        expect(boots($cms, $half))->toBeIn(['RuntimeException', 'ParseError', 'Error'], "with half of {$name}");
    }
})->with(['ABSPATH', '_JEXEC']);
