<?php
require_once __DIR__ . '/../config/database.php';
header('Content-Type: application/json');

$user_id = $_GET['user_id'] ?? '';

if ($user_id == '') {
    echo json_encode(['success' => false, 'message' => 'user_id required']);
    exit;
}

try {
    $stmt = $pdo->prepare(
        "SELECT * FROM daily_checkins 
         WHERE user_id = ? 
         ORDER BY created_at DESC"
    );
    $stmt->execute([$user_id]);
    $data = $stmt->fetchAll(PDO::FETCH_ASSOC);

    echo json_encode(['success' => true, 'data' => $data]);
} catch (Exception $e) {
    echo json_encode(['success' => false, 'message' => $e->getMessage()]);
}