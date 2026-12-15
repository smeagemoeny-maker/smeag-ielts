<?php
// IELTS Speaking — 마이크로 답하고 브라우저가 글로 바꿈 (Chrome · Edge 의 음성 인식) → Claude 가 공식 Speaking 기준표로 채점
//   Fluency & Coherence · Lexical Resource · Grammatical Range & Accuracy: 받아쓴 글 + 말한 시간 · 쉼 으로 채점
//   Pronunciation: 소리를 직접 듣지 못하므로 음성 인식 신뢰도 · 잘못 알아들은 낱말로 "추정" (화면에도 추정이라고 씀)
//   녹음은 DB 에 저장 (speaking_audio) → 선생님이 들을 수 있음
//   쓰는 곳: student/speaking.php (응시) · speaking_save.php (답 1개 저장) · speaking_score.php (채점) · speaking_result.php · official_result.php
require_once __DIR__ . '/official.php';

/** 질문 목록 (세트 1-30): [['part' => 1|2|3, 'text' => 질문, 'cue' => [...] (Part 2), 'max' => 최대 초, 'prep' => 준비 초], ...] */
function speaking_questions(int $setNo): array
{
    static $bank = null;
    $bank ??= require __DIR__ . '/speaking_bank.php';
    $s = $bank[$setNo] ?? null;
    if (!$s) return [];
    $out = [];
    foreach ($s['p1'] as $q) $out[] = ['part' => 1, 'text' => $q, 'cue' => [], 'max' => 45, 'prep' => 0];
    $out[] = ['part' => 2, 'text' => $s['p2'][0], 'cue' => $s['p2'][1], 'max' => 120, 'prep' => 60];
    foreach ($s['p3'] as $q) $out[] = ['part' => 3, 'text' => $q, 'cue' => [], 'max' => 75, 'prep' => 0];
    return $out;
}

function speaking_migrate(): void
{
    static $done = false;
    if ($done) return;
    db()->exec('CREATE TABLE IF NOT EXISTS speaking_attempts (
        id           VARCHAR(32) PRIMARY KEY,
        user_id      INTEGER NOT NULL,
        test_type    VARCHAR(30) NOT NULL,
        test_set     VARCHAR(50) NOT NULL,
        set_no       INTEGER NOT NULL,
        official_id  INTEGER,
        answers      TEXT NOT NULL,
        band         REAL,
        result       TEXT,
        started_at   VARCHAR(19) NOT NULL,
        submitted_at VARCHAR(19)
    )');
    db()->exec('CREATE TABLE IF NOT EXISTS speaking_audio (
        attempt_id VARCHAR(32) NOT NULL,
        q_index    INTEGER NOT NULL,
        mime       VARCHAR(60) NOT NULL,
        data       TEXT NOT NULL,
        PRIMARY KEY (attempt_id, q_index)
    )');
    $done = true;
}

/** 새 응시 (응시 화면을 열 때). 같은 세트 · 같은 Official 응시에서 아직 제출 안 한 것이 있으면 그것을 이어서 씀 */
function speaking_start(array $me, string $kind, int $setNo, ?int $officialId): array
{
    speaking_migrate();
    $prefix = strtoupper($kind);
    $setLabel = "$prefix $setNo";
    $sql = 'SELECT * FROM speaking_attempts WHERE user_id = ? AND test_set = ? AND submitted_at IS NULL AND '
        . ($officialId ? 'official_id = ?' : 'official_id IS NULL') . ' ORDER BY started_at DESC LIMIT 1';
    $row = q($sql, array_merge([$me['id'], $setLabel], $officialId ? [$officialId] : []))->fetch();
    if ($row) return $row;
    $id = bin2hex(random_bytes(12));
    q('INSERT INTO speaking_attempts (id, user_id, test_type, test_set, set_no, official_id, answers, started_at) VALUES (?,?,?,?,?,?,?,?)',
        [$id, $me['id'], "IELTS $prefix", $setLabel, $setNo, $officialId, '{}', now()]);
    return q('SELECT * FROM speaking_attempts WHERE id = ?', [$id])->fetch();
}

/** 응시 1건. 본인 것만 (관리자는 모두) */
function speaking_get(string $id, array $me): ?array
{
    speaking_migrate();
    if (!preg_match('/^[0-9a-f]{24}$/', $id)) return null;
    $row = q('SELECT * FROM speaking_attempts WHERE id = ?', [$id])->fetch();
    if (!$row || ((int)$row['user_id'] !== (int)$me['id'] && $me['user_type'] !== 'admin')) return null;
    return $row;
}

/** Official 응시에 딸린 Speaking (제출한 것 중 마지막) */
function speaking_for_official(int $officialId): ?array
{
    speaking_migrate();
    return q('SELECT * FROM speaking_attempts WHERE official_id = ? AND submitted_at IS NOT NULL ORDER BY submitted_at DESC LIMIT 1', [$officialId])->fetch() ?: null;
}

// ---------- AI 채점 ----------
const SPEAKING_SYSTEM = <<<'TXT'
You are an experienced IELTS Speaking examiner. Score one candidate's Speaking test exactly as a certified examiner would, using the official public IELTS Speaking band descriptors given below in <band_descriptors>.
For each criterion, read the descriptors and choose the band whose description best fits the whole performance (best fit). Base every band and every comment on those descriptors.

You do not hear the audio. You get, for every answer: the examiner's question, an automatic speech-to-text transcript of the candidate's answer, how long they spoke, words per minute, the number of long pauses (silences over 3 seconds while answering), and the speech recogniser's average confidence (0-1).
- fluency: Fluency and Coherence. Use the transcript, length of answers, words per minute, long pauses, fillers, repetition and self-correction visible in the transcript, and how well ideas are linked and developed. Very short answers in Part 2 (well under 1 minute) and Part 3 show limited ability to speak at length.
- lexical: Lexical Resource, from the words used.
- grammar: Grammatical Range and Accuracy, from the transcript. Automatic transcripts have no reliable punctuation and may drop small words; do not penalise missing punctuation or capital letters, judge the spoken grammar.
- pronunciation: Pronunciation can only be ESTIMATED. Use the recogniser's confidence and how often the transcript contains wrong or nonsense words that the candidate clearly did not mean (a sign the recogniser could not understand them). High confidence with clean transcripts suggests the candidate is easy to understand. Be cautious: give a band no higher than 7 and no lower than 4 unless the evidence is very strong, and say in the comment that this is an estimate.

Rules examiners follow:
- Empty or one-word answers earn little; no rateable language in the whole test is band 1-2.
- Memorised-sounding, off-topic answers are not credited.
- Do not be generous: a realistic band helps the student more than a flattering one.

Write every comment for the student in plain, encouraging English (B1 level), 1-3 sentences, pointing to concrete things they said. In "corrections", quote up to 5 real errors from the transcripts word for word and give a corrected version (ignore punctuation). In "better_answers", for up to 2 answers, write a short model improvement of what the candidate said (keep their ideas, 2-3 sentences).
TXT;

const SPEAKING_CRITERIA = ['fluency' => 'Fluency & Coherence', 'lexical' => 'Lexical Resource', 'grammar' => 'Grammatical Range & Accuracy', 'pronunciation' => 'Pronunciation (estimate)'];

const SPEAKING_SCHEMA = [
    'type' => 'object',
    'properties' => [
        'fluency' => OFFICIAL_CRITERION,
        'lexical' => OFFICIAL_CRITERION,
        'grammar' => OFFICIAL_CRITERION,
        'pronunciation' => OFFICIAL_CRITERION,
        'summary' => ['type' => 'string'],
        'strengths' => ['type' => 'array', 'items' => ['type' => 'string']],
        'improvements' => ['type' => 'array', 'items' => ['type' => 'string']],
        'corrections' => ['type' => 'array', 'items' => [
            'type' => 'object',
            'properties' => ['original' => ['type' => 'string'], 'better' => ['type' => 'string']],
            'required' => ['original', 'better'],
            'additionalProperties' => false,
        ]],
        'better_answers' => ['type' => 'array', 'items' => [
            'type' => 'object',
            'properties' => ['question' => ['type' => 'string'], 'answer' => ['type' => 'string']],
            'required' => ['question', 'answer'],
            'additionalProperties' => false,
        ]],
    ],
    'required' => ['fluency', 'lexical', 'grammar', 'pronunciation', 'summary', 'strengths', 'improvements', 'corrections', 'better_answers'],
    'additionalProperties' => false,
];

/** 저장된 답 (q index → [...]) */
function speaking_answers(array $row): array
{
    $a = json_decode((string)$row['answers'], true);
    return is_array($a) ? $a : [];
}

/** 채점 → ['band' => float, 'result' => array]. 실패하면 RuntimeException (화면에 보여 줄 문장) */
function speaking_score(array $row): array
{
    $qs = speaking_questions((int)$row['set_no']);
    $answers = speaking_answers($row);
    $totalWords = 0;
    $lines = [];
    foreach ($qs as $i => $q) {
        $a = $answers[$i] ?? null;
        $text = trim((string)($a['text'] ?? ''));
        $totalWords += word_count($text);
        $lines[] = "<answer part=\"{$q['part']}\" number=\"" . ($i + 1) . "\">\nQuestion: {$q['text']}"
            . ($q['cue'] ? "\nCue card: You should say: " . implode('; ', $q['cue']) : '')
            . "\nSpoke for: " . (int)($a['seconds'] ?? 0) . ' s (limit ' . $q['max'] . ' s)'
            . ' · words: ' . word_count($text)
            . ' · words per minute: ' . ((int)($a['seconds'] ?? 0) > 0 ? round(word_count($text) * 60 / max(1, (int)$a['seconds'])) : 0)
            . ' · long pauses: ' . (int)($a['pauses'] ?? 0)
            . ' · recogniser confidence: ' . (isset($a['conf']) && $a['conf'] !== null ? number_format((float)$a['conf'], 2) : 'n/a')
            . "\nTranscript: " . ($text !== '' ? $text : '(no speech recognised)') . "\n</answer>";
    }
    if ($totalWords === 0) {
        $zero = ['band' => 0, 'comment' => 'No speech was recognised in your answers.'];
        return ['band' => 0.0, 'result' => ['fluency' => $zero, 'lexical' => $zero, 'grammar' => $zero, 'pronunciation' => $zero,
            'summary' => 'No speech was recognised, so the test could not be scored. Check your microphone and use Chrome or Edge.',
            'strengths' => [], 'improvements' => ['Make sure the microphone works before the test, and answer every question out loud.'],
            'corrections' => [], 'better_answers' => []]];
    }

    if (is_file(APP_ROOT . '/vendor/autoload.php')) require_once APP_ROOT . '/vendor/autoload.php';
    if (!class_exists(\Anthropic\Client::class)) {
        throw new RuntimeException('AI scoring is not installed on the server yet (run "composer install").');
    }
    $system = SPEAKING_SYSTEM . "\n\n<band_descriptors>\n" . official_descriptors('speaking') . "</band_descriptors>";
    try {
        // Writing 채점과 같음: 55초 안에 끝나지 않으면 실패 → "Try again" (Vercel 60초 제한)
        $client = new \Anthropic\Client(requestOptions: [
            'transporter' => new \GuzzleHttp\Client(['timeout' => 55.0]),
            'maxRetries' => 0,
        ]);
        $msg = $client->beta->messages->create(
            model: OFFICIAL_MODEL,
            maxTokens: 16000,
            system: $system,
            messages: [['role' => 'user', 'content' => "IELTS Speaking test (Parts 1, 2 and 3).\n\n" . implode("\n\n", $lines)]],
            outputConfig: ['effort' => 'medium', 'format' => ['type' => 'json_schema', 'schema' => SPEAKING_SCHEMA]],
            betas: ['server-side-fallback-2026-07-01'],
            fallbacks: [['model' => 'claude-opus-4-8']],
        );
    } catch (\Throwable $e) {
        error_log('speaking AI scoring: ' . $e->getMessage());
        if (!getenv('ANTHROPIC_API_KEY')) throw new RuntimeException('AI scoring is not set up on the server yet (ANTHROPIC_API_KEY is missing).');
        throw new RuntimeException('The AI scoring service is busy or unavailable. Please try again in a minute.');
    }
    if (($msg->stopReason ?? '') === 'refusal') {
        throw new RuntimeException('The AI could not score this test. Please ask your teacher to score it.');
    }
    $data = null;
    foreach ($msg->content as $block) {
        if ($block->type === 'text') { $data = json_decode($block->text, true); break; }
    }
    if (!is_array($data) || !isset($data['fluency'], $data['lexical'], $data['grammar'], $data['pronunciation'])) {
        throw new RuntimeException('The AI returned an unreadable result. Please try again.');
    }
    $sum = 0;
    foreach (array_keys(SPEAKING_CRITERIA) as $k) {
        $data[$k]['band'] = max(0, min(9, (int)($data[$k]['band'] ?? 0)));
        $sum += $data[$k]['band'];
    }
    return ['band' => ielts_round($sum / 4), 'result' => $data];
}

// ---------- 결과 보고서 (speaking_result.php · official_result.php 공통) ----------
function speaking_report_css(): void
{
    ?>
<style>
.sp-rep { background: #fff; border-radius: 16px; box-shadow: 0 2px 12px 0 rgba(80, 80, 160, .06); padding: 20px 24px; margin-bottom: 20px; }
.sp-rep h3 { margin: 0 0 8px; color: #6c63ff; display: flex; justify-content: space-between; align-items: baseline; }
.sp-rep h3 span { color: #333; font-size: 1.5rem; }
.sp-crit { display: grid; grid-template-columns: 220px 46px 1fr; gap: 6px 12px; align-items: baseline; border-top: 1px solid #ece9ff; padding: 8px 0; }
.sp-crit b { color: #444; }
.sp-crit .n { font-weight: 800; color: #6c63ff; font-size: 1.15rem; text-align: center; }
.sp-crit p { margin: 0; color: #555; }
.sp-list h4 { margin: 12px 0 4px; color: #444; }
.sp-list ul { margin: 0; padding-left: 20px; color: #555; }
.sp-fix { width: 100%; border-collapse: collapse; font-size: .92rem; }
.sp-fix td { border-top: 1px solid #f1efff; padding: 6px; vertical-align: top; }
.sp-fix .bad { color: #b91c1c; text-decoration: line-through; }
.sp-fix .good { color: #15803d; }
.sp-model { background: #f6fff8; border-left: 3px solid #15803d; padding: 8px 12px; margin: 6px 0; color: #333; }
.sp-model b { display: block; color: #15803d; font-size: .85rem; }
.sp-ans { margin-top: 12px; }
.sp-ans summary { cursor: pointer; color: #6c63ff; font-weight: 600; }
.sp-ans .q { margin: 12px 0 2px; color: #444; font-weight: 600; }
.sp-ans .meta { color: #999; font-size: .8rem; }
.sp-ans .t { background: #faf9ff; border-radius: 8px; padding: 8px 12px; color: #444; margin: 4px 0; }
.sp-ans audio { height: 32px; margin-top: 2px; }
.sp-wait { text-align: center; color: #6c63ff; padding: 22px; }
.sp-err { color: #b91c1c; text-align: center; padding: 14px; }
.sp-btn { display: inline-block; background: #6c63ff; color: #fff; text-decoration: none; font-weight: 700; padding: 10px 22px; border-radius: 8px; border: 0; cursor: pointer; }
@media (max-width: 800px) { .sp-crit { grid-template-columns: 1fr 40px; } .sp-crit p { grid-column: 1 / -1; } }
</style>
<?php
}

/** Speaking 보고서 상자. 아직 채점 전이면 채점 요청 스크립트까지 (끝나면 페이지를 다시 불러옴) */
function speaking_report(array $row, bool $withScript = true): void
{
    $res = $row['result'] ? json_decode((string)$row['result'], true) : null;
    $qs = speaking_questions((int)$row['set_no']);
    $answers = speaking_answers($row);
    $audio = [];
    foreach (q('SELECT q_index FROM speaking_audio WHERE attempt_id = ?', [$row['id']])->fetchAll() as $a) $audio[(int)$a['q_index']] = true;
    ?>
  <div class="sp-rep" id="speaking-report">
    <h3>Speaking<span><?= $row['band'] === null ? '' : 'Band ' . band_text((float)$row['band']) ?></span></h3>
<?php if (!$res): ?>
    <div class="sp-wait"><i class="fa-solid fa-spinner fa-spin"></i> AI is scoring your Speaking… This can take up to a minute.</div>
<?php else: ?>
    <p style="margin:0 0 10px;color:#444"><?= h($res['summary'] ?? '') ?></p>
<?php foreach (SPEAKING_CRITERIA as $k => $label): ?>
    <div class="sp-crit"><b><?= $label ?></b><span class="n"><?= (int)($res[$k]['band'] ?? 0) ?></span><p><?= h($res[$k]['comment'] ?? '') ?></p></div>
<?php endforeach; ?>
    <div class="sp-list">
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
      <table class="sp-fix"><?php foreach ($res['corrections'] as $c): ?><tr><td class="bad"><?= h($c['original'] ?? '') ?></td><td class="good"><?= h($c['better'] ?? '') ?></td></tr><?php endforeach; ?></table>
<?php endif; ?>
<?php if (!empty($res['better_answers'])): ?>
      <h4><i class="fa-solid fa-comment-dots" style="color:#15803d"></i> A stronger way to say it</h4>
<?php foreach ($res['better_answers'] as $b): ?>
      <div class="sp-model"><b><?= h($b['question'] ?? '') ?></b><?= h($b['answer'] ?? '') ?></div>
<?php endforeach; ?>
<?php endif; ?>
    </div>
    <p style="color:#999;font-size:.82rem;margin:10px 0 0">The AI reads a transcript of your speech made by the browser, so Pronunciation is only an estimate. Your teacher can listen to your recordings for a full check.</p>
<?php endif; ?>
    <details class="sp-ans"><summary>Show my answers (transcripts and recordings)</summary>
<?php foreach ($qs as $i => $q): $a = $answers[$i] ?? []; ?>
      <div class="q">Part <?= $q['part'] ?> · <?= h($q['text']) ?></div>
      <div class="meta"><?= (int)($a['seconds'] ?? 0) ?> s · <?= word_count($a['text'] ?? '') ?> words</div>
      <div class="t"><?= h(trim((string)($a['text'] ?? '')) ?: '(no speech recognised)') ?></div>
<?php if (!empty($audio[$i])): ?>
      <audio controls preload="none" src="speaking_audio.php?id=<?= h($row['id']) ?>&amp;q=<?= $i ?>"></audio>
<?php endif; ?>
<?php endforeach; ?>
    </details>
  </div>
<?php if (!$res && $withScript): ?>
<script>
fetch('speaking_score.php', { method: 'POST', body: new URLSearchParams({ id: <?= json_encode($row['id']) ?> }), credentials: 'same-origin' })
  .then(function (r) { return r.json().catch(function () { return { ok: false, error: 'The server took too long. Please reload the page to try again.' }; }); })
  .catch(function () { return { ok: false, error: 'Network error. Please reload the page to try again.' }; })
  .then(function (res) {
    if (res.ok) { location.reload(); return; }
    const box = document.querySelector('#speaking-report .sp-wait');
    box.className = 'sp-err'; box.innerHTML = '';
    const again = document.createElement('button');
    again.className = 'sp-btn'; again.style.marginTop = '10px'; again.textContent = 'Try again';
    again.onclick = function () { location.reload(); };
    box.append(res.error || 'Scoring failed.', document.createElement('br'), again);
  });
</script>
<?php endif;
}
