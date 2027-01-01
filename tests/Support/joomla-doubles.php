<?php

/*
 * Minimal test doubles for the Joomla pieces the Joomla adapter touches: the database, the container that hands it out,
 * and the plugin class's parents. Unit tests run without Joomla; these mirror only the behaviour the adapter relies on.
 * The real signatures are checked by PHPStan against Joomla's own code (phpstan.neon, phpstan.joomla5.neon).
 */

declare(strict_types=1);

namespace Joomla\Database {
    if (!interface_exists(DatabaseInterface::class)) {
        interface QueryInterface {}

        /** As in Joomla 5.4: no createQuery() here, only the drivers have it. */
        interface DatabaseInterface {}

        abstract class DatabaseDriver implements DatabaseInterface {}
    }
}

namespace Joomla\CMS {
    if (!class_exists(Factory::class)) {
        class Factory
        {
            public static function getContainer(): object
            {
                return $GLOBALS['joomla_test']['container'];
            }

            /** The site's application: its language is English unless a test says otherwise. */
            public static function getApplication(): object
            {
                return new class {
                    public function getLanguage(): object
                    {
                        return new class {
                            public function getTag(): string
                            {
                                return $GLOBALS['joomla_test']['language'] ?? 'en-GB';
                            }
                        };
                    }
                };
            }
        }
    }
}

namespace Joomla\CMS\Log {
    if (!class_exists(Log::class)) {
        /** Keeps what the adapter logs, for a test to read. */
        class Log
        {
            public const ERROR = 8;

            public const WARNING = 16;

            public const INFO = 64;

            /** @var list<array{0: string, 1: int, 2: string}> */
            public static array $added = [];

            public static function add(string $entry, int $priority = self::INFO, string $category = ''): void
            {
                self::$added[] = [$entry, $priority, $category];
            }
        }
    }
}

namespace Joomla\CMS\Application {
    if (!interface_exists(CMSApplicationInterface::class)) {
        interface CMSApplicationInterface {}

        abstract class CMSApplication implements CMSApplicationInterface {}
    }
}

namespace Joomla\CMS\Plugin {
    use Joomla\CMS\Application\CMSApplicationInterface;

    if (!class_exists(CMSPlugin::class)) {
        abstract class CMSPlugin
        {
            private ?CMSApplicationInterface $application = null;

            public function setApplication(CMSApplicationInterface $application): void
            {
                $this->application = $application;
            }

            protected function getApplication(): ?CMSApplicationInterface
            {
                return $this->application;
            }
        }
    }
}

namespace Joomla\CMS\Event\Plugin {
    if (!class_exists(AjaxEvent::class)) {
        class AjaxEvent {}
    }
}

namespace Joomla\Event {
    if (!interface_exists(SubscriberInterface::class)) {
        interface SubscriberInterface {}

        final class Priority
        {
            public const LOW = -2;
        }
    }
}

namespace DarkMode\Tests {
    use Joomla\CMS\Application\CMSApplicationInterface;
    use Joomla\Database\DatabaseDriver;
    use Joomla\Database\DatabaseInterface;
    use Joomla\Database\QueryInterface;

    /** Records what the adapter asks for, part by part. */
    final class FakeQuery implements QueryInterface
    {
        /** @var list<array{0: string, 1: mixed}> */
        public array $parts = [];

        /** @var array<string, mixed> */
        public array $bound = [];

        public function __construct(public readonly string $madeBy) {}

        /** @param array<int, mixed> $arguments */
        public function __call(string $name, array $arguments): static
        {
            $this->parts[] = [$name, $arguments[0] ?? null];

            return $this;
        }

        public function bind(string $key, mixed &$value): static
        {
            $this->bound[$key] = $value;

            return $this;
        }
    }

    /** What every driver and the bare interface share here; $rows, $result and $affected are the answers. */
    trait AnswersQueries
    {
        /** @var list<FakeQuery> */
        public array $queries = [];

        public mixed $rows = [];

        public mixed $result = null;

        /** @var list<int> one entry per execute(), the last one repeats */
        public array $affected = [1];

        public mixed $quoteNameGives = null;

        public function quoteName(mixed $name): mixed
        {
            return $this->quoteNameGives ?? "`{$name}`";
        }

        public function quote(string $text): string
        {
            return "'{$text}'";
        }

        public function setQuery(FakeQuery $query): static
        {
            $this->queries[] = $query;

            return $this;
        }

        public function loadObjectList(): mixed
        {
            return $this->rows;
        }

        public function loadResult(): mixed
        {
            return $this->result;
        }

        public function execute(): bool
        {
            return true;
        }

        public function getAffectedRows(): int
        {
            return count($this->affected) > 1 ? (int) array_shift($this->affected) : $this->affected[0];
        }
    }

    /** A driver, as every real site has: Joomla 5.4 and 6 both give it createQuery(). */
    final class FakeDriver extends DatabaseDriver
    {
        use AnswersQueries;

        public function createQuery(): FakeQuery
        {
            return new FakeQuery('createQuery');
        }

        public function getQuery(bool $new = false): FakeQuery
        {
            return new FakeQuery('getQuery');
        }
    }

    /** Only what Joomla 5.4's interface declares. */
    final class BareDatabase implements DatabaseInterface
    {
        use AnswersQueries;

        public function getQuery(bool $new = false): FakeQuery
        {
            return new FakeQuery($new ? 'getQuery(true)' : 'getQuery()');
        }
    }

    final class FakeContainer
    {
        public function __construct(private readonly mixed $database) {}

        public function get(string $id): mixed
        {
            return $id === DatabaseInterface::class ? $this->database : null;
        }
    }

    /** An application that is not the class a site runs: Joomla's types allow it, the plugin must not trust it. */
    final class OtherApplication implements CMSApplicationInterface
    {
        public function isClient(string $name): bool
        {
            return true;
        }

        public function getIdentity(): object
        {
            return new class {
                public function authorise(string $action): bool
                {
                    return true;
                }
            };
        }
    }
}
