<?php

declare(strict_types=1);

namespace DarkMode;

/**
 * Our own texts in the administrator's language: one JSON file per language in languages/, keyed by the English text, the
 * format of YOOtheme's own files. The customizer reads the same files through YOOtheme's translator (Translations).
 * A text without a translation stays English. Nothing here is escaped: that is up to the caller.
 */
final class Texts
{
    /** @var array<string, string> */
    private readonly array $strings;

    /** @param string $locale `pt_BR` (WordPress) or `pt-BR` (Joomla) */
    public function __construct(string $locale)
    {
        $file = self::file($locale);
        $data = $file === null ? null : json_decode((string) file_get_contents($file), true);
        $this->strings = array_filter(Typed::map($data), is_string(...));
    }

    /** The exact language, else another region of it (pt_PT uses pt_BR), else null: English. */
    public static function file(string $locale): ?string
    {
        if (preg_match('/^([a-z]{2,3})(?:[_-][A-Za-z]+)*$/D', $locale, $match) !== 1) {
            return null;
        }

        $folder = dirname(__DIR__) . '/languages/';
        $exact = $folder . str_replace('-', '_', $locale) . '.json';

        return is_file($exact) ? $exact : (glob("{$folder}{$match[1]}_*.json") ?: [null])[0];
    }

    /** $values fill the placeholders (sprintf) after the translation. */
    public function get(string $english, string|int ...$values): string
    {
        $text = $this->strings[$english] ?? $english;

        return $values === [] ? $text : sprintf($text, ...$values);
    }

    /**
     * The text of an exception. It is written in English, because the log gets it too, and its values are already filled
     * in, so a text with placeholders is found by its shape.
     */
    public function message(string $english): string
    {
        if (isset($this->strings[$english])) {
            return $this->strings[$english];
        }

        foreach ($this->strings as $key => $text) {
            if (str_contains($key, '%')) {
                $shape = '/^' . str_replace(['%s', '%d'], ['(.+)', '(\d+)'], preg_quote($key, '/')) . '$/Ds';
                if (preg_match($shape, $english, $match) === 1) {
                    return sprintf($text, ...array_slice($match, 1));
                }
            }
        }

        return $english;
    }
}
