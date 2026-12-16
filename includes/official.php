<?php
// Official Test Practice — 실제 시험처럼 Listening → Reading → Writing 을 한 번에 보고 밴드 점수로 결과
//   Listening · Reading: 정답표 채점(0-40) → IELTS 밴드 환산
//   Writing: Claude API 가 IELTS 채점 기준 4개(TA/TR · CC · LR · GRA)로 Task 1 · Task 2 채점
//   Overall: L · R · W 평균 (Speaking 은 없음)
// 서버 환경변수 ANTHROPIC_API_KEY 필요 + composer install (vendor/anthropic-ai/sdk)
require_once __DIR__ . '/bootstrap.php';

// 잠금: 비밀번호를 넣어야 이 기능을 쓸 수 있음 (세션 동안 유지). 비밀번호 원문은 저장하지 않고 SHA-256 만 비교
//   잠금을 풀려면 OFFICIAL_LOCKED 를 false 로
const OFFICIAL_LOCKED = true;
const OFFICIAL_PASSWORD_SHA256 = '7e41dc289f3fb0fe7231b8e3cfdf7ebe7cd49b04658f930ab0bf14c35e7e209f';

function official_unlocked(): bool
{
    return !OFFICIAL_LOCKED || !empty($_SESSION['official_unlocked']);
}

/** 비밀번호 확인 → 맞으면 세션에 기록 */
function official_try_unlock(string $password): bool
{
    if (!hash_equals(OFFICIAL_PASSWORD_SHA256, hash('sha256', $password))) return false;
    session_regenerate_id(true);
    $_SESSION['official_unlocked'] = true;
    return true;
}

const OFFICIAL_MODEL = 'claude-opus-5-5';
const OFFICIAL_MIN_WORDS = [1 => 150, 2 => 250];

/** 결과 테이블 (기존 DB 에도 처음 쓸 때 만듦). 키 = Writing 응시(test_attempts.id) */
function official_migrate(): void
{
    static $done = false;
    if ($done) return;
    db()->exec('CREATE TABLE IF NOT EXISTS official_results (
        writing_attempt_id INTEGER PRIMARY KEY,
        user_id       INTEGER NOT NULL,
        test_type     VARCHAR(30) NOT NULL,
        test_set      VARCHAR(50) NOT NULL,
        listening_raw INTEGER,
        reading_raw   INTEGER,
        task1_band    REAL,
        task2_band    REAL,
        task1_result  TEXT,
        task2_result  TEXT,
        created_at    VARCHAR(19) NOT NULL
    )');
    $done = true;
}

/** Writing 제출 직후 (exam.php): 같은 날 본 Listening · Reading 마지막 점수와 함께 결과 행을 만듦 → attempt id */
function official_create(array $me, string $testType, string $setLabel): ?int
{
    official_migrate();
    $w = q("SELECT id FROM test_attempts WHERE user_id = ? AND test_set = ? AND section = 'WRITING' ORDER BY id DESC LIMIT 1",
        [$me['id'], $setLabel])->fetch();
    if (!$w) return null;
    $raw = [];
    foreach (['LISTENING', 'READING'] as $s) {
        $r = q('SELECT score FROM test_attempts WHERE user_id = ? AND test_set = ? AND section = ? AND substr(submitted_at,1,10) = ? ORDER BY id DESC LIMIT 1',
            [$me['id'], $setLabel, $s, date('Y-m-d')])->fetch();
        $raw[$s] = $r ? (int)$r['score'] : null;
    }
    q('INSERT INTO official_results (writing_attempt_id, user_id, test_type, test_set, listening_raw, reading_raw, created_at) VALUES (?,?,?,?,?,?,?)',
        [(int)$w['id'], $me['id'], $testType, $setLabel, $raw['LISTENING'], $raw['READING'], now()]);
    return (int)$w['id'];
}

/** 결과 1건 (+ Writing 답안). 본인 것만 (관리자는 모두) */
function official_get(int $id, array $me): ?array
{
    official_migrate();
    $row = q('SELECT o.*, a.writing_task1, a.writing_task2, a.submitted_at FROM official_results o
              JOIN test_attempts a ON a.id = o.writing_attempt_id WHERE o.writing_attempt_id = ?', [$id])->fetch();
    if (!$row || ((int)$row['user_id'] !== (int)$me['id'] && $me['user_type'] !== 'admin')) return null;
    return $row;
}

// ---------- 밴드 환산 (널리 쓰이는 IELTS 환산표, 40문항 기준) ----------
const BAND_LISTENING = [39 => 9, 37 => 8.5, 35 => 8, 32 => 7.5, 30 => 7, 26 => 6.5, 23 => 6, 18 => 5.5, 16 => 5, 13 => 4.5, 10 => 4, 8 => 3.5, 6 => 3, 4 => 2.5, 2 => 2, 1 => 1];
const BAND_READING_ACADEMIC = [39 => 9, 37 => 8.5, 35 => 8, 33 => 7.5, 30 => 7, 27 => 6.5, 23 => 6, 19 => 5.5, 15 => 5, 13 => 4.5, 10 => 4, 8 => 3.5, 6 => 3, 4 => 2.5, 2 => 2, 1 => 1];
const BAND_READING_GENERAL = [40 => 9, 39 => 8.5, 37 => 8, 36 => 7.5, 34 => 7, 32 => 6.5, 30 => 6, 27 => 5.5, 23 => 5, 19 => 4.5, 15 => 4, 12 => 3.5, 9 => 3, 6 => 2.5, 4 => 2, 1 => 1];

function raw_to_band(?int $raw, array $table): ?float
{
    if ($raw === null) return null;
    foreach ($table as $min => $band) {
        if ($raw >= $min) return (float)$band;
    }
    return 0.0;
}

/** IELTS 반올림: .25 → .5, .75 → 다음 정수 */
function ielts_round(float $x): float
{
    return round($x * 2 + 1e-9) / 2;
}

/**
 * [listening, reading, writing, speaking, overall] 밴드 (없으면 null)
 * $speaking: 이 응시의 Speaking (speaking_for_official). null = Speaking 을 건너뜀 → Overall 은 L·R·W 평균
 */
function official_bands(array $row, ?array $speaking = null): array
{
    $general = str_contains($row['test_type'], 'GENERAL');
    $l = raw_to_band($row['listening_raw'] === null ? null : (int)$row['listening_raw'], BAND_LISTENING);
    $r = raw_to_band($row['reading_raw'] === null ? null : (int)$row['reading_raw'], $general ? BAND_READING_GENERAL : BAND_READING_ACADEMIC);
    $w = null;
    if ($row['task1_band'] !== null && $row['task2_band'] !== null) {
        $w = ielts_round(((float)$row['task1_band'] + 2 * (float)$row['task2_band']) / 3);   // Task 2 가 두 배
    }
    $s = $speaking && $speaking['band'] !== null ? (float)$speaking['band'] : null;
    $o = null;
    if ($l !== null && $r !== null && $w !== null) {
        if (!$speaking) $o = ielts_round(($l + $r + $w) / 3);
        elseif ($s !== null) $o = ielts_round(($l + $r + $w + $s) / 4);   // Speaking 채점이 끝나야 Overall
    }
    return [$l, $r, $w, $s, $o];
}

function band_text(?float $b): string
{
    return $b === null ? '–' : number_format($b, 1);
}

// ---------- Writing 문제 (content.html 에서 문제 글 + Task 1 그림) ----------
/** ['text' => 문제 글, 'images' => [파일 경로...]] */
function writing_prompt(string $testType, string $setLabel, int $task): array
{
    [$prefix, $n] = explode(' ', $setLabel);
    $dir = APP_ROOT . '/Courses/Ielts/' . strtolower($prefix) . '/' . $prefix . (int)$n . '/writing';
    $out = ['text' => '', 'images' => []];
    $html = @file_get_contents("$dir/content.html");
    if ($html === false) return $out;
    $doc = new DOMDocument();
    libxml_use_internal_errors(true);
    $doc->loadHTML('<?xml encoding="UTF-8">' . $html);
    libxml_clear_errors();
    $page = $doc->getElementById('page-' . ($task - 1));
    if (!$page) return $out;
    // 왼쪽 칸 (답안 칸 앞) — 없으면 페이지 전체
    $xp = new DOMXPath($doc);
    $col = $xp->query('.//div[contains(@class,"md:w-1/2")]', $page)->item(0) ?: $page;
    foreach ($xp->query('.//textarea|.//script|.//style', $col) as $el) $el->parentNode->removeChild($el);
    $out['text'] = trim(preg_replace("/[ \t]*\n[ \t\n]*/", "\n", preg_replace('/[ \t\x{00a0}]+/u', ' ', $col->textContent)));
    foreach ($xp->query('.//img', $col) as $img) {
        $src = $img->getAttribute('src');
        if (preg_match('#^images/[\w.-]+\.(png|jpe?g|gif|webp)$#i', $src) && is_file("$dir/$src")) $out['images'][] = "$dir/$src";
    }
    return $out;
}

// ---------- AI 채점 ----------
const OFFICIAL_SYSTEM = <<<'TXT'
You are an experienced IELTS Writing examiner. Score one candidate response exactly as a certified examiner would, using the official public IELTS Writing band descriptors given below in <band_descriptors>.
For each criterion, read the descriptors and choose the band whose description best fits the response as a whole (best fit, not the single strongest feature). Base every band and every comment on those descriptors.

Score four criteria, each as a whole band from 0 to 9:
- task: Task Achievement (Task 1) or Task Response (Task 2)
- coherence: Coherence and Cohesion
- lexical: Lexical Resource
- grammar: Grammatical Range and Accuracy

Rules examiners follow:
- Under-length responses (Task 1 under 150 words, Task 2 under 250 words) are penalised in Task Achievement / Task Response.
- Off-topic, memorised or copied-from-the-question text is not credited.
- Academic Task 1 must describe the visual information accurately, with an overview of main trends or features; check figures against the chart if one is given.
- General Training Task 1 is a letter: check purpose, all bullet points covered, and a tone suited to the reader.
- Task 2 needs a clear position developed throughout with relevant, extended and supported ideas.
- Do not be generous: a realistic band helps the student more than a flattering one.

Write every comment for the student in plain, encouraging English (B1 level), 1-3 sentences, pointing to concrete things in their text. In "corrections", quote up to 5 real errors from the response word for word and give a corrected version.
TXT;

const OFFICIAL_CRITERION = [
    'type' => 'object',
    'properties' => ['band' => ['type' => 'integer'], 'comment' => ['type' => 'string']],
    'required' => ['band', 'comment'],
    'additionalProperties' => false,
];

const OFFICIAL_SCHEMA = [
    'type' => 'object',
    'properties' => [
        'task' => OFFICIAL_CRITERION,
        'coherence' => OFFICIAL_CRITERION,
        'lexical' => OFFICIAL_CRITERION,
        'grammar' => OFFICIAL_CRITERION,
        'summary' => ['type' => 'string'],
        'strengths' => ['type' => 'array', 'items' => ['type' => 'string']],
        'improvements' => ['type' => 'array', 'items' => ['type' => 'string']],
        'corrections' => ['type' => 'array', 'items' => [
            'type' => 'object',
            'properties' => ['original' => ['type' => 'string'], 'better' => ['type' => 'string']],
            'required' => ['original', 'better'],
            'additionalProperties' => false,
        ]],
    ],
    'required' => ['task', 'coherence', 'lexical', 'grammar', 'summary', 'strengths', 'improvements', 'corrections'],
    'additionalProperties' => false,
];

const OFFICIAL_CRITERIA = ['task' => 'Task Achievement / Response', 'coherence' => 'Coherence & Cohesion', 'lexical' => 'Lexical Resource', 'grammar' => 'Grammatical Range & Accuracy'];

/** 결과 화면의 기준 이름 (Task 1 = Achievement, Task 2 = Response) */
function criterion_label(string $key, int $task): string
{
    return $key === 'task' ? ($task === 1 ? 'Task Achievement' : 'Task Response') : OFFICIAL_CRITERIA[$key];
}

/** IELTS 공식 공개 채점 기준표 (includes/descriptors/*.txt — writing_task1 · writing_task2 · speaking) */
function official_descriptors(string $name): string
{
    $text = @file_get_contents(__DIR__ . "/descriptors/$name.txt");
    if ($text === false) throw new RuntimeException("Band descriptors are missing on the server ($name).");
    return $text;
}

/**
 * AI 에게 채점을 맡기고 JSON(스키마대로) 을 받음. Writing · Speaking 공통. 실패하면 RuntimeException (화면에 보여 줄 문장)
 *   서버 환경변수로 어느 AI 를 쓸지 정함 (키는 코드에 넣지 않음):
 *     ANTHROPIC_API_KEY 가 있으면 Claude (OFFICIAL_MODEL)
 *     없고 OPENAI_API_KEY 가 있으면 OpenAI (OPENAI_MODEL, 기본 gpt-4o — TOEFL 사이트와 같은 키를 쓸 수 있음)
 *   $parts: ['type' => 'text', 'text' => …] 또는 ['type' => 'image', 'mime' => …, 'data' => base64]
 *   $what:  오류 문장에 쓸 말 ('answer' / 'test')
 *   Vercel 함수는 60초에 끊기므로 55초 안에 끝나지 않으면 실패 → 학생이 "Try again"
 */
function ai_score_json(string $system, array $parts, array $schema, string $name, string $what): array
{
    if (is_file(APP_ROOT . '/vendor/autoload.php')) require_once APP_ROOT . '/vendor/autoload.php';
    $anthropicKey = trim((string)getenv('ANTHROPIC_API_KEY'));
    $openaiKey = trim((string)getenv('OPENAI_API_KEY'));
    if ($anthropicKey === '' && $openaiKey === '') {
        throw new RuntimeException('AI scoring is not set up on the server yet (no ANTHROPIC_API_KEY or OPENAI_API_KEY).');
    }
    if (!class_exists(\GuzzleHttp\Client::class) || ($anthropicKey !== '' && !class_exists(\Anthropic\Client::class))) {
        throw new RuntimeException('AI scoring is not installed on the server yet (run "composer install").');
    }
    $busy = 'The AI scoring service is busy or unavailable. Please try again in a minute.';
    $refused = "The AI could not score this $what. Please ask your teacher to score it.";

    if ($anthropicKey !== '') {
        $content = array_map(fn($p) => $p['type'] === 'image'
            ? ['type' => 'image', 'source' => ['type' => 'base64', 'mediaType' => $p['mime'], 'data' => $p['data']]]
            : ['type' => 'text', 'text' => $p['text']], $parts);
        try {
            $client = new \Anthropic\Client(requestOptions: [
                'transporter' => new \GuzzleHttp\Client(['timeout' => 55.0]),
                'maxRetries' => 0,
            ]);
            // 거절(refusal) 되면 서버가 다른 모델로 다시 시도 (server-side fallback, beta)
            $msg = $client->beta->messages->create(
                model: OFFICIAL_MODEL,
                maxTokens: 16000,
                system: $system,
                messages: [['role' => 'user', 'content' => $content]],
                outputConfig: ['effort' => 'medium', 'format' => ['type' => 'json_schema', 'schema' => $schema]],
                betas: ['server-side-fallback-2026-07-01'],
                fallbacks: [['model' => 'claude-opus-4-8']],
            );
        } catch (\Throwable $e) {
            error_log("AI scoring (Claude, $name): " . $e->getMessage());
            throw new RuntimeException($busy);
        }
        if (($msg->stopReason ?? '') === 'refusal') throw new RuntimeException($refused);
        $data = null;
        foreach ($msg->content as $block) {
            if ($block->type === 'text') { $data = json_decode($block->text, true); break; }
        }
    } else {
        // OpenAI Chat Completions + Structured Outputs (json_schema, strict). 그림은 data URL 로
        $content = array_map(fn($p) => $p['type'] === 'image'
            ? ['type' => 'image_url', 'image_url' => ['url' => 'data:' . $p['mime'] . ';base64,' . $p['data']]]
            : ['type' => 'text', 'text' => $p['text']], $parts);
        try {
            $res = (new \GuzzleHttp\Client(['timeout' => 55.0]))->post('https://api.openai.com/v1/chat/completions', [
                'headers' => ['Authorization' => 'Bearer ' . $openaiKey],
                'json' => [
                    'model' => trim((string)getenv('OPENAI_MODEL')) ?: 'gpt-4o',
                    'messages' => [['role' => 'system', 'content' => $system], ['role' => 'user', 'content' => $content]],
                    'response_format' => ['type' => 'json_schema', 'json_schema' => ['name' => $name, 'strict' => true, 'schema' => $schema]],
                ],
            ]);
            $body = json_decode((string)$res->getBody(), true);
        } catch (\Throwable $e) {
            error_log("AI scoring (OpenAI, $name): " . $e->getMessage());
            throw new RuntimeException($busy);
        }
        $m = $body['choices'][0]['message'] ?? [];
        if (!empty($m['refusal'])) throw new RuntimeException($refused);
        $data = is_string($m['content'] ?? null) ? json_decode($m['content'], true) : null;
    }
    if (!is_array($data)) throw new RuntimeException('The AI returned an unreadable result. Please try again.');
    return $data;
}

/**
 * Task 하나 채점 → ['band' => float, 'result' => array]. 실패하면 RuntimeException (화면에 보여 줄 문장)
 */
function official_score_task(array $row, int $task): array
{
    $answer = trim((string)$row["writing_task$task"]);
    $words = word_count($answer);
    if ($words === 0) {
        $zero = ['band' => 0, 'comment' => 'No answer was written for this task.'];
        return ['band' => 0.0, 'result' => ['task' => $zero, 'coherence' => $zero, 'lexical' => $zero, 'grammar' => $zero,
            'summary' => 'No answer was submitted, so this task scores 0.', 'strengths' => [], 'improvements' => ['Always write something for both tasks: an unfinished answer still earns marks.'],
            'corrections' => [], 'words' => 0]];
    }

    $general = str_contains($row['test_type'], 'GENERAL');
    $prompt = writing_prompt($row['test_type'], $row['test_set'], $task);
    $content = [];
    foreach ($prompt['images'] as $file) {
        $mime = match (strtolower(pathinfo($file, PATHINFO_EXTENSION))) { 'png' => 'image/png', 'gif' => 'image/gif', 'webp' => 'image/webp', default => 'image/jpeg' };
        $content[] = ['type' => 'image', 'mime' => $mime, 'data' => base64_encode((string)file_get_contents($file))];
    }
    $content[] = ['type' => 'text', 'text' =>
        'Module: IELTS ' . ($general ? 'General Training' : 'Academic') . " — Writing Task $task\n"
        . 'Minimum length: ' . OFFICIAL_MIN_WORDS[$task] . " words. The response has $words words.\n\n"
        . "<question>\n" . ($prompt['text'] !== '' ? $prompt['text'] : '(question text unavailable)') . "\n</question>\n\n"
        . "<response>\n$answer\n</response>"];
    // 공식 채점 기준표 (Task 1 / Task 2 따로) 를 system 에 같이 넣음
    $system = OFFICIAL_SYSTEM . "\n\n<band_descriptors>\n" . official_descriptors("writing_task$task") . "</band_descriptors>";

    $data = ai_score_json($system, $content, OFFICIAL_SCHEMA, 'ielts_writing_score', 'answer');
    if (!isset($data['task'], $data['coherence'], $data['lexical'], $data['grammar'])) {
        throw new RuntimeException('The AI returned an unreadable result. Please try again.');
    }
    $sum = 0;
    foreach (array_keys(OFFICIAL_CRITERIA) as $k) {
        $data[$k]['band'] = max(0, min(9, (int)($data[$k]['band'] ?? 0)));
        $sum += $data[$k]['band'];
    }
    $data['words'] = $words;
    return ['band' => ielts_round($sum / 4), 'result' => $data];
}
