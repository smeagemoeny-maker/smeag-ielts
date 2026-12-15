<?php
// Individual Skill Test — Speaking 결과 (AI 채점 보고서)
require_once __DIR__ . '/../includes/student_layout.php';
require_once __DIR__ . '/../includes/speaking.php';
$me = require_login('../');
if (!official_unlocked()) { header('Location: skill.php?skill=speaking&kind=academic'); exit; }   // 잠금 → Skill Test 의 비밀번호 칸
$row = speaking_get((string)($_GET['id'] ?? ''), $me);
if (!$row || $row['submitted_at'] === null) {
    http_response_code(404);
    exit('Result not found');
}
student_head('skill', 'Speaking Result - SMEAG');
speaking_report_css();
?>
<div style="max-width:900px;margin:0 auto">
  <div class="etest-title">Speaking Test Result</div>
  <div class="etest-desc">Set <?= (int)$row['set_no'] ?> · <?= h(substr((string)$row['submitted_at'], 0, 16)) ?></div>
<?php speaking_report($row); ?>
  <div style="text-align:center;margin:10px 0">
    <a class="sp-btn" href="skill.php?<?= h(http_build_query(['kind' => str_contains($row['test_type'], 'GENERAL') ? 'general' : 'academic', 'skill' => 'speaking'])) ?>">Take Another Skill Test</a>
  </div>
</div>
<?php
student_foot();
