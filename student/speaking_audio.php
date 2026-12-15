<?php
// Speaking 녹음 재생 (본인 · 관리자)
require_once __DIR__ . '/../includes/speaking.php';
$me = require_login('../');
$row = speaking_get((string)($_GET['id'] ?? ''), $me);
$a = $row ? q('SELECT mime, data FROM speaking_audio WHERE attempt_id = ? AND q_index = ?', [$row['id'], (int)($_GET['q'] ?? -1)])->fetch() : null;
if (!$a) {
    http_response_code(404);
    exit('Not found');
}
header('Content-Type: ' . $a['mime']);
header('Cache-Control: private, max-age=86400');
echo base64_decode((string)$a['data']);
