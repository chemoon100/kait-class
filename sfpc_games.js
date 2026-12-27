/* ═══════════════════════════════════════════════
   sfpc_games.js — 공부하기 보스 게임: 로봇 미로 · 단어 타자 · 리듬 게임 · 상자 밀기 · 값 받기
   (12/21 처음, 12/23 고쳐 만듦: 미로 열쇠 셋 + 한쪽 통행 문 · 타자 Enter/콤보/타격감 · 리듬 게임 · 상자 막힘 표시 · 값 받기 관성 · 소리)

   sfpc_boss.php 가 window.SFPC_GAME 에 설정을 넣고 이 파일을 부른다.
     · 팀 계정: 시작할 때 서버에서 판을 받고, 끝나면 기록(걸음 · 판정)을 보낸다. 점수는 서버가 매긴다.
     · 운영진: 연습 — 서버를 거치지 않는다. 기록이 남지 않고 몇 번이든 다시 한다.
   미로 · 상자 밀기는 걸음을 모두 보내 서버가 그대로 따라가 본다. 타자 · 리듬은 판정을 차례로, 값 받기는 개수를 보낸다 (실시간 게임).
   그림과 소리는 모두 직접 만든 것이다 (외부 그림 · 음악 없음). 소리는 sfpc_sound.js.
   ═══════════════════════════════════════════════ */
(function () {
  'use strict';
  var C = window.SFPC_GAME; if (!C) return;
  var cv = document.getElementById('gm'), g = cv.getContext('2d'), W = 1000, H = 460;
  var btn = document.getElementById('arBtn'), again = document.getElementById('arAgain'), msg = document.getElementById('arMsg'), skip = document.getElementById('arSkip');
  var holder = document.createElement('div'); holder.innerHTML = C.csrf; var tokIn = holder.querySelector('input');
  var still = window.matchMedia('(prefers-reduced-motion: reduce)').matches;
  /* 화면 전체가 하얗게 팡! — 타자 게임에서 콤보 덤을 얻을 때 (12/27). "동작 줄이기"를 켠 기기에서는 옅고 짧게 */
  var flashEl = null;
  function whiteFlash() {
    if (!flashEl) { flashEl = document.createElement('div'); flashEl.id = 'gmFlash'; flashEl.setAttribute('aria-hidden', 'true'); flashEl.style.cssText = 'position:fixed;inset:0;background:#fff;opacity:0;pointer-events:none;z-index:180'; document.body.appendChild(flashEl); }
    if (flashEl.animate) flashEl.animate([{ opacity: still ? 0.3 : 0.85 }, { opacity: 0 }], { duration: still ? 180 : 420, easing: 'ease-out' });
  }
  var state = 'idle', DONE = C.done, LEFT = C.left, NEXT = C.next, id = 0, tk = 0, hit = 0, down = false, cdAt = 0, G = null, idleAt = -1e9, lastNow = 0, cdShown = 0;
  var SND = window.SfpcSound || { sfx: function () {}, note: function () {}, bgm: function () {}, stop: function () {}, beat: function () { return performance.now() + 120; }, beatStop: function () {} };
  function sfx(n, a) { SND.sfx(n, a); }

  function post(data) {
    var fd = new FormData(); fd.append(tokIn.name, tokIn.value); for (var k in data) fd.append(k, data[k]);
    return fetch(location.href, { method: 'POST', body: fd, credentials: 'same-origin' }).then(function (r) { return r.json(); });
  }
  function text(s, x, y, size, col, al) { g.font = '700 ' + size + 'px Galmuri11, monospace'; g.fillStyle = col; g.textAlign = al || 'center'; g.fillText(s, x, y); }
  function box(x, y, w, h, fill, line) { g.fillStyle = fill; g.fillRect(x, y, w, h); if (line) { g.strokeStyle = line; g.lineWidth = 3; g.strokeRect(x + 1.5, y + 1.5, w - 3, h - 3); } }
  function toIdle() { state = 'idle'; idleAt = performance.now(); }
  function label() {
    if (state === 'idle') {
      btn.disabled = false;
      btn.textContent = !C.team ? '운영진 연습 시작 (스페이스) · 기록 없음' : (DONE ? (NEXT === 'sfpc_grad.php' ? '수료 축하 보러 가기 →' : '지도로 돌아가기 →') : '시작 (스페이스)');
      btn.classList.toggle('go', C.team && DONE);
    } else if (state === 'count') { btn.disabled = true; btn.textContent = '준비…'; btn.classList.remove('go'); }
    else if (state === 'play') { btn.disabled = true; btn.textContent = G.status(); btn.classList.remove('go'); }
    if (again) { again.hidden = !(state === 'idle' && DONE && LEFT > 0); again.textContent = '한 번 더 도전 (남은 기회 ' + LEFT + '번)'; }
    if (skip) skip.hidden = state !== 'idle' || DONE;
  }
  function begin(data) {
    down = false; msg.textContent = ''; G.begin(data);
    if (G.timed) { state = 'count'; cdAt = performance.now(); cdShown = 0; } else state = 'play';
    if (G.ownMusic) SND.stop();
    label(); cv.focus({ preventScroll: true });
  }
  function start(force) {
    if (state !== 'idle' || performance.now() - idleAt < 1200) return;     /* 막 끝난 판의 Enter · 스페이스가 다음 판을 시작하거나 화면을 넘기지 않게 */
    if (!C.team) { begin(C.preview); return; }
    if (DONE && !force) { location.href = NEXT; return; }
    btn.disabled = true; msg.textContent = '';
    post({ act: 'start' }).then(function (j) {
      if (!j.ok) { msg.textContent = j.error; label(); return; }
      id = j.id; begin(j.data);
    }).catch(function () { msg.textContent = '서버에 닿지 못했습니다. 다시 눌러 주세요.'; label(); });
  }
  /* 한 판이 끝났다 — payload 를 서버로 보낸다. practice 는 운영진 연습에서 보여 줄 글 */
  function finish(payload, practice, beacon, lost) {
    if (state !== 'play') return;
    down = !lost;
    if (!beacon) sfx(lost ? 'over' : 'win');
    if (G.ownMusic && C.bgm) SND.bgm('boss', C.bgm);
    if (!C.team) { toIdle(); msg.textContent = practice + ' (운영진 연습 — 기록에 남지 않습니다)'; label(); return; }
    state = 'sending';
    if (beacon && navigator.sendBeacon) { var fd = new FormData(); fd.append(tokIn.name, tokIn.value); fd.append('act', 'finish'); fd.append('id', id); for (var k in payload) fd.append(k, payload[k]); navigator.sendBeacon(location.href, fd); return; }
    btn.disabled = true; btn.textContent = '기록하는 중…';
    var data = { act: 'finish', id: id }; for (var k2 in payload) data[k2] = payload[k2];
    post(data).then(function (j) {
      toIdle();
      if (!j.ok) { msg.textContent = j.error; label(); return; }
      if (j.void) { down = false; msg.textContent = j.msg; label(); return; }
      DONE = true; NEXT = j.next; LEFT = j.left;
      document.getElementById('r1').textContent = j.best; document.getElementById('r1d').textContent = ' (' + j.bestText + ')'; document.getElementById('rs').textContent = j.total;
      msg.textContent = j.msg + (j.better ? '' : ' 전의 기록 ' + j.best + '점이 더 좋아 그대로 둡니다.') + (j.left > 0 && j.score < 100 ? ' 한 번 더 도전할 수 있습니다.' : '');
      label(); btn.focus();
    }).catch(function () { state = 'play'; msg.textContent = '기록을 보내지 못했습니다. 다시 보내는 중…'; setTimeout(function () { finish(payload, practice, false, lost); }, 1500); });
  }
  function note(s) { msg.textContent = s; }

  /* 작은 그림들 */
  function robot(x, y, s, dir) { var P = Math.max(1, Math.floor(s / 16)), o = Math.round((s - 16 * P) / 2); SfpcChar.draw(g, C.me, Math.round(x) + o, Math.round(y) + o, P, dir || 1, tk); }
  function bossAt(x, y, P) { var bob = still || down ? 0 : Math.round(Math.sin(tk / 18) * 3); SfpcBoss.draw(g, C.kind, x, y + bob + (down ? P : 0), P, tk, { hit: hit, down: down }); }
  function parse(rows) {
    var o = { rows: rows, h: rows.length, w: rows[0].length, wall: {}, find: {}, at: {} };
    rows.forEach(function (row, r) { for (var c = 0; c < row.length; c++) { var ch = row.charAt(c); if (ch === '#') o.wall[r + ',' + c] = 1; else if (ch !== ' ') { (o.find[ch] = o.find[ch] || []).push([r, c]); o.at[r + ',' + c] = ch; } } });
    return o;
  }
  var DIR = { ArrowUp: ['U', -1, 0], ArrowDown: ['D', 1, 0], ArrowLeft: ['L', 0, -1], ArrowRight: ['R', 0, 1], w: ['U', -1, 0], s: ['D', 1, 0], a: ['L', 0, -1], d: ['R', 0, 1] };
  function dirOf(e) { return DIR[e.key] || DIR[String(e.key).toLowerCase()] || null; }
  /* 튀는 조각들 (타격감) */
  var parts = [];
  function burst(x, y, n, col, pow) { if (still) return; for (var i = 0; i < n && parts.length < 160; i++) { var a = Math.random() * Math.PI * 2, v = (0.4 + Math.random()) * (pow || 240); parts.push({ x: x, y: y, vx: Math.cos(a) * v, vy: Math.sin(a) * v - 120, l: 1, c: col, s: 4 + Math.floor(Math.random() * 5) }); } }
  function drawParts(dt) { parts = parts.filter(function (p) { p.x += p.vx * dt; p.y += p.vy * dt; p.vy += 900 * dt; p.l -= dt * 2.2; if (p.l <= 0) return false; g.globalAlpha = Math.min(1, p.l * 1.5); g.fillStyle = p.c; g.fillRect(Math.round(p.x), Math.round(p.y), p.s, p.s); g.globalAlpha = 1; return true; }); }

  /* ── 로봇 미로 — 열쇠 셋을 모두 줍고 문으로. < > ^ v 는 그 방향으로만 지나간다 ── */
  var ARROW = { '<': 'L', '>': 'R', '^': 'U', 'v': 'D' };
  var Maze = {
    timed: false, m: null, pos: null, got: {}, n: 0, moves: '', bump: 0, face: 1,
    load: function (d) { this.m = parse(d.grid); this.pos = this.m.find.S[0].slice(); this.got = {}; this.n = 0; this.moves = ''; this.need = (this.m.find.K || []).length; },
    begin: function (d) { this.load(d); this.min = d.min || 0; note('열쇠 ' + this.need + '개를 모두 줍고 문으로 가세요. 어느 열쇠부터 주울지가 중요합니다.'); },
    status: function () { return '걸음 ' + this.moves.length + ' · 열쇠 ' + this.n + ' / ' + this.need; },
    key_: function (e) {
      var d = dirOf(e); if (!d) return false;
      var r = this.pos[0] + d[1], c = this.pos[1] + d[2], k = r + ',' + c, ch = this.m.at[k];
      if (d[2]) this.face = d[2];
      if (this.m.wall[k]) { this.bump = 1; sfx('bump'); return true; }
      if (ARROW[ch] && ARROW[ch] !== d[0]) { this.bump = 1; sfx('gate'); note('이 문은 화살표 방향으로만 지나갈 수 있습니다.'); return true; }
      this.pos = [r, c]; this.moves += d[0]; sfx('step');
      if (ch === 'K' && !this.got[k]) { this.got[k] = 1; this.n++; hit = 1; sfx('pick'); note(this.n >= this.need ? '열쇠를 모두 주웠습니다! 이제 문으로 가세요.' : '열쇠 ' + this.n + '개째! ' + (this.need - this.n) + '개 남았습니다.'); }
      if (ch === 'D') {
        if (this.n >= this.need) { finish({ moves: this.moves }, this.moves.length + '걸음에 도착했습니다. 가장 짧은 길은 ' + this.min + '걸음입니다.'); return true; }
        note('문이 잠겨 있습니다. 열쇠 ' + (this.need - this.n) + '개를 더 주우세요.');
      }
      label(); return true;
    },
    draw: function () {
      var m = this.m; if (!m) return;
      var S = Math.floor(Math.min(690 / m.w, 444 / m.h)), ox = Math.round((W - m.w * S) / 2), oy = Math.round((H - m.h * S) / 2), p = S / 10, self = this, open = this.n >= this.need;
      box(ox - 6, oy - 6, m.w * S + 12, m.h * S + 12, '#120A26', '#3C3489');
      for (var r = 0; r < m.h; r++) for (var c = 0; c < m.w; c++) {
        var x = ox + c * S, y = oy + r * S, ch = m.at[r + ',' + c];
        if (m.wall[r + ',' + c]) { g.fillStyle = '#3C3489'; g.fillRect(x, y, S, S); g.fillStyle = '#534AB7'; g.fillRect(x + 3, y + 3, S - 6, 4); }
        else if (ARROW[ch]) {                                      /* 한쪽 통행 문 */
          g.fillStyle = '#0C3B4A'; g.fillRect(x + 1, y + 1, S - 2, S - 2);
          var blink = still ? 0 : Math.floor(tk / 14) % 3;
          for (var q = 0; q < 3; q++) {
            g.fillStyle = q === blink ? '#9FE8FF' : '#2E9CB8';
            var o = (q - 1) * 3 * p, cx = x + S / 2, cy = y + S / 2;
            if (ch === '<' || ch === '>') { var sx = ch === '>' ? 1 : -1; g.fillRect(cx + sx * o - p * .5, cy - 2.4 * p, p, 4.8 * p); g.fillRect(cx + sx * (o + p) - p * .5, cy - 1.4 * p, p, 2.8 * p); }
            else { var sy = ch === 'v' ? 1 : -1; g.fillRect(cx - 2.4 * p, cy + sy * o - p * .5, 4.8 * p, p); g.fillRect(cx - 1.4 * p, cy + sy * (o + p) - p * .5, 2.8 * p, p); }
          }
        }
      }
      (m.find.K || []).forEach(function (K) {                      /* 열쇠 */
        if (self.got[K[0] + ',' + K[1]]) return;
        var kx = ox + K[1] * S, ky = oy + K[0] * S + (still ? 0 : Math.round(Math.sin(tk / 12 + K[1]) * 2));
        g.fillStyle = '#FAC775'; g.fillRect(kx + 2 * p, ky + 3 * p, 3 * p, 3 * p); g.fillRect(kx + 5 * p, ky + 4 * p, 3.5 * p, p); g.fillRect(kx + 6.5 * p, ky + 5 * p, p, p * 1.5); g.fillRect(kx + 8 * p, ky + 5 * p, p * .7, p);
        g.fillStyle = '#120A26'; g.fillRect(kx + 3 * p, ky + 4 * p, p, p);
      });
      var D = m.find.D[0], dx = ox + D[1] * S, dy = oy + D[0] * S;   /* 문 — 열쇠를 다 모으면 초록 */
      g.fillStyle = open ? '#0F6E56' : '#712B13'; g.fillRect(dx + p, dy + p, S - 2 * p, S - p);
      g.fillStyle = open ? '#5DCAA5' : '#D85A30'; g.fillRect(dx + 2 * p, dy + 2 * p, S - 4 * p, S - 2 * p);
      g.fillStyle = '#120A26'; g.fillRect(dx + 6.5 * p, dy + 5 * p, p, p * 1.5);
      var bx = this.bump > 0 ? Math.round(Math.sin(tk * 2) * 2) : 0; this.bump = Math.max(0, this.bump - .2);
      robot(ox + this.pos[1] * S + bx, oy + this.pos[0] * S, S, this.face);
      text('걸음', 82, 50, 14, '#AFA9EC'); text(String(this.moves.length), 82, 100, 44, '#fff');
      text('열쇠 ' + this.n + ' / ' + this.need, 82, 140, 14, open ? '#5DCAA5' : '#FAC775');
      bossAt(884, 30, 5);
    }
  };

  /* ── 상자 밀기 ── */
  var Box = {
    timed: false, m: null, st: null, hist: [], log: '', n: 0, face: 1, deadSaid: false,
    load: function (d) {
      this.m = parse(d.grid); this.goal = {}; var self = this; (this.m.find['.'] || []).forEach(function (p) { self.goal[p[0] + ',' + p[1]] = 1; });
      this.start = { p: this.m.find['@'][0].slice(), b: this.m.find['$'].map(function (p) { return p[0] + ',' + p[1]; }) };
      this.st = { p: this.start.p.slice(), b: this.start.b.slice() }; this.hist = []; this.log = ''; this.n = 0; this.deadSaid = false;
    },
    begin: function (d) { this.load(d); this.min = d.min || 0; note('상자를 모두 노란 자리에 넣으세요.'); },
    status: function () { return '움직인 횟수 ' + this.n; },
    solved: function () { for (var k in this.goal) if (this.st.b.indexOf(k) < 0) return false; return true; },
    /* 더는 움직일 수 없는 상자 — 구석에 끼었거나, 놓을 자리가 없는 벽 줄에 붙은 상자 */
    stuck: function (key) {
      if (this.goal[key]) return false;
      var m = this.m, q = key.split(','), r = +q[0], c = +q[1], w = function (rr, cc) { return !!m.wall[rr + ',' + cc]; }, self = this;
      var U = w(r - 1, c), D = w(r + 1, c), L = w(r, c - 1), R = w(r, c + 1);
      if ((U || D) && (L || R)) return true;
      function line(dr, dc, sr, sc) {                              /* (sr,sc) 쪽이 벽인 줄을 따라가 본다: 줄 끝까지 벽이 이어지고 놓을 자리가 없으면 갇힌 것 */
        for (var sgn = -1; sgn <= 1; sgn += 2) for (var k = 0; ; k++) {
          var rr = r + dr * k * sgn, cc = c + dc * k * sgn;
          if (w(rr, cc)) break;
          if (!w(rr + sr, cc + sc) || self.goal[rr + ',' + cc]) return false;
        }
        return true;
      }
      return (U && line(0, 1, -1, 0)) || (D && line(0, 1, 1, 0)) || (L && line(1, 0, 0, -1)) || (R && line(1, 0, 0, 1));
    },
    anyStuck: function () { for (var i = 0; i < this.st.b.length; i++) if (this.stuck(this.st.b[i])) return true; return false; },
    key_: function (e) {
      var k = String(e.key).toLowerCase();
      if (k === 'z' || e.key === 'Backspace') { if (this.hist.length) { this.st = this.hist.pop(); this.log += 'Z'; sfx('undo'); note('한 걸음 물렀습니다. 움직인 횟수는 줄지 않습니다.'); } return true; }
      if (k === 'x') { if (this.log !== '') { this.st = { p: this.start.p.slice(), b: this.start.b.slice() }; this.hist = []; this.log += 'X'; sfx('undo'); note('처음 모습으로 되돌렸습니다. 움직인 횟수는 줄지 않습니다.'); } return true; }
      var d = DIR[e.key] || null; if (!d) return false;           /* 상자 밀기에서는 방향키만 (Z · X 를 쓰므로) */
      var r = this.st.p[0] + d[1], c = this.st.p[1] + d[2]; if (d[2]) this.face = d[2];
      if (this.m.wall[r + ',' + c]) { sfx('bump'); return true; }
      var b = this.st.b.slice(), i = b.indexOf(r + ',' + c), pushed = false;
      if (i >= 0) { var r2 = r + d[1], c2 = c + d[2]; if (this.m.wall[r2 + ',' + c2] || b.indexOf(r2 + ',' + c2) >= 0) { sfx('bump'); return true; } b[i] = r2 + ',' + c2; hit = .6; pushed = true; }
      this.hist.push(this.st); this.st = { p: [r, c], b: b }; this.log += d[0]; this.n++;
      sfx(pushed ? (this.goal[b[i]] ? 'put' : 'push') : 'step');
      if (this.solved()) { finish({ moves: this.log }, this.n + '번 움직여 다 넣었습니다. 가장 적게는 ' + this.min + '번입니다.'); return true; }
      if (pushed && this.stuck(b[i])) note('빨간 상자는 더 움직일 수 없습니다. 무르기(Z)나 처음부터(X)로 되돌리세요.');
      label(); return true;
    },
    draw: function () {
      var m = this.m; if (!m) return;
      var S = Math.floor(Math.min(560 / m.w, 420 / m.h)), ox = Math.round((W - m.w * S) / 2), oy = Math.round((H - m.h * S) / 2), p = S / 10, self = this;
      box(ox - 6, oy - 6, m.w * S + 12, m.h * S + 12, '#120A26', '#3C3489');
      for (var r = 0; r < m.h; r++) for (var c = 0; c < m.w; c++) {
        var x = ox + c * S, y = oy + r * S;
        if (m.wall[r + ',' + c]) { g.fillStyle = '#3C3489'; g.fillRect(x, y, S, S); g.fillStyle = '#534AB7'; g.fillRect(x + 3, y + 3, S - 6, 5); }
        else if (this.goal[r + ',' + c]) { g.fillStyle = '#3A2A08'; g.fillRect(x + 2 * p, y + 2 * p, S - 4 * p, S - 4 * p); g.strokeStyle = '#FAC775'; g.lineWidth = 2; g.setLineDash([6, 5]); g.strokeRect(x + 2 * p, y + 2 * p, S - 4 * p, S - 4 * p); g.setLineDash([]); }
      }
      var anyDead = false;
      this.st.b.forEach(function (k) {
        var q = k.split(','), x = ox + q[1] * S, y = oy + q[0] * S, on = self.goal[k], dead = state !== 'idle' && self.stuck(k); if (dead) anyDead = true;
        var c1 = on ? '#0F6E56' : (dead ? '#791F1F' : '#854F0B'), c2 = on ? '#5DCAA5' : (dead ? (Math.floor(tk / 16) % 2 && !still ? '#F09595' : '#E24B4A') : '#EF9F27');
        g.fillStyle = c1; g.fillRect(x + p, y + p, S - 2 * p, S - 2 * p);
        g.fillStyle = c2; g.fillRect(x + 2 * p, y + 2 * p, S - 4 * p, S - 4 * p);
        g.fillStyle = c1; g.fillRect(x + 2 * p, y + S / 2 - p / 2, S - 4 * p, p); g.fillRect(x + S / 2 - p / 2, y + 2 * p, p, S - 4 * p);
      });
      robot(ox + this.st.p[1] * S, oy + this.st.p[0] * S, S, this.face);
      text('움직인 횟수', 100, 60, 14, '#AFA9EC'); text(String(this.n), 100, 110, 44, '#fff');
      var left = 0; for (var k in this.goal) if (this.st.b.indexOf(k) < 0) left++;
      text('남은 상자 ' + left, 100, 150, 13, left ? '#FAC775' : '#5DCAA5');
      if (anyDead) { text('상자가 끼었습니다', 100, 200, 13, '#F09595'); text('Z 무르기', 100, 224, 13, '#F09595'); text('X 처음부터', 100, 246, 13, '#F09595'); }
      bossAt(858, 40, 6);
    }
  };

  /* ── 단어 타자 — 치고 Enter. 맞으면 +1 · 콤보, 틀린 채 Enter 면 -1. 콤보 5마다 덤 +1 ── */
  var Type = {
    timed: true, words: [], i: 0, buf: '', seq: '', ok: 0, bad: 0, bonus: 0, combo: 0, best: 0, pts: 0, t0: 0, sec: 30, full: 25, every: 5,
    shake: 0, red: 0, green: 0, cpop: 0, floats: [],
    begin: function (d) { this.words = d.words; this.sec = d.sec; this.full = d.full; this.every = d.every || 5; this.i = 0; this.buf = ''; this.seq = ''; this.ok = this.bad = this.bonus = this.combo = this.best = this.pts = 0; this.floats = []; this.left = d.sec; },
    go: function (now) { this.t0 = now; },
    status: function () { return this.pts + '점 · 콤보 ' + this.combo; },
    partial: function () { return { r: this.seq }; },
    word: function () { return this.words.length ? this.words[this.i % this.words.length] : ''; },
    charX: function (w, k) { g.font = '700 80px Galmuri11, monospace'; var total = g.measureText(w).width; return 500 - total / 2 + g.measureText(w.slice(0, k)).width + g.measureText(w.charAt(k) || 'm').width / 2; },
    key_: function (e) {
      var w = this.word();
      if (e.key === 'Enter') {
        if (this.buf === '') return true;
        if (this.buf === w) {
          this.ok++; this.combo++; this.best = Math.max(this.best, this.combo); this.seq += '1'; this.green = 1; this.shake = 1; hit = 1; this.cpop = 1;
          sfx('ok', this.combo); burst(760, 330, 16, '#FAC775', 320); this.floats.push({ t: '+1', x: 400, y: 330, l: 1, c: '#5DCAA5' });
          if (this.combo % this.every === 0) { this.bonus++; sfx('combo'); whiteFlash(); burst(500, 360, 22, '#5DCAA5', 380); this.floats.push({ t: '콤보 덤 +1', x: 500, y: 306, l: 1.4, c: '#FAC775' }); }
        } else {
          this.bad++; this.combo = 0; this.seq += '0'; this.red = 1; this.shake = 1; sfx('bad'); this.floats.push({ t: '오타 -1', x: 400, y: 330, l: 1.2, c: '#F09595' });
        }
        this.pts = Math.max(0, this.ok - this.bad + this.bonus); if (this.pts >= this.full) down = true;
        this.i++; this.buf = ''; label(); return true;
      }
      if (e.key === 'Backspace') { this.buf = this.buf.slice(0, -1); sfx('step'); return true; }
      var ch = /^Key[A-Z]$/.test(e.code || '') ? e.code.charAt(3).toLowerCase() : (String(e.key).length === 1 ? String(e.key).toLowerCase() : '');   /* 한글 상태여도 자판 자리로 읽는다 */
      if (!/^[a-z]$/.test(ch)) return false;
      if (this.buf.length >= w.length + 4) return true;
      var k = this.buf.length, right = ch === w.charAt(k) && this.buf === w.slice(0, k); this.buf += ch;
      this.shake = Math.max(this.shake, .55); hit = Math.max(hit, .7);
      if (right) { sfx('key', this.combo); burst(this.charX(w, k), 96, 7, '#FAC775', 260); burst(700 + Math.random() * 120, 330 + Math.random() * 60, 4, '#fff', 200); }
      else { sfx('miss'); this.red = Math.max(this.red, .5); burst(this.charX(w, Math.min(k, w.length - 1)), 96, 5, '#E24B4A', 200); }
      return true;
    },
    tick: function (now) {
      this.left = Math.max(0, this.sec - (now - this.t0) / 1000);
      if (this.left <= 0) finish({ r: this.seq }, this.pts + '점 (맞음 ' + this.ok + ' · 오타 ' + this.bad + ' · 콤보 덤 ' + this.bonus + ' · 가장 긴 콤보 ' + this.best + '). ' + this.full + '점이면 100점입니다.');
    },
    draw: function (now, dt) {
      var playing = state === 'play' || state === 'sending', w = playing ? this.word() : '', nx = playing && this.words.length ? this.words[(this.i + 1) % this.words.length] : '';
      var amp = still ? 0 : this.shake * 9, sx = Math.round((Math.random() - .5) * 2 * amp), sy = Math.round((Math.random() - .5) * 2 * amp);
      this.shake = Math.max(0, this.shake - dt * 6); this.red = Math.max(0, this.red - dt * 3); this.green = Math.max(0, this.green - dt * 3); this.cpop = Math.max(0, this.cpop - dt * 4);
      g.save(); g.translate(sx, sy);
      box(120, 14, 760, 122, this.red > 0 ? '#2A0D12' : '#120A26', this.red > 0 ? '#E24B4A' : (this.green > 0 ? '#5DCAA5' : '#7F77DD'));
      if (w) {
        g.font = '700 80px Galmuri11, monospace'; g.textAlign = 'left';
        var total = g.measureText(w).width, x = 500 - total / 2;
        for (var k = 0; k < w.length; k++) {
          var c = w.charAt(k), cw = g.measureText(c).width, typed = k < this.buf.length;
          g.fillStyle = typed ? (this.buf.charAt(k) === c ? '#5DCAA5' : '#E24B4A') : (k === this.buf.length ? '#fff' : '#8F88C9'); g.fillText(c, x, 104);
          if (k === this.buf.length) { g.fillStyle = '#FAC775'; g.fillRect(x, 116, cw, 6); }
          x += cw;
        }
        /* 내가 친 글 */
        box(280, 148, 440, 54, '#1D1238', this.buf !== '' && this.buf !== w.slice(0, this.buf.length) ? '#E24B4A' : (this.buf === w ? '#5DCAA5' : '#3C3489'));
        g.font = '700 34px Galmuri11, monospace'; var bw = g.measureText(this.buf).width, bx = 500 - bw / 2;
        for (var q = 0; q < this.buf.length; q++) { var bc = this.buf.charAt(q); g.fillStyle = bc === w.charAt(q) ? '#fff' : '#F09595'; g.fillText(bc, bx, 187); bx += g.measureText(bc).width; }
        if (Math.floor(tk / 18) % 2 || still) { g.fillStyle = '#FAC775'; g.fillRect(bx + 2, 160, 4, 30); }
        text(this.buf === w ? 'Enter ↵ 로 공격!' : (this.buf === '' ? '낱말을 치고 Enter' : (this.buf !== w.slice(0, this.buf.length) ? '오타! ← 지우개로 고치세요' : '')), 500, 224, 14, this.buf === w ? '#5DCAA5' : (this.buf !== '' && this.buf !== w.slice(0, this.buf.length) ? '#F09595' : '#6E66A8'));
        text('다음: ' + nx, 870, 190, 14, '#6E66A8', 'right');
      } else text(state === 'count' ? '' : '낱말이 여기에 나옵니다 — 치고 Enter', 500, 88, 24, '#6E66A8');
      var left = playing ? (this.left === undefined ? this.sec : this.left) : this.sec;
      g.fillStyle = '#2A2150'; g.fillRect(120, 238, 760, 12); g.fillStyle = left < 5 ? '#E24B4A' : '#5DCAA5'; g.fillRect(120, 238, 760 * (left / this.sec), 12);
      text(left.toFixed(1) + '초', 120, 272, 14, '#AFA9EC', 'left');
      text('맞음 ' + this.ok + ' · 오타 ' + this.bad + ' · 덤 ' + this.bonus, 880, 272, 14, '#AFA9EC', 'right');
      g.fillStyle = '#26215C'; g.fillRect(0, 452, W, 4);
      robot(190 + Math.round(hit * 46), 312, 128, 1);
      /* 보스와 체력 */
      var hp = Math.max(0, 1 - this.pts / this.full); g.fillStyle = '#2A2150'; g.fillRect(660, 288, 220, 10); g.fillStyle = '#E24B4A'; g.fillRect(660, 288, 220 * hp, 10);
      bossAt(690 + (hit > .3 && !still ? Math.round((Math.random() - .5) * 10) : 0), 304, 10);
      /* 점수와 콤보 */
      text(String(this.pts), 500, 372, 56, '#fff'); text('점', 500, 394, 13, '#AFA9EC');
      if (this.combo >= 2) { var cs = 30 + Math.round(this.cpop * 16) + Math.min(14, this.combo); text(this.combo + ' COMBO', 500, 440, cs, this.combo >= this.every ? '#FAC775' : '#5DCAA5'); }
      this.floats = this.floats.filter(function (f) { g.globalAlpha = Math.min(1, f.l); text(f.t, f.x, f.y - (1.4 - f.l) * 26, 22, f.c); g.globalAlpha = 1; f.l -= dt * 1.6; return f.l > 0; });
      drawParts(dt);
      g.restore();
      if (this.red > 0 && !still) { g.fillStyle = 'rgba(226,75,74,' + (this.red * .16) + ')'; g.fillRect(0, 0, W, H); }
    }
  };

  /* ── 리듬 게임 — D F J K. 정확 2점 · 좋음 1점 · 헛누름 -1점. 콤보 5마다 덤 +1 ── */
  var LANE_KEY = { KeyD: 0, KeyF: 1, KeyJ: 2, KeyK: 3, d: 0, f: 1, j: 2, k: 3 }, LANE_COL = ['#5DCAA5', '#FAC775', '#FAC775', '#5DCAA5'], LANE_NAME = ['D', 'F', 'J', 'K'];
  var TONES = [[60, 64, 67, 72], [57, 60, 64, 69], [53, 57, 60, 65], [55, 59, 62, 67]];   /* 마디의 화음에 맞는 음 (도 · 라단조 · 파 · 솔) */
  var Rhythm = {
    timed: true, ownMusic: true, PERF: 80, GOOD: 160, FALL: 1300, notes: [], seq: '', p: 0, gd: 0, ms_: 0, x: 0, combo: 0, best: 0, bonus: 0, pts: 0, t0: 0, total: 38000, bpm: 120, every: 5,
    press: [0, 0, 0, 0], glow: [0, 0, 0, 0], judge: null, cpop: 0, floats: [],
    begin: function (d) {
      this.notes = d.notes.map(function (n) { return { t: n[0], lane: n[1], r: '' }; }); this.total = d.ms; this.bpm = d.bpm; this.bars = d.bars; this.lead = d.lead; this.max = d.max; this.need = d.need; this.every = d.every || 5;
      this.seq = ''; this.p = this.gd = this.ms_ = this.x = this.combo = this.best = this.bonus = this.pts = 0; this.judge = null; this.floats = []; this.now = -3000;
    },
    go: function () { this.t0 = SND.beat(this.bpm, this.bars, this.lead); this.first = this.notes.length ? this.notes[0].t : 0; },
    /* 곡이 시작된 뒤 흐른 시간 — 소리 시계(귀에 들리는 때)를 따른다. 소리를 쓸 수 없으면 화면 시계 */
    clock: function (now) { var c = SND.beatClock ? SND.beatClock(now) : null; return c === null ? now - this.t0 : c; },
    status: function () { return this.pts + '점 · 콤보 ' + this.combo; },
    partial: function () { return { r: this.seq }; },
    add: function (ch, lane) {
      this.seq += ch;
      if (ch === 'P' || ch === 'G') {
        if (ch === 'P') this.p++; else this.gd++;
        this.combo++; this.best = Math.max(this.best, this.combo); this.cpop = 1; hit = Math.max(hit, ch === 'P' ? 1 : .6);
        if (this.combo % this.every === 0) { this.bonus++; sfx('combo'); this.floats.push({ t: '콤보 덤 +1', x: 500, y: 150, l: 1.3, c: '#FAC775' }); }
      } else { if (ch === 'M') this.ms_++; else this.x++; this.combo = 0; }
      this.pts = Math.max(0, 2 * this.p + this.gd + this.bonus - this.x);
      this.judge = { t: ch === 'P' ? '정확!' : (ch === 'G' ? '좋음' : (ch === 'M' ? '놓침' : '헛누름 -1')), c: ch === 'P' ? '#FAC775' : (ch === 'G' ? '#5DCAA5' : '#F09595'), l: 1, lane: lane };
      if (this.pts >= this.need) down = true;
      label();
    },
    key_: function (e) {
      var lane = LANE_KEY[e.code] !== undefined ? LANE_KEY[e.code] : LANE_KEY[String(e.key).toLowerCase()];
      if (lane === undefined) return false;
      if (e.repeat) return true;
      this.press[lane] = 1; this.glow[lane] = 1;
      var pn = performance.now(), at = typeof e.timeStamp === 'number' && e.timeStamp > 0 && pn - e.timeStamp >= 0 && pn - e.timeStamp < 120 ? e.timeStamp : pn;   /* 글쇠가 눌린 바로 그때 */
      var t = this.clock(at), best = null, bd = 1e9;
      SND.note(TONES[Math.max(0, Math.floor(t / (240000 / this.bpm))) % 4][lane], 0.18);        /* 누르는 순간 늘 소리가 난다 */
      for (var i = 0; i < this.notes.length; i++) { var n = this.notes[i]; if (n.r !== '' || n.lane !== lane) continue; var d = Math.abs(n.t - t); if (d < bd) { bd = d; best = n; } if (n.t - t > this.GOOD) break; }
      if (best && bd <= this.GOOD) {
        best.r = bd <= this.PERF ? 'P' : 'G'; this.add(best.r, lane);
        if (best.r === 'P') sfx('perfect');
        burst(320 + lane * 90 + 45, 388, best.r === 'P' ? 12 : 6, LANE_COL[lane], 280);
      } else if (t >= this.first - this.GOOD) { this.add('X', lane); sfx('empty'); }        /* 첫 노트가 오기 전에는 눌러도 감점하지 않는다 */
      return true;
    },
    keyup_: function (e) { var lane = LANE_KEY[e.code] !== undefined ? LANE_KEY[e.code] : LANE_KEY[String(e.key).toLowerCase()]; if (lane !== undefined) this.press[lane] = 0; },
    tick: function (now) {
      var t = this.clock(now); this.now = t;
      for (var i = 0; i < this.notes.length; i++) { var n = this.notes[i]; if (n.r === '' && t - n.t > this.GOOD) { n.r = 'M'; this.add('M', n.lane); } if (n.t - t > this.GOOD) break; }
      if (t >= this.total) { SND.beatStop(); finish({ r: this.seq }, this.pts + '점 (정확 ' + this.p + ' · 좋음 ' + this.gd + ' · 놓침 ' + this.ms_ + ' · 헛누름 ' + this.x + ' · 가장 긴 콤보 ' + this.best + '). ' + this.need + '점이면 100점입니다.'); }
    },
    draw: function (now, dt) {
      var LW = 90, ox = 320, top = 8, jy = 392, self = this, playing = state === 'play' || state === 'sending', t = playing ? this.now : -1e9, L;
      box(ox - 6, top - 6, LW * 4 + 12, H - 4, '#120A26', '#3C3489');
      for (L = 0; L < 4; L++) {
        this.glow[L] = Math.max(this.press[L] ? .55 : 0, this.glow[L] - dt * 5);
        if (this.glow[L] > 0) { var gr = g.createLinearGradient(0, jy - 260, 0, jy); gr.addColorStop(0, 'rgba(255,255,255,0)'); gr.addColorStop(1, L === 0 || L === 3 ? 'rgba(93,202,165,' + (this.glow[L] * .5) + ')' : 'rgba(250,199,117,' + (this.glow[L] * .5) + ')'); g.fillStyle = gr; g.fillRect(ox + L * LW, jy - 260, LW, 260); }
        if (L) { g.fillStyle = '#1D1238'; g.fillRect(ox + L * LW - 1, top, 2, jy - top + 60); }
      }
      /* 박자선 */
      if (playing) { var beatMs = 60000 / this.bpm; for (var b = Math.ceil(t / beatMs); b * beatMs < t + this.FALL; b++) { var by = jy - (b * beatMs - t) / this.FALL * (jy - top); if (by > top) { g.fillStyle = b % 4 === 0 ? '#3C3489' : '#221748'; g.fillRect(ox, Math.round(by), LW * 4, b % 4 === 0 ? 2 : 1); } } }
      g.fillStyle = '#fff'; g.fillRect(ox, jy - 2, LW * 4, 4); g.fillStyle = 'rgba(255,255,255,.12)'; g.fillRect(ox, jy - 14, LW * 4, 28);
      if (playing) this.notes.forEach(function (n) {
        if (n.r === 'P' || n.r === 'G') return;
        var y = jy - (n.t - t) / self.FALL * (jy - top); if (y < top - 20 || y > jy + 70) return;
        g.globalAlpha = n.r === 'M' ? .3 : 1; g.fillStyle = LANE_COL[n.lane]; g.fillRect(ox + n.lane * LW + 6, Math.round(y) - 10, LW - 12, 20);
        g.fillStyle = 'rgba(255,255,255,.45)'; g.fillRect(ox + n.lane * LW + 6, Math.round(y) - 10, LW - 12, 5); g.globalAlpha = 1;
      });
      for (L = 0; L < 4; L++) {                                    /* 글쇠 */
        var kx = ox + L * LW + 8, ky = jy + 18 + (this.press[L] ? 4 : 0);
        g.fillStyle = this.press[L] ? LANE_COL[L] : '#2A2150'; g.fillRect(kx, ky, LW - 16, 40); g.fillStyle = this.press[L] ? '#120A26' : '#CECBF6';
        g.font = '700 24px Galmuri11, monospace'; g.textAlign = 'center'; g.fillText(LANE_NAME[L], ox + L * LW + LW / 2, ky + 29);
      }
      if (this.judge) { g.globalAlpha = Math.min(1, this.judge.l * 1.6); text(this.judge.t, 500, 330 - (1 - this.judge.l) * 14, 30, this.judge.c); g.globalAlpha = 1; this.judge.l -= dt * 2; if (this.judge.l <= 0) this.judge = null; }
      this.cpop = Math.max(0, this.cpop - dt * 5);
      if (this.combo >= 2) { g.globalAlpha = .9; text(String(this.combo), 500, 210, 76 + Math.round(this.cpop * 18), this.combo >= this.every ? '#FAC775' : '#fff'); text('COMBO', 500, 240, 18, '#AFA9EC'); g.globalAlpha = 1; }
      this.floats = this.floats.filter(function (f) { g.globalAlpha = Math.min(1, f.l); text(f.t, f.x, f.y - (1.3 - f.l) * 24, 20, f.c); g.globalAlpha = 1; f.l -= dt * 1.5; return f.l > 0; });
      drawParts(dt);
      text('점수', 150, 50, 14, '#AFA9EC'); text(String(this.pts), 150, 104, 50, '#fff'); text(this.need ? this.need + '점이면 100점' : '', 150, 130, 12, '#6E66A8');
      text('정확 ' + this.p, 150, 172, 15, '#FAC775'); text('좋음 ' + this.gd, 150, 196, 15, '#5DCAA5'); text('놓침 ' + this.ms_, 150, 220, 15, '#F09595'); text('헛누름 ' + this.x, 150, 244, 15, '#F09595');
      var left = playing ? Math.max(0, (this.total - t) / 1000) : this.total / 1000;
      g.fillStyle = '#2A2150'; g.fillRect(70, 262, 160, 8); g.fillStyle = '#5DCAA5'; g.fillRect(70, 262, 160 * Math.min(1, left / (this.total / 1000)), 8);
      robot(100 + Math.round(hit * 14), 310, 112, 1);
      var hp = this.need ? Math.max(0, 1 - this.pts / this.need) : 1; g.fillStyle = '#2A2150'; g.fillRect(760, 250, 190, 10); g.fillStyle = '#E24B4A'; g.fillRect(760, 250, 190 * hp, 10);
      bossAt(776, 272, 10);
      if (!playing && state !== 'count') text('D · F · J · K', 500, 180, 34, '#6E66A8');
    }
  };

  /* ── 값 받기 — 칸 없이 부드럽게. 누르고 있을수록 빨라지고, 떼면 미끄러지다 멈춘다 ── */
  var COL = { 1: '#85B7EB', 2: '#5DCAA5', 3: '#FAC775', 4: '#F0997B', 5: '#ED93B1' };
  var Catch = {
    timed: true, FALL: 1.7, FX: 140, FW: 720, HALF: 30, REACH: 46, ACC: 2600, V0: 520, V1: 940, RAMP: 0.6, DRAG: 7,
    items: [], x: 500, v: 0, hold: 0, L: 0, R: 0, got: [0, 0, 0, 0, 0, 0], bombs: 0, sum: 0, lives: 3, sec: 30, t0: 0, flash: 0, pops: [], face: 1,
    lo: function () { return this.FX + this.HALF; }, hi: function () { return this.FX + this.FW - this.HALF; },
    begin: function (d) {
      this.sec = d.sec; this.lives = d.lives; this.max = d.lives; this.needSum = d.need; this.all = d.each * 15; this.x = this.FX + this.FW / 2; this.v = 0; this.hold = 0; this.L = this.R = 0;
      this.got = [0, 0, 0, 0, 0, 0]; this.bombs = 0; this.sum = 0; this.pops = []; this.left = d.sec;
      /* 떨어질 것들 — 숫자마다 each 개, 폭탄 bombs 개. 순서 · 자리 · 때만 무작위다 */
      var bag = [], v, i; for (v = 1; v <= 5; v++) for (i = 0; i < d.each; i++) bag.push(v); for (i = 0; i < d.bombs; i++) bag.push(0);
      for (i = bag.length - 1; i > 0; i--) { var j = Math.floor(Math.random() * (i + 1)), t = bag[i]; bag[i] = bag[j]; bag[j] = t; }
      var waves = [], k = 0; while (k < bag.length) { var sz = Math.min(bag.length - k, 1 + Math.floor(Math.random() * 3)); waves.push(bag.slice(k, k + sz)); k += sz; }
      var span = d.sec - this.FALL - 0.8, self = this, lo = this.FX + 34, wid = this.FW - 68; this.items = [];
      waves.forEach(function (wv, wi) {
        var at = 0.4 + span * wi / Math.max(1, waves.length - 1), xs = [];
        while (xs.length < wv.length) { var X = lo + Math.random() * wid, okX = true; for (var q = 0; q < xs.length; q++) if (Math.abs(xs[q] - X) < 96) okX = false; if (okX) xs.push(X); }
        wv.forEach(function (val, q) { self.items.push({ v: val, x: xs[q], at: at + Math.random() * 0.18, done: false }); });
      });
    },
    go: function (now) { this.t0 = now; },
    status: function () { return '받은 값 ' + this.sum; },
    partial: function () { return this.result(); },
    result: function () { return { c1: this.got[1], c2: this.got[2], c3: this.got[3], c4: this.got[4], c5: this.got[5], bombs: this.bombs }; },
    key_: function (e) { var d = dirOf(e); if (!d || !d[2]) return !!d; if (d[2] < 0) this.L = 1; else this.R = 1; return true; },
    keyup_: function (e) { var d = dirOf(e); if (!d || !d[2]) return; if (d[2] < 0) this.L = 0; else this.R = 0; },
    move: function (dt) {
      var dir = this.R - this.L;
      if (dir) {
        this.hold += dt; this.face = dir;
        var cap = this.V0 + (this.V1 - this.V0) * Math.min(1, this.hold / this.RAMP);          /* 누르고 있을수록 빨라진다 */
        this.v += dir * this.ACC * (this.v * dir < 0 ? 2.2 : 1) * dt;                        /* 방향을 바꿀 때는 더 세게 */
        if (Math.abs(this.v) > cap) this.v = cap * (this.v < 0 ? -1 : 1);
      } else { this.hold = 0; this.v *= Math.exp(-this.DRAG * dt); if (Math.abs(this.v) < 6) this.v = 0; }   /* 떼면 미끄러지다 멈춘다 */
      this.x += this.v * dt;
      if (this.x < this.lo()) { this.x = this.lo(); if (this.v < 0) this.v = 0; }                 /* 화면 밖으로는 나가지 않는다 */
      if (this.x > this.hi()) { this.x = this.hi(); if (this.v > 0) this.v = 0; }
    },
    tick: function (now, dt) {
      var t = (now - this.t0) / 1000, self = this; this.left = Math.max(0, this.sec - t);
      this.move(dt);
      this.items.forEach(function (it) {
        if (it.done) return;
        var y = (t - it.at) / self.FALL; it.y = y;
        if (y >= 0.86 && y <= 1.10 && Math.abs(it.x - self.x) <= self.REACH) {               /* 받았다 — 머리 위부터 발끝까지. 다 떨어져 가는 것에 옆에서 닿아도 맞는다 */
          it.done = true;
          if (it.v === 0) { self.bombs++; self.lives--; self.flash = 1; sfx('bomb'); burst(it.x, 380, 20, '#E24B4A', 360); }
          else { self.got[it.v]++; self.sum += it.v; hit = .7; sfx('coin', it.v); self.pops.push({ x: it.x, v: it.v, l: 1 }); burst(it.x, 380, 6, COL[it.v], 220); label(); }
        } else if (y > 1.10) it.done = true;                                                 /* 바닥에 떨어졌다 */
      });
      if (this.lives <= 0 || this.left <= 0) { this.L = this.R = 0; finish(this.result(), '받은 값의 합은 ' + this.sum + '입니다. ' + (this.lives <= 0 ? '폭탄을 ' + this.max + '번 받아 끝났습니다. ' : '') + '전체 ' + this.all + ' 가운데 ' + this.needSum + ' 이상이면 100점입니다.', false, this.lives <= 0); }
    },
    draw: function (now, dt) {
      var ox = this.FX, top = 14, bottom = 392, self = this, playing = state === 'play' || state === 'sending';
      box(ox - 6, top - 6, this.FW + 12, bottom - top + 62, this.flash > 0 ? '#3A0F0F' : '#120A26', this.flash > 0 ? '#E24B4A' : '#3C3489'); this.flash = Math.max(0, this.flash - dt * 3.5);
      if (playing) this.items.forEach(function (it) {
        if (it.done || it.y === undefined || it.y < 0) return;
        var x = Math.round(it.x), y = Math.round(top + it.y * (bottom - top));
        g.fillStyle = 'rgba(255,255,255,.07)'; g.fillRect(x - 14, bottom + 44, 28, 4);                                 /* 떨어질 자리 */
        if (it.v === 0) {                                                    /* 폭탄 */
          g.fillStyle = '#2C2C2A'; g.fillRect(x - 18, y - 14, 36, 32); g.fillRect(x - 12, y - 20, 24, 44);
          g.fillStyle = '#5F5E5A'; g.fillRect(x - 10, y - 10, 8, 8); g.fillStyle = '#EF9F27'; g.fillRect(x + 2, y - 28, 5, 9); g.fillStyle = Math.floor(tk / 5) % 2 ? '#E24B4A' : '#FAC775'; g.fillRect(x + 4, y - 34, 6, 6);
        } else { g.fillStyle = COL[it.v]; g.fillRect(x - 22, y - 22, 44, 44); g.fillStyle = 'rgba(255,255,255,.28)'; g.fillRect(x - 22, y - 22, 44, 6); text(String(it.v), x, y + 12, 30, '#120A26'); }
      });
      var px = Math.round(this.x), sp = Math.abs(this.v) / this.V1;
      if (sp > .35 && !still) { g.globalAlpha = .18 * sp; g.fillStyle = '#5DCAA5'; g.fillRect(px - 28 - (this.v > 0 ? 36 : -20), bottom + 4, 36, 30); g.globalAlpha = 1; }     /* 달리는 잔상 */
      g.fillStyle = '#5DCAA5'; g.fillRect(px - this.REACH, bottom + 46, this.REACH * 2, 5);                 /* 받을 수 있는 폭 */
      robot(px - 28, bottom - 12, 56, this.face || 1);
      this.pops = this.pops.filter(function (p) { g.globalAlpha = p.l; text('+' + p.v, p.x, bottom - 20 - (1 - p.l) * 36, 22, '#FAC775'); g.globalAlpha = 1; p.l -= dt * 3; return p.l > 0; });
      drawParts(dt);
      text('받은 값', 70, 50, 14, '#AFA9EC'); text(String(this.sum), 70, 100, 44, '#fff');
      for (var i = 0; i < (this.max || 3); i++) { g.fillStyle = i < this.lives ? '#E24B4A' : '#2A2150'; g.fillRect(34 + i * 26, 124, 8, 6); g.fillRect(44 + i * 26, 124, 8, 6); g.fillRect(34 + i * 26, 130, 18, 6); g.fillRect(38 + i * 26, 136, 10, 5); g.fillRect(41 + i * 26, 141, 4, 4); }
      var left = playing ? this.left : this.sec;
      text(left.toFixed(1) + '초', 70, 190, 16, '#AFA9EC'); g.fillStyle = '#2A2150'; g.fillRect(24, 202, 92, 10); g.fillStyle = '#5DCAA5'; g.fillRect(24, 202, 92 * (left / this.sec), 10);
      bossAt(890, 30, 5);
    }
  };

  G = { maze: Maze, box: Box, type: Type, rhythm: Rhythm, 'catch': Catch }[C.game];
  if (C.init && G.load) G.load(C.init);                         /* 시작 전에도 판을 보여 준다 */
  if (C.game === 'type' && C.preview) { Type.sec = C.preview.sec; Type.full = C.preview.full; }
  if (C.game === 'rhythm' && C.preview) { Rhythm.total = C.preview.ms; Rhythm.need = C.preview.need; }
  if (C.game === 'catch' && C.preview) { Catch.sec = C.preview.sec; Catch.max = Catch.lives = C.preview.lives; }
  if (C.bgm) SND.bgm('boss', C.bgm);                             /* 첫 누름 뒤부터 나온다 */

  function onKey(e) {
    if (e.ctrlKey || e.metaKey || e.altKey) return;
    if (e.code === 'Space' || e.key === ' ') {
      if (state === 'idle') { e.preventDefault(); if (!e.repeat && (!DONE || !C.team)) start(false); }
      else e.preventDefault();
      return;
    }
    if (state !== 'play') { if (state !== 'idle' && (e.key === 'Enter' || e.key === 'Backspace')) e.preventDefault(); return; }
    if (G.key_(e)) e.preventDefault();
  }
  document.addEventListener('keydown', onKey);
  document.addEventListener('keyup', function (e) { if (G.keyup_) G.keyup_(e); });
  window.addEventListener('blur', function () { if (G.keyup_) ['ArrowLeft', 'ArrowRight', 'd', 'f', 'j', 'k'].forEach(function (k) { G.keyup_({ key: k, code: '' }); }); });
  document.querySelectorAll('#gmPad button, #gmTools button').forEach(function (b) {
    b.addEventListener('pointerdown', function (ev) { ev.preventDefault(); if (state === 'play') G.key_({ key: b.dataset.k, code: '' }); });
    ['pointerup', 'pointerleave', 'pointercancel'].forEach(function (n) { b.addEventListener(n, function () { if (G.keyup_) G.keyup_({ key: b.dataset.k, code: '' }); }); });
  });
  btn.addEventListener('click', function () { if (state === 'idle') start(false); });
  if (again) again.addEventListener('click', function () { if (state === 'idle') start(true); });
  if (skip) skip.addEventListener('click', function () {
    if (state !== 'idle' || !confirm('이 보스를 넘어갈까요?\n이 보스의 기록은 0점이 됩니다. 나중에 지도에서 돌아와 도전할 수 있습니다.')) return;
    post({ act: 'skip' }).then(function (j) { if (j.ok) location.href = j.next; else msg.textContent = j.error; });
  });
  window.addEventListener('pagehide', function () { if (state === 'play' && G.timed && G.partial) finish(G.partial(), '', true); });

  function frame(now) {
    var dt = Math.min(0.05, Math.max(0, (now - (lastNow || now)) / 1000)); lastNow = now;
    tk++; g.clearRect(0, 0, W, H);
    if (state === 'count') {
      var c = 3 - Math.floor((now - cdAt) / 1000);
      if (c !== cdShown) { cdShown = c; sfx(c > 0 ? 'count' : 'go'); }
      if (c <= 0) { state = 'play'; G.go(now); label(); }
    }
    if (state === 'play' && G.tick) G.tick(now, dt);
    G.draw(now, dt);
    if (state === 'count') { var c2 = 3 - Math.floor((now - cdAt) / 1000); if (c2 > 0) { g.fillStyle = 'rgba(18,10,38,.72)'; g.fillRect(380, 150, 240, 170); text(String(c2), 500, 280, 120, '#FAC775'); } }
    hit = Math.max(0, hit - .12);
    if (!document.hidden) requestAnimationFrame(frame);
  }
  document.addEventListener('visibilitychange', function () { lastNow = 0; if (!document.hidden) requestAnimationFrame(frame); });
  window.SFPC_GAME_DEBUG = function () { return { state: state, G: G, done: DONE, left: LEFT }; };   /* 시험용 */
  label(); requestAnimationFrame(frame);
})();
