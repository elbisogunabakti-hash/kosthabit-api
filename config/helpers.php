<?php
// config/helpers.php

// ── Izinkan request dari Flutter (CORS) ───────────────────────────────────────
function setCors() {
    header('Access-Control-Allow-Origin: *');
    header('Access-Control-Allow-Methods: GET, POST, PUT, DELETE, OPTIONS');
    header('Access-Control-Allow-Headers: Content-Type, Authorization');
    header('Content-Type: application/json');

    // Kalau request OPTIONS (preflight), langsung balas 200
    if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
        http_response_code(200);
        exit;
    }
}

// ── Kirim response JSON sukses ────────────────────────────────────────────────
function responseSuccess($data = null, $message = 'Berhasil', $code = 200) {
    http_response_code($code);
    echo json_encode([
        'status'  => 'success',
        'message' => $message,
        'data'    => $data,
    ]);
    exit;
}

// ── Kirim response JSON error ─────────────────────────────────────────────────
function responseError($message = 'Terjadi kesalahan', $code = 400) {
    http_response_code($code);
    echo json_encode([
        'status'  => 'error',
        'message' => $message,
        'data'    => null,
    ]);
    exit;
}

// ── Ambil body JSON dari request ──────────────────────────────────────────────
function getJsonBody() {
    $body = file_get_contents('php://input');
    return json_decode($body, true) ?? [];
}