<?php

declare(strict_types=1);

use App\Config;
use App\Database;
use App\Http\Controllers\AuthController;
use App\Http\Controllers\DeviceController;
use App\Http\Controllers\StateController;
use App\Http\Controllers\TargetController;
use App\Http\Request;
use App\Http\Response;
use App\Http\Router;

require __DIR__.'/../vendor/autoload.php';

Config::instance();
Database::migrate();

$origin = Config::get('CORS_ORIGIN');
if ('' !== $origin) {
    header('Access-Control-Allow-Origin: '.$origin);
    header('Vary: Origin');
    header('Access-Control-Allow-Headers: Authorization, Content-Type');
    header('Access-Control-Allow-Methods: GET, POST, DELETE, OPTIONS');
}
if ('OPTIONS' === ($_SERVER['REQUEST_METHOD'] ?? '')) {
    http_response_code(204);

    return;
}

header('X-Content-Type-Options: nosniff');
header('Referrer-Policy: same-origin');

$router = new Router();
$auth = new AuthController();
$devices = new DeviceController();
$target = new TargetController();
$state = new StateController();

$router->add('POST', '/api/auth/login', $auth->login(...), auth: false);
$router->add('GET', '/api/auth/me', $auth->me(...));

$router->add('GET', '/api/state', $state->show(...));
$router->add('GET', '/api/stream', $state->stream(...));

$router->add('GET', '/api/devices', $devices->index(...));
$router->add('POST', '/api/devices', $devices->store(...), admin: true);
$router->add('DELETE', '/api/devices/{id}', $devices->destroy(...), admin: true);
$router->add('POST', '/api/devices/{id}/{action}', $devices->action(...), admin: true);
$router->add('POST', '/api/fleet/{action}', $devices->bulkAction(...), admin: true);
$router->add('GET', '/api/devices/{id}/screenshot', $devices->screenshot(...));
$router->add('POST', '/api/devices/{id}/screenshot/request', $devices->requestScreenshot(...), admin: true);

$router->add('GET', '/api/target', $target->show(...));
$router->add('POST', '/api/target', $target->update(...), admin: true);
$router->add('POST', '/api/launch', $target->launch(...), admin: true);

try {
    $router->dispatch(Request::capture());
} catch (Throwable $exception) {
    error_log('[api] '.$exception->getMessage());
    Response::error('Internal server error.', 500);
}
