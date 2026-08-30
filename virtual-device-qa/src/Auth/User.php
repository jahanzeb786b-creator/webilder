<?php

declare(strict_types=1);

namespace App\Auth;

final class User
{
    public function __construct(
        public readonly string $id,
        public readonly string $username,
        public readonly string $role,
    ) {
    }

    public function isAdmin(): bool
    {
        return 'admin' === $this->role;
    }

    /**
     * @return array{id: string, username: string, role: string}
     */
    public function toArray(): array
    {
        return ['id' => $this->id, 'username' => $this->username, 'role' => $this->role];
    }
}
