<?php

declare(strict_types=1);

defined('ABSPATH') || exit;

// Only for the seconds after an update from 0.11.4 or older: OPcache may still run its entry file, which loads the classes
// from here. Nothing in this version uses it.
require_once dirname(__DIR__) . '/modules/darkmode/autoload.php';
