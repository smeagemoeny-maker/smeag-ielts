<?php
// Official Test Practice — 실제 시험처럼 Listening → Reading → Writing 을 한 번에 보고,
//   Writing · Speaking 은 AI(Claude) 가 IELTS 공식 채점 기준표로 채점 → 영역별 밴드 + Overall (includes/official.php)
//   세트를 누르면 Listening 안내 페이지를 ?official=1 로 엶 (Courses/Ielts/_engine/context.php)
require_once __DIR__ . '/../includes/student_layout.php';
require_once __DIR__ . '/../includes/speaking.php';
$me = require_student();

// 잠금 (includes/official.php 의 OFFICIAL_LOCKED): 비밀번호를 넣기 전에는 잠금 화면만
if (!official_unlocked()) {
    $wrong = false;
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        if (official_try_unlock((string)($_POST['password'] ?? ''))) {
            header('Location: official.php');
            exit;
        }
        $wrong = true;
        usleep(800000);   // 연속 추측 늦추기
    }
    student_head('official', 'Official Test Practice - SMEAG');
    ?>
<style>
.of-lock { max-width: 420px; margin: 30px auto; background: #fff; border-radius: 16px; box-shadow: 0 2px 12px 0 rgba(80, 80, 160, .08); padding: 30px 28px; text-align: center; }
.of-lock i.big { font-size: 2.4rem; color: #6c63ff; margin-bottom: 10px; }
.of-lock h3 { margin: 0 0 6px; color: #333; }
.of-lock p { margin: 0 0 18px; color: #777; }
.of-lock input { width: 100%; box-sizing: border-box; padding: 11px 14px; border: 1px solid #d9d4ff; border-radius: 8px; font-size: 1rem; margin-bottom: 12px; }
.of-lock button { width: 100%; background: #6c63ff; color: #fff; border: 0; border-radius: 8px; padding: 11px; font-weight: 700; font-size: 1rem; cursor: pointer; }
.of-lock .err { color: #b91c1c; margin: -4px 0 12px; }
</style>
      <div class="etest-title">Official Test Practice</div>
      <div class="of-lock">
        <i class="fa-solid fa-lock big"></i>
        <h3>This option is locked</h3>
        <p>Enter the password to open Official Test Practice.</p>
        <form method="post">
          <input type="password" name="password" placeholder="Password" autocomplete="off" autofocus required>
<?php if ($wrong): ?>
          <div class="err">Wrong password. Please try again.</div>
<?php endif; ?>
          <button type="submit"><i class="fa-solid fa-unlock"></i> Unlock</button>
        </form>
      </div>
<?php
    student_foot();
    exit;
}

const OFFICIAL_MODULES = ['academic' => ['ACADEMIC', 'IELTS ACADEMIC'], 'general' => ['GENERAL', 'IELTS GENERAL']];
$kind = isset(OFFICIAL_MODULES[$_GET['kind'] ?? '']) ? $_GET['kind'] : '';

official_migrate();
$results = q('SELECT o.*, a.submitted_at FROM official_results o JOIN test_attempts a ON a.id = o.writing_attempt_id
              WHERE o.user_id = ? ORDER BY o.writing_attempt_id DESC LIMIT 30', [$me['id']])->fetchAll();
$doneSets = [];
foreach ($results as $r) $doneSets[$r['test_set']] ??= $r;

student_head('official', 'Official Test Practice - SMEAG');
?>
<style>
.sk-step { text-align: center; color: #6c63ff; margin: 6px 0 14px; font-size: 1.05rem; }
.sk-step b { display: inline-block; width: 26px; height: 26px; line-height: 26px; border-radius: 50%; background: #6c63ff; color: #fff; margin-right: 6px; font-size: .9rem; }
.sk-row { display: flex; gap: 22px; justify-content: center; flex-wrap: wrap; margin-bottom: 30px; }
.sk-row .etest-card { text-decoration: none; min-width: 230px; }
.sk-set .sk-badge { display: block; font-size: .75rem; font-weight: 600; opacity: .85; margin-top: 2px; }
.of-how { max-width: 820px; margin: 0 auto 26px; display: grid; grid-template-columns: repeat(5, 1fr); gap: 12px; }
.of-how div { background: #fff; border-radius: 12px; box-shadow: 0 2px 12px 0 rgba(80, 80, 160, .06); padding: 14px; text-align: center; color: #555; font-size: .9rem; }
.of-how i { display: block; color: #6c63ff; font-size: 1.4rem; margin-bottom: 6px; }
.of-how b { display: block; color: #333; margin-bottom: 2px; }
.of-hist { max-width: 820px; margin: 10px auto 0; background: #fff; border-radius: 16px; box-shadow: 0 2px 12px 0 rgba(80, 80, 160, .06); padding: 18px 22px; }
.of-hist h3 { margin: 0 0 10px; color: #6c63ff; }
.of-hist table { width: 100%; border-collapse: collapse; }
.of-hist th, .of-hist td { padding: 8px 6px; border-top: 1px solid #ece9ff; text-align: center; }
.of-hist th { color: #888; font-weight: 600; font-size: .85rem; border-top: 0; }
.of-hist td:first-child, .of-hist th:first-child { text-align: left; }
.of-hist .ov { font-weight: 800; color: #6c63ff; }
.of-hist a { color: #6c63ff; font-weight: 600; }
.of-modal { display: none; position: fixed; inset: 0; background: rgba(30, 27, 75, .45); z-index: 1000; align-items: center; justify-content: center; padding: 20px; }
.of-modal.open { display: flex; }
.of-box { background: #fff; border-radius: 16px; max-width: 420px; width: 100%; padding: 26px 24px; text-align: center; box-shadow: 0 10px 40px rgba(0, 0, 0, .2); }
.of-box > i { font-size: 2rem; color: #6c63ff; margin-bottom: 8px; }
.of-box h3 { margin: 0 0 8px; color: #333; }
.of-box p { margin: 0 0 20px; color: #666; }
.of-btns { display: flex; gap: 10px; }
.of-btns > * { flex: 1; padding: 11px; border-radius: 8px; font-weight: 700; font-size: 1rem; cursor: pointer; text-decoration: none; text-align: center; }
.of-no { background: #f1efff; color: #6c63ff; border: 0; }
.of-go { background: #6c63ff; color: #fff; }
@media (max-width: 800px) { .of-how { grid-template-columns: repeat(2, 1fr); } }
</style>
<?php student_resume_box($me); ?>
      <div class="etest-title">Official Test Practice</div>
      <div class="etest-desc">Take a full IELTS test under real exam conditions: Listening, Reading, Writing and Speaking in one sitting. Listening and Reading are marked automatically, your Writing and Speaking are scored by AI against the official IELTS band descriptors, and you get a band score for each skill and an overall band.</div>

      <div class="of-how">
        <div><i class="fa-solid fa-headphones"></i><b>Listening</b>About 30 min · 40 questions</div>
        <div><i class="fa-solid fa-book-open-reader"></i><b>Reading</b>60 min · 40 questions</div>
        <div><i class="fa-solid fa-pen"></i><b>Writing</b>60 min · Task 1 + Task 2</div>
        <div><i class="fa-solid fa-microphone"></i><b>Speaking</b>11-14 min · Parts 1, 2, 3</div>
        <div><i class="fa-solid fa-robot"></i><b>AI band score</b>Each section + overall</div>
      </div>

      <div class="sk-step"><b>1</b>Choose a module</div>
      <div class="sk-row">
<?php foreach (OFFICIAL_MODULES as $k => [$prefix, $label]): ?>
        <a class="etest-card<?= $k === $kind ? ' selected' : '' ?>" href="?kind=<?= $k ?>">
          <i class="fa-solid fa-book-open"></i><?= h($label) ?> TEST
        </a>
<?php endforeach; ?>
      </div>

<?php if ($kind): [$prefix] = OFFICIAL_MODULES[$kind]; ?>
      <div class="sk-step"><b>2</b>Choose a test set</div>
      <div class="etest-<?= $kind ?>-wrap" style="display:block">
        <h3 style="text-align:center;color:#6c63ff;margin:0 0 10px;"><?= $prefix ?> Official Practice Sets</h3>
        <div class="etest-<?= $kind ?>-list">
<?php for ($n = 1; $n <= SET_COUNT; $n++): $d = $doneSets["$prefix $n"] ?? null; $ov = $d ? official_bands($d, speaking_for_official((int)$d['writing_attempt_id']))[4] : null; ?>
          <button type="button" class="<?= $kind ?>-btn sk-set" onclick="ofStart(this)"
            data-label="<?= $prefix ?> <?= $n ?>"
            data-href="../Courses/Ielts/<?= $kind ?>/<?= $prefix . $n ?>/listening/listninginfo.php?official=1"><?= $prefix ?> <?= $n ?>
<?php if ($d): ?>
            <span class="sk-badge">✓ <?= $ov !== null ? 'Band ' . band_text($ov) : 'Taken' ?></span>
<?php endif; ?>
          </button>
<?php endfor; ?>
        </div>
      </div>
      <!-- 시작 확인 창: 브라우저 confirm() 은 꺼져 있으면(대화상자 막기 · iframe) 말없이 '취소' 가 되어 아무 일도 안 일어남 → 페이지 안 창으로 -->
      <div class="of-modal" id="of-modal" onclick="if (event.target === this) ofClose()">
        <div class="of-box" role="dialog" aria-modal="true" aria-labelledby="of-q">
          <i class="fa-solid fa-award"></i>
          <h3 id="of-q">Start the full test now?</h3>
          <p>Listening, Reading, Writing and Speaking are taken in one go (about 2 hours 45 minutes).</p>
          <div class="of-btns">
            <button type="button" class="of-no" onclick="ofClose()">Cancel</button>
            <a class="of-go" id="of-go" href="#">Start test</a>
          </div>
        </div>
      </div>
<script>
function ofStart(btn) {
  document.getElementById('of-q').textContent = 'Start the full ' + btn.dataset.label + ' test now?';
  document.getElementById('of-go').href = btn.dataset.href;
  document.getElementById('of-modal').classList.add('open');
  document.getElementById('of-go').focus();
}
function ofClose() { document.getElementById('of-modal').classList.remove('open'); }
document.addEventListener('keydown', function (e) { if (e.key === 'Escape') ofClose(); });
</script>
<?php endif; ?>

      <div class="of-hist">
        <h3><i class="fa-solid fa-chart-line"></i> My Official Practice Results</h3>
<?php if (!$results): ?>
        <div class="student-empty">No official practice tests yet. Choose a module and a set above to start.</div>
<?php else: ?>
        <table>
          <tr><th>Test</th><th>Date</th><th>Listening</th><th>Reading</th><th>Writing</th><th>Speaking</th><th>Overall</th><th></th></tr>
<?php foreach ($results as $r): $rs = speaking_for_official((int)$r['writing_attempt_id']); [$l, $rd, $w, $sb, $o] = official_bands($r, $rs); ?>
          <tr>
            <td><?= h($r['test_set']) ?></td>
            <td><?= h(substr((string)$r['submitted_at'], 0, 10)) ?></td>
            <td><?= band_text($l) ?></td>
            <td><?= band_text($rd) ?></td>
            <td><?= $w === null ? '<span style="color:#aaa">Not scored</span>' : band_text($w) ?></td>
            <td><?= !$rs ? '<span style="color:#aaa">–</span>' : ($sb === null ? '<span style="color:#aaa">Not scored</span>' : band_text($sb)) ?></td>
            <td class="ov"><?= band_text($o) ?></td>
            <td><a href="official_result.php?id=<?= (int)$r['writing_attempt_id'] ?>">View report</a></td>
          </tr>
<?php endforeach; ?>
        </table>
<?php endif; ?>
      </div>
<?php
student_foot();
