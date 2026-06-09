<?php
// api/habits.php

require_once '../config/database.php';
require_once '../config/helpers.php';

setCors();

$method = $_SERVER['REQUEST_METHOD'];

// Ambil ID dari URL jika ada: /api/habits.php?id=5
$id = isset($_GET['id']) ? (int)$_GET['id'] : null;

switch ($method) {

    // ── READ: GET /api/habits.php?user_id=xxx ─────────────────────────────
    case 'GET':
        $userId = $_GET['user_id'] ?? null;

        if (!$userId) {
            responseError('user_id wajib diisi', 400);
        }

        $stmt = $pdo->prepare('SELECT * FROM habits WHERE user_id = ? ORDER BY created_at DESC');
        $stmt->execute([$userId]);
        $habits = $stmt->fetchAll();

        // Ubah week_history dari string "1,0,1,1,0,0,0" ke array boolean
        foreach ($habits as &$habit) {
            $habit['week_history'] = array_map(
                fn($v) => (bool)(int)$v,
                explode(',', $habit['week_history'])
            );
            $habit['is_done'] = (bool)$habit['is_done'];
        }

        responseSuccess($habits, 'Data habit berhasil diambil');
        break;

    // ── CREATE: POST /api/habits.php ──────────────────────────────────────
    case 'POST':
        $body = getJsonBody();

        $userId    = $body['user_id']    ?? null;
        $emoji     = $body['emoji']      ?? '✅';
        $name      = $body['name']       ?? null;
        $subtitle  = $body['subtitle']   ?? '';
        $iconBg    = $body['icon_bg']    ?? '#E1F5EE';

        if (!$userId || !$name) {
            responseError('user_id dan name wajib diisi', 400);
        }

        $weekHistory = '0,0,0,0,0,0,0'; // default 7 hari kosong

        $stmt = $pdo->prepare('
            INSERT INTO habits (user_id, emoji, name, subtitle, icon_bg, week_history)
            VALUES (?, ?, ?, ?, ?, ?)
        ');
        $stmt->execute([$userId, $emoji, $name, $subtitle, $iconBg, $weekHistory]);

        $newId = $pdo->lastInsertId();

        // Ambil data yang baru dibuat
        $stmt = $pdo->prepare('SELECT * FROM habits WHERE id = ?');
        $stmt->execute([$newId]);
        $habit = $stmt->fetch();
        $habit['week_history'] = array_map(
            fn($v) => (bool)(int)$v,
            explode(',', $habit['week_history'])
        );
        $habit['is_done'] = (bool)$habit['is_done'];

        responseSuccess($habit, 'Habit berhasil dibuat', 201);
        break;

    // ── UPDATE: PUT /api/habits.php?id=5 ─────────────────────────────────
    case 'PUT':
        if (!$id) {
            responseError('ID habit wajib diisi', 400);
        }

        $body = getJsonBody();

        // Cek habit ada atau tidak
        $stmt = $pdo->prepare('SELECT * FROM habits WHERE id = ?');
        $stmt->execute([$id]);
        $existing = $stmt->fetch();

        if (!$existing) {
            responseError('Habit tidak ditemukan', 404);
        }

        // Ambil nilai baru, kalau tidak ada pakai nilai lama
        $emoji       = $body['emoji']       ?? $existing['emoji'];
        $name        = $body['name']        ?? $existing['name'];
        $subtitle    = $body['subtitle']    ?? $existing['subtitle'];
        $iconBg      = $body['icon_bg']     ?? $existing['icon_bg'];
        $streakDays  = $body['streak_days'] ?? $existing['streak_days'];
        $isDone      = isset($body['is_done']) ? (int)$body['is_done'] : $existing['is_done'];

        // Update week_history jika dikirim
        if (isset($body['week_history']) && is_array($body['week_history'])) {
            $weekHistory = implode(',', array_map(fn($v) => $v ? '1' : '0', $body['week_history']));
        } else {
            $weekHistory = $existing['week_history'];
        }

        $stmt = $pdo->prepare('
            UPDATE habits
            SET emoji = ?, name = ?, subtitle = ?, icon_bg = ?,
                streak_days = ?, is_done = ?, week_history = ?
            WHERE id = ?
        ');
        $stmt->execute([$emoji, $name, $subtitle, $iconBg, $streakDays, $isDone, $weekHistory, $id]);

        // Ambil data terbaru
        $stmt = $pdo->prepare('SELECT * FROM habits WHERE id = ?');
        $stmt->execute([$id]);
        $habit = $stmt->fetch();
        $habit['week_history'] = array_map(
            fn($v) => (bool)(int)$v,
            explode(',', $habit['week_history'])
        );
        $habit['is_done'] = (bool)$habit['is_done'];

        responseSuccess($habit, 'Habit berhasil diperbarui');
        break;

    // ── DELETE: DELETE /api/habits.php?id=5 ──────────────────────────────
    case 'DELETE':
        if (!$id) {
            responseError('ID habit wajib diisi', 400);
        }

        // Cek habit ada atau tidak
        $stmt = $pdo->prepare('SELECT id FROM habits WHERE id = ?');
        $stmt->execute([$id]);
        if (!$stmt->fetch()) {
            responseError('Habit tidak ditemukan', 404);
        }

        $stmt = $pdo->prepare('DELETE FROM habits WHERE id = ?');
        $stmt->execute([$id]);

        responseSuccess(null, 'Habit berhasil dihapus');
        break;

    default:
        responseError('Method tidak diizinkan', 405);
        break;
}