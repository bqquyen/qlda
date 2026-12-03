<?php

use Carbon\CarbonImmutable;

$directory = realpath((string) getenv('ATTENDANCE_BROWSER_FIXTURE_DIR'));
if (! $directory || ! str_starts_with($directory, '/tmp/') || getenv('DB_CONNECTION') !== 'sqlite' || getenv('DB_URL')
    || realpath((string) getenv('DB_DATABASE')) !== $directory.'/browser.sqlite') {
    http_response_code(503);
    exit('Use the temporary attendance browser database.');
}

require getcwd().'/vendor/autoload.php';
CarbonImmutable::setTestNow(CarbonImmutable::parse(trim(file_get_contents($directory.'/browser-time'))));
require getcwd().'/public/index.php';
