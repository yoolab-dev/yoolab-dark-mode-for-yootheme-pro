<?php

/*
 * Test doubles for what the customizer's capture routes and the head listener take from YOOtheme:
 * request, response, uploaded file, font loader, path and a metadata entry. They mirror only the
 * behaviour the core relies on (see stubs/yootheme.stub). Config and Metadata are in header-doubles.php.
 */

declare(strict_types=1);

namespace YOOtheme {
    if (!class_exists(Path::class)) {
        class Path
        {
            public static function get(string $path, ?string $base = null): string
            {
                return ($base === null ? '' : $base . '/') . $path;
            }
        }
    }
}

namespace YOOtheme\View {
    if (!class_exists(MetadataObject::class)) {
        class MetadataObject
        {
            /** @param array<string, mixed> $attributes */
            public function __construct(private readonly array $attributes = []) {}

            /** @return array<string, mixed> */
            public function getAttributes(): array
            {
                return $this->attributes;
            }
        }
    }
}

namespace YOOtheme\Http {
    if (!class_exists(Request::class)) {
        class Request
        {
            /** @param array<string, mixed> $params */
            public function __construct(private readonly array $params = [], private readonly ?object $file = null) {}

            public function getParam(string $key, mixed $default = null): mixed
            {
                return $this->params[$key] ?? $default;
            }

            public function getUploadedFile(string $key): ?object
            {
                return $key === 'files' ? $this->file : null;
            }
        }

        /** Immutable like the real one: each with*() answers a changed copy. */
        class Response
        {
            public int $status = 200;

            public mixed $json = null;

            public function withStatus(int $code, string $reasonPhrase = ''): static
            {
                $copy = clone $this;
                $copy->status = $code;

                return $copy;
            }

            public function withJson(mixed $data, ?int $status = null, int $options = 0): static
            {
                $copy = clone $this;
                $copy->json = $data;

                return $copy;
            }
        }
    }
}

namespace YOOtheme\Theme\Styler {
    if (!class_exists(StyleFontLoader::class)) {
        class StyleFontLoader
        {
            /** @var list<array{0: string, 1: string}> the calls css() got */
            public array $asked = [];

            /**
             * @param list<string> $match what parse() finds: [the @import rule, its URL], or nothing
             * @param string|\Exception|null $local what css() answers: the local rules, a failure, or nothing
             */
            public function __construct(private readonly array $match = [], private readonly string|\Exception|null $local = null) {}

            /** @return list<string> */
            public function parse(string $source): array
            {
                return $this->match !== [] && str_contains($source, $this->match[0]) ? $this->match : [];
            }

            public function css(string $url, string $basePath): ?string
            {
                $this->asked[] = [$url, $basePath];

                return $this->local instanceof \Exception ? throw $this->local : $this->local;
            }
        }
    }
}

namespace DarkMode\Tests {
    use DarkMode\Platform;
    use DarkMode\SheetStore;
    use DarkMode\State;

    /** The file the customizer posts: base64 of the JSON {css, rtl}. */
    final class FakeUpload
    {
        public function __construct(private readonly string $body, private readonly int $error = UPLOAD_ERR_OK, private readonly ?int $size = null) {}

        /** @param array<string, mixed> $sheets */
        public static function of(array $sheets): self
        {
            return new self(base64_encode((string) json_encode($sheets)));
        }

        public function getStream(): string
        {
            return $this->body;
        }

        public function getSize(): ?int
        {
            return $this->size ?? strlen($this->body);
        }

        public function getError(): int
        {
            return $this->error;
        }
    }

    /** A platform that remembers what was saved and logged, with rights a test can take away. */
    final class RecordingPlatform implements Platform
    {
        /** @var list<State> */
        public array $saved = [];

        /** @var list<array{0: string, 1: string, 2: array<string, scalar|null>}> */
        public array $logged = [];

        /** The generation whose hint was dismissed on this site; 0: none. */
        public int $dismissed = 0;

        public function __construct(private readonly SheetStore $store, public ?State $state = null, public bool $can = true) {}

        public function store(): SheetStore
        {
            return $this->store;
        }

        public function state(int $themeId): ?State
        {
            return $this->state;
        }

        public function saveState(State $state): void
        {
            $this->saved[] = $this->state = $state;
        }

        public function clearState(int $themeId): void
        {
            $this->state = null;
        }

        public function canCapture(): bool
        {
            return $this->can;
        }

        public function dismissedGeneration(): int
        {
            return $this->dismissed;
        }

        public function dismissGeneration(int $generation): void
        {
            $this->dismissed = $generation;
        }

        public function locale(): string
        {
            return 'en_GB';
        }

        public function log(string $level, string $event, array $fields = []): void
        {
            $this->logged[] = [$level, $event, $fields];
        }

        /** @return list<string> "LEVEL event" of everything logged */
        public function events(): array
        {
            return array_map(static fn(array $entry): string => $entry[0] . ' ' . $entry[1], $this->logged);
        }
    }
}
