<?php
// Official Test Practice 결과 — 영역별 밴드 + Overall, Writing Task 1 · 2 · Speaking AI 채점 보고서
//   아직 채점 안 된 것은 화면을 열면 official_score.php · speaking_score.php 로 채점 요청 → 모두 끝나면 다시 불러옴
require_once __DIR__ . '/../includes/student_layout.php';
require_once __DIR__ . '/../includes/speaking.php';
$me = require_login('../');
if (!official_unlocked()) { header('Location: official.php'); exit; }   // 잠금 (비밀번호 화면으로)
$row = official_get((int)($_GET['id'] ?? 0), $me);
if (!$row) {
    http_response_code(404);
    exit('Result not found');
}
$sp = speaking_for_official((int)$row['writing_attempt_id']);
[$l, $r, $w, $sb, $o] = official_bands($row, $sp);
$pending = array_values(array_filter([1, 2], fn($t) => $row["task{$t}_band"] === null));
$isAdmin = $me['user_type'] === 'admin';

student_head('official', 'Official Test Practice Result - SMEAG');
speaking_report_css();
?>
<style>
.or-wrap { max-width: 900px; margin: 0 auto; }
.or-bands { display: grid; grid-template-columns: repeat(5, 1fr); gap: 12px; margin: 18px 0 26px; }
.or-band { background: #fff; border-radius: 14px; box-shadow: 0 2px 12px 0 rgba(80, 80, 160, .08); padding: 16px; text-align: center; }
.or-band .lbl { color: #888; font-weight: 600; font-size: .9rem; }
.or-band .val { font-size: 2.2rem; font-weight: 800; color: #333; line-height: 1.3; }
.or-band .sub { color: #999; font-size: .82rem; }
.or-band.overall { background: #6c63ff; }
.or-band.overall .lbl, .or-band.overall .val, .or-band.overall .sub { color: #fff; }
.or-task { background: #fff; border-radius: 16px; box-shadow: 0 2px 12px 0 rgba(80, 80, 160, .06); padding: 20px 24px; margin-bottom: 20px; }
.or-task h3 { margin: 0 0 4px; color: #6c63ff; display: flex; justify-content: space-between; align-items: baseline; }
.or-task h3 span { color: #333; font-size: 1.5rem; }
.or-task .meta { color: #999; font-size: .85rem; margin-bottom: 12px; }
.or-crit { display: grid; grid-template-columns: 220px 46px 1fr; gap: 6px 12px; align-items: baseline; border-top: 1px solid #ece9ff; padding: 8px 0; }
.or-crit b { color: #444; }
.or-crit .n { font-weight: 800; color: #6c63ff; font-size: 1.15rem; text-align: center; }
.or-crit p { margin: 0; color: #555; }
.or-list { margin: 10px 0 0; }
.or-list h4 { margin: 12px 0 4px; color: #444; }
.or-list ul { margin: 0; padding-left: 20px; color: #555; }
.or-fix { width: 100%; border-collapse: collapse; margin-top: 4px; font-size: .92rem; }
.or-fix td { border-top: 1px solid #f1efff; padding: 6px; vertical-align: top; }
.or-fix .bad { color: #b91c1c; text-decoration: line-through; }
.or-fix .good { color: #15803d; }
.or-answer { margin-top: 12px; }
.or-answer summary { cursor: pointer; color: #6c63ff; font-weight: 600; }
.or-answer pre { white-space: pre-wrap; font-family: inherit; background: #faf9ff; border-radius: 8px; padding: 12px; color: #444; }
.or-wait { text-align: center; color: #6c63ff; padding: 22px; }
.or-err { color: #b91c1c; text-align: center; padding: 14px; }
.or-btn { display: inline-block; background: #6c63ff; color: #fff; text-decoration: none; font-weight: 700; padding: 10px 22px; border-radius: 8px; border: 0; cursor: pointer; }
.or-note { color: #999; font-size: .85rem; text-align: center; margin-top: 8px; }
@media (max-width: 800px) { .or-bands { grid-template-columns: repeat(2, 1fr); } .or-crit { grid-template-columns: 1fr 40px; } .or-crit p { grid-column: 1 / -1; } }
</style>
<div class="or-wrap">
  <div class="etest-title">Official Test Practice Result</div>
  <div class="etest-desc"><?= h($row['test_set']) ?> · <?= h(substr((string)$row['submitted_at'], 0, 16)) ?><?= $isAdmin ? ' · student #' . (int)$row['user_id'] : '' ?></div>

  <div class="or-bands">
    <div class="or-band"><div class="lbl">Listening</div><div class="val"><?= band_text($l) ?></div><div class="sub"><?= $row['listening_raw'] === null ? 'not taken' : (int)$row['listening_raw'] . ' / 40 correct' ?></div></div>
    <div class="or-band"><div class="lbl">Reading</div><div class="val"><?= band_text($r) ?></div><div class="sub"><?= $row['reading_raw'] === null ? 'not taken' : (int)$row['reading_raw'] . ' / 40 correct' ?></div></div>
    <div class="or-band"><div class="lbl">Writing</div><div class="val"><?= $w === null ? '…' : band_text($w) ?></div><div class="sub">AI scored</div></div>
    <div class="or-band"><div class="lbl">Speaking</div><div class="val"><?= !$sp ? '–' : ($sb === null ? '…' : band_text($sb)) ?></div><div class="sub"><?= $sp ? 'AI scored' : 'not taken' ?></div></div>
    <div class="or-band overall"><div class="lbl">Overall</div><div class="val"><?= $o === null ? '…' : band_text($o) ?></div><div class="sub"><?= $sp ? 'all four skills' : 'L + R + W (no Speaking)' ?></div></div>
  </div>

<?php foreach ([1, 2] as $t):
    $res = $row["task{$t}_result"] ? json_decode((string)$row["task{$t}_result"], true) : null; ?>
  <div class="or-task" id="task<?= $t ?>">
    <h3>Writing Task <?= $t ?><span><?= $row["task{$t}_band"] === null ? '' : 'Band ' . band_text((float)$row["task{$t}_band"]) ?></span></h3>
<?php if (!$res): ?>
    <div class="or-wait"><i class="fa-solid fa-spinner fa-spin"></i> AI is scoring your Task <?= $t ?>… This can take up to a minute.</div>
<?php else: ?>
    <div class="meta"><?= (int)($res['words'] ?? word_count($row["writing_task$t"])) ?> words (minimum <?= OFFICIAL_MIN_WORDS[$t] ?>)</div>
    <p style="margin:0 0 10px;color:#444"><?= h($res['summary'] ?? '') ?></p>
<?php foreach (OFFICIAL_CRITERIA as $k => $_): ?>
    <div class="or-crit"><b><?= criterion_label($k, $t) ?></b><span class="n"><?= (int)($res[$k]['band'] ?? 0) ?></span><p><?= h($res[$k]['comment'] ?? '') ?></p></div>
<?php endforeach; ?>
    <div class="or-list">
<?php if (!empty($res['strengths'])): ?>
      <h4><i class="fa-solid fa-thumbs-up" style="color:#15803d"></i> What you did well</h4>
      <ul><?php foreach ($res['strengths'] as $s): ?><li><?= h($s) ?></li><?php endforeach; ?></ul>
<?php endif; ?>
<?php if (!empty($res['improvements'])): ?>
      <h4><i class="fa-solid fa-arrow-trend-up" style="color:#6c63ff"></i> How to get a higher band</h4>
      <ul><?php foreach ($res['improvements'] as $s): ?><li><?= h($s) ?></li><?php endforeach; ?></ul>
<?php endif; ?>
<?php if (!empty($res['corrections'])): ?>
      <h4><i class="fa-solid fa-spell-check" style="color:#b91c1c"></i> Corrections</h4>
      <table class="or-fix"><?php foreach ($res['corrections'] as $c): ?><tr><td class="bad"><?= h($c['original'] ?? '') ?></td><td class="good"><?= h($c['better'] ?? '') ?></td></tr><?php endforeach; ?></table>
<?php endif; ?>
    </div>
<?php endif; ?>
    <details class="or-answer"><summary>Show my answer</summary><pre><?= h(trim((string)$row["writing_task$t"]) ?: '(no answer)') ?></pre></details>
  </div>
<?php endforeach; ?>

<?php if ($sp): speaking_report($sp, false); elseif ((int)$row['user_id'] === (int)$me['id']): ?>
  <div class="or-task">
    <h3>Speaking</h3>
    <p style="margin:0 0 12px;color:#555">You have not taken the Speaking test for this practice. Take it now to get a band for all four skills.</p>
    <a class="or-btn" href="speaking.php?official=<?= (int)$row['writing_attempt_id'] ?>"><i class="fa-solid fa-microphone"></i> Take the Speaking test</a>
  </div>
<?php endif; ?>

  <div style="text-align:center;margin:10px 0 4px">
    <a class="or-btn" href="<?= $isAdmin ? '../admin/admin_page.php' : 'official.php' ?>">Back to Official Test Practice</a>
  </div>
  <div class="or-note">Writing and Speaking bands are AI estimates using the official IELTS band descriptors, not an official IELTS result. Listening and Reading bands use a standard raw-score conversion.</div>
</div>
<?php
// 채점 요청 목록: Writing Task (아직 안 된 것) + Speaking (제출했고 아직 안 된 것) → 모두 끝나면 한 번에 다시 불러옴
$jobs = [];
foreach ($pending as $t) $jobs[] = ['url' => 'official_score.php', 'body' => ['id' => (int)$row['writing_attempt_id'], 'task' => $t], 'box' => "#task$t .or-wait"];
if ($sp && $sp['band'] === null) $jobs[] = ['url' => 'speaking_score.php', 'body' => ['id' => $sp['id']], 'box' => '#speaking-report .sp-wait'];
if ($jobs): ?>
<script>
(function () {
  const jobs = <?= json_encode($jobs, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG) ?>;
  let left = jobs.length, failed = false;
  jobs.forEach(function (job) {
    fetch(job.url, { method: 'POST', body: new URLSearchParams(job.body), credentials: 'same-origin' })
      .then(function (r) { return r.json().catch(function () { return { ok: false, error: 'The server took too long. Please reload the page to try again.' }; }); })
      .catch(function () { return { ok: false, error: 'Network error. Please reload the page to try again.' }; })
      .then(function (res) {
        if (!res.ok) {
          failed = true;
          const box = document.querySelector(job.box);
          if (box) {
            box.className = 'or-err';
            box.innerHTML = '';
            const again = document.createElement('button');
            again.className = 'or-btn'; again.style.marginTop = '10px'; again.textContent = 'Try again';
            again.onclick = function () { location.reload(); };
            box.append(res.error || 'Scoring failed.', document.createElement('br'), again);
          }
        }
        if (--left === 0 && !failed) location.reload();
      });
  });
})();
</script>
<?php endif; ?>
<?php
student_foot();
