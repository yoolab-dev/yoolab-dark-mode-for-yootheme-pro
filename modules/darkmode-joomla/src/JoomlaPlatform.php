<?php

declare(strict_types=1);

namespace DarkMode\Joomla;

use DarkMode\Platform;
use DarkMode\SheetStore;
use DarkMode\State;
use DarkMode\Typed;
use Joomla\CMS\Factory;
use Joomla\CMS\Log\Log;
use Joomla\CMS\Uri\Uri;
use Joomla\Database\DatabaseDriver;
use Joomla\Database\DatabaseInterface;
use Joomla\Database\QueryInterface;

/**
 * Joomla: one state per YOOtheme template style (theme id = #__template_styles.id).
 *
 * - Captured sheets: images/darkmode/theme.{id}.alt[.rtl].css (site content: survives updates).
 * - State: this plugin's own #__extensions.custom_data as {"states": {"<id>": {...}}}. The plugin
 *   options form saves `params` only, so saving it never erases a capture.
 * - Beside the states, once for the site: "dismissed_generation", the generation of the generator
 *   whose hint to generate again an administrator dismissed.
 *
 * No YOOtheme dependency, so the admin options field can use it even where YOOtheme is not booted.
 */
final class JoomlaPlatform implements Platform
{
    private ?SheetStore $store = null;

    private const ATTEMPTS = 5;

    private const DISMISSED = 'dismissed_generation';

    /** @var array<string, mixed>|null decoded custom_data, loaded once per request */
    private ?array $data = null;

    /** custom_data exactly as read (the compare value of the next write) */
    private ?string $raw = null;

    public function store(): SheetStore
    {
        return $this->store ??= new SheetStore(
            JPATH_SITE . '/templates/yootheme/css',
            JPATH_ROOT . '/images/darkmode',
            rtrim(Uri::root(), '/') . '/images/darkmode',
            Uri::root(true) . '/templates/yootheme/css',
        );
    }

    public function state(int $themeId): ?State
    {
        $states = $this->load()['states'] ?? [];

        return is_array($states) ? State::fromArray($states[(string) $themeId] ?? null) : null;
    }

    public function saveState(State $state): void
    {
        $this->changeStates(static function (array $states) use ($state): array {
            $states[(string) $state->themeId] = $state->toArray();

            return $states;
        });
    }

    public function clearState(int $themeId): void
    {
        $this->changeStates(static function (array $states) use ($themeId): array {
            unset($states[(string) $themeId]);

            return $states;
        });
    }

    public function dismissedGeneration(): int
    {
        return Typed::int($this->load()[self::DISMISSED] ?? 0);
    }

    public function dismissGeneration(int $generation): void
    {
        $this->change(static function (array $data) use ($generation): array {
            $data[self::DISMISSED] = $generation;

            return $data;
        });
    }

    /** Same right as the plugin's options page (DarkMode::onAjax). */
    public function canCapture(): bool
    {
        $user = Factory::getApplication()->getIdentity();

        return $user !== null && $user->authorise('core.admin');
    }

    public function locale(): string
    {
        return Factory::getApplication()->getLanguage()->getTag();
    }

    public function log(string $level, string $event, array $fields = []): void
    {
        $priority = ['ERROR' => Log::ERROR, 'WARN' => Log::WARNING][$level] ?? Log::INFO;
        Log::add((string) json_encode(['plugin' => 'darkmode', 'event' => $event] + $fields, JSON_UNESCAPED_SLASHES), $priority, 'darkmode');
    }

    /** @return array<string, mixed> */
    private function load(): array
    {
        if ($this->data !== null) {
            return $this->data;
        }

        $db = self::db();
        $query = self::query($db)
            ->select(self::name($db, 'custom_data'))
            ->from(self::name($db, '#__extensions'))
            ->where(self::row($db));
        $raw = $db->setQuery($query)->loadResult();
        $this->raw = is_string($raw) ? $raw : null;
        $decoded = $this->raw !== null && $this->raw !== '' ? json_decode($this->raw, true) : null;

        return $this->data = Typed::map($decoded);
    }

    /**
     * Applies $change to the stored states (see change()).
     *
     * @param callable(array<mixed>): array<mixed> $change
     */
    private function changeStates(callable $change): void
    {
        $this->change(static function (array $data) use ($change): array {
            $data['states'] = $change(is_array($data['states'] ?? null) ? $data['states'] : []);

            return $data;
        });
    }

    /**
     * Applies $change to what is stored with compare-and-swap: the UPDATE only matches while
     * custom_data still holds what this request read. When another admin saved in between (two
     * captures for different styles at once), it re-reads and applies the change again, so
     * neither style's state is lost.
     *
     * @param callable(array<string, mixed>): array<string, mixed> $change
     */
    private function change(callable $change): void
    {
        $db = self::db();

        for ($attempt = 0; $attempt < self::ATTEMPTS; $attempt++) {
            $data = $change($this->load());
            $json = (string) json_encode($data, JSON_UNESCAPED_SLASHES);
            if ($json === $this->raw) {
                return; // nothing changed (MySQL would report 0 affected rows)
            }

            $stored = $json; // bind() takes $json by reference
            $query = self::query($db)
                ->update(self::name($db, '#__extensions'))
                ->set(self::name($db, 'custom_data') . ' = :json')
                ->where(self::row($db))
                ->bind(':json', $json);
            $old = $this->raw;
            if ($old === null) {
                $query->where(self::name($db, 'custom_data') . ' IS NULL');
            } else {
                $query->where(self::name($db, 'custom_data') . ' = :old')->bind(':old', $old);
            }
            $db->setQuery($query)->execute();

            if ($db->getAffectedRows() > 0) {
                $this->data = $data;
                $this->raw = $stored;

                return;
            }

            $this->data = null; // someone else wrote first: read again and retry
        }

        $this->log('ERROR', 'state_write_conflict', ['attempts' => self::ATTEMPTS]);

        throw new \RuntimeException('Another administrator changed the Dark Mode settings at the same time. Reload the page and try again.');
    }

    /** @return list<string> the WHERE clauses that select this plugin's #__extensions row */
    private static function row(DatabaseInterface $db): array
    {
        return [
            self::name($db, 'type') . ' = ' . $db->quote('plugin'),
            self::name($db, 'folder') . ' = ' . $db->quote('system'),
            self::name($db, 'element') . ' = ' . $db->quote('darkmode'),
        ];
    }

    /** Joomla's database. The container declares no type for what it hands out. */
    public static function db(): DatabaseInterface
    {
        $db = Factory::getContainer()->get(DatabaseInterface::class);

        return $db instanceof DatabaseInterface ? $db : throw new \UnexpectedValueException('Joomla has no database');
    }

    /** A new query. Joomla 5.4's DatabaseInterface has no createQuery(), only its drivers have it; Joomla 6 declares it. */
    public static function query(DatabaseInterface $db): QueryInterface
    {
        return $db instanceof DatabaseDriver ? $db->createQuery() : $db->getQuery(true);
    }

    /** quoteName() declares "array|string" whatever it is given; one name gives one string. */
    public static function name(DatabaseInterface $db, string $name): string
    {
        $quoted = $db->quoteName($name);

        return is_string($quoted) ? $quoted : throw new \UnexpectedValueException('quoteName() gave no string for ' . $name);
    }
}
