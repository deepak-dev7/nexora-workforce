<?php
declare(strict_types=1);

define('BASE_PATH', dirname(__DIR__));
require BASE_PATH . '/vendor/autoload.php';
$environment = Dotenv\Repository\RepositoryBuilder::createWithDefaultAdapters()
    ->addReader(Dotenv\Repository\Adapter\PutenvAdapter::class)->immutable()->make();
Dotenv\Dotenv::create($environment, BASE_PATH)->safeLoad();

require_once BASE_PATH . '/app/Http/helpers.php';
require_once BASE_PATH . '/app/Http/view_helpers.php';

date_default_timezone_set(env('APP_TIMEZONE', 'Asia/Kolkata'));
ini_set('display_errors', '0');
ini_set('log_errors', '1');
ini_set('zend.exception_ignore_args', '1');
$logDir = BASE_PATH . '/storage/logs';
if (!is_dir($logDir)) {
    mkdir($logDir, 0700, true);
}
ini_set('error_log', $logDir . '/application.log');

return new Nexora\Repositories\Database(
    'mysql:host=' . env('DB_HOST', '127.0.0.1') . ';port=' . env('DB_PORT', '3306')
    . ';dbname=' . env('DB_DATABASE', 'nexora_workforce') . ';charset=utf8mb4',
    env('DB_USERNAME', 'nexora_workforce'),
    env('DB_PASSWORD')
);
