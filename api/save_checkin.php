<?php
require_once __DIR__ . '/../config/database.php';
header('Content-Type: application/json');

$user_id = $_POST['user_id'] ?? '';
$mood    = $_POST['mood'] ?? '';
$note    = $_POST['note'] ?? '';

if ($user_id == '' || $mood == '') {
    echo json_encode(['success' => false, 'message' => 'Data tidak lengkap']);
    exit;
}

try {
    $stmt = $pdo->prepare(
        "INSERT INTO daily_checkins (user_id, mood, note) VALUES (?, ?, ?)"
    );
    $stmt->execute([$user_id, $mood, $note]);

    echo json_encode(['success' => true, 'message' => 'Berhasil disimpan']);
} catch (Exception $e) {
    echo json_encode(['success' => false, 'message' => $e->getMessage()]);
}