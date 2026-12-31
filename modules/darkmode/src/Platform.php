<?php

declare(strict_types=1);

namespace DarkMode;

/**
 * What the core needs from the CMS: where files live and where the state is persisted.
 * State is per theme id: WordPress has one (Wordpress\WordpressPlatform), Joomla one per YOOtheme
 * template style (Joomla\JoomlaPlatform).
 */
interface Platform
{
    public function store(): SheetStore;

    public function state(int $themeId): ?State;

    public function saveState(State $state): void;

    public function clearState(int $themeId): void;

    /** The current user may capture or remove a scheme (WordPress: edit_theme_options; Joomla: core.admin). */
    public function canCapture(): bool;

    /**
     * The newest generation of the generator (SheetStore::GENERATION) whose hint to generate again was dismissed on
     * this site; 0 when none was. One value for the site: not per user, not per style.
     */
    public function dismissedGeneration(): int;

    /** Remembers that the hint of $generation was dismissed. The caller has checked the user's right and the CMS's token. */
    public function dismissGeneration(int $generation): void;

    /** The language of the page, for example `de_DE` or `de-DE`. */
    public function locale(): string;

    /**
     * One structured event in the CMS log. $level: INFO | WARN | ERROR.
     *
     * @param array<string, scalar|null> $fields
     */
    public function log(string $level, string $event, array $fields = []): void;
}
