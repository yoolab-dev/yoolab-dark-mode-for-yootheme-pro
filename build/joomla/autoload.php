<?php

declare(strict_types=1);

defined('_JEXEC') or exit;

// Only for the seconds after an update from 0.11.4 or older: OPcache may still run its plugin class, which loads the classes
// from here. Nothing in this version uses it.
require_once __DIR__ . '/modules/darkmode/autoload.php';
