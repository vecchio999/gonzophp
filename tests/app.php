<?php

// Test application: run.php serves it with PHP's built-in web server, or runs
// it on the command line to inspect output that a web server would discard.
if (!in_array(PHP_SAPI, ['cli', 'cli-server'], true)) {
    exit;
}

require dirname(__DIR__) . '/gonzophp/gonzo.php';

$app = new GonzoPHP([
    'debug' => true,
    'handlers' => __DIR__ . '/handlers',
]);
$app->run();
