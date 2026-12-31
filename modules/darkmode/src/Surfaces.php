<?php

declare(strict_types=1);

namespace DarkMode;

/**
 * What a compiled sheet says about the surfaces text sits on: the page background, the background of every simple
 * selector compound (".uk-card-primary"), the containers that inherit the page's text colours, and the surface behind
 * the text of a selector. ContrastReport measures with it and SeeThroughText corrects the generated scheme with it, so
 * both see the same surface behind a text.
 *
 * The surface behind a text:
 * - the rule's own background (buttons, badges, labels), over the surface behind it;
 * - else the nearest selector compound with a known background (".uk-card-primary.uk-card-body" sits on
 *   ".uk-card-primary"; :where()/:is() unwrapped). A rule that sets its own background to nothing starts at the next
 *   compound, and a see-through surface is laid over the surface the rest of the selector names;
 * - else the page background, unless the selector depends on an inverse context (.uk-light, overlays) whose background
 *   is not in the sheet.
 * Text whose own rule paints a background the sheet cannot tell (gradient, image, var()) has no known surface.
 *
 * Part of the port of spike/contrast/report.mjs (see ContrastReport): the same operations in the same order. Two
 * cases leave the reference, which gave false pairs there: a rule that sets its own background to nothing, and a
 * see-through surface inside another surface.
 *
 * @phpstan-import-type Color from ColorRemap
 * @phpstan-type Rule array{selectors: list<string>, decls: array<string, string>, media: string}
 */
final class Surfaces
{
    /** Interaction states and generated content: not the text a visitor reads at rest. */
    public const STATE = '/:(?:hover|focus|focus-visible|focus-within|active|disabled|checked|indeterminate|invalid|visited|target)\b|::(?:placeholder|selection|-webkit-|-moz-)|::?(?:before|after)\b/';

    /** Not text, or text over an image: SVG fills, icons, list markers, form controls, lightbox captions. */
    public const SKIP = '/\.uk-svg-|\.uk-icon(?:-link|-button)?\b|::marker|\bsvg\b|\boption\b|\.uk-(?:checkbox|radio|range|lightbox)\b/';

    private const COLOR = '/#[0-9a-f]{3,8}\b|\b(?:rgba?|hsla?)\([^)]*\)|\b(?:white|black|transparent)\b/i';

    private const INVERSE = '/\.uk-(?:light|dark)\b|\.uk-overlay|\.uk-inverse|\[class\*=/';

    private const CONTAINER = '/\.uk-(?:section|card|tile|navbar-container|dropdown|navbar-dropdown|modal-dialog|offcanvas-bar|background|table-striped|table-hover|overlay-default)\b/';

    /** @var list<Rule> the rules that count: not in print, keyframes, a font face or a page box */
    public readonly array $rules;

    /** @var Color */
    public readonly array $page;

    /** @var Color the page's text colour, laid over the page */
    public readonly array $text;

    /** @var array<string, Color> the text colours set for the whole page, by compound ("a", ".uk-text-muted"); "html" is the page's own */
    public readonly array $roles;

    /** @var list<array{0: string, 1: Color, 2: string|null}> each container: its selector, its background over what is behind it, its surface */
    public readonly array $containers;

    /** @var array<string, array<string, true>> per surface, the compounds whose text colour is set inside it */
    public readonly array $scoped;

    /** @var array<string, Color> the backgrounds of simple compounds, as the sheet has them */
    private readonly array $surfaces;

    /** @var list<array{0: string, 1: list<string>}> the same compounds with their classes and tags, the most specific first */
    private readonly array $known;

    public function __construct(string $css)
    {
        $this->rules = self::rules($css);
        $plain = array_values(array_filter($this->rules, fn(array $r): bool => $r['media'] === ''));
        $decl = function (string $sel, string $prop) use ($plain): ?string {
            for ($i = count($plain) - 1; $i >= 0; $i--) {
                if (in_array($sel, $plain[$i]['selectors'], true) && isset($plain[$i]['decls'][$prop])) {
                    return $plain[$i]['decls'][$prop];
                }
            }

            return null;
        };
        $this->page = self::colourOf($decl('html', 'background') ?? $decl('html', 'background-color')) ?? [255.0, 255.0, 255.0, 1.0];
        $this->text = self::over(self::colourOf($decl('html', 'color')) ?? [0.0, 0.0, 0.0, 1.0], $this->page);

        // Backgrounds of simple compounds (".uk-card-primary", ".uk-navbar-container:not(…)" -> stripped).
        $surfaces = [];
        foreach ($plain as $r) {
            $bg = self::background($r['decls']);
            if ($bg === null || $bg[3] == 0) {
                continue;
            }
            foreach ($r['selectors'] as $s) {
                $c = self::compounds($s);
                if (count($c) === 1 && preg_match(self::STATE, $s) !== 1) {
                    $surfaces[$c[0]] = $bg;
                }
            }
        }
        $this->surfaces = $surfaces;

        // A compound sits on a surface when it holds all of the surface's classes/tags; the most
        // specific one wins.
        $known = [];
        foreach (array_keys($surfaces) as $k) {
            $known[] = [(string) $k, self::parts((string) $k)];
        }
        usort($known, fn(array $a, array $b): int => count($b[1]) <=> count($a[1]));
        $this->known = $known;

        // Inheritance: inside a container surface, every global text colour the surface does not
        // redefine (links, headings, muted text, table cells…) sits on the surface's background.
        $roles = ['html' => $this->text];
        $scoped = [];
        foreach ($plain as $r) {
            $fg = self::colourOf($r['decls']['color'] ?? null);
            $bg = self::background($r['decls']);
            if ($fg === null || ($bg !== null && $bg[3] > 0) || self::unknownBackground($r['decls'])) {
                continue;
            }
            foreach ($r['selectors'] as $s) {
                if (preg_match(self::STATE, $s) === 1 || preg_match(self::SKIP, $s) === 1) {
                    continue;
                }
                $chain = self::compounds($s);
                if ($chain === []) {
                    continue;
                }
                $ctx = $this->under($chain);
                if ($ctx !== null) {
                    $scoped[$ctx][$chain[0]] = true;
                } elseif (self::pageWide($s, $chain)) {
                    $roles[$chain[0]] = $fg;
                }
            }
        }
        $this->roles = $roles;
        $this->scoped = $scoped;

        $containers = [];
        foreach ($plain as $r) {
            $bg = self::background($r['decls']);
            if ($bg === null || $bg[3] == 0 || isset($r['decls']['color'])) {
                continue;
            }
            foreach ($r['selectors'] as $s) {
                if (preg_match(self::CONTAINER, self::compounds($s)[0] ?? '') === 1 && preg_match(self::INVERSE, $s) !== 1 && preg_match('/:(?:hover|focus|active)/', $s) !== 1) {
                    $ctx = $this->surface(array_slice(self::compounds($s), 1));
                    $containers[] = [$s, self::over($bg, $ctx[1] ?? $this->page), $this->under(self::compounds($s))];
                }
            }
        }
        $this->containers = $containers;
    }

    /**
     * The opaque colour behind the text of $selector, in a rule that holds $decls, and how it was found.
     *
     * @param array<string, string> $decls
     *
     * @return array{0: Color, 1: string}|null null when the sheet cannot tell
     */
    public function behind(string $selector, array $decls): ?array
    {
        if (self::unknownBackground($decls)) {
            return null;
        }

        $own = self::background($decls);
        $chain = self::compounds($selector);
        if ($own !== null && $own[3] > 0) {
            // A translucent background shows the surface behind it: the context's, else the page's.
            $ctx = $this->surface(array_slice($chain, 1));
            if ($own[3] < 1 && $ctx === null && preg_match(self::INVERSE, $selector) === 1) {
                return null;
            }

            return [self::over($own, $ctx[1] ?? $this->page), $ctx !== null ? "rule on {$ctx[0]}" : 'rule'];
        }

        // A rule that makes its own background transparent shows what is behind the element, not the background its own
        // compound has elsewhere in the sheet.
        $ctx = $this->surface(self::transparent($decls) ? array_slice($chain, 1) : $chain);
        if ($ctx !== null) {
            return [$ctx[1], "on {$ctx[0]}"];
        }

        return preg_match(self::INVERSE, $selector) !== 1 && preg_match('/\bhtml\b/', $selector) !== 1 ? [$this->page, 'on page'] : null;
    }

    /**
     * The surfaces of the containers that take their text colour from a rule for $selector: a colour set for the whole
     * page, in containers that do not set it themselves.
     *
     * @return list<Color>
     */
    public function inherited(string $selector): array
    {
        $chain = self::compounds($selector);
        if ($chain === [] || $this->under($chain) !== null || !self::pageWide($selector, $chain)) {
            return [];
        }

        $out = [];
        foreach ($this->containers as [, $bg, $key]) {
            $own = $key !== null ? ($this->scoped[$key] ?? []) : [];
            if (!isset($own[$chain[0]]) && !($key !== null && isset($own[$key]))) {
                $out[] = $bg;
            }
        }

        return $out;
    }

    /**
     * The surface a chain of compounds (subject first) sits on: the first compound that holds a known surface.
     *
     * @param list<string> $chain
     */
    private function under(array $chain): ?string
    {
        return $this->surface($chain)[0] ?? null;
    }

    /**
     * The surface a chain of compounds (subject first) sits on, and its colour. A see-through surface shows what is
     * behind it: the surface the rest of the chain names, else the page.
     *
     * @param list<string> $chain
     *
     * @return array{0: string, 1: Color}|null
     */
    private function surface(array $chain): ?array
    {
        foreach ($chain as $i => $c) {
            $have = array_flip(self::parts($c));
            foreach ($this->known as [$key, $need]) {
                if (array_diff_key(array_flip($need), $have) === []) {
                    $colour = $this->surfaces[$key];

                    return [$key, $colour[3] < 1 ? self::over($colour, $this->surface(array_slice($chain, $i + 1))[1] ?? $this->page) : $colour];
                }
            }
        }

        return null;
    }

    /**
     * A selector that sets a text colour for the whole page: outside an inverse context, and not the page itself.
     *
     * @param non-empty-list<string> $chain
     */
    private static function pageWide(string $selector, array $chain): bool
    {
        return preg_match(self::INVERSE, $selector) !== 1 && preg_match('/^(?:html|body|\*)$/', $chain[0]) !== 1;
    }

    /** @return list<Rule> */
    private static function rules(string $css): array
    {
        $src = (string) preg_replace(['~/\*.*?\*/~s', '/url\([^)]*\)/'], ['', 'url()'], $css);
        $out = [];
        $stack = [];
        $buf = '';
        foreach (preg_split('/([{}])/', $src, -1, PREG_SPLIT_DELIM_CAPTURE | PREG_SPLIT_NO_EMPTY) ?: [] as $token) {
            if ($token === '{') {
                $stack[] = trim($buf);
                $buf = '';
            } elseif ($token === '}') {
                $prelude = array_pop($stack) ?? '';
                if (trim($buf) !== '' && !str_starts_with($prelude, '@')) {
                    $ctx = array_values(array_filter($stack, fn(string $p): bool => str_starts_with($p, '@')));
                    if (!self::unseen($ctx)) {
                        $out[] = ['selectors' => self::selectors($prelude), 'decls' => self::declarations($buf), 'media' => implode(' ', $ctx)];
                    }
                }
                $buf = '';
            } else {
                $buf .= $token;
            }
        }

        return $out;
    }

    /**
     * At-rules whose content is not on the screen: print, keyframes, a font face, a page box.
     *
     * @param list<string> $atRules what a rule is inside of: at-rules, and selectors that count for nothing here
     */
    public static function unseen(array $atRules): bool
    {
        return array_filter($atRules, fn(string $p): bool => preg_match('/^@(?:keyframes|-webkit-keyframes|font-face|page|media\s+print)/', $p) === 1) !== [];
    }

    /**
     * The declarations of a block, by property; "!important" is left out.
     *
     * @return array<string, string>
     */
    public static function declarations(string $block): array
    {
        $decls = [];
        foreach (explode(';', $block) as $d) {
            $i = strpos($d, ':');
            if ($i !== false && $i > 0) {
                $decls[strtolower(trim(substr($d, 0, $i)))] = trim((string) preg_replace('/!important/', '', substr($d, $i + 1), 1));
            }
        }

        return $decls;
    }

    /** @return list<string> a selector list split at its top-level commas */
    public static function selectors(string $list): array
    {
        $parts = [];
        $depth = 0;
        $cur = '';
        foreach (str_split($list) as $ch) {
            if ($ch === '(') {
                $depth++;
            }
            if ($ch === ')') {
                $depth--;
            }
            if ($ch === ',' && $depth === 0) {
                $parts[] = trim($cur);
                $cur = '';
            } else {
                $cur .= $ch;
            }
        }
        if (trim($cur) !== '') {
            $parts[] = trim($cur);
        }

        return $parts;
    }

    /**
     * Colour of a `color`/`background(-color)` value; null for images, gradients, var().
     *
     * @return Color|null
     */
    public static function colourOf(?string $value): ?array
    {
        if ($value === null || $value === '' || preg_match('/gradient|url\(|var\(|inherit|initial|currentcolor/i', $value) === 1) {
            return null;
        }
        if (preg_match(self::COLOR, $value, $m) !== 1) {
            return null;
        }
        $c = ColorRemap::parse($m[0]);

        return $c !== null && array_filter($c, fn(float $n): bool => !is_finite($n)) === [] ? $c : null;
    }

    /**
     * The rule paints its own background with something that is not a plain colour (gradient,
     * image, var()): the text on it cannot be checked from the sheet.
     *
     * @param array<string, string> $decls
     */
    private static function unknownBackground(array $decls): bool
    {
        foreach (['background', 'background-color', 'background-image'] as $prop) {
            if (isset($decls[$prop]) && preg_match('/gradient|url\(|var\(/i', $decls[$prop]) === 1) {
                return true;
            }
        }

        return false;
    }

    /**
     * The rule sets its own background to nothing: "transparent", a colour with an alpha of 0, or "none" (minified to
     * "0 0").
     *
     * @param array<string, string> $decls
     */
    private static function transparent(array $decls): bool
    {
        $value = $decls['background-color'] ?? $decls['background'] ?? '';

        return (self::colourOf($value)[3] ?? 1.0) == 0 || preg_match('/^(?:none|0 0)$|\btransparent\b/i', $value) === 1;
    }

    /** ":where(.a:not(.b)) > *" -> ".a:not(.b) > *" (nested parentheses kept). */
    private static function unwrap(string $selector): string
    {
        $out = $selector;
        while (preg_match('/:(?:where|is)\(/', $out, $m, PREG_OFFSET_CAPTURE) === 1) {
            $i = $m[0][1];
            $open = (int) strpos($out, '(', $i);
            $depth = 0;
            $j = $open;
            for ($n = strlen($out); $j < $n; $j++) {
                if ($out[$j] === '(') {
                    $depth++;
                }
                if ($out[$j] === ')' && --$depth === 0) {
                    break;
                }
            }
            $out = substr($out, 0, $i) . substr($out, $open + 1, $j - $open - 1) . substr($out, $j + 1);
        }

        return $out;
    }

    /**
     * Compounds of a selector, subject first, pseudo-classes stripped: ".a .b > .c:not(.d)" -> [".c", ".b", ".a"].
     *
     * @return list<string>
     */
    private static function compounds(string $selector): array
    {
        $bare = (string) preg_replace('/:not\([^)]*\)|::?[\w-]+(?:\([^)]*\))?/', '', self::unwrap($selector));

        return array_reverse(preg_split('/\s*[\s>+~]\s*/', $bare, -1, PREG_SPLIT_NO_EMPTY) ?: []);
    }

    /**
     * @param array<string, string> $decls
     *
     * @return Color|null
     */
    private static function background(array $decls): ?array
    {
        return self::colourOf($decls['background-color'] ?? $decls['background'] ?? null);
    }

    /** @return list<string> classes, ids, tags and attribute selectors of a compound */
    private static function parts(string $compound): array
    {
        preg_match_all('/[.#]?[\w-]+|\[[^\]]*\]/', $compound, $m);

        return $m[0];
    }

    /**
     * $fg laid over $bg.
     *
     * @param Color $fg
     * @param Color $bg
     *
     * @return Color
     */
    public static function over(array $fg, array $bg): array
    {
        [$r, $g, $b, $a] = $fg;

        return [$r * $a + $bg[0] * (1 - $a), $g * $a + $bg[1] * (1 - $a), $b * $a + $bg[2] * (1 - $a), 1.0];
    }

    /**
     * WCAG 2 contrast ratio of two opaque colours.
     *
     * @param Color $x
     * @param Color $y
     */
    public static function contrast(array $x, array $y): float
    {
        [$a, $b] = [ColorRemap::luminance($x), ColorRemap::luminance($y)];

        return (max($a, $b) + 0.05) / (min($a, $b) + 0.05);
    }
}
