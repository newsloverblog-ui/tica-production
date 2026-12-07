<?php

declare(strict_types=1);

use Illuminate\Contracts\Http\Kernel;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Http\Request;

define('LARAVEL_START', microtime(true));

$storagePath = $_ENV['LARAVEL_STORAGE_PATH'] ?? $_SERVER['LARAVEL_STORAGE_PATH'] ?? '/tmp/tica-storage';
$storagePath = rtrim($storagePath, DIRECTORY_SEPARATOR);

foreach ([
    $storagePath,
    $storagePath.'/app',
    $storagePath.'/app/public',
    $storagePath.'/framework',
    $storagePath.'/framework/cache',
    $storagePath.'/framework/cache/data',
    $storagePath.'/framework/sessions',
    $storagePath.'/framework/testing',
    $storagePath.'/framework/views',
    $storagePath.'/logs',
] as $directory) {
    if (!is_dir($directory) && !mkdir($directory, 0770, true) && !is_dir($directory)) {
        throw new RuntimeException("Unable to prepare runtime directory [{$directory}].");
    }
}

putenv('LARAVEL_STORAGE_PATH='.$storagePath);
$_ENV['LARAVEL_STORAGE_PATH'] = $storagePath;
$_SERVER['LARAVEL_STORAGE_PATH'] = $storagePath;

if (file_exists($maintenance = $storagePath.'/framework/maintenance.php')) {
    require $maintenance;
}

require dirname(__DIR__).'/vendor/autoload.php';

$app = require_once dirname(__DIR__).'/bootstrap/app.php';
$kernel = $app->make(Kernel::class);
$request = Request::capture();
$measureCheckout = $request->isMethodSafe() && $request->is('checkout/*/*');
$queryCount = 0;
$queryTime = $firstQueryTime = $bootTime = 0.0;
if ($measureCheckout) {
    $app->booting(function ($app) use (&$queryCount, &$queryTime, &$firstQueryTime): void {
        $app['events']->listen(QueryExecuted::class, function (QueryExecuted $query) use (&$queryCount, &$queryTime, &$firstQueryTime): void {
            $queryTime += $query->time;
            if (++$queryCount === 1) {
                $firstQueryTime = $query->time;
            }
        });
    });
    $app->booted(function () use (&$bootTime): void {
        $bootTime = (microtime(true) - LARAVEL_START) * 1000;
    });
}
$response = $kernel->handle($request);
if ($measureCheckout && $response->isSuccessful()) {
    $response->headers->set('Server-Timing', sprintf(
        'app;dur=%.1F, boot;dur=%.1F, db;dur=%.1F;desc="%d queries", db-first;dur=%.1F',
        (microtime(true) - LARAVEL_START) * 1000,
        $bootTime,
        $queryTime,
        $queryCount,
        $firstQueryTime
    ), false);
}
$response->send();
$kernel->terminate($request, $response);

