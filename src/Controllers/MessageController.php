<?php

declare(strict_types=1);

namespace Controllers;

use Auth;
use Database;
use Response;
use Validator;

final class MessageController
{
    /** Daftar percakapan milik user aktif. */
    public function list(): void
    {
        $user = Auth::requireUser();
        $db = Database::connection();

        $stmt = $db->prepare(
            'SELECT c.id, c.created_at,
                    CASE WHEN c.user_a_id = ? THEN u_b.id ELSE u_a.id END AS peer_id,
                    CASE WHEN c.user_a_id = ? THEN u_b.username ELSE u_a.username END AS peer_username,
                    CASE WHEN c.user_a_id = ? THEN u_b.nama ELSE u_a.nama END AS peer_nama,
                    (SELECT body FROM messages m WHERE m.conversation_id = c.id ORDER BY m.created_at DESC LIMIT 1) AS last_message,
                    (SELECT created_at FROM messages m WHERE m.conversation_id = c.id ORDER BY m.created_at DESC LIMIT 1) AS last_at
             FROM conversations c
             JOIN users u_a ON u_a.id = c.user_a_id
             JOIN users u_b ON u_b.id = c.user_b_id
             WHERE ? IN (c.user_a_id, c.user_b_id)
             ORDER BY last_at DESC NULLS LAST'
        );
        $stmt->execute([$user['id'], $user['id'], $user['id'], $user['id']]);
        Response::json(['conversations' => $stmt->fetchAll()]);
    }

    /** Buka / ambil percakapan 1:1 dengan user lain (dedup pasangan). */
    public function open(): void
    {
        $user = Auth::requireUser();
        $body = Response::body();
        $peerId = Validator::uuid($body['peer_id'] ?? null, 'peer_id');

        if ($peerId === $user['id']) {
            Response::error('Tidak bisa membuka percakapan dengan diri sendiri.', 422);
        }

        $db = Database::connection();
        $peerExists = $db->prepare('SELECT id, username, nama FROM users WHERE id = ?');
        $peerExists->execute([$peerId]);
        $peer = $peerExists->fetch();
        if (!$peer) {
            Response::error('User tidak ditemukan.', 404);
        }

        $stmt = $db->prepare(
            'SELECT c.id, c.user_a_id, c.user_b_id, c.created_at
             FROM conversations c
             WHERE (c.user_a_id = ? AND c.user_b_id = ?)
                OR (c.user_a_id = ? AND c.user_b_id = ?)'
        );
        $stmt->execute([$user['id'], $peerId, $peerId, $user['id']]);
        $conv = $stmt->fetch();

        if (!$conv) {
            $ins = $db->prepare(
                'INSERT INTO conversations (user_a_id, user_b_id) VALUES (?, ?)
                 RETURNING id, user_a_id, user_b_id, created_at'
            );
            $ins->execute([$user['id'], $peerId]);
            $conv = $ins->fetch();
        }

        Response::json(['conversation' => $conv, 'peer' => $peer], 201);
    }

    /** Baca pesan pada percakapan (hanya 2 pihak). */
    public function messages(string $conversationId): void
    {
        $user = Auth::requireUser();
        $conversationId = Validator::uuid($conversationId, 'conversation id');

        $db = Database::connection();
        $conv = self::assertMember($db, $conversationId, $user['id']);

        $stmt = $db->prepare(
            'SELECT m.id, m.conversation_id, m.sender_id, m.body, m.created_at
             FROM messages m
             WHERE m.conversation_id = ?
             ORDER BY m.created_at ASC'
        );
        $stmt->execute([$conversationId]);
        Response::json([
            'conversation' => $conv,
            'messages'     => $stmt->fetchAll(),
        ]);
    }

    /** Kirim pesan ke percakapan (sender = user aktif). */
    public function send(string $conversationId): void
    {
        $user = Auth::requireUser();
        $conversationId = Validator::uuid($conversationId, 'conversation id');
        $body = Response::body();
        $text = Validator::requiredString($body['body'] ?? null, 'body', 4000);

        $db = Database::connection();
        self::assertMember($db, $conversationId, $user['id']);

        $stmt = $db->prepare(
            'INSERT INTO messages (conversation_id, sender_id, body) VALUES (?, ?, ?)
             RETURNING id, conversation_id, sender_id, body, created_at'
        );
        $stmt->execute([$conversationId, $user['id'], $text]);
        Response::json(['message' => $stmt->fetch()], 201);
    }

    /** Polling: pesan setelah timestamp tertentu pada suatu percakapan. */
    public function sync(string $conversationId): void
    {
        $user = Auth::requireUser();
        $conversationId = Validator::uuid($conversationId, 'conversation id');
        $after = $_GET['after'] ?? null;
        if ($after !== null && !preg_match('/^\d{4}-\d{2}-\d{2}[T ]\d{2}:\d{2}/', $after)) {
            Response::error('Format "after" tidak valid.', 422);
        }

        $db = Database::connection();
        self::assertMember($db, $conversationId, $user['id']);

        if ($after !== null) {
            $stmt = $db->prepare(
                'SELECT m.id, m.conversation_id, m.sender_id, m.body, m.created_at
                 FROM messages m
                 WHERE m.conversation_id = ? AND m.created_at > ?
                 ORDER BY m.created_at ASC'
            );
            $stmt->execute([$conversationId, $after]);
        } else {
            $stmt = $db->prepare(
                'SELECT m.id, m.conversation_id, m.sender_id, m.body, m.created_at
                 FROM messages m WHERE m.conversation_id = ? ORDER BY m.created_at ASC'
            );
            $stmt->execute([$conversationId]);
        }

        Response::json([
            'server_time' => (string) $db->query('SELECT now() AS t')->fetch()['t'],
            'messages'    => $stmt->fetchAll(),
        ]);
    }

    /** Kembalikan row percakapan hanya jika user adalah anggotanya, else 403. */
    private static function assertMember(\PDO $db, string $conversationId, string $userId): array
    {
        $stmt = $db->prepare('SELECT id, user_a_id, user_b_id, created_at FROM conversations WHERE id = ?');
        $stmt->execute([$conversationId]);
        $conv = $stmt->fetch();

        if (!$conv) {
            Response::error('Percakapan tidak ditemukan.', 404);
        }
        if ($conv['user_a_id'] !== $userId && $conv['user_b_id'] !== $userId) {
            Response::error('Anda tidak memiliki akses ke percakapan ini.', 403);
        }
        return $conv;
    }
}