<?php

declare(strict_types=1);

namespace DarkMode\Joomla;

use DarkMode\Assets;
use DarkMode\Guard;
use DarkMode\HeaderToggle;
use DarkMode\Platform;
use DarkMode\Runtime;
use DarkMode\Typed;
use Joomla\CMS\Document\Document;
use Joomla\CMS\Document\HtmlDocument;
use YOOtheme\Config;
use YOOtheme\Metadata;

use function YOOtheme\app;

/**
 * Joomla side of the native header option (prototype). YOOtheme adds its own header items (logo,
 * search, social) as `mod_custom` objects in `onAfterCleanModuleList` at priority -10, then fills in
 * type, attrs and module config for every module in the list. This runs earlier (0) and adds one
 * more `mod_custom`, so YOOtheme lays it out like its own (uk-navbar-item, split/push) and
 * countModules() sees the position as used.
 */
final class HeaderModules
{
    public function __construct(
        private readonly Config $config,
        private readonly Platform $platform,
        private readonly ?Document $document = null,
    ) {}

    /**
     * @param object $event Joomla\CMS\Event\Module\AfterCleanModuleListEvent
     */
    public function handle($event): void
    {
        Guard::run('header module', fn() => $this->add($event));
    }

    private function add(object $event): void
    {
        // Same guard as YOOtheme's LoadModules: it only lays out modules for HTML pages.
        if ($this->config->get('app.isAdmin') || !$this->config->get('theme.active')
            || !$this->document instanceof HtmlDocument
            || !method_exists($event, 'getModules') || !method_exists($event, 'setArgument')) {
            return;
        }

        $placements = HeaderToggle::placements(
            $this->config->get('~theme.' . HeaderToggle::DESKTOP),
            $this->config->get('~theme.' . HeaderToggle::MOBILE),
        );
        $visible = HeaderToggle::visibility(
            Runtime::activeState($this->platform, Typed::int($this->config->get('theme.id'))) !== null,
            (bool) $this->config->get('app.isCustomizer'),
        );
        if ($placements === [] || $visible === null) {
            return;
        }

        $modules = $event->getModules();
        $modules = array_values(array_filter(is_array($modules) ? $modules : [], is_object(...)));
        $content = HeaderToggle::markup($this->config->get('~theme.' . HeaderToggle::NO_AUTO), $visible, $this->platform->locale());

        foreach ($placements as $i => [$position, $edge]) {
            $module = (object) [
                'id' => 'darkmode-toggle-' . $i,
                'name' => 'darkmode-toggle-' . $i, // ModuleHelper::getModule() requires a name
                'title' => '',
                'showtitle' => 0,
                'module' => 'mod_custom',
                'position' => $position,
                'content' => $content,
                'type' => 'darkmode-toggle',
                'params' => json_encode(['layout' => 'blank']),
            ];
            $modules = HeaderToggle::insert(
                $modules,
                $module,
                $edge,
                static fn(object $m): bool => ($m->position ?? null) === $position,
                static fn(object $m): bool => ($m->module ?? null) === 'mod_menu',
            );
        }

        $event->setArgument('modules', $modules);

        Assets::register(app(Metadata::class), dirname(__DIR__, 2) . '/darkmode/assets');
    }
}
