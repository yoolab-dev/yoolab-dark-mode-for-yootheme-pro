<?php

declare(strict_types=1);

use DarkMode\LogLevel;

it('writes WARN and ERROR by default and INFO only while debugging', function () {
    expect(LogLevel::allows('ERROR', null, false))->toBeTrue()
        ->and(LogLevel::allows('WARN', null, false))->toBeTrue()
        ->and(LogLevel::allows('INFO', null, false))->toBeFalse()
        ->and(LogLevel::allows('INFO', null, true))->toBeTrue();
});

it('follows the configured threshold, case-insensitive, and OFF silences everything', function () {
    expect(LogLevel::allows('INFO', 'info', false))->toBeTrue()
        ->and(LogLevel::allows('WARN', 'ERROR', true))->toBeFalse()
        ->and(LogLevel::allows('ERROR', 'error', false))->toBeTrue()
        ->and(LogLevel::allows('ERROR', 'OFF', true))->toBeFalse();
});

it('ignores an unknown configured value and falls back to the default', function () {
    expect(LogLevel::allows('INFO', 'verbose', false))->toBeFalse()
        ->and(LogLevel::allows('WARN', 'verbose', false))->toBeTrue();
});

it('orders the levels INFO, WARN, ERROR and writes a level only at or above the threshold', function (string $level, string $threshold, bool $written) {
    expect(LogLevel::allows($level, $threshold, false))->toBe($written);
})->with([
    ['INFO', 'INFO', true], ['WARN', 'INFO', true], ['ERROR', 'INFO', true],
    ['INFO', 'WARN', false], ['WARN', 'WARN', true], ['ERROR', 'WARN', true],
    ['INFO', 'ERROR', false], ['WARN', 'ERROR', false], ['ERROR', 'ERROR', true],
]);

it('reads the threshold with spaces around it and the level in any case', function () {
    expect(LogLevel::allows('INFO', ' info ', false))->toBeTrue()
        ->and(LogLevel::allows('ERROR', " off\n", true))->toBeFalse()
        ->and(LogLevel::allows('error', 'ERROR', false))->toBeTrue()
        ->and(LogLevel::allows('warn', 'ERROR', false))->toBeFalse();
});

it('counts an unknown level as INFO', function () {
    expect(LogLevel::allows('debug', 'INFO', false))->toBeTrue()
        ->and(LogLevel::allows('debug', 'WARN', false))->toBeFalse();
});
