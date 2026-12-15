<?php
// Speaking AI 채점 (결과 화면이 POST 로 부름) → JSON. 이미 채점됐으면 그대로
require_once __DIR__ . '/../includes/speaking.php';
$me = current_user();
if (!$me) json_out(['ok' => false, 'error' => 'Please log in again.'], 401);
if (!official_unlocked()) json_out(['ok' => false, 'error' => 'This option is locked.'], 403);
if ($_SERVER['REQUEST_METHOD'] !== 'POST') json_out(['ok' => false, 'error' => 'POST only'], 405);
$row = speaking_get((string)($_POST['id'] ?? ''), $me);
if (!$row || $row['submitted_at'] === null) json_out(['ok' => false, 'error' => 'Test not found'], 404);
if ($row['band'] !== null) json_out(['ok' => true, 'band' => (float)$row['band']]);

session_write_close();
ignore_user_abort(true);   // 화면을 닫거나 다시 불러와도 채점 결과는 저장
@set_time_limit(120);
try {
    $res = speaking_score($row);
} catch (RuntimeException $e) {
    json_out(['ok' => false, 'error' => $e->getMessage()], 503);
}
q('UPDATE speaking_attempts SET band = ?, result = ? WHERE id = ?', [$res['band'], json_encode($res['result'], JSON_UNESCAPED_UNICODE), $row['id']]);
json_out(['ok' => true, 'band' => $res['band']]);
