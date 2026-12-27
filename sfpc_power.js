/* ═══════════════════════════════════════════════
   sfpc_power.js — 코딩 창 꾸미기: 테마 5가지 + 파워 모드 (12/11)

   코딩 창 위의 "꾸미기" 단추를 누르면 작은 창이 열린다.
     · 테마      — SFPC(기본, 사이트 색 그대로) · 밤 · 종이 · 칠판 · 고대비. 코딩 창의 바탕 · 글자 · 강조색만 바뀐다.
     · 파워 모드 — 글자를 칠 때 커서에서 효과가 터지고 코딩 창이 흔들린다. 처음에는 꺼져 있다.
         효과: 픽셀 · 불꽃 · 별 · 전류 · 활자(충북 청주의 직지 — 친 글자가 금빛 활자 조각에 찍혀 튄다)
               · 충격파(지름 · 흐릿함이 다른 원이 퍼진다) · 베기 · 도장(친 글자가 픽셀 글꼴로 떨어져 찍힌다)
         효과 단추를 누르면 그 단추 위에서 한 번 보여 준다.
         흔들림: 0(없음) ~ 5
   고른 것은 이 브라우저에만 기억한다 (서버에 저장하지 않는다. 다른 컴퓨터에서는 처음 상태).

   · 전부 이 화면 안에서 그린다 — 서버로 보내는 것이 없으므로 서버 부담도 없다.
   · 입력에는 끼어들지 않는다. 붙여넣기 제한 · 키 입력 통계 · 제출은 그대로다 (CodeMirror 의 change 를 듣기만 한다).
     직접 친 것(+input) · 지운 것(+delete)에만 반응하고, 코드를 불러올 때는 조용하다.
   · 느린 컴퓨터를 위해 조각은 한 번에 140개까지. 다 사라지면 그리기를 멈춘다.
   · 기기에서 '동작 줄이기'를 켰으면 흔들림은 뺀다.
   · 테마 색은 이 파일의 THEMES 표에서 스타일을 만들어 끼운다 (스타일 파일을 따로 두지 않는다).
   운영진이 전체로 끄려면: 운영 > SFPC > 설정의 "꾸미기 허용"을 끈다 (이 파일을 아예 부르지 않는다 — 꾸미기 단추도 사라진다).
   ═══════════════════════════════════════════════ */
(function () {
  'use strict';
  var MAX = 140;
  var BASE = (document.currentScript && document.currentScript.src || '').replace(/[^\/]*$/, '');   /* 이 파일이 있는 곳 — 도장 글꼴을 여기서 찾는다 */
  var frame = document.getElementById('edFrame');
  var host = frame && frame.querySelector('.CodeMirror');
  var cm = host && host.CodeMirror;
  if (!cm) return;                                   /* 편집기가 없으면(스크립트 꺼짐 등) 아무것도 하지 않는다 */

  function load(k, d) { try { var v = localStorage.getItem(k); return v === null ? d : v; } catch (e) { return d; } }
  function save(k, v) { try { localStorage.setItem(k, String(v)); } catch (e) {} }
  var calm = window.matchMedia && matchMedia('(prefers-reduced-motion: reduce)').matches;

  /* ── 테마 ──────────────────────────────────────
     [이름, 바탕, 글자, 줄번호 칸, 줄번호, 커서, 선택, 지금 줄, 예약어, 문자열, 숫자, 주석, 함수 이름, 내장 함수, 그 밖의 이름, 밝은 바탕인가] */
  var THEMES = {
    sfpc:     ['SFPC'],
    night:    ['밤',     '#1E1E1E', '#D4D4D4', '#1E1E1E', '#858585', '#AEAFAD', '#264F78', '#2A2D2E', '#569CD6', '#CE9178', '#B5CEA8', '#6A9955', '#DCDCAA', '#4EC9B0', '#9CDCFE', 0],
    paper:    ['종이',   '#FFFFFF', '#1F2328', '#F6F8FA', '#6E7781', '#1F2328', '#B6D7FF', '#F3F5F8', '#CF222E', '#0A3069', '#0550AE', '#6E7781', '#8250DF', '#116329', '#953800', 1],
    board:    ['칠판',   '#1F3B2D', '#F2F0E6', '#1A3327', '#8FB3A0', '#FFFFFF', '#3B6B52', '#24452F', '#FFD479', '#FFB3A7', '#A8E6FF', '#8FB3A0', '#FFFFFF', '#C5E8B7', '#F7C8E0', 0],
    contrast: ['고대비', '#000000', '#FFFFFF', '#000000', '#C0C0C0', '#FFFF00', '#0050B8', '#1A1A1A', '#FFFF00', '#00FF7F', '#FF9CF5', '#B0B0B0', '#00E5FF', '#FFA500', '#FFFFFF', 0]
  };
  var css = '';
  Object.keys(THEMES).forEach(function (k) {
    var t = THEMES[k]; if (t.length < 2) return;
    var p = '#edFrame.edt-' + k;       /* id 로 적어 사이트의 어두운 테마 규칙보다 앞선다 */
    css += p + '{background:' + t[1] + '}'
      + p + ' .CodeMirror{background:' + t[1] + ';color:' + t[2] + '}'
      + p + ' .CodeMirror-gutters{background:' + t[3] + ';border-right-color:' + t[7] + '}'
      + p + ' .CodeMirror-linenumber{color:' + t[4] + '}'
      + p + ' .CodeMirror-cursor{border-left-color:' + t[5] + '}'
      + p + ' .CodeMirror-selected,' + p + ' .CodeMirror-focused .CodeMirror-selected{background:' + t[6] + '}'
      + p + ' .CodeMirror-line::selection,' + p + ' .CodeMirror-line>span::selection,' + p + ' .CodeMirror-line>span>span::selection{background:' + t[6] + '}'
      + p + ' .CodeMirror-activeline-background{background:' + t[7] + '}'
      + p + ' .CodeMirror-placeholder,' + p + ' pre.CodeMirror-placeholder{color:' + t[4] + '}'
      + p + ' .cm-keyword{color:' + t[8] + '}'
      + p + ' .cm-string,' + p + ' .cm-string-2{color:' + t[9] + '}'
      + p + ' .cm-number,' + p + ' .cm-atom{color:' + t[10] + '}'
      + p + ' .cm-comment{color:' + t[11] + '}'
      + p + ' .cm-def{color:' + t[12] + '}'
      + p + ' .cm-builtin,' + p + ' .cm-meta{color:' + t[13] + '}'
      + p + ' .cm-variable-2,' + p + ' .cm-variable-3,' + p + ' .cm-type{color:' + t[14] + '}'
      + p + ' .cm-variable,' + p + ' .cm-operator,' + p + ' .cm-property,' + p + ' .cm-bracket,' + p + ' .cm-punctuation{color:' + t[2] + '}'
      + p + ' .CodeMirror-matchingbracket{color:' + t[5] + ' !important;outline:1px solid ' + t[4] + '}';
  });
  /* 꾸미기 창 */
  css += '#sfpcDeco{padding:0;border:1px solid #4A3F8A;border-radius:12px;background:#1D1238;color:#E8E5F8;width:min(480px,94vw);box-shadow:0 12px 40px rgba(0,0,0,.5)}'
    + '#sfpcDeco::backdrop{background:rgba(8,4,18,.55)}'
    + '#sfpcDeco .dk-h{display:flex;align-items:center;padding:14px 18px;border-bottom:1px solid #3A3170}'
    + '#sfpcDeco .dk-h b{font-size:16px;flex:1;color:#fff}'
    + '#sfpcDeco .dk-x{background:none;border:1px solid #4A3F8A;border-radius:8px;color:#CECBF6;padding:6px 12px;cursor:pointer;font:inherit}'
    + '#sfpcDeco .dk-b{padding:16px 18px 18px;display:flex;flex-direction:column;gap:18px}'
    + '#sfpcDeco h3{margin:0 0 10px;font-size:13px;color:#AFA9EC;font-weight:700}'
    + '#sfpcDeco .dk-row{display:flex;flex-wrap:wrap;gap:8px}'
    + '#sfpcDeco .dk-t{display:flex;flex-direction:column;align-items:center;gap:6px;padding:6px;border:2px solid transparent;border-radius:10px;background:none;color:#E8E5F8;cursor:pointer;font:inherit;font-size:12px}'
    + '#sfpcDeco .dk-t i{display:flex;align-items:center;justify-content:center;width:56px;height:38px;border-radius:6px;border:1px solid #4A3F8A;font:700 12px ui-monospace,Menlo,Consolas,monospace;font-style:normal}'
    + '#sfpcDeco .dk-t[aria-pressed=true]{border-color:#5DCAA5}'
    + '#sfpcDeco .dk-fx{gap:6px}'
    + '#sfpcDeco .dk-wrap{position:relative}'
    + '#sfpcDeco .dk-c{padding:8px 10px;border:1px solid #4A3F8A;border-radius:999px;background:none;color:#E8E5F8;cursor:pointer;font:inherit;font-size:13px}'
    + '#sfpcDeco .dk-c[aria-pressed=true]{background:#5B4EC2;border-color:#7F77DD;color:#fff}'
    + '#sfpcDeco .dk-on{display:flex;align-items:center;gap:10px;font-size:14px;cursor:pointer}'
    + '#sfpcDeco .dk-on input{width:18px;height:18px;accent-color:#5DCAA5}'
    + '#sfpcDeco .dk-sub{display:flex;flex-direction:column;gap:14px;margin-top:14px}'
    + '#sfpcDeco .dk-sub[hidden]{display:none}'
    + '#sfpcDeco .dk-sh{display:flex;align-items:center;gap:12px;font-size:13px}'
    + '#sfpcDeco .dk-sh input{flex:1;accent-color:#5DCAA5}'
    + '#sfpcDeco .dk-sh output{min-width:1.5em;text-align:right;font-weight:700;color:#9FE1CB}'
    + '#sfpcDeco .dk-n{margin:0;font-size:12px;color:#AFA9EC}'
    + '#sfpcDeco button:focus-visible,#sfpcDeco input:focus-visible{outline:2px solid #5DCAA5;outline-offset:2px}'
    + '#sfpcDeco .dk-cap{min-width:5.2em;font-size:13px;color:#CECBF6;align-self:center}'
    + '#decoBtn{white-space:nowrap}';
  var st = document.createElement('style'); st.textContent = css; document.head.appendChild(st);

  var theme = load('sfpcEdTheme', 'sfpc'); if (!THEMES[theme]) theme = 'sfpc';
  function applyTheme() {
    Object.keys(THEMES).forEach(function (k) { frame.classList.toggle('edt-' + k, k === theme && k !== 'sfpc'); });
    cm.refresh();
  }
  function lightBg() { return THEMES[theme][15] === 1 || (theme === 'sfpc' && !document.documentElement.classList.contains('sfpc-dark')); }

  /* ── 파워 모드 설정 ── */
  var FX = { pixel: '픽셀', fire: '불꽃', star: '별', bolt: '전류', type: '활자', wave: '충격파', slash: '베기', stamp: '도장' };
  var on = load('sfpcPower', '0') === '1';
  var fx = load('sfpcFx', 'pixel'); if (!FX[fx]) fx = 'pixel';
  var shakeLv = parseInt(load('sfpcShake', '2'), 10); if (!(shakeLv >= 0 && shakeLv <= 5)) shakeLv = 2;

  /* ── 꾸미기 단추와 창 ── */
  var btn = document.createElement('button');
  btn.type = 'button'; btn.className = 'btn sm'; btn.id = 'decoBtn'; btn.textContent = '꾸미기';
  btn.title = '코딩 창의 색(테마) · 글씨 크기 · 파워 모드를 고릅니다';
  var fs = document.getElementById('fsBtns');
  if (fs && fs.parentNode) fs.parentNode.insertBefore(btn, fs); else if (frame.parentNode) frame.parentNode.insertBefore(btn, frame);

  var dlg = document.createElement('dialog'); dlg.id = 'sfpcDeco'; dlg.setAttribute('aria-label', '코딩 창 꾸미기');
  function el(tag, cls, text) { var e = document.createElement(tag); if (cls) e.className = cls; if (text != null) e.textContent = text; return e; }
  var wrap = el('div', 'dk-wrap'); dlg.appendChild(wrap);          /* 미리 보기 때는 이 묶음이 흔들린다 (창 자체를 흔들면 그림판이 따라 움직인다) */
  var head = el('div', 'dk-h'); head.appendChild(el('b', '', '코딩 창 꾸미기'));
  var xBtn = el('button', 'dk-x', '닫기'); xBtn.type = 'button'; head.appendChild(xBtn); wrap.appendChild(head);
  var body = el('div', 'dk-b'); wrap.appendChild(body);

  var secT = el('section'); secT.appendChild(el('h3', '', '테마')); var rowT = el('div', 'dk-row'); secT.appendChild(rowT); body.appendChild(secT);
  var tBtns = {};
  Object.keys(THEMES).forEach(function (k) {
    var t = THEMES[k], b = el('button', 'dk-t'); b.type = 'button'; b.dataset.theme = k;
    var sw = el('i', '', 'ab 12');
    if (t.length > 1) { sw.style.background = t[1]; sw.style.color = t[2]; sw.innerHTML = '<span style="color:' + t[8] + '">ab</span>&nbsp;<span style="color:' + t[10] + '">12</span>'; }
    else { sw.style.background = '#1D1238'; sw.style.color = '#E8E5F8'; sw.innerHTML = '<span style="color:#B9B2F2">ab</span>&nbsp;<span style="color:#9FE1CB">12</span>'; }
    b.appendChild(sw); b.appendChild(el('span', '', t[0]));
    b.addEventListener('click', function () { theme = k; save('sfpcEdTheme', k); applyTheme(); paint(); });
    tBtns[k] = b; rowT.appendChild(b);
  });

  /* ── 글씨 크기 (12/27): 코딩 창(11~24) · 문제 글과 설명(네 단계). 이 브라우저에 기억한다 ── */
  var SCALE = { s: ['작게', 0.92], m: ['보통', 1], l: ['크게', 1.15], x: ['아주 크게', 1.3] };
  var scale = load('sfpcTextScale', 'm'); if (!SCALE[scale]) scale = 'm';
  function applyScale() { document.documentElement.style.setProperty('--ptxt', String(SCALE[scale][1])); }
  applyScale();
  var secS = el('section'); secS.appendChild(el('h3', '', '글씨 크기'));
  var rowS = el('div', 'dk-row dk-fx'); rowS.setAttribute('role', 'group'); rowS.setAttribute('aria-label', '문제 글 크기'); var sBtns = {};
  var capS = el('span', 'dk-cap', '문제 · 설명'); rowS.appendChild(capS);
  Object.keys(SCALE).forEach(function (k) {
    var b = el('button', 'dk-c', SCALE[k][0]); b.type = 'button'; b.dataset.scale = k;
    b.addEventListener('click', function () { scale = k; save('sfpcTextScale', k); applyScale(); paint(); });
    sBtns[k] = b; rowS.appendChild(b);
  });
  secS.appendChild(rowS);
  var shE = el('label', 'dk-sh'); shE.style.marginTop = '12px'; shE.appendChild(el('span', 'dk-cap', '코딩 창'));
  var rngE = el('input'); rngE.type = 'range'; rngE.min = '11'; rngE.max = '24'; rngE.step = '1'; rngE.id = 'decoEdFont'; shE.appendChild(rngE);
  var outE = el('output'); shE.appendChild(outE);
  if (window.SfpcEdFont) secS.appendChild(shE);
  rngE.addEventListener('input', function () { if (window.SfpcEdFont) outE.textContent = String(Math.round(window.SfpcEdFont.set(rngE.value))); });
  body.appendChild(secS);

  var secP = el('section'); secP.appendChild(el('h3', '', '파워 모드'));
  var lab = el('label', 'dk-on'); var chk = el('input'); chk.type = 'checkbox'; chk.id = 'decoPower'; lab.appendChild(chk);
  lab.appendChild(el('span', '', '글자를 칠 때 효과가 터집니다')); secP.appendChild(lab);
  var sub = el('div', 'dk-sub'); secP.appendChild(sub); body.appendChild(secP);
  var rowF = el('div', 'dk-row dk-fx'); rowF.setAttribute('role', 'group'); rowF.setAttribute('aria-label', '효과'); sub.appendChild(rowF);
  var fBtns = {};
  Object.keys(FX).forEach(function (k) {
    var b = el('button', 'dk-c', FX[k]); b.type = 'button'; b.dataset.fx = k;
    b.addEventListener('click', function () { fx = k; save('sfpcFx', k); paint(); if (k === 'stamp') stampFont(); demo(b); });
    fBtns[k] = b; rowF.appendChild(b);
  });
  var sh = el('label', 'dk-sh'); sh.appendChild(el('span', '', '흔들림'));
  var rng = el('input'); rng.type = 'range'; rng.min = '0'; rng.max = '5'; rng.step = '1'; rng.id = 'decoShake'; sh.appendChild(rng);
  var outp = el('output'); sh.appendChild(outp); sub.appendChild(sh);
  if (calm) sub.appendChild(el('p', 'dk-n', '이 기기는 "동작 줄이기"가 켜져 있어 흔들림 없이 효과만 보입니다.'));
  body.appendChild(el('p', 'dk-n', '고른 것은 이 브라우저에만 기억됩니다.'));
  document.body.appendChild(dlg);

  function paint() {
    Object.keys(tBtns).forEach(function (k) { tBtns[k].setAttribute('aria-pressed', k === theme ? 'true' : 'false'); });
    Object.keys(fBtns).forEach(function (k) { fBtns[k].setAttribute('aria-pressed', k === fx ? 'true' : 'false'); });
    chk.checked = on; sub.hidden = !on; rng.value = String(shakeLv); outp.textContent = String(shakeLv);
    Object.keys(sBtns).forEach(function (k) { sBtns[k].setAttribute('aria-pressed', k === scale ? 'true' : 'false'); });
    if (window.SfpcEdFont) { rngE.value = String(Math.round(window.SfpcEdFont.get())); outE.textContent = rngE.value; }
    btn.classList.toggle('primary', on);
  }
  chk.addEventListener('change', function () { on = chk.checked; save('sfpcPower', on ? '1' : '0'); if (!on) stopAll(); paint(); });
  rng.addEventListener('input', function () { shakeLv = parseInt(rng.value, 10) || 0; save('sfpcShake', shakeLv); outp.textContent = String(shakeLv); });
  rng.addEventListener('change', function () { if (on) { shake(1); kick(); } });
  btn.addEventListener('click', function () { paint(); if (dlg.showModal) dlg.showModal(); else dlg.setAttribute('open', ''); });
  function closeDlg() { stopAll(); if (dlg.close) dlg.close(); else dlg.removeAttribute('open'); cm.focus(); }
  dlg.addEventListener('close', function () { stopAll(); });
  xBtn.addEventListener('click', closeDlg);
  dlg.addEventListener('click', function (e) { if (e.target === dlg) closeDlg(); });   /* 창 바깥(어두운 곳)을 눌러도 닫힌다 */

  /* ── 그림판: 화면 전체에 한 겹, 누르는 것은 그대로 아래로 지나간다 ── */
  var cv = null, c = null, dpr = 1, parts = [], raf = 0, last = 0, shakeT = 0, shakeAmp = 0;
  var bcv = null, dcv = null;                         /* 화면용 · 꾸미기 창용 (창은 맨 위 층이라 화면용 그림판이 가려진다) */
  function inDlg() { return !!dlg.open; }
  function mk(parent) {
    var e = document.createElement('canvas'); e.setAttribute('aria-hidden', 'true');
    e.style.cssText = 'position:fixed;left:0;top:0;width:100vw;height:100vh;pointer-events:none;z-index:50';
    parent.appendChild(e); return e;
  }
  function ensureCanvas() {
    if (!bcv) { bcv = mk(document.body); bcv.id = 'sfpcFxCanvas'; window.addEventListener('resize', size); }
    if (!dcv) { dcv = mk(dlg); dcv.id = 'sfpcFxCanvasDlg'; }
    var want = inDlg() ? dcv : bcv;
    if (want !== cv) { if (c) clear(); cv = want; c = cv.getContext('2d'); }
    size();
  }
  function size() { if (!cv) return; dpr = Math.min(2, window.devicePixelRatio || 1); var w = Math.round(window.innerWidth * dpr), h = Math.round(window.innerHeight * dpr); if (cv.width !== w || cv.height !== h) { cv.width = w; cv.height = h; } }
  function clear() { if (c) { c.setTransform(1, 0, 0, 1, 0, 0); c.clearRect(0, 0, cv.width, cv.height); } }
  function shakeEl() { return inDlg() ? wrap : frame; }
  function stopAll() { parts = []; clear(); frame.style.transform = ''; wrap.style.transform = ''; shakeT = 0; shakeAmp = 0; }
  function kick() { ensureCanvas(); if (!raf) { last = performance.now(); raf = requestAnimationFrame(tick); } }
  /* 도장 글꼴 — 첫 화면과 같은 픽셀 글꼴의 가늘고 좁은 판. 도장을 고른 사람에게만 내려받는다 */
  var stampFam = '', stampAsked = false;
  function stampFont() {
    if (stampAsked || !window.FontFace) return; stampAsked = true;
    try { new FontFace('Galmuri11Condensed', 'url(' + BASE + 'fonts/Galmuri11-Condensed.woff2)').load().then(function (f) { document.fonts.add(f); stampFam = 'Galmuri11Condensed,'; }).catch(function () {}); } catch (e) {}
  }
  function rnd(a, b) { return a + Math.random() * (b - a); }
  function pick(a) { return a[(Math.random() * a.length) | 0]; }
  function push(p) { if (parts.length < MAX) parts.push(p); }

  /* 효과마다 조각을 만든다. kind 0 보통 글자 · 1 줄바꿈(크게) · 2 지움(작게) */
  function spawn(x, y, kind, ch) {
    ensureCanvas();
    var light = lightBg() && !inDlg(), n, i, a, v;       /* 꾸미기 창은 늘 어두우므로 창 위 미리 보기는 어두운 바탕 색으로 */
    var big = kind === 1, small = kind === 2;
    if (fx === 'wave') {
      var wcol = light ? ['#17122B', '#3C3489', '#0F6E56'] : ['#FFFFFF', '#FFFFFF', '#FFFFFF', '#9FE1CB', '#CECBF6'];
      push({ t: 'wash', life: 0, ttl: 0.08, a: (big ? 0.12 : small ? 0.03 : 0.06), col: light ? '#17122B' : '#FFFFFF' });
      push({ t: 'flash', x: x, y: y, life: 0, ttl: 0.09, r: big ? 38 : small ? 9 : 19, col: light ? '#3C3489' : '#FFFFFF' });
      n = big ? 5 : small ? 1 : 3;
      for (i = 0; i < n; i++) { var soft = Math.random(); push({ t: 'ring', x: x + rnd(-3, 3), y: y + rnd(-3, 3), life: -i * rnd(0.02, 0.05), ttl: rnd(0.28, 0.55), r1: (big ? 140 : small ? 26 : 62) * rnd(0.5, 1.5), w: 1.5 + soft * 6, blur: soft * soft * 14, al: 0.95 - soft * 0.45, col: pick(wcol) }); }
      n = big ? 12 : small ? 2 : 6;
      for (i = 0; i < n; i++) push({ t: 'ray', x: x, y: y, a: rnd(0, 6.28), d0: big ? 24 : 12, len: big ? rnd(20, 52) : rnd(8, 24), sp: rnd(300, big ? 600 : 420), life: 0, ttl: rnd(0.14, 0.26), w: rnd(1.5, big ? 3 : 2.2), col: light ? '#17122B' : '#FFFFFF' });
      shakeNow(big ? 2.2 : small ? 0.6 : 1.2);
    } else if (fx === 'slash') {
      a = (Math.random() < 0.5 ? -1 : 1) * rnd(0.55, 0.95); var sl = big ? 170 : small ? 36 : 84;
      var sc1 = light ? '#0F6E56' : '#5DCAA5', sc2 = light ? '#17122B' : '#FFFFFF';
      push({ t: 'slash', x: x, y: y, a: a, len: sl, life: 0, ttl: big ? 0.3 : 0.22, w: big ? 5 : 3, c1: sc1, c2: sc2 });
      if (big) push({ t: 'slash', x: x, y: y, a: -a, len: sl * 0.85, life: -0.07, ttl: 0.3, w: 4, c1: sc1, c2: sc2 });
      n = big ? 10 : small ? 2 : 5;
      for (i = 0; i < n; i++) { var sg = Math.random() < 0.5 ? 1 : -1; v = rnd(140, 340); push({ t: 'px', x: x, y: y, vx: Math.cos(a) * v * sg + rnd(-40, 40), vy: Math.sin(a) * v * sg + rnd(-40, 40), life: 0, ttl: rnd(0.16, 0.3), s: 2, g: 0, col: light ? '#0F6E56' : '#C9FFF0' }); }
      shakeNow(big ? 1.8 : small ? 0.5 : 1.0);
    } else if (fx === 'stamp') {
      stampFont();
      push({ t: 'stamp', x: x - (inDlg() ? 0 : 4), y: y, ch: small ? '' : (ch && ch.trim() ? ch : (big ? '\u21B5' : '')), life: 0, ttl: (big ? 0.12 : 0.10) + 0.34, d: big ? 0.12 : 0.10, sz: big ? 40 : small ? 14 : 26, tilt: rnd(-0.22, 0.22), big: big, small: small, col: light ? '#A85F00' : '#FAC775' });
    } else if (fx === 'fire') {
      n = kind === 1 ? 30 : kind === 2 ? 5 : 10;
      for (i = 0; i < n; i++) push({ t: 'fire', x: x + rnd(-3, 3), y: y, vx: rnd(-40, 40) * (kind === 1 ? 2 : 1), vy: rnd(-200, -70) * (kind === 1 ? 1.4 : 1), life: 0, ttl: rnd(0.35, 0.75), s: rnd(3, 6) });
    } else if (fx === 'star') {
      n = kind === 1 ? 9 : kind === 2 ? 1 : 3;
      var floor = (inDlg() ? dlg : frame).getBoundingClientRect().bottom - 4;
      for (i = 0; i < n; i++) push({ t: 'star', x: x, y: y, vx: rnd(-150, 150) * (kind === 1 ? 1.5 : 1), vy: rnd(-330, -150), life: 0, ttl: rnd(1.1, 1.7), s: rnd(3, 5.5), rot: rnd(0, 6.28), vr: rnd(-8, 8), floor: floor, b: 0,
                                         col: light ? 'rgba(224,161,0,.30)' : 'rgba(255,216,77,.26)', edge: light ? '#A87400' : '#FFE45C' });
    } else if (fx === 'bolt') {
      n = kind === 1 ? 5 : kind === 2 ? 1 : 2;
      for (i = 0; i < n; i++) {
        a = rnd(0, 6.28); v = rnd(40, 110) * (kind === 1 ? 1.6 : 1);
        var pts = [[x, y]], seg = 5, j;
        for (j = 1; j <= seg; j++) pts.push([x + Math.cos(a) * v * j / seg + rnd(-9, 9), y + Math.sin(a) * v * j / seg + rnd(-9, 9)]);
        push({ t: 'bolt', pts: pts, life: 0, ttl: rnd(0.10, 0.18), col: light ? '#0F6E56' : '#5DCAA5', core: light ? '#1D9E75' : '#FFFFFF' });
      }
      for (i = 0; i < (kind === 1 ? 8 : 3); i++) { a = rnd(0, 6.28); v = rnd(60, 200); push({ t: 'px', x: x, y: y, vx: Math.cos(a) * v, vy: Math.sin(a) * v, life: 0, ttl: rnd(0.15, 0.3), s: 2, g: 0, col: light ? '#0F6E56' : '#C9FFF0' }); }
    } else if (fx === 'type') {
      n = kind === 1 ? 6 : 1;
      var pool = '직지심체요절청주흥덕사';
      for (i = 0; i < n; i++) {
        var glyph = kind === 2 ? '' : (kind === 1 ? pool.charAt((Math.random() * pool.length) | 0) : (ch && ch.trim() ? ch : ''));
        push({ t: 'type', x: x, y: y, vx: rnd(-110, 110) * (kind === 1 ? 1.5 : 1), vy: rnd(-300, -170), life: 0, ttl: rnd(0.7, 1.0), s: kind === 2 ? 7 : 14, rot: rnd(-0.5, 0.5), vr: rnd(-5, 5), ch: glyph, lt: light });
      }
    } else {
      n = kind === 1 ? 26 : kind === 2 ? 5 : 8; var pw = kind === 1 ? 300 : kind === 2 ? 150 : 200;
      var cols = light ? ['#0F6E56', '#1D9E75', '#3C3489', '#5B4EC2', '#BA7517', '#17122B'] : ['#5DCAA5', '#9FE1CB', '#7F77DD', '#CECBF6', '#FAC775', '#FFFFFF'];
      for (i = 0; i < n; i++) { a = rnd(0, 6.28); v = rnd(0.4, 1.4) * pw; push({ t: 'px', x: x, y: y, vx: Math.cos(a) * v, vy: Math.sin(a) * v - pw * 0.6, life: 0, ttl: rnd(0.35, 0.7), s: rnd(2, 5), g: 900, col: pick(cols) }); }
    }
    if (!raf) { last = performance.now(); raf = requestAnimationFrame(tick); }
  }
  var OWN = { wave: 1, slash: 1, stamp: 1 };          /* 흔들림 세기를 효과가 직접 정하는 것들 (도장은 찍히는 순간에 흔든다) */
  function shakeNow(v) { if (calm || shakeLv <= 0) return; shakeAmp = Math.max(shakeAmp, shakeLv * v); shakeT = 0.13; }
  function shake(kind) {
    if (OWN[fx]) return;
    shakeNow(kind === 1 ? 1.5 : kind === 2 ? 0.6 : 0.8);
  }
  /* 별 — jit 만큼 꼭짓점을 매번 조금씩 흔들어 그리면 테두리가 찌릿찌릿 떤다 */
  function starPath(x, y, r, rot, jit) {
    c.beginPath();
    for (var i = 0; i < 10; i++) {
      var rr = i % 2 ? r * 0.45 : r, a = rot + i * Math.PI / 5;
      c[i ? 'lineTo' : 'moveTo'](x + Math.cos(a) * rr + (jit ? rnd(-jit, jit) : 0), y + Math.sin(a) * rr + (jit ? rnd(-jit, jit) : 0));
    }
    c.closePath();
  }

  function tick(ts) {
    var dt = Math.min(0.05, (ts - last) / 1000); last = ts;
    clear(); c.setTransform(dpr, 0, 0, dpr, 0, 0);
    for (var i = parts.length - 1; i >= 0; i--) {
      var p = parts[i]; p.life += dt;
      if (p.life >= p.ttl) { parts.splice(i, 1); continue; }
      var k = p.life / p.ttl;
      if (p.life < 0) continue;
      var ez = 1 - Math.pow(1 - k, 3);
      if (p.t === 'wash') {
        var wr = shakeEl().getBoundingClientRect(); c.globalAlpha = p.a * (1 - k); c.fillStyle = p.col; c.fillRect(wr.left, wr.top, wr.width, wr.height);
      } else if (p.t === 'flash') {
        c.globalAlpha = 1 - k; c.fillStyle = p.col; c.beginPath(); c.arc(p.x, p.y, p.r * (0.6 + k * 0.6), 0, 6.2832); c.fill();
      } else if (p.t === 'ring') {
        c.globalAlpha = (1 - k) * p.al; c.strokeStyle = p.col; c.shadowColor = p.col; c.shadowBlur = p.blur; c.lineWidth = Math.max(0.5, p.w * (1 - k * 0.6));
        c.beginPath(); c.arc(p.x, p.y, 4 + (p.r1 - 4) * ez, 0, 6.2832); c.stroke(); c.shadowBlur = 0;
      } else if (p.t === 'ray') {
        var rd = p.d0 + p.sp * p.life; c.globalAlpha = 1 - k; c.strokeStyle = p.col; c.lineWidth = p.w; c.lineCap = 'round';
        c.beginPath(); c.moveTo(p.x + Math.cos(p.a) * rd, p.y + Math.sin(p.a) * rd); c.lineTo(p.x + Math.cos(p.a) * (rd + p.len * (1 - k)), p.y + Math.sin(p.a) * (rd + p.len * (1 - k))); c.stroke();
      } else if (p.t === 'slash') {
        var sgp = Math.min(1, k / 0.22), sf = k < 0.22 ? 1 : 1 - (k - 0.22) / 0.78;
        var sx0 = p.x - Math.cos(p.a) * p.len, sy0 = p.y - Math.sin(p.a) * p.len, sx1 = sx0 + Math.cos(p.a) * p.len * 2 * sgp, sy1 = sy0 + Math.sin(p.a) * p.len * 2 * sgp;
        c.lineCap = 'round'; c.globalAlpha = sf * 0.6; c.strokeStyle = p.c1; c.lineWidth = Math.max(0.5, p.w * 2.2 * sf); c.beginPath(); c.moveTo(sx0, sy0); c.lineTo(sx1, sy1); c.stroke();
        c.globalAlpha = sf; c.strokeStyle = p.c2; c.lineWidth = Math.max(0.6, p.w * sf); c.beginPath(); c.moveTo(sx0, sy0); c.lineTo(sx1, sy1); c.stroke();
      } else if (p.t === 'stamp') {
        var dn = Math.min(1, p.life / p.d), s2 = 3.4 - 2.4 * dn * dn, sal = p.life < p.d ? 0.3 + 0.7 * dn : 1 - (p.life - p.d) / (p.ttl - p.d);
        if (dn >= 1 && !p.landed) {                      /* 찍히는 순간 — 고리 · 먼지 · 흔들림 */
          p.landed = true; var so = Math.random();
          push({ t: 'ring', x: p.x, y: p.y + 2, life: 0, ttl: rnd(0.26, 0.4), r1: (p.big ? 64 : p.small ? 14 : 32) * rnd(0.7, 1.3), w: 1.5 + so * 3, blur: so * 8, al: 0.9, col: p.col });
          for (var dj = 0, dm = p.big ? 14 : p.small ? 3 : 7; dj < dm; dj++) { var da = rnd(0, 6.28), dv = rnd(80, p.big ? 300 : 190); push({ t: 'px', x: p.x, y: p.y + 6, vx: Math.cos(da) * dv, vy: Math.sin(da) * dv * 0.5 - 30, life: 0, ttl: rnd(0.2, 0.4), s: rnd(2, 3.5), g: 500, col: p.col }); }
          shakeNow(p.big ? 2.6 : p.small ? 0.6 : 1.5);
        }
        c.save(); c.translate(p.x, p.y - (1 - dn) * 30); c.rotate(p.tilt * (1 - dn)); c.globalAlpha = Math.max(0, sal); c.fillStyle = p.col;
        if (p.ch) { c.font = Math.round(p.sz * s2) + 'px ' + stampFam + 'ui-monospace,Menlo,Consolas,"Malgun Gothic",monospace'; c.textAlign = 'center'; c.textBaseline = 'middle'; c.fillText(p.ch, 0, 0); }
        else { var sq = p.sz * s2 * 0.5; c.fillRect(-sq / 2, -sq / 2, sq, sq); }
        c.restore();
      } else if (p.t === 'px') {
        p.vy += p.g * dt; p.x += p.vx * dt; p.y += p.vy * dt;
        c.globalAlpha = 1 - k; c.fillStyle = p.col; c.fillRect(Math.round(p.x), Math.round(p.y), p.s, p.s);
      } else if (p.t === 'fire') {
        p.vy -= 60 * dt; p.vx *= 0.97; p.x += p.vx * dt; p.y += p.vy * dt;
        c.globalAlpha = 1 - k; c.fillStyle = k < 0.2 ? '#FFF4C2' : k < 0.45 ? '#FFC93C' : k < 0.75 ? '#FF7A1A' : '#D62D0B';
        c.beginPath(); c.arc(p.x, p.y, Math.max(0.6, p.s * (1 - k * 0.8)), 0, 6.2832); c.fill();
      } else if (p.t === 'star') {
        p.vy += 1100 * dt; p.x += p.vx * dt; p.y += p.vy * dt; p.rot += p.vr * dt;
        if (p.y > p.floor && p.vy > 0 && p.b < 3) { p.y = p.floor; p.vy *= -0.55; p.vx *= 0.8; p.b++; }
        var fade = k > 0.75 ? (1 - k) * 4 : 1;
        c.globalAlpha = fade; c.fillStyle = p.col; starPath(p.x, p.y, p.s, p.rot, 0); c.fill();          /* 속은 반투명 */
        c.globalAlpha = fade * rnd(0.65, 1);                                                             /* 테두리는 깜빡이며 떤다 */
        c.shadowColor = p.edge; c.shadowBlur = 6; c.strokeStyle = p.edge; c.lineWidth = 1.2; c.lineJoin = 'round';
        starPath(p.x, p.y, p.s + 0.6, p.rot, 0.9); c.stroke();
        c.shadowBlur = 0;
      } else if (p.t === 'bolt') {
        c.globalAlpha = 1 - k; c.lineJoin = 'round';
        c.strokeStyle = p.col; c.lineWidth = 2.5; c.beginPath(); p.pts.forEach(function (q, j) { c[j ? 'lineTo' : 'moveTo'](q[0], q[1]); }); c.stroke();
        c.strokeStyle = p.core; c.lineWidth = 1; c.stroke();
      } else if (p.t === 'type') {
        p.vy += 950 * dt; p.x += p.vx * dt; p.y += p.vy * dt; p.rot += p.vr * dt;
        c.globalAlpha = (k > 0.55 ? (1 - k) / 0.45 : 1) * 0.9;
        c.save(); c.translate(p.x, p.y); c.rotate(p.rot);
        /* 활자 조각 — 속은 비치는 금빛, 가는 테두리, 글자도 은은하게 (12/11: 너무 또렷하다는 의견) */
        c.fillStyle = p.lt ? 'rgba(168,116,0,.16)' : 'rgba(214,168,72,.20)'; c.fillRect(-p.s / 2, -p.s / 2, p.s, p.s);
        c.shadowColor = p.lt ? '#A87400' : '#F2D27A'; c.shadowBlur = 5;
        c.strokeStyle = p.lt ? 'rgba(168,116,0,.85)' : 'rgba(242,210,122,.80)'; c.lineWidth = 1; c.strokeRect(-p.s / 2 + 0.5, -p.s / 2 + 0.5, p.s - 1, p.s - 1);
        c.shadowBlur = 0;
        if (p.ch) { c.fillStyle = p.lt ? 'rgba(107,74,0,.90)' : 'rgba(255,236,170,.88)'; c.font = '600 ' + Math.round(p.s * 0.66) + 'px ui-monospace,Menlo,Consolas,"Malgun Gothic",monospace'; c.textAlign = 'center'; c.textBaseline = 'middle'; c.fillText(p.ch, 0, 1); }
        c.restore();
      }
    }
    c.globalAlpha = 1;
    if (shakeT > 0) {
      shakeT -= dt;
      var m = Math.max(0, shakeT / 0.12) * shakeAmp;
      shakeEl().style.transform = shakeT > 0 ? 'translate(' + ((Math.random() - 0.5) * 2 * m).toFixed(1) + 'px,' + ((Math.random() - 0.5) * 2 * m).toFixed(1) + 'px)' : '';
      if (shakeT <= 0) shakeAmp = 0;
    }
    if (parts.length || shakeT > 0) raf = requestAnimationFrame(tick);
    else { raf = 0; frame.style.transform = ''; wrap.style.transform = ''; }
  }

  /* 꾸미기 창에서 효과 단추를 누르면 그 단추 위에서 한 번 보여 준다 */
  function demo(b) {
    if (!on || !b) return;
    var r = b.getBoundingClientRect();
    spawn(r.left + r.width / 2, r.top + r.height / 2, 1, FX[fx].charAt(0)); shake(1);
  }

  cm.on('change', function (inst, ch) {
    if (!on || !ch || (ch.origin !== '+input' && ch.origin !== '+delete')) return;
    var cur = inst.cursorCoords(true, 'window');
    var kind = ch.origin === '+delete' ? 2 : (ch.text && ch.text.length > 1 ? 1 : 0);
    spawn(cur.left, (cur.top + cur.bottom) / 2, kind, ch.text && ch.text.length === 1 ? ch.text[0].slice(-1) : '');
    shake(kind);
  });

  applyTheme(); paint();
})();
