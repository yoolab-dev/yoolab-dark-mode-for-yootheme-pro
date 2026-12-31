<?php

declare(strict_types=1);

use DarkMode\ContrastView;
use DarkMode\Scheme;

/** One group of a contrast check, as SheetStore::contrast() answers it. */
function pair(array $change = []): array
{
    return $change + ['fg' => '#777777', 'bg' => '#111111', 'ratio' => 4.123, 'main' => 7.0, 'min' => 4.5, 'kind' => 'text', 'count' => 1, 'examples' => ['.uk-text-muted']];
}

const NOTE = '<p class="description">Static check of the stylesheets: the pairs come from the CSS, not from your pages, so some may not appear on your site. Images, gradients and colours set on single elements are not checked.</p>';

it('says that nothing got harder to read, and in which scheme', function (Scheme $alt, string $name) {
    expect(ContrastView::html(['groups' => [], 'total' => 0], $alt, 'table'))
        ->toBe("<p data-darkmode-contrast-ok><strong>No contrast regressions: every text colour is at least as readable in the {$name} scheme as in your main style.</strong></p>" . NOTE);
})->with(['dark' => [Scheme::Dark, 'dark'], 'light' => [Scheme::Light, 'light']]);

it('prints one pair as a table row, with both ratios and where it is used', function () {
    expect(ContrastView::html(['groups' => [pair()], 'total' => 1], Scheme::Dark, 'widefat striped'))->toBe(
        '<p data-darkmode-contrast-total="1"><strong>1 colour pair is harder to read in the dark scheme than in your main style</strong> (lowest contrast first).'
        . ' WCAG asks for 4.5:1, or 3:1 for headings. Adjust these colours in the alternate style, or capture another one.</p>'
        . '<table class="widefat striped" data-darkmode-contrast><thead><tr><th scope="col">Text on background</th><th scope="col">Contrast</th><th scope="col">Main style</th><th scope="col">Where (CSS selectors)</th></tr></thead><tbody>'
        . '<tr data-darkmode-contrast-pair="#777777/#111111"><td><span style="display:inline-block;padding:2px 10px;border:1px solid #8c8f94;color:#777777;background:#111111">Aa</span> <code>#777777</code> on <code>#111111</code></td>'
        . '<td><strong>4.12:1</strong> (minimum 4.5:1)</td><td>7.00:1</td><td><code>.uk-text-muted</code></td></tr>'
        . '</tbody></table>' . NOTE,
    );
});

it('counts the pairs, says how many are shown and how many more selectors there are', function () {
    $html = ContrastView::html([
        'groups' => [
            pair(['min' => 3.0, 'main' => null, 'count' => 5, 'examples' => ['h1', 'h2 > a']]),
            pair(['fg' => '#888888', 'ratio' => 2.0, 'min' => 4.25, 'count' => 2, 'examples' => ['a', 'b']]),
        ],
        'total' => 3,
    ], Scheme::Light, 'table');

    expect($html)
        ->toContain('<p data-darkmode-contrast-total="3"><strong>3 colour pairs are harder to read in the light scheme than in your main style</strong> (lowest contrast first, 2 shown). WCAG')
        ->toContain('<td><strong>4.12:1</strong> (minimum 3:1)</td><td>not in the main style</td><td><code>h1</code><br><code>h2 &gt; a</code><br>and 3 more</td></tr>')
        ->toContain('<td><strong>2.00:1</strong> (minimum 4.3:1)</td><td>7.00:1</td><td><code>a</code><br><code>b</code></td></tr>')
        ->and(substr_count($html, '<tr data-darkmode-contrast-pair='))->toBe(2)
        ->and(substr_count($html, 'more'))->toBe(1);
});

it('says nothing of "shown" when every pair is in the table', function () {
    expect(ContrastView::html(['groups' => [pair(), pair(['fg' => '#666666'])], 'total' => 2], Scheme::Dark, 'table'))
        ->toContain('2 colour pairs are harder to read in the dark scheme than in your main style</strong> (lowest contrast first). WCAG');
});

it('escapes everything that comes from the stylesheet or the caller', function () {
    $evil = '"><script>alert(1)</script>';
    $html = ContrastView::html(['groups' => [pair(['fg' => $evil, 'bg' => "'" . $evil, 'examples' => ['a[title="<b>"]', "b'c"]])], 'total' => 1], Scheme::Dark, 'table' . $evil);

    expect($html)
        ->not->toContain('<script>')
        ->toContain('<table class="table&quot;&gt;&lt;script&gt;alert(1)&lt;/script&gt;" data-darkmode-contrast>')
        ->toContain('data-darkmode-contrast-pair="&quot;&gt;&lt;script&gt;alert(1)&lt;/script&gt;/&#039;&quot;&gt;&lt;script&gt;alert(1)&lt;/script&gt;"')
        ->toContain('color:&quot;&gt;&lt;script&gt;alert(1)&lt;/script&gt;;background:&#039;&quot;&gt;')
        ->toContain('<code>a[title=&quot;&lt;b&gt;&quot;]</code><br><code>b&#039;c</code>');
});

it('replaces bytes that are not UTF-8 rather than printing nothing', function () {
    expect(ContrastView::html(['groups' => [pair(['examples' => ["a\xFFb"]])], 'total' => 1], Scheme::Dark, 'table'))->toContain("<code>a\u{FFFD}b</code>");
});
