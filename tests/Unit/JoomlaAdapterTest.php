<?php

declare(strict_types=1);

defined('_JEXEC') || define('_JEXEC', 1); // the plugin class file ends the request without it

require_once __DIR__ . '/../Support/joomla-doubles.php';

use DarkMode\Joomla\Admin;
use DarkMode\Joomla\JoomlaPlatform;
use DarkMode\Scheme;
use DarkMode\State;
use DarkMode\Tests\BareDatabase;
use DarkMode\Tests\FakeContainer;
use DarkMode\Tests\FakeDriver;
use DarkMode\Tests\OtherApplication;
use Joomla\CMS\Event\Plugin\AjaxEvent;
use Joomla\Plugin\System\DarkMode\Extension\DarkMode;

/** Joomla hands out its database without a declared type, and names without a declared string: the adapter checks both. */
function joomlaDatabase(mixed $database): mixed
{
    $GLOBALS['joomla_test'] = ['container' => new FakeContainer($database)];

    return $database;
}

const DARKMODE_ROW = ["`type` = 'plugin'", "`folder` = 'system'", "`element` = 'darkmode'"];

describe('the database', function () {
    it('is the one Joomla hands out', function () {
        $db = joomlaDatabase(new FakeDriver());
        expect(JoomlaPlatform::db())->toBe($db);
    });

    it('is refused when Joomla hands out anything else', function (mixed $other) {
        joomlaDatabase($other);
        expect(fn() => JoomlaPlatform::db())->toThrow(UnexpectedValueException::class, 'Joomla has no database');
    })->with(['nothing' => [null], 'another object' => [new stdClass()], 'a name' => ['db']]);

    it('makes a new query the way the site\'s Joomla line knows', function () {
        expect(JoomlaPlatform::query(new FakeDriver())->madeBy)->toBe('createQuery'); // every driver, 5.4 and 6
        expect(JoomlaPlatform::query(new BareDatabase())->madeBy)->toBe('getQuery(true)'); // only the 5.4 interface
    });

    it('quotes one name as one string, and refuses anything else', function () {
        $db = new FakeDriver();
        expect(JoomlaPlatform::name($db, 'custom_data'))->toBe('`custom_data`');
        $db->quoteNameGives = ['`a`', '`b`'];
        expect(fn() => JoomlaPlatform::name($db, 'custom_data'))->toThrow(UnexpectedValueException::class, 'quoteName() gave no string for custom_data');
    });
});

describe('Admin', function () {
    it('lists the YOOtheme template styles of the site, id by title', function () {
        $db = joomlaDatabase(new FakeDriver());
        $db->rows = [(object) ['id' => '9', 'title' => 'YOOtheme - Default'], (object) ['id' => 12, 'title' => 'Child']];

        expect(Admin::styles())->toBe([9 => 'YOOtheme - Default', 12 => 'Child']);
        expect($db->queries[0]->parts)->toBe([
            ['select', ['`id`', '`title`']],
            ['from', '`#__template_styles`'],
            ['where', ['`client_id` = 0', "(`template` = 'yootheme' OR `template` LIKE 'yootheme\\_%')"]],
            ['order', '`id`'],
        ]);
    });

    it('lists nothing when the database gives no rows', function (mixed $rows) {
        joomlaDatabase(new FakeDriver())->rows = $rows;
        expect(Admin::styles())->toBe([]);
    })->with(['no rows' => [[]], 'a failed query' => [null]]);

    it('finds its own row among the extensions', function () {
        $db = joomlaDatabase(new FakeDriver());
        $db->result = '10042';

        expect(Admin::extensionId())->toBe(10042);
        expect($db->queries[0]->parts)->toBe([['select', '`extension_id`'], ['from', '`#__extensions`'], ['where', DARKMODE_ROW]]);
    });
});

describe('JoomlaPlatform', function () {
    beforeEach(function () {
        $this->state = new State(Scheme::Light, 9, 'fuse', '2026-12-10T12:00:00+00:00', str_repeat('a', 64), str_repeat('b', 64), false);
        $this->stored = (string) json_encode(['states' => ['9' => $this->state->toArray()]], JSON_UNESCAPED_SLASHES);
    });

    it('reads the state of a style from its own row', function () {
        $db = joomlaDatabase(new FakeDriver());
        $db->result = $this->stored;
        $platform = new JoomlaPlatform();

        expect($platform->state(9)?->toArray())->toBe($this->state->toArray());
        expect($platform->state(10))->toBeNull();
        expect($db->queries)->toHaveCount(1); // read once per request
        expect($db->queries[0]->parts)->toBe([['select', '`custom_data`'], ['from', '`#__extensions`'], ['where', DARKMODE_ROW]]);
    });

    it('writes a first state only while the row is still empty', function () {
        $db = joomlaDatabase(new FakeDriver());
        (new JoomlaPlatform())->saveState($this->state);

        $write = $db->queries[1];
        expect($write->parts)->toBe([['update', '`#__extensions`'], ['set', '`custom_data` = :json'], ['where', DARKMODE_ROW], ['where', '`custom_data` IS NULL']]);
        expect($write->bound)->toBe([':json' => $this->stored]);
    });

    it('writes a change only while the row still holds what it read, and reads again when it does not', function () {
        $db = joomlaDatabase(new FakeDriver());
        $db->result = $this->stored;
        $db->affected = [0, 1]; // another administrator saved first, once
        (new JoomlaPlatform())->clearState(9);

        expect($db->queries)->toHaveCount(4); // read, refused write, read again, write
        expect($db->queries[3]->parts)->toBe([['update', '`#__extensions`'], ['set', '`custom_data` = :json'], ['where', DARKMODE_ROW], ['where', '`custom_data` = :old']]);
        expect($db->queries[3]->bound)->toBe([':json' => '{"states":[]}', ':old' => $this->stored]);
    });
});

describe('the plugin class', function () {
    it('listens after YOOtheme booted, and to its own requests', function () {
        expect(DarkMode::getSubscribedEvents())->toBe(['onAfterInitialise' => ['onAfterInitialise', -2], 'onAjaxDarkmode' => 'onAjax']);
    });

    it('refuses a request when Joomla runs no application, or one that cannot send the administrator back', function (?OtherApplication $application) {
        $plugin = new DarkMode();
        $application === null || $plugin->setApplication($application);
        expect(fn() => $plugin->onAjax(new AjaxEvent()))->toThrow(RuntimeException::class, 'Not allowed.');
    })->with(['none' => [null], 'not the class every site runs' => [new OtherApplication()]]);
});
