<?php
require_once __DIR__ . '/../includes/layout.php';
require_once __DIR__ . '/../includes/official.php';
require_once __DIR__ . '/../includes/speaking.php';
require_admin();

$type = in_array($_GET['type'] ?? '', SCORE_TYPES, true) ? $_GET['type'] : 'IELTS ACADEMIC TEST';
// IELTS: Writing = AI 밴드(Official Test Practice), Speaking = AI 밴드(speaking_attempts), Overall = Official 결과(official_results)
//   학생 Scores 화면(student/scores.php)은 SUBTABS 그대로 → 관리자 화면에만 탭 추가
$subtabs = isset(DATA_TYPES[$type]) ? ['Listening', 'Reading', 'Writing', 'Speaking', 'Overall'] : SUBTABS[$type];
$subtype = in_array($_GET['subtype'] ?? '', $subtabs, true) ? $_GET['subtype'] : $subtabs[0];
$ename = trim($_GET['ename'] ?? '');
$level = trim($_GET['level'] ?? '');
$course = trim($_GET['course'] ?? '');
$date = trim($_GET['date'] ?? '');
$page = max(1, (int)($_GET['page'] ?? 1));
$perPage = 10;

$dataType = DATA_TYPES[$type] ?? null;
$hasTable = (bool)$dataType;   // 표는 IELTS 만 (다른 시험은 "Database table not found")
$section = strtoupper($subtype);

$names = q("SELECT DISTINCT ename FROM users WHERE user_type = 'student' ORDER BY ename")->fetchAll(PDO::FETCH_COLUMN);
$levels = $courses = $dates = $rows = [];
$total = 0;

if ($hasTable) {
    // 탭마다 읽는 표: a = 응시(날짜 · 세트가 있는 표), u = 학생
    if ($section === 'SPEAKING') {
        speaking_migrate();
        $from = 'speaking_attempts a JOIN users u ON u.id = a.user_id';
        $base = 'a.test_type = ? AND a.submitted_at IS NOT NULL';
        $baseParams = [$dataType];
        $select = "a.test_set, a.submitted_at, a.band, a.official_id, 'SPEAKING' AS section";
        $order = 'a.submitted_at DESC, a.id DESC';
    } elseif ($section === 'OVERALL') {
        official_migrate();
        speaking_migrate();
        $from = 'official_results o JOIN users u ON u.id = o.user_id JOIN test_attempts a ON a.id = o.writing_attempt_id';
        $base = 'o.test_type = ?';
        $baseParams = [$dataType];
        $select = "o.*, a.test_set, a.submitted_at, 'OVERALL' AS section";
        $order = 'a.submitted_at DESC, a.id DESC';
    } else {
        $from = 'test_attempts a JOIN users u ON u.id = a.user_id';
        $base = 'a.test_type = ? AND a.section = ?';
        $baseParams = [$dataType, $section];
        $select = 'a.section, a.test_set, a.submitted_at, a.score';
        if ($section === 'WRITING') {   // AI 밴드는 Official Test Practice 로 본 Writing 에만 있음
            official_migrate();
            $from .= ' LEFT JOIN official_results o ON o.writing_attempt_id = a.id';
            $select .= ', o.writing_attempt_id AS oid, o.task1_band, o.task2_band';
        }
        $order = 'a.submitted_at DESC, a.id DESC';
    }

    if ($ename !== '') {
        // 이름을 고르면 그 학생이 응시한 값으로 LEVEL / COURSE 채움
        $levels = q("SELECT DISTINCT a.test_set FROM $from WHERE $base AND u.ename = ?", array_merge($baseParams, [$ename]))->fetchAll(PDO::FETCH_COLUMN);
        natsort($levels);
        $courses = [$section];
    }
    $dates = q("SELECT DISTINCT substr(a.submitted_at, 1, 10) d FROM $from WHERE $base ORDER BY d DESC", $baseParams)->fetchAll(PDO::FETCH_COLUMN);

    $where = $base;
    $params = $baseParams;
    if ($ename !== '') { $where .= ' AND u.ename = ?'; $params[] = $ename; }
    if ($level !== '') { $where .= ' AND a.test_set = ?'; $params[] = $level; }
    if ($course !== '' && $course !== $section) { $where .= ' AND 1 = 0'; }
    if ($date !== '') { $where .= ' AND substr(a.submitted_at, 1, 10) = ?'; $params[] = $date; }

    $total = (int)q("SELECT COUNT(*) FROM $from WHERE $where", $params)->fetchColumn();
    $page = min($page, max(1, (int)ceil($total / $perPage)));
    $rows = q("SELECT u.login_id, u.ename, $select FROM $from WHERE $where
               ORDER BY $order LIMIT $perPage OFFSET " . (($page - 1) * $perPage), $params)->fetchAll();
}

/** 밴드 칸: 점수가 있으면 굵게, 없으면 회색 글 */
function band_cell(?float $b, string $none = 'Not scored'): string
{
    return $b === null ? '<span class="muted">' . h($none) . '</span>' : '<span class="band">' . band_text($b) . '</span>';
}

$filters = array_filter(['NAME' => $ename, 'LEVEL' => $level, 'COURSE' => $course, 'DATE' => $date]);

admin_head('scores');
topbar('Scores', "You can check students' test score information.");
?>
      <div class="section">
        <div class="test-tabs">
<?php foreach (SCORE_TYPES as $t): ?>
          <form method="get" style="display:inline">
            <input type="hidden" name="type" value="<?= h($t) ?>">
            <button type="submit" class="test-tab<?= $t === $type ? ' active' : '' ?>"><?= h($t) ?></button>
          </form>
<?php endforeach; ?>
        </div>

        <div class="sub-tabs">
<?php foreach ($subtabs as $s): ?>
          <form method="get" style="display:inline">
            <input type="hidden" name="type" value="<?= h($type) ?>">
            <input type="hidden" name="subtype" value="<?= h($s) ?>">
            <button type="submit" class="sub-tab <?= strtolower($s) ?><?= $s === $subtype ? ' active' : '' ?>"><?= h($s) ?></button>
          </form>
<?php endforeach; ?>
        </div>

<?php if (!$hasTable): ?>
<?php no_table_box($type, $subtype); ?>
<?php else: ?>
        <form method="get" class="search-bar" id="searchForm">
          <input type="hidden" name="type" value="<?= h($type) ?>">
          <input type="hidden" name="subtype" value="<?= h($subtype) ?>">
          <select name="ename" onchange="this.form.level.value='';this.form.course.value='';this.form.submit()" style="min-width:360px">
            <option value="">NAME SELECT</option>
<?php foreach ($names as $n): ?>
            <option value="<?= h($n) ?>"<?= $n === $ename ? ' selected' : '' ?>><?= h($n) ?></option>
<?php endforeach; ?>
          </select>
          <select name="level">
            <option value="">LEVEL SELECT</option>
<?php foreach ($levels as $l): ?>
            <option value="<?= h($l) ?>"<?= $l === $level ? ' selected' : '' ?>><?= h($l) ?></option>
<?php endforeach; ?>
          </select>
          <select name="course">
            <option value="">COURSE SELECT</option>
<?php foreach ($courses as $c): ?>
            <option value="<?= h($c) ?>"<?= $c === $course ? ' selected' : '' ?>><?= h($c) ?></option>
<?php endforeach; ?>
          </select>
          <select name="date" onchange="this.form.submit()">
            <option value="">DATE SELECT</option>
<?php foreach ($dates as $d): ?>
            <option value="<?= h($d) ?>"<?= $d === $date ? ' selected' : '' ?>><?= h($d) ?></option>
<?php endforeach; ?>
          </select>
          <button type="submit">SEARCH</button>
          <button type="button" onclick="location.href='?type=<?= urlencode($type) ?>&subtype=<?= urlencode($subtype) ?>'">초기화</button>
        </form>

<?php if ($filters): ?>
        <div class="search-info">
          <strong>검색 조건:</strong>
          <?= h(implode(', ', array_map(fn($k, $v) => "$k: $v", array_keys($filters), $filters))) ?> (총 <?= $total ?>건)
        </div>
<?php endif; ?>

        <table class="scores-table">
<?php if ($section === 'OVERALL'): $cols = 10; ?>
          <tr><th>ID</th><th>English Name</th><th>Level</th><th>Date</th><th>Listening</th><th>Reading</th><th>Writing</th><th>Speaking</th><th>Overall</th><th></th></tr>
<?php elseif ($section === 'WRITING'): $cols = 8; ?>
          <tr><th>ID</th><th>English Name</th><th>Course</th><th>Level</th><th>Date</th><th>Task 1</th><th>Task 2</th><th>Writing Band</th></tr>
<?php elseif ($section === 'SPEAKING'): $cols = 7; ?>
          <tr><th>ID</th><th>English Name</th><th>Course</th><th>Level</th><th>Test</th><th>Date</th><th>Speaking Band</th></tr>
<?php else: $cols = 6; ?>
          <tr><th>ID</th><th>English Name</th><th>Course</th><th>Level</th><th>Date</th><th>Score</th></tr>
<?php endif; ?>
<?php if (!$rows): ?>
          <tr><td colspan="<?= $cols ?>" class="empty-row">No data found.</td></tr>
<?php endif; ?>
<?php foreach ($rows as $r): ?>
          <tr>
            <td><?= h($r['login_id']) ?></td>
            <td><?= h($r['ename']) ?></td>
<?php if ($section === 'OVERALL'):
    $sp = speaking_for_official((int)$r['writing_attempt_id']);
    [$l, $rd, $w, $sb, $o] = official_bands($r, $sp); ?>
            <td><?= h($r['test_set']) ?></td>
            <td><?= h($r['submitted_at']) ?></td>
            <td><?= band_cell($l, '–') ?></td>
            <td><?= band_cell($rd, '–') ?></td>
            <td><?= band_cell($w) ?></td>
            <td><?= $sp ? band_cell($sb) : '<span class="muted">Skipped</span>' ?></td>
            <td><?= band_cell($o, 'Pending') ?></td>
            <td><span class="tag">Official</span></td>
<?php elseif ($section === 'WRITING'):
    $t1 = $r['task1_band'] === null ? null : (float)$r['task1_band'];
    $t2 = $r['task2_band'] === null ? null : (float)$r['task2_band'];
    $none = $r['oid'] ? 'Not scored' : 'No AI score'; ?>
            <td><?= h($r['section']) ?></td>
            <td><?= h($r['test_set']) ?></td>
            <td><?= h($r['submitted_at']) ?></td>
            <td><?= band_cell($t1, $none) ?></td>
            <td><?= band_cell($t2, $none) ?></td>
            <td><?= band_cell($t1 !== null && $t2 !== null ? ielts_round(($t1 + 2 * $t2) / 3) : null, $none) ?></td>
<?php elseif ($section === 'SPEAKING'): ?>
            <td>SPEAKING</td>
            <td><?= h($r['test_set']) ?></td>
            <td><span class="tag"><?= $r['official_id'] ? 'Official' : 'Skill Test' ?></span></td>
            <td><?= h($r['submitted_at']) ?></td>
            <td><?= band_cell($r['band'] === null ? null : (float)$r['band']) ?></td>
<?php else: ?>
            <td><?= h($r['section']) ?></td>
            <td><?= h($r['test_set']) ?></td>
            <td><?= h($r['submitted_at']) ?></td>
            <td><?= (int)$r['score'] ?></td>
<?php endif; ?>
          </tr>
<?php endforeach; ?>
        </table>
<?php if ($section === 'WRITING' || $section === 'OVERALL'): ?>
        <p style="color:#888;font-size:.9rem;margin-top:10px">Writing and Speaking bands are AI scores from Official Test Practice and the Individual Skill Test (Speaking). "No AI score" = Writing taken in a normal test, which is not AI-scored. Writing Band = (Task 1 + 2 × Task 2) ÷ 3, rounded the IELTS way.</p>
<?php endif; ?>
<?php button_pagination($page, (int)ceil($total / $perPage)); ?>
<?php endif; ?>
      </div>
<?php admin_foot();
