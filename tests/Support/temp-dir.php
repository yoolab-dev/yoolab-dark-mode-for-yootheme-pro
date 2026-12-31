<?php

declare(strict_types=1);

// A folder of its own for a test, and its removal. In a file of its own so that every test file can run alone: the mutation
// run gives each file its own process, where a helper defined in another test file is not there.

function tempDir(): string
{
    $dir = sys_get_temp_dir() . '/darkmode-test-' . bin2hex(random_bytes(4));
    mkdir($dir . '/css', 0o755, true);

    return $dir;
}

function removeDir(string $dir): void
{
    foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($dir, FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::CHILD_FIRST) as $f) {
        $f->isDir() ? rmdir($f->getPathname()) : unlink($f->getPathname());
    }
    rmdir($dir);
}
