<?php
// IELTS Speaking 응시 화면 — 질문을 읽어 주고(브라우저 음성) 마이크로 답 → 브라우저가 글로 바꿈 + 녹음 → 답마다 speaking_save.php 로 저장
//   ?official=<Writing 응시 id> : Official Test Practice 의 4번째 영역 (끝나면 official_result.php)
//   ?kind=academic|general&set=N : Individual Skill Test (끝나면 speaking_result.php)
//   정전 · 새로 고침: 이미 저장한 답은 건너뛰고 다음 질문부터
require_once __DIR__ . '/../includes/student_layout.php';
require_once __DIR__ . '/../includes/speaking.php';
$me = require_student();
// 잠금: Official 응시면 Official Test Practice 비밀번호 화면, Individual Skill Test 면 Skill Test 의 Speaking 비밀번호 칸으로
if (!official_unlocked()) {
    header('Location: ' . (!empty($_GET['official']) ? 'official.php' : 'skill.php?' . http_build_query(['kind' => in_array($_GET['kind'] ?? '', ['academic', 'general'], true) ? $_GET['kind'] : 'academic', 'skill' => 'speaking'])));
    exit;
}

$officialId = (int)($_GET['official'] ?? 0);
if ($officialId) {
    $off = official_get($officialId, $me);
    if (!$off) { http_response_code(404); exit('Test not found'); }
    if (speaking_for_official($officialId)) { header('Location: official_result.php?id=' . $officialId); exit; }
    [$prefix, $setNo] = explode(' ', $off['test_set']);
    $kind = strtolower($prefix);
    $setNo = (int)$setNo;
} else {
    $kind = in_array($_GET['kind'] ?? '', ['academic', 'general'], true) ? $_GET['kind'] : '';
    $setNo = (int)($_GET['set'] ?? 0);
    if (!$kind || $setNo < 1 || $setNo > SET_COUNT) { http_response_code(404); exit('Test not found'); }
}
$qs = speaking_questions($setNo);
if (!$qs) { http_response_code(404); exit('Test not found'); }
$row = speaking_start($me, $kind, $setNo, $officialId ?: null);
$answered = array_map('intval', array_keys(speaking_answers($row)));
$cfg = [
    'id' => $row['id'],
    'questions' => $qs,
    'answered' => $answered,
    'skipUrl' => $officialId ? 'official_result.php?id=' . $officialId : '',
];
?><!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Speaking Test - <?= h(strtoupper($kind) . " $setNo") ?></title>
<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.2/css/all.min.css">
<style>
* { box-sizing: border-box; }
body { margin: 0; font-family: 'Inter', Arial, sans-serif; background: linear-gradient(135deg, #f3e8ff 0%, #e9d5ff 100%); min-height: 100vh; color: #333; }
.top { background: linear-gradient(90deg, #7c3aed, #a78bfa); color: #fff; padding: 12px 22px; display: flex; justify-content: space-between; align-items: center; }
.top img { height: 38px; background: #fff; border-radius: 8px; padding: 3px 8px; }
.top .who b { display: block; }
.wrap { max-width: 760px; margin: 30px auto; padding: 0 16px; }
.card { background: #fff; border-radius: 18px; box-shadow: 0 6px 24px rgba(80, 60, 160, .12); padding: 30px 32px; }
h1 { color: #6d28d9; margin: 0 0 8px; font-size: 1.7rem; }
.part { display: inline-block; background: #ede9fe; color: #6d28d9; font-weight: 700; border-radius: 99px; padding: 4px 14px; font-size: .9rem; margin-bottom: 12px; }
.question { font-size: 1.35rem; font-weight: 600; line-height: 1.45; margin: 0 0 14px; }
.cue { background: #faf5ff; border: 1px solid #ddd6fe; border-radius: 12px; padding: 14px 18px; margin-bottom: 16px; }
.cue p { margin: 0 0 6px; color: #6d28d9; font-weight: 600; }
.cue ul { margin: 0; padding-left: 20px; }
.notes { width: 100%; min-height: 110px; border: 1px solid #ddd6fe; border-radius: 10px; padding: 10px; font: inherit; }
.status { display: flex; align-items: center; gap: 14px; margin: 18px 0; font-size: 1.05rem; }
.dot { width: 14px; height: 14px; border-radius: 50%; background: #d4d4d8; }
.dot.rec { background: #dc2626; animation: pulse 1s infinite; }
@keyframes pulse { 50% { opacity: .35; } }
.timer { font-variant-numeric: tabular-nums; font-weight: 700; color: #6d28d9; }
.bar { height: 8px; background: #ede9fe; border-radius: 99px; overflow: hidden; }
.bar div { height: 100%; width: 0; background: #7c3aed; transition: width .3s linear; }
.live { min-height: 54px; color: #888; font-style: italic; margin: 12px 0; }
.btn { background: #7c3aed; color: #fff; border: 0; border-radius: 10px; padding: 12px 26px; font-size: 1rem; font-weight: 700; cursor: pointer; }
.btn:disabled { opacity: .45; cursor: default; }
.btn.alt { background: #fff; color: #7c3aed; border: 2px solid #7c3aed; }
.row { display: flex; gap: 12px; justify-content: flex-end; flex-wrap: wrap; margin-top: 18px; }
ul.info { color: #555; line-height: 1.7; padding-left: 20px; }
.warn { background: #fef2f2; border: 1px solid #fecaca; color: #991b1b; border-radius: 10px; padding: 12px 16px; margin: 14px 0; }
.progress { color: #888; font-size: .9rem; margin-bottom: 6px; }
.meter { height: 10px; background: #ede9fe; border-radius: 99px; overflow: hidden; margin: 8px 0 0; }
.meter div { height: 100%; width: 0; background: #16a34a; }
label.voice { color: #555; display: flex; gap: 8px; align-items: center; margin-top: 10px; }
</style>
</head>
<body>
<div class="top">
  <img src="../images/smeag_logo.png" alt="SMEAG GLOBAL EDUCATION">
  <div class="who"><b><?= h($me['ename']) ?></b><?= h(ucfirst($kind) . " $setNo") ?> · Speaking<?= $officialId ? ' · Official Test Practice' : '' ?></div>
</div>
<div class="wrap"><div class="card" id="app">
  <h1>Speaking Test</h1>
  <p style="color:#666;margin-top:0">About 11–14 minutes · Part 1 (interview) · Part 2 (long turn) · Part 3 (discussion)</p>
  <ul class="info">
    <li>The examiner's questions appear on screen and are read aloud. Answer each one <b>out loud</b> into your microphone.</li>
    <li>Recording starts automatically after each question. Press <b>Finish answer</b> when you are done, or it stops at the time limit.</li>
    <li>In Part 2 you get <b>1 minute</b> to prepare notes, then speak for up to <b>2 minutes</b>.</li>
    <li>Your speech is turned into text by the browser and scored by AI against the IELTS Speaking band descriptors. Your recordings are saved for your teacher.</li>
    <li>Use <b>Chrome or Edge</b>, sit in a quiet place, and use a headset if you can.</li>
  </ul>
  <div id="support"></div>
  <div id="mic-check" style="display:none">
    <b>Microphone check:</b> say something — the green bar should move.
    <div class="meter"><div id="meter"></div></div>
  </div>
  <label class="voice"><input type="checkbox" id="voice" checked> Read the questions aloud</label>
  <div class="row">
<?php if ($officialId): ?>
    <button class="btn alt" id="skip" type="button">Skip Speaking</button>
<?php endif; ?>
    <button class="btn" id="start" type="button" disabled>Start Speaking Test</button>
  </div>
</div></div>

<script>
const CFG = <?= json_encode($cfg, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP) ?>;
(function () {
  const SR = window.SpeechRecognition || window.webkitSpeechRecognition;
  const app = document.getElementById('app');
  const startBtn = document.getElementById('start');
  const skipBtn = document.getElementById('skip');
  const support = document.getElementById('support');
  let stream = null, meterTimer = null;

  // confirm() 은 브라우저가 막아 두면 말없이 '취소' → 두 번 눌러 건너뛰기 (첫 번째는 안내만)
  if (skipBtn) skipBtn.onclick = function () {
    if (skipBtn.dataset.sure) { location.href = CFG.skipUrl; return; }
    skipBtn.dataset.sure = '1';
    skipBtn.textContent = 'Click again to skip (overall from L, R, W only)';
  };
  if (!SR || !window.MediaRecorder || !navigator.mediaDevices) {
    support.innerHTML = '<div class="warn"><b>This browser cannot take the Speaking test.</b> Please open this page in Google Chrome or Microsoft Edge on a computer with a microphone.</div>';
    return;
  }
  // 마이크 허락 + 소리 크기 막대
  navigator.mediaDevices.getUserMedia({ audio: { echoCancellation: true, noiseSuppression: true } }).then(function (s) {
    stream = s;
    document.getElementById('mic-check').style.display = 'block';
    try {
      const ctx = new (window.AudioContext || window.webkitAudioContext)();
      const an = ctx.createAnalyser(); an.fftSize = 512;
      ctx.createMediaStreamSource(s).connect(an);
      const buf = new Uint8Array(an.fftSize);
      meterTimer = setInterval(function () {
        an.getByteTimeDomainData(buf);
        let peak = 0; for (const v of buf) peak = Math.max(peak, Math.abs(v - 128));
        document.getElementById('meter').style.width = Math.min(100, peak * 1.6) + '%';
      }, 80);
    } catch (e) {}
    startBtn.disabled = false;
  }).catch(function () {
    support.innerHTML = '<div class="warn"><b>Microphone blocked.</b> Allow microphone access for this site (click the camera/microphone icon in the address bar), then reload the page.</div>';
  });

  const todo = CFG.questions.map(function (q, i) { return i; }).filter(function (i) { return CFG.answered.indexOf(i) < 0; });
  if (CFG.answered.length) startBtn.textContent = 'Continue Speaking Test';

  startBtn.onclick = function () {
    clearInterval(meterTimer);
    window.addEventListener('beforeunload', warnLeave);
    next();
  };
  function warnLeave(e) { e.preventDefault(); e.returnValue = ''; }

  function esc(s) { const d = document.createElement('div'); d.textContent = s; return d.innerHTML; }
  function fmt(s) { s = Math.max(0, Math.round(s)); return Math.floor(s / 60) + ':' + String(s % 60).padStart(2, '0'); }

  // 질문 읽어 주기 (영국 영어 목소리가 있으면)
  function say(text) {
    return new Promise(function (done) {
      if (!window.speechSynthesis || !voiceOn) return done();
      const u = new SpeechSynthesisUtterance(text);
      const v = speechSynthesis.getVoices().find(function (v) { return /en-GB/i.test(v.lang); }) || speechSynthesis.getVoices().find(function (v) { return /^en/i.test(v.lang); });
      if (v) u.voice = v;
      u.lang = v ? v.lang : 'en-GB'; u.rate = 0.95;
      let finished = false;
      const end = function () { if (!finished) { finished = true; setTimeout(done, 300); } };
      u.onend = end; u.onerror = end;
      setTimeout(end, 4000 + text.length * 90);   // 목소리가 멈춰도 넘어감
      speechSynthesis.cancel(); speechSynthesis.speak(u);
    });
  }
  let voiceOn = true;
  document.getElementById('voice').onchange = function (e) { voiceOn = e.target.checked; };

  function next() {
    const i = todo.shift();
    if (i === undefined) return finish();
    const q = CFG.questions[i];
    const n = CFG.questions.length - todo.length;
    app.innerHTML = '<div class="progress">Question ' + n + ' of ' + CFG.questions.length + '</div>'
      + '<span class="part">Part ' + q.part + (q.part === 1 ? ' · Interview' : q.part === 2 ? ' · Long turn' : ' · Discussion') + '</span>'
      + '<p class="question">' + esc(q.text) + '</p>'
      + (q.cue.length ? '<div class="cue"><p>You should say:</p><ul>' + q.cue.map(function (c) { return '<li>' + esc(c) + '</li>'; }).join('') + '</ul></div>' : '')
      + '<div id="stage"></div>';
    const stage = document.getElementById('stage');
    if (q.prep) {
      // Part 2: 1분 준비 (메모)
      stage.innerHTML = '<textarea class="notes" placeholder="Make notes here (not scored)"></textarea>'
        + '<div class="status"><span class="dot"></span>Preparation time: <span class="timer" id="prep">' + fmt(q.prep) + '</span></div>'
        + '<div class="row"><button class="btn" id="go">Start speaking now</button></div>';
      say('Here is your topic. You have one minute to prepare. You can make notes. ' + q.text);
      let left = q.prep;
      const t = setInterval(function () { left--; document.getElementById('prep').textContent = fmt(left); if (left <= 0) go(); }, 1000);
      const go = function () {
        clearInterval(t);
        const notes = stage.querySelector('.notes').value;
        stage.innerHTML = notes ? '<div class="cue"><p>Your notes</p><div style="white-space:pre-wrap">' + esc(notes) + '</div></div>' : '';
        const box = document.createElement('div'); stage.append(box);
        say('Please start speaking now. You have up to two minutes.').then(function () { record(i, q, box); });
      };
      document.getElementById('go').onclick = go;
    } else {
      say(q.text).then(function () { record(i, q, stage); });
    }
  }

  // 녹음 + 받아쓰기 한 답
  function record(i, q, box) {
    box.innerHTML = '<div class="status"><span class="dot rec"></span><b>Recording</b> <span class="timer" id="clock">0:00</span> / ' + fmt(q.max) + '</div>'
      + '<div class="bar"><div id="bar"></div></div><div class="live" id="live">Start speaking…</div>'
      + '<div class="row"><button class="btn" id="done" disabled>Finish answer</button></div>';
    const chunks = [];
    let rec;
    try { rec = new MediaRecorder(stream, { mimeType: 'audio/webm;codecs=opus', audioBitsPerSecond: 24000 }); }
    catch (e) { rec = new MediaRecorder(stream); }
    rec.ondataavailable = function (e) { if (e.data.size) chunks.push(e.data); };
    rec.start();

    let finals = '', interim = '', confs = [], lastHeard = Date.now(), pauses = 0, speaking = true, started = Date.now();
    const sr = new SR();
    sr.lang = 'en-US'; sr.continuous = true; sr.interimResults = true; sr.maxAlternatives = 1;
    sr.onresult = function (e) {
      const now = Date.now();
      if (now - lastHeard > 3000 && finals + interim !== '') pauses++;
      lastHeard = now;
      interim = '';
      for (let k = e.resultIndex; k < e.results.length; k++) {
        const r = e.results[k];
        if (r.isFinal) { finals += r[0].transcript.trim() + ' '; if (r[0].confidence > 0) confs.push(r[0].confidence); }
        else interim += r[0].transcript;
      }
      document.getElementById('live').textContent = (finals + interim).trim() || 'Start speaking…';
    };
    sr.onerror = function () {};
    sr.onend = function () { if (speaking) { try { sr.start(); } catch (e) {} } else srDone(); };   // Chrome 은 조용하면 멈춤 → 다시 켬
    let srDone = function () {};
    try { sr.start(); } catch (e) {}

    const clock = setInterval(function () {
      const s = (Date.now() - started) / 1000;
      document.getElementById('clock').textContent = fmt(s);
      document.getElementById('bar').style.width = Math.min(100, s / q.max * 100) + '%';
      if (s >= 3) document.getElementById('done').disabled = false;
      if (s >= q.max) stop();
    }, 250);
    document.getElementById('done').onclick = stop;

    let stopped = false;
    function stop() {
      if (stopped) return; stopped = true;
      clearInterval(clock);
      const seconds = Math.round((Date.now() - started) / 1000);
      speaking = false;
      box.innerHTML = '<div class="status"><i class="fa-solid fa-spinner fa-spin"></i> Saving your answer…</div>';
      const recDone = new Promise(function (ok) { rec.onstop = ok; rec.stop(); });
      const srEnd = new Promise(function (ok) { srDone = ok; try { sr.stop(); } catch (e) { ok(); } setTimeout(ok, 2000); });
      Promise.all([recDone, srEnd]).then(function () {
        const text = (finals + ' ' + interim).replace(/\s+/g, ' ').trim();
        const fd = new FormData();
        fd.append('id', CFG.id); fd.append('q', i); fd.append('text', text); fd.append('seconds', seconds); fd.append('pauses', pauses);
        if (confs.length) fd.append('conf', (confs.reduce(function (a, b) { return a + b; }, 0) / confs.length).toFixed(3));
        if (chunks.length) fd.append('audio', new Blob(chunks, { type: rec.mimeType || 'audio/webm' }), 'answer.webm');
        save(fd, box);
      });
    }
  }

  function save(fd, box, tries) {
    tries = tries || 0;
    fetch('speaking_save.php', { method: 'POST', body: fd, credentials: 'same-origin' })
      .then(function (r) { return r.json(); })
      .then(function (res) { if (!res.ok) throw new Error(res.error || 'Save failed'); next(); })
      .catch(function () {
        if (tries < 2) return setTimeout(function () { save(fd, box, tries + 1); }, 1500);
        box.innerHTML = '<div class="warn">Your answer could not be saved. Check the internet connection.</div><div class="row"><button class="btn" id="retry">Try again</button></div>';
        document.getElementById('retry').onclick = function () { box.innerHTML = '<div class="status"><i class="fa-solid fa-spinner fa-spin"></i> Saving your answer…</div>'; save(fd, box, 0); };
      });
  }

  function finish() {
    if (stream) stream.getTracks().forEach(function (t) { t.stop(); });
    app.innerHTML = '<h1>Speaking test finished</h1><p>Thank you. That is the end of the Speaking test.</p><div class="status"><i class="fa-solid fa-spinner fa-spin"></i> Submitting…</div>';
    say('Thank you. That is the end of the speaking test.');
    fetch('speaking_save.php', { method: 'POST', body: new URLSearchParams({ id: CFG.id, finish: '1' }), credentials: 'same-origin' })
      .then(function (r) { return r.json(); })
      .then(function (res) {
        if (!res.ok) throw new Error();
        window.removeEventListener('beforeunload', warnLeave);
        location.href = res.next;
      })
      .catch(function () {
        app.querySelector('.status').innerHTML = '<div class="warn">Could not submit. Check the internet connection.</div><button class="btn" onclick="location.reload()">Try again</button>';
      });
  }
})();
</script>
</body>
</html>
