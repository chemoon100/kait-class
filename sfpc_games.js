/* ═══════════════════════════════════════════════
   sfpc_games.js — 공부하기 보스 게임: 로봇 미로 · 상자 밀기 · 단어 타자 · 값 받기 (12/21)

   sfpc_boss.php 가 window.SFPC_GAME 에 설정을 넣고 이 파일을 부른다.
     · 팀 계정: 시작할 때 서버에서 판을 받고, 끝나면 기록(걸음 · 개수)을 보낸다. 점수는 서버가 매긴다.
     · 운영진: 연습 — 서버를 거치지 않는다. 기록이 남지 않고 몇 번이든 다시 한다.
   미로 · 상자 밀기는 걸음을 모두 보내 서버가 그대로 따라가 본다. 타자 · 값 받기는 개수만 보낸다 (실시간 게임).
   그림은 모두 직접 찍은 것이다 (외부 그림 없음).
   ═══════════════════════════════════════════════ */
(function () {
  'use strict';
  var C = window.SFPC_GAME; if (!C) return;
  var cv = document.getElementById('gm'), g = cv.getContext('2d'), W = 1000, H = 460;
  var btn = document.getElementById('arBtn'), again = document.getElementById('arAgain'), msg = document.getElementById('arMsg'), skip = document.getElementById('arSkip'), pad = document.getElementById('gmPad');
  var holder = document.createElement('div'); holder.innerHTML = C.csrf; var tokIn = holder.querySelector('input');
  var still = window.matchMedia('(prefers-reduced-motion: reduce)').matches;
  var state = 'idle', DONE = C.done, LEFT = C.left, NEXT = C.next, id = 0, tk = 0, hit = 0, down = false, cdAt = 0, G = null;

  function post(data) {
    var fd = new FormData(); fd.append(tokIn.name, tokIn.value); for (var k in data) fd.append(k, data[k]);
    return fetch(location.href, { method: 'POST', body: fd, credentials: 'same-origin' }).then(function (r) { return r.json(); });
  }
  function text(s, x, y, size, col, al) { g.font = '700 ' + size + 'px Galmuri11, monospace'; g.fillStyle = col; g.textAlign = al || 'center'; g.fillText(s, x, y); }
  function box(x, y, w, h, fill, line) { g.fillStyle = fill; g.fillRect(x, y, w, h); if (line) { g.strokeStyle = line; g.lineWidth = 3; g.strokeRect(x + 1.5, y + 1.5, w - 3, h - 3); } }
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
    if (G.timed) { state = 'count'; cdAt = performance.now(); } else state = 'play';
    label(); cv.focus({ preventScroll: true });
  }
  function start(force) {
    if (state !== 'idle') return;
    if (!C.team) { begin(C.preview); return; }
    if (DONE && !force) { location.href = NEXT; return; }
    btn.disabled = true; msg.textContent = '';
    post({ act: 'start' }).then(function (j) {
      if (!j.ok) { msg.textContent = j.error; label(); return; }
      id = j.id; begin(j.data);
    }).catch(function () { msg.textContent = '서버에 닿지 못했습니다. 다시 눌러 주세요.'; label(); });
  }
  /* 한 판이 끝났다 — payload 를 서버로 보낸다. practice 는 운영진 연습에서 보여 줄 글 */
  function finish(payload, practice, beacon) {
    if (state !== 'play') return;
    down = true;
    if (!C.team) { state = 'idle'; msg.textContent = practice + ' (운영진 연습 — 기록에 남지 않습니다)'; label(); return; }
    state = 'sending';
    if (beacon && navigator.sendBeacon) { var fd = new FormData(); fd.append(tokIn.name, tokIn.value); fd.append('act', 'finish'); fd.append('id', id); for (var k in payload) fd.append(k, payload[k]); navigator.sendBeacon(location.href, fd); return; }
    btn.disabled = true; btn.textContent = '기록하는 중…';
    var data = { act: 'finish', id: id }; for (var k2 in payload) data[k2] = payload[k2];
    post(data).then(function (j) {
      state = 'idle';
      if (!j.ok) { msg.textContent = j.error; label(); return; }
      if (j.void) { down = false; msg.textContent = j.msg; label(); return; }
      DONE = true; NEXT = j.next; LEFT = j.left;
      document.getElementById('r1').textContent = j.best; document.getElementById('r1d').textContent = ' (' + j.bestText + ')'; document.getElementById('rs').textContent = j.total;
      msg.textContent = j.msg + (j.better ? '' : ' 전의 기록 ' + j.best + '점이 더 좋아 그대로 둡니다.') + (j.left > 0 && j.score < 100 ? ' 한 번 더 도전할 수 있습니다.' : '');
      label(); btn.focus();
    }).catch(function () { state = 'play'; msg.textContent = '기록을 보내지 못했습니다. 다시 보내는 중…'; setTimeout(function () { finish(payload, practice, false); }, 1500); });
  }
  function note(s) { msg.textContent = s; }

  /* 작은 그림들 */
  function robot(x, y, s, dir) { var P = Math.max(1, Math.floor(s / 16)), o = Math.round((s - 16 * P) / 2); SfpcChar.draw(g, C.me, Math.round(x) + o, Math.round(y) + o, P, dir || 1, tk); }
  function bossAt(x, y, P) { var bob = still || down ? 0 : Math.round(Math.sin(tk / 18) * 3); SfpcBoss.draw(g, C.kind, x, y + bob + (down ? P : 0), P, tk, { hit: hit, down: down }); }
  function parse(rows) {
    var o = { rows: rows, h: rows.length, w: rows[0].length, wall: {}, find: {} };
    rows.forEach(function (row, r) { for (var c = 0; c < row.length; c++) { var ch = row.charAt(c); if (ch === '#') o.wall[r + ',' + c] = 1; else if (ch !== ' ') (o.find[ch] = o.find[ch] || []).push([r, c]); } });
    return o;
  }
  var DIR = { ArrowUp: ['U', -1, 0], ArrowDown: ['D', 1, 0], ArrowLeft: ['L', 0, -1], ArrowRight: ['R', 0, 1], w: ['U', -1, 0], s: ['D', 1, 0], a: ['L', 0, -1], d: ['R', 0, 1] };
  function dirOf(e) { return DIR[e.key] || DIR[String(e.key).toLowerCase()] || null; }

  /* ── 로봇 미로 ── */
  var Maze = {
    timed: false, m: null, pos: null, key: false, moves: '', bump: 0, face: 1,
    load: function (d) { this.m = parse(d.grid); this.pos = this.m.find.S[0].slice(); this.key = false; this.moves = ''; },
    begin: function (d) { this.load(d); this.min = d.min || 0; note('열쇠를 줍고 문으로 가세요.'); },
    status: function () { return '걸음 ' + this.moves.length + (this.key ? ' · 열쇠를 주웠습니다' : ''); },
    key_: function (e) {
      var d = dirOf(e); if (!d) return false;
      var r = this.pos[0] + d[1], c = this.pos[1] + d[2];
      if (d[2]) this.face = d[2];
      if (this.m.wall[r + ',' + c]) { this.bump = 1; return true; }
      this.pos = [r, c]; this.moves += d[0];
      var K = this.m.find.K[0], D = this.m.find.D[0];
      if (!this.key && r === K[0] && c === K[1]) { this.key = true; hit = 1; note('열쇠를 주웠습니다! 이제 문으로 가세요.'); }
      if (r === D[0] && c === D[1]) {
        if (this.key) { finish({ moves: this.moves }, this.moves.length + '걸음에 도착했습니다. 가장 짧은 길은 ' + this.min + '걸음입니다.'); return true; }
        note('문이 잠겨 있습니다. 열쇠를 먼저 주우세요.');
      }
      label(); return true;
    },
    draw: function () {
      var m = this.m; if (!m) return;
      var S = Math.floor(Math.min(680 / m.w, 440 / m.h)), ox = Math.round((W - m.w * S) / 2), oy = Math.round((H - m.h * S) / 2);
      box(ox - 6, oy - 6, m.w * S + 12, m.h * S + 12, '#120A26', '#3C3489');
      for (var r = 0; r < m.h; r++) for (var c = 0; c < m.w; c++) {
        if (m.wall[r + ',' + c]) { g.fillStyle = '#3C3489'; g.fillRect(ox + c * S, oy + r * S, S, S); g.fillStyle = '#534AB7'; g.fillRect(ox + c * S + 3, oy + r * S + 3, S - 6, 4); }
      }
      var K = m.find.K[0], D = m.find.D[0], p = S / 10;
      if (!this.key) {                                           /* 열쇠 */
        var kx = ox + K[1] * S, ky = oy + K[0] * S + (still ? 0 : Math.round(Math.sin(tk / 12) * 2));
        g.fillStyle = '#FAC775'; g.fillRect(kx + 2 * p, ky + 3 * p, 3 * p, 3 * p); g.fillRect(kx + 5 * p, ky + 4 * p, 3.5 * p, p); g.fillRect(kx + 6.5 * p, ky + 5 * p, p, p * 1.5); g.fillRect(kx + 8 * p, ky + 5 * p, p * .7, p);
        g.fillStyle = '#120A26'; g.fillRect(kx + 3 * p, ky + 4 * p, p, p);
      }
      var dx = ox + D[1] * S, dy = oy + D[0] * S;                 /* 문 — 열쇠가 있으면 초록 */
      g.fillStyle = this.key ? '#0F6E56' : '#712B13'; g.fillRect(dx + p, dy + p, S - 2 * p, S - p);
      g.fillStyle = this.key ? '#5DCAA5' : '#D85A30'; g.fillRect(dx + 2 * p, dy + 2 * p, S - 4 * p, S - 2 * p);
      g.fillStyle = '#120A26'; g.fillRect(dx + 6.5 * p, dy + 5 * p, p, p * 1.5);
      var bx = this.bump > 0 ? Math.round(Math.sin(tk * 2) * 2) : 0; this.bump = Math.max(0, this.bump - .2);
      robot(ox + this.pos[1] * S + bx, oy + this.pos[0] * S, S, this.face);
      text('걸음', 80, 60, 14, '#AFA9EC'); text(String(this.moves.length), 80, 110, 44, '#fff');
      text(this.key ? '열쇠 있음' : '열쇠 없음', 80, 150, 13, this.key ? '#FAC775' : '#6E66A8');
      bossAt(868, 40, 6);
    }
  };

  /* ── 상자 밀기 ── */
  var Box = {
    timed: false, m: null, st: null, hist: [], log: '', n: 0, face: 1,
    load: function (d) {
      this.m = parse(d.grid); this.goal = {}; var self = this; (this.m.find['.'] || []).forEach(function (p) { self.goal[p[0] + ',' + p[1]] = 1; });
      this.start = { p: this.m.find['@'][0].slice(), b: this.m.find['$'].map(function (p) { return p[0] + ',' + p[1]; }) };
      this.st = { p: this.start.p.slice(), b: this.start.b.slice() }; this.hist = []; this.log = ''; this.n = 0;
    },
    begin: function (d) { this.load(d); this.min = d.min || 0; note('상자를 모두 노란 자리에 넣으세요.'); },
    status: function () { return '움직인 횟수 ' + this.n; },
    solved: function () { for (var k in this.goal) if (this.st.b.indexOf(k) < 0) return false; return true; },
    key_: function (e) {
      var k = String(e.key).toLowerCase();
      if (k === 'z' || e.key === 'Backspace') { if (this.hist.length) { this.st = this.hist.pop(); this.log += 'Z'; note('한 걸음 물렀습니다. 움직인 횟수는 줄지 않습니다.'); } return true; }
      if (k === 'x') { if (this.log !== '') { this.st = { p: this.start.p.slice(), b: this.start.b.slice() }; this.hist = []; this.log += 'X'; note('처음 모습으로 되돌렸습니다. 움직인 횟수는 줄지 않습니다.'); } return true; }
      var d = k === 'x' ? null : (DIR[e.key] || null); if (!d) return false;     /* 상자 밀기에서는 방향키만 (Z · X 를 쓰므로) */
      var r = this.st.p[0] + d[1], c = this.st.p[1] + d[2]; if (d[2]) this.face = d[2];
      if (this.m.wall[r + ',' + c]) return true;
      var b = this.st.b.slice(), i = b.indexOf(r + ',' + c);
      if (i >= 0) { var r2 = r + d[1], c2 = c + d[2]; if (this.m.wall[r2 + ',' + c2] || b.indexOf(r2 + ',' + c2) >= 0) return true; b[i] = r2 + ',' + c2; hit = .6; }
      this.hist.push(this.st); this.st = { p: [r, c], b: b }; this.log += d[0]; this.n++;
      if (this.solved()) { finish({ moves: this.log }, this.n + '번 움직여 다 넣었습니다. 가장 적게는 ' + this.min + '번입니다.'); return true; }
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
      this.st.b.forEach(function (k) {
        var q = k.split(','), x = ox + q[1] * S, y = oy + q[0] * S, on = self.goal[k];
        g.fillStyle = on ? '#0F6E56' : '#854F0B'; g.fillRect(x + p, y + p, S - 2 * p, S - 2 * p);
        g.fillStyle = on ? '#5DCAA5' : '#EF9F27'; g.fillRect(x + 2 * p, y + 2 * p, S - 4 * p, S - 4 * p);
        g.fillStyle = on ? '#0F6E56' : '#854F0B'; g.fillRect(x + 2 * p, y + S / 2 - p / 2, S - 4 * p, p); g.fillRect(x + S / 2 - p / 2, y + 2 * p, p, S - 4 * p);
      });
      robot(ox + this.st.p[1] * S, oy + this.st.p[0] * S, S, this.face);
      text('움직인 횟수', 100, 60, 14, '#AFA9EC'); text(String(this.n), 100, 110, 44, '#fff');
      var left = 0; for (var k in this.goal) if (this.st.b.indexOf(k) < 0) left++;
      text('남은 상자 ' + left, 100, 150, 13, left ? '#FAC775' : '#5DCAA5');
      bossAt(858, 40, 6);
    }
  };

  /* ── 단어 타자 ── */
  var Type = {
    timed: true, words: [], i: 0, pos: 0, n: 0, t0: 0, sec: 20, full: 20, err: 0, pop: 0,
    begin: function (d) { this.words = d.words; this.sec = d.sec; this.full = d.full; this.i = 0; this.pos = 0; this.n = 0; this.err = 0; },
    go: function (now) { this.t0 = now; },
    status: function () { return '낱말 ' + this.n + '개'; },
    partial: function () { return { n: this.n }; },
    key_: function (e) {
      var ch = /^Key[A-Z]$/.test(e.code || '') ? e.code.charAt(3).toLowerCase() : (String(e.key).length === 1 ? String(e.key).toLowerCase() : '');   /* 한글 상태여도 자판 자리로 읽는다 */
      if (!/^[a-z]$/.test(ch)) return false;
      var w = this.words[this.i % this.words.length];
      if (ch === w.charAt(this.pos)) {
        this.pos++;
        if (this.pos >= w.length) { this.n++; this.i++; this.pos = 0; hit = 1; this.pop = 1; if (this.n >= this.full) down = true; label(); }
      } else this.err = 1;
      return true;
    },
    tick: function (now) {
      this.left = Math.max(0, this.sec - (now - this.t0) / 1000);
      if (this.left <= 0) finish({ n: this.n }, '낱말 ' + this.n + '개를 쳤습니다. ' + this.full + '개면 100점입니다.');
    },
    draw: function (now) {
      var playing = state === 'play' || state === 'sending', w = playing && this.words.length ? this.words[this.i % this.words.length] : '', nx = playing && this.words.length ? this.words[(this.i + 1) % this.words.length] : '';
      var shake = this.err > 0 && !still ? Math.round(Math.sin(tk * 2.4) * 5) : 0; this.err = Math.max(0, this.err - .12); this.pop = Math.max(0, this.pop - .1);
      box(120 + shake, 26, 760, 170, '#120A26', this.err > 0 ? '#E24B4A' : (this.pop > 0 ? '#5DCAA5' : '#7F77DD'));
      if (w) {
        g.font = '700 86px Galmuri11, monospace'; g.textAlign = 'left';
        var total = g.measureText(w).width, x = 500 - total / 2 + shake;
        for (var k = 0; k < w.length; k++) {
          var c = w.charAt(k), cw = g.measureText(c).width;
          g.fillStyle = k < this.pos ? '#5DCAA5' : (k === this.pos ? '#fff' : '#8F88C9'); g.fillText(c, x, 140);
          if (k === this.pos) { g.fillStyle = '#FAC775'; g.fillRect(x, 154, cw, 6); }
          x += cw;
        }
        text('다음: ' + nx, 500, 222, 16, '#6E66A8');
      } else text(state === 'count' ? '' : '낱말이 여기에 나옵니다', 500, 122, 26, '#6E66A8');
      var left = playing ? (this.left === undefined ? this.sec : this.left) : this.sec;
      g.fillStyle = '#2A2150'; g.fillRect(120, 244, 760, 16); g.fillStyle = '#5DCAA5'; g.fillRect(120, 244, 760 * (left / this.sec), 16);
      text(left.toFixed(1) + '초', 120, 284, 14, '#AFA9EC', 'left'); text('낱말 ' + this.n + '개', 880, 284, 14, '#FAC775', 'right');
      g.fillStyle = '#26215C'; g.fillRect(0, 452, W, 4);
      robot(250 + Math.round(hit * 30), 310, 128, 1); bossAt(640, 296, 10);
    }
  };

  /* ── 값 받기 ── */
  var COL = { 1: '#85B7EB', 2: '#5DCAA5', 3: '#FAC775', 4: '#F0997B', 5: '#ED93B1' };
  var Catch = {
    timed: true, LANES: 9, FALL: 2.3, items: [], lane: 4, got: [0, 0, 0, 0, 0, 0], bombs: 0, sum: 0, lives: 3, sec: 30, t0: 0, flash: 0, pops: [],
    begin: function (d) {
      this.sec = d.sec; this.lives = d.lives; this.max = d.lives; this.lane = 4; this.got = [0, 0, 0, 0, 0, 0]; this.bombs = 0; this.sum = 0; this.pops = []; this.left = d.sec;
      /* 떨어질 것들 — 숫자마다 each 개, 폭탄 bombs 개. 순서 · 자리 · 때만 무작위다 */
      var bag = [], v, i; for (v = 1; v <= 5; v++) for (i = 0; i < d.each; i++) bag.push(v); for (i = 0; i < d.bombs; i++) bag.push(0);
      for (i = bag.length - 1; i > 0; i--) { var j = Math.floor(Math.random() * (i + 1)), t = bag[i]; bag[i] = bag[j]; bag[j] = t; }
      var waves = [], k = 0; while (k < bag.length) { var sz = Math.min(bag.length - k, 1 + Math.floor(Math.random() * 3)); waves.push(bag.slice(k, k + sz)); k += sz; }
      var span = d.sec - this.FALL - 0.8, self = this; this.items = [];
      waves.forEach(function (wv, wi) {
        var at = 0.4 + span * wi / Math.max(1, waves.length - 1), lanes = [];
        while (lanes.length < wv.length) { var L = Math.floor(Math.random() * self.LANES); if (lanes.indexOf(L) < 0) lanes.push(L); }
        wv.forEach(function (val, q) { self.items.push({ v: val, lane: lanes[q], at: at + Math.random() * 0.18, done: false }); });
      });
    },
    go: function (now) { this.t0 = now; },
    status: function () { return '받은 값 ' + this.sum; },
    partial: function () { return this.result(); },
    result: function () { return { c1: this.got[1], c2: this.got[2], c3: this.got[3], c4: this.got[4], c5: this.got[5], bombs: this.bombs }; },
    key_: function (e) {
      var d = dirOf(e); if (!d || !d[2]) return !!d;
      this.lane = Math.max(0, Math.min(this.LANES - 1, this.lane + d[2])); this.face = d[2]; return true;
    },
    tick: function (now) {
      var t = (now - this.t0) / 1000, self = this; this.left = Math.max(0, this.sec - t);
      this.items.forEach(function (it) {
        if (it.done) return;
        var y = (t - it.at) / self.FALL; it.y = y;
        if (y >= 0.86 && y <= 1.0 && it.lane === self.lane) {                /* 받았다 */
          it.done = true;
          if (it.v === 0) { self.bombs++; self.lives--; self.flash = 1; }
          else { self.got[it.v]++; self.sum += it.v; hit = .7; self.pops.push({ x: it.lane, v: it.v, l: 1 }); label(); }
        } else if (y > 1.06) it.done = true;                                 /* 바닥에 떨어졌다 */
      });
      if (this.lives <= 0 || this.left <= 0) finish(this.result(), '받은 값의 합은 ' + this.sum + '입니다. ' + (this.lives <= 0 ? '폭탄을 ' + this.max + '번 받아 끝났습니다.' : '') + ' 전체 120 가운데 96 이상이면 100점입니다.');
    },
    draw: function () {
      var LW = 78, ox = (W - LW * this.LANES) / 2, top = 14, bottom = 392, self = this, playing = state === 'play' || state === 'sending';
      box(ox - 6, top - 6, LW * this.LANES + 12, bottom - top + 62, this.flash > 0 ? '#3A0F0F' : '#120A26', this.flash > 0 ? '#E24B4A' : '#3C3489'); this.flash = Math.max(0, this.flash - .06);
      g.fillStyle = '#1D1238'; for (var L = 1; L < this.LANES; L++) g.fillRect(ox + L * LW - 1, top, 2, bottom - top + 50);
      if (playing) this.items.forEach(function (it) {
        if (it.done || it.y === undefined || it.y < 0) return;
        var x = ox + it.lane * LW + LW / 2, y = top + it.y * (bottom - top);
        if (it.v === 0) {                                                    /* 폭탄 */
          g.fillStyle = '#2C2C2A'; g.fillRect(x - 18, y - 14, 36, 32); g.fillRect(x - 12, y - 20, 24, 44);
          g.fillStyle = '#5F5E5A'; g.fillRect(x - 10, y - 10, 8, 8); g.fillStyle = '#EF9F27'; g.fillRect(x + 2, y - 28, 5, 9); g.fillStyle = Math.floor(tk / 5) % 2 ? '#E24B4A' : '#FAC775'; g.fillRect(x + 4, y - 34, 6, 6);
        } else { g.fillStyle = COL[it.v]; g.fillRect(x - 22, y - 22, 44, 44); g.fillStyle = 'rgba(255,255,255,.28)'; g.fillRect(x - 22, y - 22, 44, 6); text(String(it.v), x, y + 12, 30, '#120A26'); }
      });
      g.fillStyle = '#5DCAA5'; g.fillRect(ox + this.lane * LW + 6, bottom + 46, LW - 12, 5);                 /* 내가 선 자리 */
      robot(ox + this.lane * LW + (LW - 56) / 2, bottom - 12, 56, this.face || 1);
      this.pops = this.pops.filter(function (p) { g.globalAlpha = p.l; text('+' + p.v, ox + p.x * LW + LW / 2, bottom - 20 - (1 - p.l) * 36, 22, '#FAC775'); g.globalAlpha = 1; p.l -= .05; return p.l > 0; });
      text('받은 값', 70, 50, 14, '#AFA9EC'); text(String(this.sum), 70, 100, 44, '#fff');
      for (var i = 0; i < (this.max || 3); i++) { g.fillStyle = i < this.lives ? '#E24B4A' : '#2A2150'; g.fillRect(34 + i * 26, 124, 8, 6); g.fillRect(44 + i * 26, 124, 8, 6); g.fillRect(34 + i * 26, 130, 18, 6); g.fillRect(38 + i * 26, 136, 10, 5); g.fillRect(41 + i * 26, 141, 4, 4); }
      var left = playing ? this.left : this.sec;
      text(left.toFixed(1) + '초', 70, 190, 16, '#AFA9EC'); g.fillStyle = '#2A2150'; g.fillRect(24, 202, 92, 10); g.fillStyle = '#5DCAA5'; g.fillRect(24, 202, 92 * (left / this.sec), 10);
      bossAt(884, 30, 5);
    }
  };

  G = { maze: Maze, box: Box, type: Type, 'catch': Catch }[C.game];
  if (C.init && G.load) G.load(C.init);                         /* 시작 전에도 판을 보여 준다 */
  if (C.game === 'type' && C.preview) { Type.sec = C.preview.sec; Type.full = C.preview.full; }
  if (C.game === 'catch' && C.preview) { Catch.sec = C.preview.sec; Catch.max = Catch.lives = C.preview.lives; }

  function onKey(e) {
    if (e.ctrlKey || e.metaKey || e.altKey) return;
    if (e.code === 'Space' || e.key === ' ') {
      if (state === 'idle') { e.preventDefault(); if (!e.repeat && (!DONE || !C.team)) start(false); }
      else e.preventDefault();
      return;
    }
    if (state !== 'play') return;
    if (G.key_(e)) e.preventDefault();
  }
  document.addEventListener('keydown', onKey);
  if (pad) pad.querySelectorAll('button').forEach(function (b) {
    b.addEventListener('pointerdown', function (ev) { ev.preventDefault(); if (state === 'play') G.key_({ key: b.dataset.k, code: '' }); });
  });
  btn.addEventListener('click', function () { if (state === 'idle') start(false); });
  if (again) again.addEventListener('click', function () { if (state === 'idle') start(true); });
  if (skip) skip.addEventListener('click', function () {
    if (state !== 'idle' || !confirm('이 보스를 넘어갈까요?\n이 보스의 기록은 0점이 됩니다. 나중에 지도에서 돌아와 도전할 수 있습니다.')) return;
    post({ act: 'skip' }).then(function (j) { if (j.ok) location.href = j.next; else msg.textContent = j.error; });
  });
  window.addEventListener('pagehide', function () { if (state === 'play' && G.timed && G.partial) finish(G.partial(), '', true); });

  function frame(now) {
    tk++; g.clearRect(0, 0, W, H);
    if (state === 'count') { var c = 3 - Math.floor((now - cdAt) / 1000); if (c <= 0) { state = 'play'; G.go(now); label(); } }
    if (state === 'play' && G.tick) G.tick(now);
    G.draw(now);
    if (state === 'count') { var c2 = 3 - Math.floor((now - cdAt) / 1000); if (c2 > 0) { g.fillStyle = 'rgba(18,10,38,.72)'; g.fillRect(380, 150, 240, 170); text(String(c2), 500, 280, 120, '#FAC775'); } }
    hit = Math.max(0, hit - .12);
    if (!document.hidden) requestAnimationFrame(frame);
  }
  document.addEventListener('visibilitychange', function () { if (!document.hidden) requestAnimationFrame(frame); });
  label(); requestAnimationFrame(frame);
})();
