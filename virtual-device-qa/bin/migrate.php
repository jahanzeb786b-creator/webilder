<?php

declare(strict_types=1);

use App\Auth\UserRepository;
use App\Config;
use App\Database;

require __DIR__.'/../vendor/autoload.php';

Config::instance();
Database::migrate();

$users = new UserRepository();

$seed = [
    [Config::get('ADMIN_USERNAME', 'admin'), Config::get('ADMIN_PASSWORD', 'admin12345'), 'admin'],
    [Config::get('VIEWER_USERNAME', 'viewer'), Config::get('VIEWER_PASSWORD', 'viewer12345'), 'viewer'],
];

foreach ($seed as [$username, $password, $role]) {
    if (null !== $users->findByUsername($username)) {
        fwrite(STDOUT, \sprintf("user \"%s\" already exists, skipping\n", $username));
        continue;
    }
    $users->create($username, $password, $role);
    fwrite(STDOUT, \sprintf("created %s user \"%s\"\n", $role, $username));
}

fwrite(STDOUT, "migration complete\n");
