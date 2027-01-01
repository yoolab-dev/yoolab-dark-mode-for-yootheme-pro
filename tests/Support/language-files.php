<?php

declare(strict_types=1);

// What WordPress reads and what translators edit, side by side: a .mo built from an older .po shows old texts.

/** @return array<string, string> the texts of a .mo file, without its header */
function moTexts(string $file): array
{
    $mo = (string) file_get_contents($file);
    $head = unpack('Vmagic/Vrevision/Vcount/Venglish/Vtexts', $mo) ?: [];
    $text = static function (int $table, int $i) use ($mo): string {
        $at = unpack('Vlength/Voffset', $mo, $table + 8 * $i) ?: ['length' => 0, 'offset' => 0];

        return substr($mo, $at['offset'], $at['length']);
    };
    $texts = [];
    for ($i = 0; $i < ($head['count'] ?? 0); $i++) {
        $texts[$text($head['english'], $i)] = $text($head['texts'], $i);
    }
    unset($texts['']);

    return $texts;
}

/** @return array<string, string> the texts of a .po file whose texts are each on one line, without its header */
function poTexts(string $file): array
{
    preg_match_all('/^msgid "(.+)"\nmsgstr "(.*)"$/m', (string) file_get_contents($file), $match);

    return array_combine(array_map(stripcslashes(...), $match[1]), array_map(stripcslashes(...), $match[2]));
}

/** @return list<string> the English texts of __() and its sisters in PHP source, and the plugin's description */
function wordpressTexts(string ...$files): array
{
    $texts = [];
    foreach ($files as $file) {
        $source = (string) file_get_contents($file);
        preg_match_all("/\\b(?:esc_html__|esc_attr__|__)\\(\\s*'((?:[^'\\\\]|\\\\.)*+)'/", $source, $match);
        array_push($texts, ...array_map(static fn(string $text): string => str_replace("\\'", "'", $text), $match[1]));
        if (preg_match('/^ \* Description: (.+)$/m', $source, $header) === 1) {
            $texts[] = $header[1];
        }
    }

    return array_values(array_unique($texts));
}

/** @return list<string> the placeholders of a text, sorted */
function placeholders(string $text): array
{
    preg_match_all('/%\w+%|%(?:\d+\$)?[sd]|\{\w+\}/', $text, $match);
    sort($match[0]);

    return $match[0];
}
