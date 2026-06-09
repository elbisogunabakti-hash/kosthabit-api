<?php
// kosthabit-api/websocket/server.php
// Jalankan dengan: php server.php (di terminal Laragon)

require_once __DIR__ . '/../config/database.php';

$host = '0.0.0.0';
$port = 8080;

// Buat socket server
$server = stream_socket_server("tcp://$host:$port", $errno, $errstr);
if (!$server) {
    die("Gagal membuat server: $errstr ($errno)\n");
}

echo "✅ KosHabit WebSocket Server berjalan di ws://$host:$port\n";

$clients = []; // semua koneksi aktif: ['socket' => ..., 'user_id' => ...]

while (true) {
    // Kumpulkan semua socket yang perlu dimonitor
    $read = array_merge([$server], array_column($clients, 'socket'));
    $write = $except = null;

    // Tunggu aktivitas di socket manapun (timeout 1 detik)
    if (stream_select($read, $write, $except, 1) === false) continue;

    // ── Koneksi baru masuk ────────────────────────────────────────────────
    if (in_array($server, $read)) {
        $client = stream_socket_accept($server);
        if ($client) {
            // Lakukan WebSocket handshake
           $ok = doHandshake($client);
if ($ok) {
    $clients[] = ['socket' => $client, 'user_id' => null];
    echo "🔌 Client baru terhubung. Total: " . count($clients) . "\n";
} else {
    echo "⚠️ Handshake gagal, koneksi ditolak.\n";
    fclose($client);
}
        }
        // Hapus server dari daftar yang perlu diproses
        unset($read[array_search($server, $read)]);
    }

    // ── Proses pesan dari client ──────────────────────────────────────────
    foreach ($read as $socket) {
        $idx = findClientIndex($clients, $socket);
        if ($idx === false) continue;

        $data = fread($socket, 4096);

        // Client disconnect
        if ($data === false || $data === '') {
            $userId = $clients[$idx]['user_id'];
            echo "❌ Client disconnect (user_id: $userId)\n";
            fclose($socket);
            array_splice($clients, $idx, 1);
            continue;
        }

        // Decode WebSocket frame
        $message = decodeFrame($data);
        if (!$message) continue;

        $payload = json_decode($message, true);
        if (!$payload) continue;

        $type = $payload['type'] ?? '';

        // ── Register user_id saat pertama connect ────────────────────────
        if ($type === 'register') {
            $clients[$idx]['user_id'] = $payload['user_id'];
            echo "👤 User terdaftar: {$payload['user_id']}\n";

            // Kirim konfirmasi ke client
            sendMessage($socket, json_encode([
                'type'    => 'registered',
                'message' => 'Terhubung ke KosHabit realtime',
            ]));
            continue;
        }

        // ── Broadcast perubahan habit ke semua device user yang sama ─────
        if (in_array($type, ['habit_added', 'habit_updated', 'habit_deleted', 'habit_toggled'])) {
            $userId = $payload['user_id'] ?? $clients[$idx]['user_id'];
            echo "📡 Broadcast '$type' untuk user: $userId\n";

            // Kirim ke SEMUA client dengan user_id yang sama (kecuali pengirim)
            foreach ($clients as $i => $c) {
                if ($c['user_id'] === $userId && $i !== $idx) {
                    sendMessage($c['socket'], json_encode($payload));
                }
            }
        }
    }
}

// ── Fungsi WebSocket Handshake ────────────────────────────────────────────────
function doHandshake($socket): bool {
    // ✅ Baca sampai header lengkap (\r\n\r\n)
    $request = '';
    while (strpos($request, "\r\n\r\n") === false) {
        $chunk = fread($socket, 4096);
        if ($chunk === false || $chunk === '') break;
        $request .= $chunk;
    }

    if (preg_match('/Sec-WebSocket-Key:\s*(.+)\r\n/i', $request, $matches)) {
        $key     = trim($matches[1]);
        $accept  = base64_encode(sha1($key . '258EAFA5-E914-47DA-95CA-C5AB0DC85B11', true));
        $headers = "HTTP/1.1 101 Switching Protocols\r\n"
                 . "Upgrade: websocket\r\n"
                 . "Connection: Upgrade\r\n"
                 . "Sec-WebSocket-Accept: $accept\r\n\r\n";
        fwrite($socket, $headers);
        echo "✅ Handshake berhasil!\n";
        return true;
    }

    fwrite($socket, "HTTP/1.1 400 Bad Request\r\nConnection: close\r\n\r\n");
    echo "❌ Handshake gagal - tidak ada Sec-WebSocket-Key\n";
    return false;
}

// ── Decode WebSocket Frame ────────────────────────────────────────────────────
function decodeFrame(string $data): ?string {
    if (strlen($data) < 2) return null;
    $masked  = (ord($data[1]) >> 7) & 0x1;
    $length  = ord($data[1]) & 0x7F;
    $offset  = 2;

    if ($length === 126) {
        $length = unpack('n', substr($data, 2, 2))[1];
        $offset = 4;
    } elseif ($length === 127) {
        $length = unpack('J', substr($data, 2, 8))[1];
        $offset = 10;
    }

    if ($masked) {
        $mask    = substr($data, $offset, 4);
        $offset += 4;
        $payload = substr($data, $offset, $length);
        $decoded = '';
        for ($i = 0; $i < strlen($payload); $i++) {
            $decoded .= $payload[$i] ^ $mask[$i % 4];
        }
        return $decoded;
    }

    return substr($data, $offset, $length);
}

// ── Encode WebSocket Frame ────────────────────────────────────────────────────
function encodeFrame(string $data): string {
    $length = strlen($data);
    if ($length <= 125) {
        return chr(0x81) . chr($length) . $data;
    } elseif ($length <= 65535) {
        return chr(0x81) . chr(126) . pack('n', $length) . $data;
    } else {
        return chr(0x81) . chr(127) . pack('J', $length) . $data;
    }
}

// ── Kirim pesan ke satu client ────────────────────────────────────────────────
function sendMessage($socket, string $message): void {
    fwrite($socket, encodeFrame($message));
}

// ── Cari index client berdasarkan socket ──────────────────────────────────────
function findClientIndex(array $clients, $socket): int|false {
    foreach ($clients as $i => $c) {
        if ($c['socket'] === $socket) return $i;
    }
    return false;
}