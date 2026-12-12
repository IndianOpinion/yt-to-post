<?php

declare(strict_types=1);

define('ABSPATH', __DIR__ . '/');
define('YT_TO_POST_TESTING', true);

require __DIR__ . '/../vendor/autoload.php';
require __DIR__ . '/stubs/wordpress.php';
require __DIR__ . '/stubs/wp-cli.php';
require __DIR__ . '/../src/functions.php';
