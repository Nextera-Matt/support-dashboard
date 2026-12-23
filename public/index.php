<?php

declare(strict_types=1);

use NexteraMatt\SupportDashboard\App;

$autoload = __DIR__ . '/../vendor/autoload.php';
if (!is_file($autoload)) {
    http_response_code(500);
    header('Content-Type: text/plain; charset=utf-8');
    exit("Dependencies are missing. Run 'composer install' in the project directory, then reload.\n");
}
require $autoload;

App::run(dirname(__DIR__) . '/var');
