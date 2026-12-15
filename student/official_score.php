<?php
// Official Test Practice — Writing Task 1 / Task 2 AI 채점 (official_result.php 가 POST 로 부름) → JSON
//   이미 채점된 Task 는 저장된 결과를 그대로 돌려줌 (다시 부르지 않음)
require_once __DIR__ . '/../includes/official.php';
$me = current_user();
if (!$me) json_out(['ok' => false, 'error' => 'Please log in again.'], 401);
if (!official_unlocked()) json_out(['ok' => false, 'error' => 'Official Test Practice is locked.'], 403);
if ($_SERVER['REQUEST_METHOD'] !== 'POST') json_out(['ok' => false, 'error' => 'POST only'], 405);

$id = (int)($_POST['id'] ?? 0);
$task = (int)($_POST['task'] ?? 0);
if (!in_array($task, [1, 2], true)) json_out(['ok' => false, 'error' => 'Bad task'], 400);
$row = official_get($id, $me);
if (!$row) json_out(['ok' => false, 'error' => 'Result not found'], 404);
if ($row["task{$task}_band"] !== null) json_out(['ok' => true, 'band' => (float)$row["task{$task}_band"]]);

ignore_user_abort(true);   // 화면을 닫거나 다시 불러와도 채점 결과는 저장
session_write_close();   // 채점은 수십 초 걸림 — 그동안 다른 요청(다른 Task)이 세션 때문에 막히지 않게
@set_time_limit(120);
try {
    $res = official_score_task($row, $task);
} catch (RuntimeException $e) {
    json_out(['ok' => false, 'error' => $e->getMessage()], 503);
}
q("UPDATE official_results SET task{$task}_band = ?, task{$task}_result = ? WHERE writing_attempt_id = ?",
    [$res['band'], json_encode($res['result'], JSON_UNESCAPED_UNICODE), $id]);
json_out(['ok' => true, 'band' => $res['band']]);
