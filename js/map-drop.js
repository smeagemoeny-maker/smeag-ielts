/*
 * 지도·그림 이름 붙이기 (Label the map) — 문항(장소 이름) 카드를 그림 속 글자(A, B, C …) 옆 칸으로 끌어다 놓기
 *   문제지 표시:
 *     <div class="map-drop">
 *       <div class="diagram-wrap" style="width:1000px"><img …>
 *         <span class="map-spot" data-v="A" style="left:%;top:%;--w:%"></span> …   ← 글자 옆 놓는 칸 (그림 기준 %, top = 칸 세로 가운데)
 *       </div>
 *       <div class="map-items">
 *         <div class="map-item"><b>16</b> bus stop <input name="q16" type="text"/></div> …
 *       </div>
 *     </div>
 *   - 카드를 칸에 놓으면 그 문항 입력칸에 칸의 글자(A …)가 들어가 그대로 채점·자동 저장됨
 *   - 한 칸에는 카드 하나. 찬 칸에 놓으면 있던 카드는 목록으로 돌아감. 칸끼리 옮기기, × 로 빼기, "카드 클릭 → 칸 클릭" 으로도 놓기
 * 사용: MapDrop.init(root) — ListeningParts.init 보다 먼저 (자동 저장 되살리기는 change 이벤트로 다시 그림)
 */
(function () {
  const qn = el => { const m = /^q(\d+)$/.exec(el.name || ''); return m ? +m[1] : 0; };
  const esc = s => String(s).replace(/[&<>"]/g, c => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;' }[c]));
  const clean = s => s.replace(/\s+/g, ' ').trim();

  let styled = false;
  function addStyle() {
    if (styled) return; styled = true;
    const st = document.createElement('style');
    st.textContent = ''
      + '.map-drop .diagram-wrap{line-height:1.2}'
      + '.legacy-content .map-drop input.map-input,.map-drop input.map-input{position:absolute!important;width:0!important;min-width:0!important;height:0!important;padding:0!important;margin:0!important;border:0!important;opacity:0!important;pointer-events:none}'
      + '.map-spot{position:absolute;z-index:1;box-sizing:border-box;width:var(--w,14%);min-height:30px;transform:translateY(-50%);display:flex;align-items:center;gap:4px;padding:2px 4px;border:1px dashed #555;border-radius:3px;background:rgba(255,255,255,.92);font:14px/1.2 Arial,Helvetica,sans-serif;color:#000;cursor:pointer}'
      + '.map-spot.map-empty{justify-content:center;color:#999}'
      + '.map-spot.map-over,.map-spot.map-target{border:2px solid #1a5bb8;background:#eef4fd}'
      + '.map-items{display:flex;flex-direction:column;align-items:flex-start;gap:6px;min-height:34px;margin:6px 0 10px;padding:8px 10px;border:1px solid #000;max-width:700px}'
      + '.map-items.map-over{background:#f3f7fd}'
      + '.map-items.map-cols{display:grid;grid-template-columns:repeat(var(--cols),minmax(0,1fr));align-items:stretch}'
      + '.map-card{display:inline-flex;gap:6px;align-items:baseline;padding:5px 10px;border:1px solid #8a8a8a;border-radius:3px;background:#fff;cursor:grab;user-select:none;color:#000;line-height:1.3}'
      + '.map-card:hover{border-color:#1a5bb8;background:#f3f7fd}'
      + '.map-card.map-picked{outline:2px solid #1a5bb8;background:#e7f0fc}'
      + '.map-card.map-cur{border-color:#1a5bb8;box-shadow:0 0 0 1px #1a5bb8}'
      + '.map-card.map-dragging{opacity:.45}'
      + '.map-spot .map-card{flex:1;min-width:0;padding:1px 2px;border:0;background:none;gap:4px}'
      + '.map-spot .map-x{border:0;background:none;color:#888;font-size:16px;line-height:1;cursor:pointer;padding:0 2px}'
      + '.map-spot .map-x:hover{color:#c00}'
      + '.map-done{margin:4px 0 0;color:#555;font-size:13px}';
    document.head.appendChild(st);
  }

  function setup(wrap) {
    addStyle();
    const spots = [...wrap.querySelectorAll('.map-spot')].map(el => ({ el: el, v: el.dataset.v }));
    const itemsEl = wrap.querySelector('.map-items');
    const items = [...itemsEl.querySelectorAll('.map-item')].map(row => {
      const inp = row.querySelector('input');
      const num = qn(inp);
      const text = clean(row.textContent).replace(new RegExp('^' + num + '\\s*'), '');
      return { n: num, text: text, inp: inp };
    }).filter(it => it.inp);
    if (!spots.length || !items.length) return;

    // 입력칸은 값만 들고 숨김 (문항 바 · 자동 저장 · 채점은 그대로 이 입력칸을 씀)
    items.forEach(it => {
      it.inp.classList.add('map-input');
      it.inp.readOnly = true;
      it.inp.tabIndex = -1;
      it.inp.removeAttribute('placeholder');
      wrap.appendChild(it.inp);
    });
    itemsEl.innerHTML = '';
    // 카드가 7개 이상이고 짧으면 (40자 이하) 2칸 (data-cols 로 지정·끄기 가능). 놓은 카드 자리는 비워 둬서 다른 카드가 밀리지 않게
    const setCols = parseInt(wrap.dataset.cols || itemsEl.dataset.cols, 10);
    const cols = setCols || (items.length >= 7 && items.every(it => it.text.length <= 40) ? 2 : 1);
    if (cols > 1) { itemsEl.classList.add('map-cols'); itemsEl.style.setProperty('--cols', cols); }

    const val = it => it.inp.value.trim().toUpperCase();
    const spotOf = it => spots.find(s => s.v === val(it)) || null;
    const itemAt = s => items.find(it => val(it) === s.v) || null;
    const card = it => '<span class="map-card" draggable="true" data-n="' + it.n + '"><b>' + it.n + '</b><span>' + esc(it.text) + '</span></span>';

    function render() {
      itemsEl.innerHTML = (cols > 1 ? items.map(it => spotOf(it) ? '<span></span>' : card(it)) : items.filter(it => !spotOf(it)).map(card)).join('');
      spots.forEach(s => {
        const it = itemAt(s);
        s.el.classList.toggle('map-empty', !it);
        s.el.innerHTML = it ? card(it) + '<button type="button" class="map-x" title="Remove">&times;</button>' : '';
      });
      cur();
    }
    function set(it, v) {
      if (val(it) === v) return;
      it.inp.value = v;
      it.inp.dispatchEvent(new Event('input', { bubbles: true }));
      it.inp.dispatchEvent(new Event('change', { bubbles: true }));
    }
    function put(it, s) {
      const old = itemAt(s);
      if (old && old !== it) set(old, '');   // 칸에 있던 카드는 목록으로
      set(it, s.v);
      render();
    }
    const byN = n => items.find(it => it.n === +n);
    const mine = el => wrap.contains(el);

    // ── 마우스로 끌기 ──
    let drag = null;
    wrap.addEventListener('dragstart', e => {
      const c = e.target.closest && e.target.closest('.map-card');
      if (!c) return;
      drag = byN(c.dataset.n);
      e.dataTransfer.effectAllowed = 'move';
      try { e.dataTransfer.setData('text/plain', drag.text); } catch (er) {}
      c.classList.add('map-dragging');
    });
    wrap.addEventListener('dragend', () => {
      drag = null;
      wrap.querySelectorAll('.map-over').forEach(x => x.classList.remove('map-over'));
      render();
    });
    spots.forEach(s => {
      s.el.addEventListener('dragover', e => { if (drag) { e.preventDefault(); s.el.classList.add('map-over'); } });
      s.el.addEventListener('dragleave', () => s.el.classList.remove('map-over'));
      s.el.addEventListener('drop', e => {
        e.preventDefault(); s.el.classList.remove('map-over');
        if (!drag) return;
        const from = spotOf(drag), old = itemAt(s);
        if (from === s) return;
        if (from && old) { set(old, from.v); set(drag, s.v); render(); return; }   // 칸끼리 맞바꾸기
        put(drag, s);
      });
    });
    itemsEl.addEventListener('dragover', e => { if (drag && spotOf(drag)) { e.preventDefault(); itemsEl.classList.add('map-over'); } });
    itemsEl.addEventListener('dragleave', () => itemsEl.classList.remove('map-over'));
    itemsEl.addEventListener('drop', e => { e.preventDefault(); itemsEl.classList.remove('map-over'); if (drag) { set(drag, ''); render(); } });

    // ── 클릭으로 놓기 (카드 클릭 → 칸 클릭) ──
    let picked = null;
    function pick(it) {
      picked = it;
      wrap.querySelectorAll('.map-card').forEach(c => c.classList.toggle('map-picked', !!it && +c.dataset.n === it.n));
      spots.forEach(s => s.el.classList.toggle('map-target', !!it));
    }
    itemsEl.addEventListener('click', e => {
      const c = e.target.closest('.map-card');
      const it = c ? byN(c.dataset.n) : null;
      pick(it && it !== picked ? it : null);
      if (it) it.inp.focus({ preventScroll: true });   // 아래 문항 번호 바의 현재 문항
    });
    spots.forEach(s => s.el.addEventListener('click', e => {
      if (e.target.closest('.map-x')) { const it = itemAt(s); if (it) set(it, ''); render(); pick(null); return; }
      if (picked) { const it = picked; put(it, s); pick(null); it.inp.focus({ preventScroll: true }); return; }
      const it = itemAt(s);
      if (it) it.inp.focus({ preventScroll: true });
    }));
    document.addEventListener('keydown', e => { if (e.key === 'Escape' && picked) pick(null); });

    // 문항 바에서 번호를 누르면 (숨은 입력칸 focus) 그 카드를 표시
    let focused = null;
    function cur() {
      wrap.querySelectorAll('.map-card').forEach(c => c.classList.toggle('map-cur', !!focused && +c.dataset.n === focused.n));
    }
    items.forEach(it => {
      it.inp.addEventListener('focus', () => { focused = it; cur(); });
      it.inp.addEventListener('blur', () => { if (focused === it) focused = null; cur(); });
      // 자동 저장에서 되살린 값 등 바깥에서 바뀌면 다시 그림
      it.inp.addEventListener('change', () => { if (!drag) render(); });
    });
    render();
    return true;
  }

  function init(root) {
    return [...(root || document).querySelectorAll('.map-drop')].filter(setup).length;
  }

  window.MapDrop = { init: init };
})();
