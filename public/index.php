<?php
declare(strict_types=1);

try {
    $db = require dirname(__DIR__) . '/bootstrap/app.php';
    (new Nexora\Http\Application($db))->run();
} catch (Throwable $ex) {
    error_log('Application startup failed. ' . get_class($ex));
    http_response_code(503);
    header('Content-Type: text/plain; charset=utf-8');
    echo 'NEXORA Workforce is temporarily unavailable.';
}
