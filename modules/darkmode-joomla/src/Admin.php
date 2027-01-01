<?php

declare(strict_types=1);

namespace DarkMode\Joomla;

use DarkMode\InvalidSheet;
use DarkMode\Scheme;
use DarkMode\SheetStore;
use DarkMode\Texts;
use DarkMode\Typed;

/**
 * Capture / remove for one YOOtheme template style, and the dismissal of the hint to generate again,
 * called from the plugin's com_ajax handler after the caller checked the CSRF token and the user's
 * permission.
 */
final class Admin
{
    private readonly Texts $texts;

    public function __construct(private readonly JoomlaPlatform $platform)
    {
        $this->texts = new Texts($platform->locale());
    }

    /**
     * Site template styles that run YOOtheme Pro (parent theme or a child theme "yootheme_*").
     *
     * @return array<int, string> id => title
     */
    public static function styles(): array
    {
        $db = JoomlaPlatform::db();
        $query = JoomlaPlatform::query($db)
            ->select([JoomlaPlatform::name($db, 'id'), JoomlaPlatform::name($db, 'title')])
            ->from(JoomlaPlatform::name($db, '#__template_styles'))
            ->where([
                JoomlaPlatform::name($db, 'client_id') . ' = 0',
                '(' . JoomlaPlatform::name($db, 'template') . ' = ' . $db->quote('yootheme')
                    . ' OR ' . JoomlaPlatform::name($db, 'template') . ' LIKE ' . $db->quote('yootheme\_%') . ')',
            ])
            ->order(JoomlaPlatform::name($db, 'id'));

        $styles = [];
        $rows = $db->setQuery($query)->loadObjectList();
        foreach (is_array($rows) ? $rows : [] as $row) {
            $row = Typed::map($row);
            $styles[Typed::int($row['id'] ?? null)] = Typed::string($row['title'] ?? null);
        }

        return $styles;
    }

    /** This plugin's #__extensions id (to return to its options page). */
    public static function extensionId(): int
    {
        $db = JoomlaPlatform::db();
        $query = JoomlaPlatform::query($db)
            ->select(JoomlaPlatform::name($db, 'extension_id'))
            ->from(JoomlaPlatform::name($db, '#__extensions'))
            ->where([
                JoomlaPlatform::name($db, 'type') . ' = ' . $db->quote('plugin'),
                JoomlaPlatform::name($db, 'folder') . ' = ' . $db->quote('system'),
                JoomlaPlatform::name($db, 'element') . ' = ' . $db->quote('darkmode'),
            ]);

        return Typed::int($db->setQuery($query)->loadResult());
    }

    /**
     * @param string $action "capture:<id>", "generate:<id>", "remove:<id>", "lightweight:<id>", "full:<id>" or
     *                       "dismiss:<id>" (the hint to generate again: for the whole site, from the row of that style)
     * @param mixed $base the submitted base scheme for that style
     * @return array{0: string, 1: string} [message type, message]
     */
    public function handle(string $action, mixed $base): array
    {
        if (!preg_match('/^(capture|generate|remove|lightweight|full|dismiss):(\d+)$/', $action, $m)) {
            return ['error', $this->texts->get('Unknown action.')];
        }

        $id = (int) $m[2];
        $styles = self::styles();
        if (!isset($styles[$id])) {
            return ['error', $this->texts->get('Not a YOOtheme Pro template style.')];
        }

        if ($m[1] === 'remove') {
            try {
                $this->platform->store()->clear($id);
                $this->platform->clearState($id);
            } catch (\RuntimeException $e) {
                $this->platform->log('ERROR', 'remove_failed', ['theme_id' => $id, 'reason' => $e->getMessage()]);

                return ['error', $this->texts->message($e->getMessage())];
            }
            $this->platform->log('INFO', 'removed', ['theme_id' => $id]);

            return ['message', $this->texts->get('Alternate scheme removed from "%s".', $styles[$id])];
        }

        if ($m[1] === 'lightweight' || $m[1] === 'full') {
            return $this->lightweight($id, $styles[$id], $m[1] === 'lightweight');
        }

        if ($m[1] === 'dismiss') {
            try {
                $this->platform->dismissGeneration(SheetStore::GENERATION);
            } catch (\RuntimeException $e) {
                $this->platform->log('ERROR', 'hint_dismiss_failed', ['reason' => $e->getMessage()]);

                return ['error', $this->texts->message($e->getMessage())];
            }
            $this->platform->log('INFO', 'hint_dismissed', ['generation' => SheetStore::GENERATION]);

            return ['message', $this->texts->get('The hint will not be shown again.')];
        }

        if ($m[1] === 'generate') {
            return $this->generate($id, $styles[$id]);
        }

        $scheme = Scheme::fromInput($base);

        try {
            $state = $this->platform->store()->capture($id, $scheme, $styles[$id], new \DateTimeImmutable('now', new \DateTimeZone('UTC')));
            $this->platform->saveState($state);
            $this->platform->log('INFO', 'captured', ['theme_id' => $id, 'base' => $scheme->value, 'alt_hash' => $state->version()]);

            return ['message', ucfirst($this->texts->get('%s scheme captured for "%s". Now switch the customizer back to your main style and save it.', $this->texts->get($state->alt()->value), $styles[$id]))];
        } catch (InvalidSheet $e) {
            $this->platform->log('WARN', 'capture_rejected', ['theme_id' => $id, 'reason' => $e->getMessage()]);

            return ['error', $this->texts->message($e->getMessage())];
        } catch (\RuntimeException $e) {
            $this->platform->log('ERROR', 'capture_failed', ['theme_id' => $id, 'reason' => $e->getMessage()]);

            return ['error', $this->texts->message($e->getMessage())];
        }
    }

    /**
     * Automatic variant: the opposite scheme generated from the style's own compiled sheet.
     *
     * @return array{0: string, 1: string}
     */
    private function generate(int $id, string $title): array
    {
        try {
            $state = $this->platform->store()->generate($id, new \DateTimeImmutable('now', new \DateTimeZone('UTC')));
            $this->platform->saveState($state);
            $this->platform->log('INFO', 'generated', ['theme_id' => $id, 'base' => $state->base->value, 'alt_hash' => $state->version()]);

            return ['message', ucfirst($this->texts->get('%s scheme generated from "%s". Check it on the site; capture a designed style any time to replace it.', $this->texts->get($state->alt()->value), $title))];
        } catch (InvalidSheet $e) {
            $this->platform->log('WARN', 'generate_rejected', ['theme_id' => $id, 'reason' => $e->getMessage()]);

            return ['error', $this->texts->message($e->getMessage())];
        } catch (\RuntimeException $e) {
            $this->platform->log('ERROR', 'generate_failed', ['theme_id' => $id, 'reason' => $e->getMessage()]);

            return ['error', $this->texts->message($e->getMessage())];
        }
    }

    /**
     * Lightweight mode on (build or rebuild the colour diff) or off (back to the full sheet).
     *
     * @return array{0: string, 1: string}
     */
    private function lightweight(int $id, string $title, bool $on): array
    {
        $state = $this->platform->state($id);
        if (!$state) {
            return ['error', $this->texts->get('Capture an alternate scheme for "%s" first.', $title)];
        }

        $store = $this->platform->store();
        try {
            $state = $on ? $store->buildDiff($state) : $store->dropDiff($state);
            $this->platform->saveState($state);
            $this->platform->log('INFO', $on ? 'lightweight_built' : 'lightweight_off', ['theme_id' => $id, 'version' => $state->version()]);

            return ['message', $on
                ? $this->texts->get('Lightweight mode is on for "%s": the site now loads only the colour changes.', $title)
                : $this->texts->get('Lightweight mode is off for "%s": the site loads the full alternate sheet.', $title)];
        } catch (InvalidSheet $e) {
            $this->platform->log('WARN', 'lightweight_rejected', ['theme_id' => $id, 'reason' => $e->getMessage()]);

            return ['error', $this->texts->message($e->getMessage())];
        } catch (\RuntimeException $e) {
            $this->platform->log('ERROR', 'lightweight_failed', ['theme_id' => $id, 'reason' => $e->getMessage()]);

            return ['error', $this->texts->message($e->getMessage())];
        }
    }
}
