<?php

declare(strict_types=1);

namespace DarkMode;

/**
 * Static contrast check of the alternate scheme, without a browser: pairs every text colour of a
 * compiled sheet with the background it most likely sits on, then reports what the alternate sheet
 * makes worse than the main one. Contrast the site already had in its main style is not reported.
 *
 * Pairing (the surfaces are read by Surfaces):
 * - the rule's own background (buttons, badges, labels), over the surface behind it;
 * - else the nearest selector compound with a known background (".uk-card-primary.uk-card-body"
 *   sits on ".uk-card-primary"; :where()/:is() unwrapped);
 * - else the page background, unless the selector depends on an inverse context (.uk-light,
 *   overlays) whose background is not in the sheet;
 * - inheritance: inside each container surface (section, card, tile, navbar, dropdown…), every
 *   global text colour the surface does not redefine.
 * Interaction states, print media, icons, SVG fills, form controls and lightbox captions are skipped,
 * and so is text whose own rule paints a background the sheet cannot tell (gradient, image, var()).
 * Minimum 4.5:1, or 3:1 for headings (WCAG 2 AA).
 *
 * Port of spike/contrast/report.mjs (the reference, validated against axe): same operations in the
 * same order, so both give the same pairs (tests/fixtures/contrast.*), but for the two cases Surfaces
 * names, where the reference measures against the wrong surface.
 *
 * @phpstan-import-type Color from ColorRemap
 * @phpstan-type Pair array{selector: string, fg: string, bg: string, ratio: float, min: float, pass: bool, source: string}
 * @phpstan-type Regression array{selector: string, fg: string, bg: string, ratio: float, min: float, pass: bool, source: string, main: float|null, kind: string}
 * @phpstan-type Group array{fg: string, bg: string, ratio: float, main: float|null, min: float, kind: string, count: int, examples: list<string>}
 */
final class ContrastReport
{
    private const HEADING = '/(?:^|[\s>+~,])(?:h[1-6]|\.uk-h[1-6]|\.uk-heading-[\w-]+|\.uk-article-title|\.uk-logo)\b/';

    /**
     * Colour pairs the alternate sheet makes worse, grouped by colour pair, lowest ratio first.
     *
     * @return array{groups: list<Group>, total: int}
     */
    public static function check(string $mainCss, string $altCss, int $limit = 20): array
    {
        $groups = [];
        foreach (self::regressions($mainCss, $altCss) as $p) {
            $key = $p['fg'] . '/' . $p['bg'];
            if (!isset($groups[$key])) {
                $groups[$key] = ['fg' => $p['fg'], 'bg' => $p['bg'], 'ratio' => $p['ratio'], 'main' => $p['main'], 'min' => $p['min'], 'kind' => $p['kind'], 'count' => 0, 'examples' => []];
            }
            $groups[$key]['count']++;
            if (count($groups[$key]['examples']) < 3) {
                $groups[$key]['examples'][] = $p['selector'];
            }
        }

        return ['groups' => array_slice(array_values($groups), 0, $limit), 'total' => count($groups)];
    }

    /**
     * Pairs below the minimum in the alternate sheet that pass in the main one (or do not exist
     * there), or that lose more than 0.5 of ratio. Lowest ratio first.
     *
     * @return list<Regression>
     */
    public static function regressions(string $mainCss, string $altCss): array
    {
        $main = [];
        foreach (self::report($mainCss)['pairs'] as $p) {
            $main[$p['selector']] = $p;
        }

        $out = [];
        foreach (self::report($altCss)['pairs'] as $p) {
            if ($p['pass']) {
                continue;
            }
            $m = $main[$p['selector']] ?? null;
            if ($m === null || $m['pass']) {
                $out[] = $p + ['main' => $m['ratio'] ?? null, 'kind' => 'new'];
            } elseif ($p['ratio'] < $m['ratio'] - 0.5) {
                $out[] = $p + ['main' => $m['ratio'], 'kind' => 'worse'];
            }
        }
        usort($out, fn(array $a, array $b): int => $a['ratio'] <=> $b['ratio']);

        return $out;
    }

    /** @return array{pageBg: string, baseText: string, dark: bool, pairs: list<Pair>} */
    public static function report(string $css): array
    {
        $sheet = new Surfaces($css);

        /** @var list<Pair> $pairs */
        $pairs = [];
        $seen = [];

        foreach ($sheet->rules as $r) {
            $fg = Surfaces::colourOf($r['decls']['color'] ?? null);
            if ($fg === null) {
                continue;
            }
            foreach ($r['selectors'] as $s) {
                if (preg_match(Surfaces::STATE, $s) === 1 || preg_match(Surfaces::SKIP, $s) === 1) {
                    continue;
                }
                $behind = $sheet->behind($s, $r['decls']);
                if ($behind !== null) {
                    self::add($pairs, $seen, self::pair($s, $fg, $behind[0], $behind[1]));
                }
            }
        }

        // Inheritance: inside a container surface, every global text colour the surface does not
        // redefine (links, headings, muted text, table cells…) sits on the surface's background.
        foreach ($sheet->containers as [$s, $bg, $key]) {
            $own = $key !== null ? ($sheet->scoped[$key] ?? []) : [];
            $ownsText = $key !== null && isset($own[$key]);
            if (!$ownsText) {
                self::add($pairs, $seen, self::pair("{$s} (text)", $sheet->roles['html'], $bg, 'inherits'));
            }
            foreach ($sheet->roles as $role => $fg) {
                $role = (string) $role;
                if ($role === 'html' || isset($own[$role]) || $ownsText) {
                    continue;
                }
                self::add($pairs, $seen, self::pair("{$s} {$role}", $fg, $bg, 'inherits'));
            }
        }

        return ['pageBg' => self::hex($sheet->page), 'baseText' => self::hex($sheet->text), 'dark' => ColorRemap::luminance($sheet->page) <= 0.18, 'pairs' => $pairs];
    }

    /**
     * Adds a pair once per selector and colour pair.
     *
     * @param list<Pair> $pairs
     * @param array<string, true> $seen
     * @param Pair $pair
     * @param-out list<Pair> $pairs
     * @param-out array<string, true> $seen
     */
    private static function add(array &$pairs, array &$seen, array $pair): void
    {
        $key = $pair['selector'] . '|' . $pair['fg'] . '|' . $pair['bg'];
        if (!isset($seen[$key])) {
            $seen[$key] = true;
            $pairs[] = $pair;
        }
    }

    /**
     * @param Color $fg
     * @param Color $bg
     * @return Pair
     */
    private static function pair(string $selector, array $fg, array $bg, string $source): array
    {
        $text = Surfaces::over($fg, $bg);
        $ratio = Surfaces::contrast($text, $bg);
        $min = preg_match(self::HEADING, $selector) === 1 ? 3.0 : 4.5;

        return ['selector' => $selector, 'fg' => self::hex($text), 'bg' => self::hex($bg), 'ratio' => floor($ratio * 100 + 0.5) / 100, 'min' => $min, 'pass' => $ratio >= $min, 'source' => $source];
    }

    /** @param Color $c */
    private static function hex(array $c): string
    {
        return sprintf('#%02x%02x%02x', (int) floor($c[0] + 0.5), (int) floor($c[1] + 0.5), (int) floor($c[2] + 0.5));
    }
}
