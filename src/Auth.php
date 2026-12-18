<?php

declare(strict_types=1);

/**
 * Authentication helpers: register, login (token issuance), current user.
 */
final class Auth
{
    public static function register(string $username, string $email, string $nama, string $password): array
    {
        $username = trim($username);
        $email = strtolower(trim($email));
        $nama = trim($nama);

        if ($username === '' || mb_strlen($username) < 3 || mb_strlen($username) > 32) {
            Response::error('Username harus 3–32 karakter.', 422);
        }
        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            Response::error('Format email tidak valid.', 422);
        }
        if ($nama === '' || mb_strlen($nama) > 64) {
            Response::error('Nama wajib diisi (maks 64 karakter).', 422);
        }
        if (strlen($password) < 8) {
            Response::error('Password minimal 8 karakter.', 422);
        }

        $db = Database::connection();
        $exists = $db->prepare('SELECT 1 FROM users WHERE username = ? OR email = ?');
        $exists->execute([$username, $email]);
        if ($exists->fetch()) {
            Response::error('Username atau email sudah terdaftar.', 409);
        }

        $hash = password_hash($password, PASSWORD_BCRYPT);
        $stmt = $db->prepare(
            'INSERT INTO users (username, email, nama, password_hash) VALUES (?, ?, ?, ?) RETURNING id, username, email, nama, role'
        );
        $stmt->execute([$username, $email, $nama, $hash]);
        $user = $stmt->fetch();

        $token = self::issueToken($user['id'], $db);

        return [
            'user'  => self::publicUser($user),
            'token' => $token,
        ];
    }

    public static function login(string $identifier, string $password): array
    {
        $identifier = trim($identifier);
        if ($identifier === '' || $password === '') {
            Response::error('Username/email dan password wajib diisi.', 422);
        }

        $db = Database::connection();
        $stmt = $db->prepare(
            'SELECT id, username, email, nama, role, password_hash FROM users WHERE username = ? OR email = ?'
        );
        $stmt->execute([$identifier, strtolower($identifier)]);
        $user = $stmt->fetch();

        if (!$user || !password_verify($password, $user['password_hash'])) {
            Response::error('Kredensial salah.', 401);
        }

        $token = self::issueToken($user['id'], $db);
        unset($user['password_hash']);

        return [
            'user'  => self::publicUser($user),
            'token' => $token,
        ];
    }

    public static function logout(string $token): void
    {
        $db = Database::connection();
        $stmt = $db->prepare('DELETE FROM sessions WHERE token = ?');
        $stmt->execute([$token]);
    }

    /** Issue a new session token for a user (used after destructive ops). */
    public static function reissueFor(string $userId): string
    {
        return self::issueToken($userId, Database::connection());
    }

    /**
     * Resolve current user from Authorization: Bearer token, or 401.
     * @return array<string,mixed>
     */
    public static function requireUser(): array
    {
        $token = self::bearerToken();
        if ($token === null) {
            Response::error('Autentikasi diperlukan.', 401);
        }

        $db = Database::connection();
        $stmt = $db->prepare(
            'SELECT u.id, u.username, u.email, u.nama, u.role, s.token
             FROM sessions s
             JOIN users u ON u.id = s.user_id
             WHERE s.token = ? AND s.expires_at > now()'
        );
        $stmt->execute([$token]);
        $user = $stmt->fetch();

        if (!$user) {
            Response::error('Sesi tidak valid atau kedaluwarsa.', 401);
        }
        return $user;
    }

    private static function bearerToken(): ?string
    {
        $header = $_SERVER['HTTP_AUTHORIZATION'] ?? '';
        if ($header === '' && function_exists('getallheaders')) {
            $headers = getallheaders();
            foreach ($headers as $k => $v) {
                if (strtolower((string) $k) === 'authorization') {
                    $header = (string) $v;
                    break;
                }
            }
        }
        if (preg_match('/Bearer\s+(\S+)/i', $header, $m)) {
            return $m[1];
        }
        return null;
    }

    private static function issueToken(string $userId, PDO $db): string
    {
        $token = bin2hex(random_bytes(32));
        $ttl = Env::int('SESSION_TTL', 86400);
        $stmt = $db->prepare(
            'INSERT INTO sessions (user_id, token, expires_at) VALUES (?, ?, now() + (? || \' seconds\')::interval)'
        );
        $stmt->execute([$userId, $token, (string) $ttl]);
        return $token;
    }

    /** @param array<string,mixed> $user */
    public static function publicUser(array $user): array
    {
        return [
            'id'       => $user['id'],
            'username' => $user['username'],
            'email'    => $user['email'],
            'nama'     => $user['nama'],
            'role'     => $user['role'],
        ];
    }
}