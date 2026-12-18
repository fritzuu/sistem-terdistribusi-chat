<?php

declare(strict_types=1);

namespace Controllers;

use Auth;
use Database;
use Env;
use Response;

final class BackupController
{
    private function assertAdmin(): array
    {
        $user = Auth::requireUser();
        if ($user['role'] !== 'backup_admin') {
            Response::error('Akses ditolak: hanya pengelola backup yang diizinkan.', 403);
        }
        return $user;
    }

    /** Daftar file backup lokal yang tersedia. */
    public function list(): void
    {
        $this->assertAdmin();
        $dir = self::backupDir();

        $files = [];
        foreach (glob($dir . '/*.json') ?: [] as $path) {
            $files[] = [
                'name'      => basename($path),
                'size'      => filesize($path),
                'modified'  => date('c', (int) filemtime($path)),
            ];
        }
        Response::json(['backups' => $files]);
    }

    /**
     * Tarik snapshot data dari cloud DB ke file lokal (desktop pengelola).
     * Simpan metadata ke tabel backup_logs (di cloud DB).
     */
    public function create(): void
    {
        $user = $this->assertAdmin();
        $db = Database::connection();

        $snapshot = [
            'created_at'  => (string) $db->query('SELECT now() AS t')->fetch()['t'],
            'users'       => $db->query('SELECT id, username, email, nama, password_hash, role, created_at FROM users ORDER BY created_at')->fetchAll(),
            'conversations' => $db->query('SELECT id, user_a_id, user_b_id, created_at FROM conversations ORDER BY created_at')->fetchAll(),
            'messages'    => $db->query('SELECT id, conversation_id, sender_id, body, created_at FROM messages ORDER BY created_at')->fetchAll(),
        ];

        $filename = 'backup_' . gmdate('Ymd_His') . '_' . bin2hex(random_bytes(4)) . '.json';
        $dir = self::backupDir();
        $path = $dir . '/' . $filename;

        if (file_put_contents($path, json_encode($snapshot, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT)) === false) {
            self::log($db, $user['id'], $filename, 'failed', 0);
            Response::error('Gagal menulis file backup.', 500);
        }

        $size = filesize($path) ?: 0;
        self::log($db, $user['id'], $filename, 'success', $size);

        Response::json([
            'filename'   => $filename,
            'size_bytes' => $size,
            'path'       => $path,
        ], 201);
    }

    /** Restore dari file backup lokal ke cloud DB. */
    public function restore(): void
    {
        $user = $this->assertAdmin();
        $body = Response::body();
        $filename = trim((string) ($body['filename'] ?? ''));
        if ($filename === '' || preg_match('/[^a-zA-Z0-9_.\-]/', $filename)) {
            Response::error('Nama file backup tidak valid.', 422);
        }

        $path = self::backupDir() . '/' . $filename;
        if (!is_file($path)) {
            Response::error('File backup tidak ditemukan.', 404);
        }

        $raw = file_get_contents($path);
        $snapshot = json_decode($raw === false ? '' : $raw, true);
        if (!is_array($snapshot) || !isset($snapshot['users'])) {
            Response::error('File backup rusak/tidak valid.', 422);
        }

        $db = Database::connection();
        $db->beginTransaction();
        try {
            // Truncate child tables then parents (respect FK order).
            $db->exec('TRUNCATE messages, conversations, backup_logs, sessions, users RESTART IDENTITY CASCADE');

            $insUser = $db->prepare('INSERT INTO users (id, username, email, nama, password_hash, role, created_at) VALUES (?, ?, ?, ?, ?, ?, ?)');
            foreach ($snapshot['users'] as $u) {
                $insUser->execute([$u['id'], $u['username'], $u['email'], $u['nama'], $u['password_hash'], $u['role'] ?? 'user', $u['created_at']]);
            }
            $insConv = $db->prepare('INSERT INTO conversations (id, user_a_id, user_b_id, created_at) VALUES (?, ?, ?, ?)');
            foreach ($snapshot['conversations'] ?? [] as $c) {
                $insConv->execute([$c['id'], $c['user_a_id'], $c['user_b_id'], $c['created_at']]);
            }
            $insMsg = $db->prepare('INSERT INTO messages (id, conversation_id, sender_id, body, created_at) VALUES (?, ?, ?, ?, ?)');
            foreach ($snapshot['messages'] ?? [] as $m) {
                $insMsg->execute([$m['id'], $m['conversation_id'], $m['sender_id'], $m['body'], $m['created_at']]);
            }

            $db->commit();
        } catch (\Throwable $e) {
            $db->rollBack();
            Response::error('Restore gagal: ' . $e->getMessage(), 500);
        }

        // Restore wipes sessions; re-issue a fresh token for the acting admin
        // so they are not logged out mid-action.
        $token = Auth::reissueFor($user['id']);

        Response::json([
            'message' => 'Restore berhasil dari ' . $filename . '.',
            'token'   => $token,
        ]);
    }

    private static function backupDir(): string
    {
        $dir = dirname(__DIR__, 2) . '/' . (Env::get('BACKUP_DIR', 'storage/backups'));
        if (!is_dir($dir)) {
            mkdir($dir, 0775, true);
        }
        return rtrim($dir, '/');
    }

    private static function log(\PDO $db, string $userId, string $filename, string $status, int $size): void
    {
        $stmt = $db->prepare('INSERT INTO backup_logs (triggered_by, filename, status, size_bytes) VALUES (?, ?, ?, ?)');
        $stmt->execute([$userId, $filename, $status, $size]);
    }
}