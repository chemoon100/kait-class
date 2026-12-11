/* ═══════════════════════════════════════════════
   sfpc_power.js — 코딩 창의 "파워 모드" (12/11)

   글자를 칠 때마다 커서에서 불꽃이 튀고 코딩 창이 살짝 흔들린다. 줄을 바꾸면(Enter) 조금 크게 터진다.
   · 처음에는 꺼져 있다. 코딩 창 위의 "파워 모드" 단추로 켜고 끄며, 고른 것은 이 브라우저에 기억한다 (서버에 저장하지 않는다).
   · 전부 이 화면 안에서만 그린다 — 서버로 보내는 것이 없으므로 서버 부담도 없다.
   · 입력에는 끼어들지 않는다. 붙여넣기 제한 · 키 입력 통계 · 제출은 그대로다 (CodeMirror 의 change 를 듣기만 한다).
   · 느린 컴퓨터를 위해 불꽃은 한 번에 140개까지만. 불꽃이 다 꺼지면 그리기를 멈춘다.
   · 기기에서 '동작 줄이기'를 켰으면 흔들림은 빼고 불꽃만 보여 준다.
   운영진이 전체로 끄려면: 운영 > SFPC > 설정의 "파워 모드 허용"을 끈다 (그러면 이 파일을 아예 부르지 않는다).
   ═══════════════════════════════════════════════ */
(function () {
  'use strict';
  var KEY = 'sfpcPower', MAX = 140;
  var COLORS = ['#5DCAA5', '#9FE1CB', '#7F77DD', '#CECBF6', '#FAC775', '#FFFFFF'];
  var frame = document.getElementById('edFrame');
  var host = frame && frame.querySelector('.CodeMirror');
  var cm = host && host.CodeMirror;
  if (!cm) return;                                   /* 편집기가 없으면(스크립트 꺼짐 등) 아무것도 하지 않는다 */

  var on = false;
  try { on = localStorage.getItem(KEY) === '1'; } catch (e) {}
  var calm = window.matchMedia && matchMedia('(prefers-reduced-motion: reduce)').matches;

  /* ── 단추 ── */
  var btn = document.createElement('button');
  btn.type = 'button'; btn.className = 'btn sm sfpc-power-btn'; btn.id = 'powerBtn';
  btn.title = '글자를 칠 때 불꽃이 튀고 코딩 창이 살짝 흔들립니다';
  function paintBtn() { btn.textContent = '파워 모드'; btn.setAttribute('aria-pressed', on ? 'true' : 'false'); btn.classList.toggle('on', on); }
  var fs = document.getElementById('fsBtns');
  if (fs && fs.parentNode) fs.parentNode.insertBefore(btn, fs); else if (frame.parentNode) frame.parentNode.insertBefore(btn, frame);
  paintBtn();
  btn.addEventListener('click', function () {
    on = !on; paintBtn();
    try { localStorage.setItem(KEY, on ? '1' : '0'); } catch (e) {}
    if (!on) { parts = []; clear(); frame.style.transform = ''; }
    cm.focus();
  });

  /* ── 그림판: 화면 전체에 한 겹, 누르는 것은 그대로 아래로 지나간다 ── */
  var cv = null, c = null, dpr = 1, parts = [], raf = 0, last = 0, shakeT = 0, shakeAmp = 0;
  function ensureCanvas() {
    if (cv) return;
    cv = document.createElement('canvas'); cv.setAttribute('aria-hidden', 'true');
    cv.style.cssText = 'position:fixed;left:0;top:0;width:100vw;height:100vh;pointer-events:none;z-index:50';
    document.body.appendChild(cv); c = cv.getContext('2d'); size();
    window.addEventListener('resize', size);
  }
  function size() { if (!cv) return; dpr = Math.min(2, window.devicePixelRatio || 1); cv.width = Math.round(window.innerWidth * dpr); cv.height = Math.round(window.innerHeight * dpr); }
  function clear() { if (c) { c.setTransform(1, 0, 0, 1, 0, 0); c.clearRect(0, 0, cv.width, cv.height); } }

  function burst(x, y, n, power) {
    ensureCanvas();
    for (var i = 0; i < n && parts.length < MAX; i++) {
      var a = Math.random() * Math.PI * 2, v = (0.4 + Math.random()) * power;
      parts.push({ x: x, y: y, vx: Math.cos(a) * v, vy: Math.sin(a) * v - power * 0.6, life: 0, ttl: 0.35 + Math.random() * 0.35,
                   s: 2 + Math.random() * 3, col: COLORS[(Math.random() * COLORS.length) | 0] });
    }
    if (!raf) { last = performance.now(); raf = requestAnimationFrame(tick); }
  }
  function shake(amp) { if (calm) return; shakeAmp = Math.max(shakeAmp, amp); shakeT = 0.12; }

  function tick(ts) {
    var dt = Math.min(0.05, (ts - last) / 1000); last = ts;
    clear(); c.setTransform(dpr, 0, 0, dpr, 0, 0);
    for (var i = parts.length - 1; i >= 0; i--) {
      var p = parts[i]; p.life += dt;
      if (p.life >= p.ttl) { parts.splice(i, 1); continue; }
      p.vy += 900 * dt; p.x += p.vx * dt; p.y += p.vy * dt;
      c.globalAlpha = 1 - p.life / p.ttl; c.fillStyle = p.col;
      c.fillRect(Math.round(p.x), Math.round(p.y), p.s, p.s);          /* 네모 불꽃 — 첫 화면의 점 그림과 같은 느낌 */
    }
    c.globalAlpha = 1;
    if (shakeT > 0) {
      shakeT -= dt;
      var k = Math.max(0, shakeT / 0.12) * shakeAmp;
      frame.style.transform = shakeT > 0 ? 'translate(' + ((Math.random() - 0.5) * 2 * k).toFixed(1) + 'px,' + ((Math.random() - 0.5) * 2 * k).toFixed(1) + 'px)' : '';
      if (shakeT <= 0) shakeAmp = 0;
    }
    if (parts.length || shakeT > 0) raf = requestAnimationFrame(tick);
    else { raf = 0; frame.style.transform = ''; }
  }

  /* ── 글자를 칠 때 ── 직접 친 것(+input) · 지운 것(+delete)에만 반응한다. 코드를 불러오거나 붙여 넣을 때는 조용하다. */
  cm.on('change', function (inst, ch) {
    if (!on || !ch || (ch.origin !== '+input' && ch.origin !== '+delete')) return;
    var cur = inst.cursorCoords(true, 'window');
    var x = cur.left, y = (cur.top + cur.bottom) / 2;
    var enter = ch.origin === '+input' && ch.text && ch.text.length > 1;
    if (enter) { burst(x, y, 26, 300); shake(3); }
    else if (ch.origin === '+delete') { burst(x, y, 5, 150); shake(1.2); }
    else { burst(x, y, 8, 200); shake(1.6); }
  });
})();
