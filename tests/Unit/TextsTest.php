<?php

declare(strict_types=1);

namespace YOOtheme {
    // YOOtheme's own interface, as far as Translations uses it.
    if (!interface_exists(Translator::class)) {
        interface Translator
        {
            public function getLocale(): string;

            public function addResource($resource, ?string $locale = null): self;
        }
    }
}

namespace {
    use DarkMode\ContrastView;
    use DarkMode\Scheme;
    use DarkMode\Texts;
    use DarkMode\Translations;
    use YOOtheme\Translator;

    const TEXT_MODULES = __DIR__ . '/../../modules';

    // YOOtheme's own words: it translates them itself, or leaves them in English in its own fields.
    const YOOTHEME_WORDS = ['Style', 'Labels', 'Settings', 'General', 'Auto', 'Toggle'];

    /** @return list<string> every text the plugin shows through Texts or YOOtheme's translator, as written in the source */
    function ownTexts(): array
    {
        $quoted = "'((?:[^'\\\\]|\\\\.)*+)'";
        $find = static function (string $file, string ...$patterns): array {
            $found = [];
            foreach ($patterns as $pattern) {
                preg_match_all($pattern, (string) file_get_contents($file), $match);
                array_push($found, ...array_merge(...array_slice($match, 1)));
            }

            return $found;
        };

        $texts = [
            'Dark Mode', 'Text on background', 'Contrast', 'Main style', 'Where (CSS selectors)', 'light', 'dark',
            ...$find(TEXT_MODULES . '/darkmode/assets/customizer.js', "/\\\$t\\(\\s*{$quoted}/"),
            ...$find(TEXT_MODULES . '/darkmode/elements/darkmode_toggle/element.php', "/'(?:label|description|text|title)' => {$quoted}/", "/{$quoted} => '(?:icon|segmented)'/"),
            ...$find(TEXT_MODULES . '/darkmode/src/DarkImages.php', "/'(?:label|description|text)' => {$quoted}/"),
            ...$find(TEXT_MODULES . '/darkmode/src/HeaderToggle.php', "/'(?:label|description|text)' => {$quoted}/"),
        ];
        $files = [
            ...(glob(TEXT_MODULES . '/darkmode/src/*.php') ?: []),
            ...(glob(TEXT_MODULES . '/darkmode-joomla/src/*.php') ?: []),
            ...(glob(TEXT_MODULES . '/darkmode-joomla/src/Field/*.php') ?: []),
            TEXT_MODULES . '/darkmode/elements/darkmode_toggle/templates/template.php',
        ];
        foreach ($files as $file) {
            array_push($texts, ...$find(
                $file,
                "/(?:texts(?:\\(\\\$\\w+\\))?|\\))->get\\({$quoted}/",
                "/(?:\\\$t|\\\$warning|\\\$bold)\\({$quoted}/",
                "/new (?:InvalidSheet|\\\\RuntimeException)\\((?:sprintf\\()?{$quoted}/",
                "/const FAILED = {$quoted}/",
            ));
            // A choice between two texts; class names and markup are not texts.
            array_push($texts, ...array_filter(
                $find($file, "/\\?\\s+{$quoted}\\s*:\\s*{$quoted}/"),
                static fn(string $text): bool => preg_match('/^\w[^<]* /', $text) === 1,
            ));
        }
        $texts = array_map(static fn(string $text): string => str_replace(["\\'", '\\\\'], ["'", '\\'], $text), $texts);

        return array_values(array_diff(array_unique($texts), YOOTHEME_WORDS, ['variant', 'app.isCustomizer']));
    }

    it('picks the language file', function (string $locale, ?string $expected) {
        $file = Texts::file($locale);

        expect($file === null ? null : basename($file))->toBe($expected);
    })->with([
        ['pt_BR', 'pt_BR.json'],
        ['pt-BR', 'pt_BR.json'],
        ['pt_PT', 'pt_BR.json'],
        ['pt', 'pt_BR.json'],
        ['en_US', null],
        ['nl_NL', null],
        ['../pt', null],
        ['pt/../../pt_BR', null],
        ["pt_BR\n", null],
        ['PT', null],
        ['', null],
    ]);

    it('has every text of ours in every language, with the same placeholders', function (string $file) {
        $strings = json_decode((string) file_get_contents($file), true, flags: JSON_THROW_ON_ERROR);

        expect(array_keys($strings))->toEqualCanonicalizing(ownTexts());
        foreach ($strings as $english => $text) {
            preg_match_all('/%\w+%|%[sd]/', $english, $wanted);
            preg_match_all('/%\w+%|%[sd]/', $text, $given);
            expect(trim($text))->not->toBe('')->and($given[0])->toEqualCanonicalizing($wanted[0]);
            // sprintf fills %s and %d by their order.
            if (preg_match('/%[sd]/', $english) === 1) {
                expect($given[0])->toBe($wanted[0]);
            }
        }
    })->with(glob(TEXT_MODULES . '/darkmode/languages/*.json') ?: []);

    it('translates, fills in the values, and leaves the rest in English', function () {
        $texts = new Texts('pt-BR');

        expect($texts->get('Dismiss'))->toBe('Dispensar')
            ->and($texts->get('%s scheme captured on %s.', $texts->get('dark'), '100 %'))->toBe('Esquema escuro capturado em 100 %.')
            ->and($texts->get('Not one of ours, 100 %'))->toBe('Not one of ours, 100 %')
            ->and(new Texts('en_GB')->get('and %d more', 3))->toBe('and 3 more');
    });

    it('finds the text of an exception, whose values are already in it', function (string $english, string $expected) {
        expect(new Texts('pt_BR')->message($english))->toBe($expected);
    })->with([
        ['The stylesheet is empty.', 'A folha de estilos está vazia.'],
        ['Unable to read theme.9.css.', 'Não foi possível ler theme.9.css.'],
        ['The stylesheet is larger than 2097152 bytes.', 'A folha de estilos tem mais de 2097152 bytes.'],
        ['The stylesheet is larger than many bytes.', 'The stylesheet is larger than many bytes.'],
        ['Something else.', 'Something else.'],
    ]);

    it('shows the contrast report in the administrator\'s language', function () {
        $group = ['fg' => '#777777', 'bg' => '#888888', 'ratio' => 1.3, 'main' => null, 'min' => 4.5, 'kind' => 'text', 'count' => 3, 'examples' => ['p']];

        expect(ContrastView::html(['groups' => [$group], 'total' => 2], Scheme::Dark, 'table', 'pt-BR'))
            ->toContain('2 pares de cores são mais difíceis de ler no esquema escuro', '(menor contraste primeiro, 1 na lista).', '</code> sobre <code>', '(mínimo 4.5:1)', 'e mais 2', '<th scope="col">Contraste</th>');
    });

    it('gives the customizer our texts in its language, and nothing in a language we do not have', function (string $locale, array $files) {
        $translator = new class ($locale) implements Translator {
            /** @var list<string> */
            public array $files = [];

            public function __construct(private readonly string $locale) {}

            public function getLocale(): string
            {
                return $this->locale;
            }

            public function addResource($resource, ?string $locale = null): self
            {
                $this->files[] = basename((string) $resource);

                return $this;
            }
        };
        new Translations($translator)->handle();

        expect($translator->files)->toBe($files);
    })->with([['pt_BR', ['pt_BR.json']], ['en_US', []]]);

    it('ships every WordPress text translated, in the file WordPress reads', function () {
        $source = (string) file_get_contents(__DIR__ . '/../../build/wordpress/yoolab-dark-mode-for-yootheme-pro.php');
        foreach (glob(TEXT_MODULES . '/darkmode-wordpress/src/*.php') ?: [] as $file) {
            $source .= file_get_contents($file);
        }
        preg_match_all("/\\b(?:esc_html__|__)\\(\\s*'((?:[^'\\\\]|\\\\.)*+)'/", $source, $match);

        // A .mo file: a table of lengths and offsets for the English texts, one for the translations.
        $mo = (string) file_get_contents(__DIR__ . '/../../build/wordpress/languages/yoolab-dark-mode-for-yootheme-pro-pt_BR.mo');
        $head = unpack('Vmagic/Vrevision/Vcount/Venglish/Vtexts', $mo) ?: [];
        $text = static function (int $table, int $i) use ($mo): string {
            $at = unpack('Vlength/Voffset', $mo, $table + 8 * $i) ?: ['length' => 0, 'offset' => 0];

            return substr($mo, $at['offset'], $at['length']);
        };
        $strings = [];
        for ($i = 0; $i < $head['count']; $i++) {
            $strings[$text($head['english'], $i)] = $text($head['texts'], $i);
        }

        expect($match[1])->not->toBe([]);
        foreach ($match[1] as $english) {
            expect($strings[str_replace("\\'", "'", $english)] ?? '')->not->toBe('', $english);
        }
    });
}
