<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Auth\Jwt;
use App\Auth\UserRepository;
use App\Config;
use App\Http\Request;
use App\Http\Response;
use App\Support\LogRepository;

final class AuthController
{
    public function __construct(
        private readonly UserRepository $users = new UserRepository(),
        private readonly LogRepository $logs = new LogRepository(),
    ) {
    }

    public function login(Request $request): void
    {
        $username = $request->input('username');
        $password = $request->input('password');
        if ('' === $username || '' === $password) {
            Response::error('Username and password are required.', 422);

            return;
        }

        $user = $this->users->verify($username, $password);
        if (null === $user) {
            $this->logs->warn(\sprintf('Failed sign-in attempt for "%s".', $username));
            // Constant-ish delay to blunt trivial credential stuffing.
            usleep(300000);
            Response::error('Invalid credentials.', 401);

            return;
        }

        $this->logs->info('Signed in.', null, $user->username);
        Response::json([
            'token' => Jwt::encode(['sub' => $user->id, 'role' => $user->role], Config::tokenTtl()),
            'expiresIn' => Config::tokenTtl(),
            'user' => $user->toArray(),
        ]);
    }

    public function me(Request $request): void
    {
        $user = $request->user();
        if (null === $user) {
            Response::error('Authentication required.', 401);

            return;
        }
        Response::json(['user' => $user->toArray()]);
    }
}
