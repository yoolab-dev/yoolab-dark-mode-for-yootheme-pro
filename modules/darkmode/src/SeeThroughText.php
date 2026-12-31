<?php

declare(strict_types=1);

namespace DarkMode;

/**
 * See-through text in a generated scheme. ColorRemap maps each colour alone and keeps its alpha. Two opaque colours keep
 * their contrast that way, a see-through one does not: a browser mixes it with the surface behind it, and the mix of two
 * mapped colours is not the mapped mix. White at 40 % on a dark surface becomes dark at 40 % on a light surface and is
 * closer to it (3.69:1 -> 2.53:1 in YOOtheme's default style).
 *
 * keep() raises the alpha of such a text colour in the generated sheet, and nothing else, until the text is as far from
 * every surface the sheet names behind it as it is in the main sheet. The surfaces are the ones of the contrast check
 * (Surfaces): the rule's own background, the nearest compound with a background or the page, and the containers that
 * inherit the colour. A surface counts when the text can be read on it in the main sheet (3:1 or more): to keep a pair
 * nobody can read, such as dark text that a dark section inherits, muted text could end up almost opaque on the whole
 * page. Several selectors share one declaration, so the surface that asks for most decides; on the others the text is
 * a little stronger than in the main sheet. Text the remap did not bring closer to its surface stays as it is, and so
 * does text on a surface the sheet does not name (an image, a gradient, .uk-light on its own).
 *
 * Not in the spike reference: ColorRemap stays its exact port, and this runs after it (SheetStore::generate()).
 *
 * @phpstan-import-type Color from ColorRemap
 */
final class SeeThroughText
{
    private const COLOR = '/#[0-9a-f]{3,8}\b|\b(?:rgba?|hsla?)\([^)]*\)/i';

    /** What a declaration list is not split inside of: data URIs contain ';' and ':', and so may a comment. */
    private const SKIPPED = '~/\*.*?\*/|url\((?:"[^"]*"|\'[^\']*\'|[^)]*)\)~s';

    /** A surface counts from this contrast in the main sheet: the least the contrast check asks of any text. */
    private const READABLE = 3.0;

    /** A `color` declaration, not `background-color` or `border-color`. */
    private const TEXT = '/(?<![\w-])(color\s*:)([^;]*)/i';

    /**
     * $generated, the remap of $main, with the alpha of its see-through text colours raised where the remap brought the
     * text closer to its surface. Both sheets have the same rules in the same order; if not, $generated comes back as it is.
     */
    public static function keep(string $main, string $generated): string
    {
        $from = preg_split('/([{}])/', $main, -1, PREG_SPLIT_DELIM_CAPTURE);
        $to = preg_split('/([{}])/', $generated, -1, PREG_SPLIT_DELIM_CAPTURE);
        if ($from === false || $to === false || count($from) !== count($to)) {
            return $generated;
        }

        // Text before '{' is a prelude (selector or at-rule); text before '}' holds the declarations of the innermost one.
        $surfaces = null;
        $open = [];
        foreach ($from as $i => $text) {
            $next = $from[$i + 1] ?? null;
            if ($next === '{') {
                $open[] = trim((string) preg_replace('~/\*.*?\*/~s', '', $text));
            } elseif ($next === '}') {
                $prelude = array_pop($open) ?? '';
                if (!str_starts_with($prelude, '@') && !Surfaces::unseen($open) && preg_match(self::TEXT, $text) === 1) {
                    $surfaces ??= [new Surfaces($main), new Surfaces($generated)];
                    $to[$i] = self::block(Surfaces::selectors($prelude), $text, $to[$i], $surfaces[0], $surfaces[1]);
                }
            }
        }

        return implode('', $to);
    }

    /**
     * The declarations of one rule of the generated sheet, its see-through text colours corrected.
     *
     * @param list<string> $selectors
     */
    private static function block(array $selectors, string $from, string $to, Surfaces $main, Surfaces $generated): string
    {
        $skipped = [];
        $masked = (string) preg_replace_callback(self::SKIPPED, function (array $m) use (&$skipped): string {
            $skipped[] = $m[0];

            return "\0" . (count($skipped) - 1) . "\0";
        }, $to);
        $from = (string) preg_replace_callback(self::SKIPPED, fn(array $m): string => $m[0][0] === '/' ? '' : 'url()', $from);
        preg_match_all(self::TEXT, $from, $before);
        [$fromDecls, $toDecls] = [Surfaces::declarations($from), Surfaces::declarations($masked)];

        $n = 0;
        $out = (string) preg_replace_callback(self::TEXT, function (array $m) use (&$n, $before, $selectors, $fromDecls, $toDecls, $main, $generated): string {
            $was = Surfaces::colourOf($before[2][$n++] ?? null);
            $now = Surfaces::colourOf($m[2]);
            if ($was === null || $now === null || $was[3] >= 1) {
                return $m[0];
            }

            $alpha = $now[3];
            foreach ($selectors as $selector) {
                foreach (self::behind($selector, $fromDecls, $toDecls, $main, $generated) as [$surface, $mapped]) {
                    $want = self::contrast($was, $surface)[1];
                    if ($want >= self::READABLE) {
                        $alpha = self::alpha([$now[0], $now[1], $now[2], $alpha], $mapped, $want);
                    }
                }
            }
            if ($alpha <= $now[3]) {
                return $m[0];
            }

            return $m[1] . preg_replace(self::COLOR, ColorRemap::format([$now[0], $now[1], $now[2], $alpha]), $m[2]);
        }, $masked);

        return (string) preg_replace_callback('/\x00(\d+)\x00/', fn(array $m): string => $skipped[(int) $m[1]], $out);
    }

    /**
     * The surfaces the sheets name behind the text of $selector: each one in the main sheet and in the generated one.
     *
     * @param array<string, string> $fromDecls
     * @param array<string, string> $toDecls
     *
     * @return list<array{0: Color, 1: Color}>
     */
    private static function behind(string $selector, array $fromDecls, array $toDecls, Surfaces $main, Surfaces $generated): array
    {
        $out = [];
        [$was, $now] = [$main->behind($selector, $fromDecls), $generated->behind($selector, $toDecls)];
        if ($was !== null && $now !== null) {
            $out[] = [$was[0], $now[0]];
        }

        [$was, $now] = [$main->inherited($selector), $generated->inherited($selector)];
        if (count($was) === count($now)) {
            foreach ($was as $i => $surface) {
                $out[] = [$surface, $now[$i]];
            }
        }

        return $out;
    }

    /**
     * The contrast of $text laid over $surface, twice: as the contrast check works it out, and as a screen shows it and
     * axe measures it, with the mix rounded to whole steps of each channel. The two differ by a few hundredths, either
     * way, so the main sheet is taken at the higher one and the generated sheet must reach it at the lower one.
     *
     * @param Color $text
     * @param Color $surface
     *
     * @return array{0: float, 1: float} the lower and the higher
     */
    private static function contrast(array $text, array $surface): array
    {
        $mix = Surfaces::over($text, $surface);
        $exact = Surfaces::contrast($mix, $surface);
        $shown = Surfaces::contrast([round($mix[0]), round($mix[1]), round($mix[2]), 1.0], $surface);

        return [min($exact, $shown), max($exact, $shown)];
    }

    /**
     * The text's own alpha when $text over $surface has the contrast $want; else the lowest alpha above it that has, in
     * the thousandths ColorRemap writes, and 1 when even the opaque colour has less.
     *
     * @param Color $text
     * @param Color $surface
     */
    private static function alpha(array $text, array $surface, float $want): float
    {
        $at = fn(float $alpha): float => self::contrast([$text[0], $text[1], $text[2], $alpha], $surface)[0];
        if ($at($text[3]) >= $want) {
            return $text[3];
        }

        // More alpha is more contrast here: the lowest one that is enough is found by halving, and it is above the text's own.
        [$lo, $hi] = [0, 1000];
        while ($lo < $hi) {
            $mid = intdiv($lo + $hi, 2);
            if ($at($mid / 1000) >= $want) {
                $hi = $mid;
            } else {
                $lo = $mid + 1;
            }
        }

        return $hi / 1000;
    }
}
