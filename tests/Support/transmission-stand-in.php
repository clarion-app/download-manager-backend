<?php
// A stand-in for Transmission's RPC endpoint, served by `php -S`.
// It answers as Transmission 4.1 does: 409 with a session id first, a
// request with a `jsonrpc` member as JSON-RPC 2.0 (the hyphenated method
// names do not exist there), and any other request in the older format.
// TRANSMISSION_STAND_IN_MODE=failing makes every call a refusal.

header('X-Transmission-Session-Id: stand-in-session');

if (($_SERVER['HTTP_X_TRANSMISSION_SESSION_ID'] ?? '') !== 'stand-in-session') {
    http_response_code(409);
    echo '<h1>409: Conflict</h1>';
    return;
}

header('Content-Type: application/json');
$request = json_decode(file_get_contents('php://input'), true) ?? [];

if (array_key_exists('jsonrpc', $request)) {
    echo json_encode(['error' => ['code' => -32601, 'message' => 'Method not found'], 'id' => $request['id'] ?? null, 'jsonrpc' => '2.0']);
    return;
}

if (getenv('TRANSMISSION_STAND_IN_MODE') === 'failing') {
    echo json_encode(['arguments' => (object) [], 'result' => 'invalid or corrupt torrent file']);
    return;
}

$log = getenv('TRANSMISSION_STAND_IN_LOG');
if ($log) {
    file_put_contents($log, json_encode($request)."\n", FILE_APPEND);
}

switch ($request['method'] ?? '') {
    case 'torrent-get':
        echo json_encode(['arguments' => ['torrents' => [
            ['id' => 1, 'hashString' => 'aaaa', 'status' => 6],
            ['id' => 2, 'hashString' => 'bbbb', 'status' => 4],
        ]], 'result' => 'success']);
        break;
    case 'torrent-add':
        echo json_encode(['arguments' => ['torrent-added' => ['id' => 3, 'hashString' => 'cccc', 'name' => 'c']], 'result' => 'success']);
        break;
    case 'torrent-remove':
        echo json_encode(['arguments' => (object) [], 'result' => 'success']);
        break;
    default:
        echo json_encode(['arguments' => (object) [], 'result' => 'method name not recognized']);
}
