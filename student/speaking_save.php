<?php
// Speaking 응시 중 답 1개 저장 (받아쓴 글 · 말한 시간 · 쉼 · 인식 신뢰도 + 녹음) / 마지막에 finish=1 로 제출 → JSON
require_once __DIR__ . '/../includes/speaking.php';
$me = current_user();
if (!$me) json_out(['ok' => false, 'error' => 'Please log in again.'], 401);
if (!official_unlocked()) json_out(['ok' => false, 'error' => 'This option is locked.'], 403);
if ($_SERVER['REQUEST_METHOD'] !== 'POST') json_out(['ok' => false, 'error' => 'POST only'], 405);
$row = speaking_get((string)($_POST['id'] ?? ''), $me);
if (!$row || (int)$row['user_id'] !== (int)$me['id']) json_out(['ok' => false, 'error' => 'Test not found'], 404);
$done = fn() => $row['official_id'] ? 'official_result.php?id=' . (int)$row['official_id'] : 'speaking_result.php?id=' . $row['id'];
if ($row['submitted_at'] !== null) json_out(['ok' => true, 'next' => $done()]);

if (($_POST['finish'] ?? '') === '1') {
    q('UPDATE speaking_attempts SET submitted_at = ? WHERE id = ?', [now(), $row['id']]);
    json_out(['ok' => true, 'next' => $done()]);
}

$qs = speaking_questions((int)$row['set_no']);
$i = (int)($_POST['q'] ?? -1);
if (!isset($qs[$i])) json_out(['ok' => false, 'error' => 'Bad question'], 400);
$answers = speaking_answers($row);
$answers[$i] = [
    'text' => mb_substr(trim((string)($_POST['text'] ?? '')), 0, 6000),
    'seconds' => max(0, min(600, (int)($_POST['seconds'] ?? 0))),
    'pauses' => max(0, min(200, (int)($_POST['pauses'] ?? 0))),
    'conf' => is_numeric($_POST['conf'] ?? null) ? max(0, min(1, (float)$_POST['conf'])) : null,
];
q('UPDATE speaking_attempts SET answers = ? WHERE id = ?', [json_encode($answers, JSON_UNESCAPED_UNICODE), $row['id']]);

// 녹음 (있으면). 답 1개 최대 3MB — 선생님이 들을 수 있게 DB 에 저장
$f = $_FILES['audio'] ?? null;
if ($f && ($f['error'] ?? 1) === UPLOAD_ERR_OK && $f['size'] > 0 && $f['size'] <= 3 * 1024 * 1024) {
    $mime = preg_match('#^audio/[\w.+-]+(;\s*codecs=[\w.,+-]+)?$#', (string)$f['type']) ? (string)$f['type'] : 'audio/webm';
    $data = base64_encode((string)file_get_contents($f['tmp_name']));
    q('DELETE FROM speaking_audio WHERE attempt_id = ? AND q_index = ?', [$row['id'], $i]);
    q('INSERT INTO speaking_audio (attempt_id, q_index, mime, data) VALUES (?,?,?,?)', [$row['id'], $i, $mime, $data]);
}
json_out(['ok' => true]);
