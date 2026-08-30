<?php

declare(strict_types=1);

/**
 * Router for `php -S`. Static assets are served directly; everything under
 * /api goes to the front controller, and any other path falls back to the
 * dashboard shell.
 */
$path = parse_url((string) ($_SERVER['REQUEST_URI'] ?? '/'), PHP_URL_PATH);
$path = \is_string($path) ? $path : '/';

if (str_starts_with($path, '/api')) {
    require __DIR__.'/index.php';

    return true;
}

$file = __DIR__.$path;
if ('/' !== $path && is_file($file)) {
    return false;
}

require __DIR__.'/app.html';

return true;
