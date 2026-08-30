<?php

declare(strict_types=1);

namespace App\Auth;

use App\Database;

final class UserRepository
{
    public function create(string $username, string $password, string $role): User
    {
        $id = bin2hex(random_bytes(8));
        $statement = Database::connection()->prepare(
            'INSERT INTO users (id, username, password_hash, role, created_at) VALUES (?, ?, ?, ?, ?)'
        );
        $statement->execute([
            $id,
            $username,
            password_hash($password, PASSWORD_BCRYPT),
            $role,
            time(),
        ]);

        return new User($id, $username, $role);
    }

    public function findByUsername(string $username): ?User
    {
        $row = $this->row('SELECT * FROM users WHERE username = ?', [$username]);

        return null === $row ? null : new User((string) $row['id'], (string) $row['username'], (string) $row['role']);
    }

    public function findById(string $id): ?User
    {
        $row = $this->row('SELECT * FROM users WHERE id = ?', [$id]);

        return null === $row ? null : new User((string) $row['id'], (string) $row['username'], (string) $row['role']);
    }

    public function verify(string $username, string $password): ?User
    {
        $row = $this->row('SELECT * FROM users WHERE username = ?', [$username]);
        if (null === $row || !password_verify($password, (string) $row['password_hash'])) {
            return null;
        }

        return new User((string) $row['id'], (string) $row['username'], (string) $row['role']);
    }

    public function count(): int
    {
        return (int) Database::connection()->query('SELECT COUNT(*) FROM users')->fetchColumn();
    }

    /**
     * @param list<string> $params
     *
     * @return array<string, mixed>|null
     */
    private function row(string $sql, array $params): ?array
    {
        $statement = Database::connection()->prepare($sql);
        $statement->execute($params);
        $row = $statement->fetch();

        return \is_array($row) ? $row : null;
    }
}
