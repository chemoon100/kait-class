/* ═══════════════════════════════════════════════
   sfpc_sound.js — 공부하기의 소리 (12/23): 배경 음악 · 효과음 · 음소거 단추

   음악 파일을 쓰지 않는다. 옛 게임기처럼 브라우저가 직접 소리를 만든다 (네모파 2 + 세모파 1 + 잡음 1).
   곡은 모두 이 파일에 적은 악보이고, 직접 지은 것이다.

     SfpcSound.bgm('map' | 'boss', { tempo, shift })   배경 음악 (되풀이). 브라우저는 처음 누르기 전에는 소리를 못 내므로, 첫 누름 뒤에 시작된다.
     SfpcSound.stop()                                  배경 음악 끄기
     SfpcSound.sfx(name, a)                            효과음
     SfpcSound.beat(bpm, bars, lead)                   리듬 게임의 반주 (한 번만, 지금부터). 시작 시각(ms, performance.now 기준)을 돌려준다
     SfpcSound.beatClock(nowMs)                        반주가 시작된 뒤 흐른 시간(ms, 귀에 들리는 때 기준). 소리를 못 쓰면 null
     SfpcSound.note(midi, dur)                         음 하나 (리듬 게임에서 글쇠를 누를 때)
     SfpcSound.bind(button)                            음소거 단추로 쓴다
   음소거는 브라우저에 기억해 지도 · 보스 화면이 함께 쓴다.
   ═══════════════════════════════════════════════ */
(function () {
  'use strict';
  if (window.SfpcSound) return;
  var AC = window.AudioContext || window.webkitAudioContext;
  var ac = null, master = null, music = null, fx = null, bus = null, noiseBuf = null, waves = {};
  var muted = false, want = null, playing = null, timer = 0, btns = [], unlocked = false;
  try { muted = localStorage.getItem('sfpcMute') === '1'; } catch (e) {}

  function init() {
    if (ac || !AC) return ac;
    try { ac = new AC(); } catch (e) { ac = null; return null; }
    master = ac.createGain(); master.gain.value = muted ? 0 : 1; master.connect(ac.destination);
    music = ac.createGain(); music.gain.value = 0.30; music.connect(master);
    fx = ac.createGain(); fx.gain.value = 0.55; fx.connect(master);
    var len = Math.floor(ac.sampleRate * 0.5); noiseBuf = ac.createBuffer(1, len, ac.sampleRate);
    var d = noiseBuf.getChannelData(0), seed = 22222;
    for (var i = 0; i < len; i++) { seed = (seed * 1103515245 + 12345) & 0x7fffffff; d[i] = seed / 0x3fffffff - 1; }
    [0.125, 0.25].forEach(function (duty) {                      /* 폭이 좁은 네모파 — 옛 게임기의 소리 */
      var n = 32, re = new Float32Array(n), im = new Float32Array(n);
      for (var k = 1; k < n; k++) im[k] = 2 / (k * Math.PI) * Math.sin(k * Math.PI * duty);
      waves[duty] = ac.createPeriodicWave(re, im);
    });
    return ac;
  }
  function ready() { return !!(ac && ac.state === 'running'); }
  function hz(m) { return 440 * Math.pow(2, (m - 69) / 12); }
  var NOTE = { C: 0, D: 2, E: 4, F: 5, G: 7, A: 9, B: 11 };
  function midi(name) { var m = /^([A-G])(#?)(\d)$/.exec(name); return m ? NOTE[m[1]] + (m[2] ? 1 : 0) + 12 * (parseInt(m[3], 10) + 1) : -1; }

  /* 음 하나. type: 'p12' 'p25' 네모파 · 'sq' 반반 네모파 · 'tri' 세모파 · 'saw' */
  function tone(type, freq, t, dur, vol, dest, slideTo) {
    var o = ac.createOscillator(), g = ac.createGain();
    if (type === 'p12') o.setPeriodicWave(waves[0.125]); else if (type === 'p25') o.setPeriodicWave(waves[0.25]);
    else o.type = type === 'tri' ? 'triangle' : (type === 'saw' ? 'sawtooth' : 'square');
    o.frequency.setValueAtTime(freq, t); if (slideTo) o.frequency.exponentialRampToValueAtTime(Math.max(20, slideTo), t + dur);
    g.gain.setValueAtTime(0.0001, t); g.gain.linearRampToValueAtTime(vol, t + 0.006);
    g.gain.setValueAtTime(vol, t + Math.max(0.006, dur * 0.55)); g.gain.exponentialRampToValueAtTime(0.0001, t + dur);
    o.connect(g); g.connect(dest); o.start(t); o.stop(t + dur + 0.02);
  }
  function noise(t, dur, vol, dest, hp, lp) {
    var s = ac.createBufferSource(), g = ac.createGain(), f = ac.createBiquadFilter(); s.buffer = noiseBuf; s.loop = true;
    f.type = lp ? 'lowpass' : 'highpass'; f.frequency.value = lp || hp || 1000;
    g.gain.setValueAtTime(vol, t); g.gain.exponentialRampToValueAtTime(0.0001, t + dur);
    s.connect(f); f.connect(g); g.connect(dest); s.start(t, Math.random() * 0.3); s.stop(t + dur + 0.02);
  }
  function kick(t, dest, v) { tone('tri', 150, t, 0.13, (v || 1) * 0.9, dest, 42); }
  function snare(t, dest, v) { noise(t, 0.11, (v || 1) * 0.42, dest, 1400); tone('tri', 190, t, 0.06, (v || 1) * 0.3, dest, 110); }
  function hat(t, dest, v) { noise(t, 0.03, (v || 1) * 0.16, dest, 6500); }

  /* ── 악보 ──  '음:길이' (길이는 16분음표 몇 개), '-' 는 쉼. 한 마디 = 16 */
  function seq(str) { var out = [], at = 0; str.split(/\s+/).forEach(function (tk) { if (!tk) return; var q = tk.split(':'), n = parseInt(q[1], 10) || 1; if (q[0] !== '-') out.push([at, midi(q[0]), n]); at += n; }); out.len = at; return out; }
  /* 화음 줄: 마디마다 화음 이름(반 마디씩 둘도 됨)을 받아 베이스 · 반주를 만든다 */
  var CH = { C: [48, 52, 55], Am: [45, 48, 52], F: [41, 45, 48], G: [43, 47, 50], E: [40, 44, 47], Dm: [38, 41, 45], Em: [40, 43, 47] };
  function comp(chords, bassPat, arpStep) {
    var bass = [], arp = [], at = 0;
    chords.forEach(function (name) {                               /* name: 'C' 한 마디, 'F,G' 반 마디씩 */
      var parts = name.split(','), span = 16 / parts.length;
      parts.forEach(function (ch) {
        var c = CH[ch], k;
        for (k = 0; k < span; k += 2) { var b = bassPat[(k / 2) % bassPat.length]; if (b >= 0) bass.push([at + k, c[0] + [0, 7, 12][b], 2]); }
        for (k = 0; k < span; k += arpStep) arp.push([at + k, c[[0, 1, 2, 1][(k / arpStep) % 4]] + 12, arpStep]);
        at += span;
      });
    });
    bass.len = arp.len = at; return [bass, arp];
  }
  var SONGS = {
    /* 지도: 마을을 걷는 느낌 — 다장조, 느긋하게 */
    map: function () {
      var c = comp(['C', 'Am', 'F', 'G', 'C', 'Am', 'F,G', 'C'], [0, -1, 1, 0], 2);
      return { bpm: 104, lead: seq(
        'E5:2 G5:2 C6:4 B5:2 G5:2 E5:4  A5:2 C6:2 E6:4 D6:2 C6:2 A5:4  F5:2 A5:2 C6:4 A5:2 F5:2 A5:4  G5:2 B5:2 D6:4 B5:2 A5:2 G5:4 ' +
        'E5:2 G5:2 C6:2 E6:2 D6:4 C6:4  C6:2 B5:2 A5:4 E5:2 A5:2 C6:4  A5:2 F5:2 C6:4 B5:2 G5:2 D6:4  C6:6 G5:2 E5:2 G5:2 C6:4'),
        leadWave: 'p25', leadVol: 0.5, bass: c[0], arp: c[1], arpVol: 0.16, drums: ['k...h...s...h...', 'k...h.k.s...h.h.'] };
    },
    /* 보스: 가단조, 빠르게 몰아친다 */
    boss: function () {
      var c = comp(['Am', 'Am', 'F', 'G', 'Am', 'Am', 'F', 'E'], [0, 2, 0, 2], 1);
      return { bpm: 148, lead: seq(
        'A4:1 A4:1 E5:2 A4:1 A4:1 D5:2 A4:1 A4:1 C5:2 B4:2 G4:2  A4:1 A4:1 E5:2 A4:1 A4:1 D5:2 C5:2 D5:2 E5:4 ' +
        'F5:2 E5:2 C5:2 A4:2 F5:2 E5:2 C5:4  G5:2 F5:2 D5:2 B4:2 G5:2 F5:2 D5:4 ' +
        'A5:3 E5:1 A5:2 C6:2 B5:3 G5:1 E5:4  A5:3 E5:1 A5:2 C6:2 D6:2 C6:2 B5:2 A5:2 ' +
        'C6:2 A5:2 F5:2 A5:2 C6:2 A5:2 F5:4  B5:2 G#5:2 E5:2 G#5:2 B5:2 E6:2 G#5:4'),
        leadWave: 'p12', leadVol: 0.55, bass: c[0], arp: c[1], arpVol: 0.11, drums: ['k.h.s.h.k.k.s.h.', 'k.h.s.h.k.h.s.ss'] };
    }
  };

  /* ── 되풀이 재생: 조금 앞의 것만 미리 걸어 둔다 ── */
  function startBgm() {
    if (!want || !ready()) return;
    if (playing && playing.name === want.name && playing.tempo === want.tempo && playing.shift === want.shift) return;
    stopBgm();
    var s = SONGS[want.name](), bpm = want.tempo || s.bpm, shift = want.shift || 0, step = 60 / bpm / 4, total = s.lead.len;
    var out = ac.createGain(); out.gain.value = 1; out.connect(music); bus = out;
    var by = {}; function put(list, kind) { list.forEach(function (ev) { (by[ev[0] % total] = by[ev[0] % total] || []).push([kind, ev[1], ev[2]]); }); }
    put(s.lead, 'L'); put(s.bass, 'B'); put(s.arp, 'A');
    var st = { name: want.name, tempo: want.tempo, shift: want.shift, at: 0, t: ac.currentTime + 0.08 }; playing = st;
    function pump() {
      if (playing !== st || !ready()) return;
      while (st.t < ac.currentTime + 0.3) {
        var i = st.at % total, bar = Math.floor(st.at / 16), d = s.drums[bar % s.drums.length].charAt(st.at % 16);
        (by[i] || []).forEach(function (ev) {
          var f = hz(ev[1] + shift), dur = ev[2] * step;
          if (ev[0] === 'L') tone(s.leadWave, f, st.t, dur * 0.92, s.leadVol, out);
          else if (ev[0] === 'B') tone('tri', f, st.t, dur * 0.9, 0.8, out);
          else tone('p25', f, st.t, dur * 0.8, s.arpVol, out);
        });
        if (d === 'k') kick(st.t, out, 0.8); else if (d === 's') snare(st.t, out, 0.8); else if (d === 'h') hat(st.t, out, 0.8);
        st.at++; st.t += step;
      }
    }
    pump(); timer = setInterval(pump, 90);
  }
  function stopBgm() {
    clearInterval(timer); timer = 0; playing = null;
    if (bus) { var b = bus; bus = null; try { b.gain.setValueAtTime(b.gain.value, ac.currentTime); b.gain.linearRampToValueAtTime(0.0001, ac.currentTime + 0.12); } catch (e) {} setTimeout(function () { try { b.disconnect(); } catch (e) {} }, 400); }
  }

  /* ── 효과음 ── */
  var FX = {
    key: function (t, a) { var up = Math.min(12, a || 0); noise(t, 0.035, 0.5, fx, 2500); tone('sq', 200 + up * 14, t, 0.07, 0.55, fx, 70); },             /* 타자 한 글자 — 탕 */
    miss: function (t) { tone('sq', 140, t, 0.06, 0.3, fx, 100); },                                                                                  /* 틀린 글자 */
    ok: function (t, a) { var b = 76 + Math.min(12, a || 0); tone('p25', hz(b), t, 0.07, 0.5, fx); tone('p25', hz(b + 7), t + 0.06, 0.12, 0.5, fx); noise(t, 0.08, 0.3, fx, 3000); },
    combo: function (t) { [84, 88, 91, 96].forEach(function (m, i) { tone('p12', hz(m), t + i * 0.045, 0.09, 0.45, fx); }); },
    bad: function (t) { tone('saw', 120, t, 0.22, 0.5, fx, 70); noise(t, 0.12, 0.3, fx, 0, 900); },
    step: function (t) { tone('p25', 520, t, 0.03, 0.22, fx, 420); },
    bump: function (t) { tone('tri', 110, t, 0.08, 0.6, fx, 60); },
    push: function (t) { noise(t, 0.09, 0.35, fx, 0, 700); tone('tri', 90, t, 0.07, 0.5, fx, 70); },
    put: function (t) { tone('p25', hz(72), t, 0.07, 0.45, fx); tone('p25', hz(79), t + 0.07, 0.12, 0.45, fx); },
    undo: function (t) { tone('p25', 500, t, 0.07, 0.3, fx, 300); },
    pick: function (t) { [76, 81, 88].forEach(function (m, i) { tone('p25', hz(m), t + i * 0.055, 0.1, 0.45, fx); }); },
    gate: function (t) { tone('sq', 300, t, 0.1, 0.3, fx, 200); },
    coin: function (t, a) { var m = 76 + (a || 1) * 2; tone('p25', hz(m), t, 0.05, 0.45, fx); tone('p25', hz(m + 5), t + 0.05, 0.12, 0.45, fx); },
    bomb: function (t) { noise(t, 0.4, 0.8, fx, 0, 1200); tone('tri', 120, t, 0.35, 0.8, fx, 35); },
    tap: function (t, a) { noise(t, 0.03, 0.35, fx, 2000); tone('sq', 170 + Math.min(200, (a || 0) * 1.5), t, 0.06, 0.5, fx, 80); },
    count: function (t) { tone('p25', 660, t, 0.1, 0.45, fx); },
    go: function (t) { tone('p25', 1320, t, 0.22, 0.5, fx); },
    win: function (t) { [72, 76, 79, 84, 79, 84].forEach(function (m, i) { tone('p25', hz(m), t + i * 0.11, i === 5 ? 0.4 : 0.1, 0.5, fx); tone('tri', hz(m - 24), t + i * 0.11, 0.1, 0.6, fx); }); },
    over: function (t) { [67, 64, 60, 55].forEach(function (m, i) { tone('p25', hz(m), t + i * 0.14, 0.16, 0.45, fx); }); },
    perfect: function (t) { noise(t, 0.025, 0.25, fx, 5000); },
    empty: function (t) { tone('sq', 110, t, 0.05, 0.25, fx, 90); }
  };
  function sfx(name, a) { if (muted || !ready() || !FX[name]) return; try { FX[name](ac.currentTime + 0.001, a); } catch (e) {} }
  function note(m, dur) { if (muted || !ready()) return; try { tone('p25', hz(m), ac.currentTime + 0.001, dur || 0.16, 0.5, fx); tone('tri', hz(m - 12), ac.currentTime + 0.001, dur || 0.16, 0.35, fx); } catch (e) {} }

  /* 리듬 게임의 반주 — 북과 베이스를 처음부터 끝까지 한 번에 걸어 둔다. 게임 시계(performance.now)와 같은 순간에 시작한다 */
  var beatBus = null, beatT0 = null;
  function beatStop() { if (beatBus) { try { beatBus.disconnect(); } catch (e) {} beatBus = null; } beatT0 = null; }
  /* 반주가 시작된 뒤 흐른 시간(ms) — "귀에 들리는" 때를 기준으로 한다. nowMs 는 performance.now 와 같은 시계의 시각(글쇠 사건의 timeStamp 도 된다).
     게임이 화면 시계로 노트를 그리면 스피커가 소리를 내기까지의 지연만큼 어긋난다 → 소리 시계에서 그 지연을 빼서 준다. 소리를 쓸 수 없으면 null. */
  function beatClock(nowMs) {
    if (beatT0 === null || !ready()) return null;
    var lat = 0, ct = ac.currentTime, heard;
    try { lat = (typeof ac.outputLatency === 'number' && ac.outputLatency > 0 ? ac.outputLatency : 0) + (typeof ac.baseLatency === 'number' ? ac.baseLatency : 0); } catch (e) {}
    if (!(lat >= 0 && lat < 0.5)) lat = 0;
    heard = ct - lat;
    try {                                    /* 지금 스피커로 나가고 있는 자리를 화면 시계와 짝지어 알려 준다 — 프레임 사이도 매끄럽다 */
      var s = ac.getOutputTimestamp ? ac.getOutputTimestamp() : null;
      if (s && s.contextTime > 0 && s.performanceTime > 0 && typeof nowMs === 'number') {
        var h2 = s.contextTime + (nowMs - s.performanceTime) / 1000;
        if (Math.abs(h2 - heard) < 0.25) heard = h2;
      }
    } catch (e) {}
    return (heard - beatT0) * 1000;
  }
  function beat(bpm, bars, lead) {
    var startMs = performance.now() + 120; beatStop();
    if (!ready()) return startMs;
    var out = ac.createGain(); out.gain.value = 0.9; out.connect(music); beatBus = out;
    var t0 = ac.currentTime + 0.12, e8 = 60 / bpm / 2, prog = [CH.C, CH.Am, CH.F, CH.G];
    beatT0 = t0;
    for (var b = 0; b < bars; b++) for (var k = 0; k < 8; k++) {
      var t = t0 + (b * 8 + k) * e8, c = prog[b % 4];
      if (b < lead) { if (k % 2 === 0) { tone('p25', k === 0 ? 1320 : 880, t, 0.06, 0.4, out); } continue; }     /* 앞마디: 박자만 */
      if (k === 0 || k === 4) kick(t, out); if (k === 2 || k === 6) snare(t, out); hat(t, out);
      if (k === 3 && b % 2 === 1) kick(t, out, 0.7);
      tone('tri', hz(c[k === 2 || k === 6 ? 2 : 0]), t, e8 * 0.85, 0.75, out);
    }
    return startMs;
  }

  /* ── 음소거 ── */
  function paint() {
    btns.forEach(function (b) {
      b.classList.toggle('off', muted); b.setAttribute('aria-pressed', muted ? 'true' : 'false');
      b.textContent = muted ? '🔇 소리 꺼짐' : '🔊 소리 켜짐'; b.title = muted ? '눌러서 소리 켜기' : '눌러서 소리 끄기 (음소거)';
    });
  }
  function setMuted(m) {
    muted = !!m; try { localStorage.setItem('sfpcMute', muted ? '1' : '0'); } catch (e) {}
    if (master) { try { master.gain.cancelScheduledValues(ac.currentTime); master.gain.setValueAtTime(muted ? 0 : 1, ac.currentTime); } catch (e) { master.gain.value = muted ? 0 : 1; } }
    paint();
  }
  function bind(b) { if (!b) return; btns.push(b); b.addEventListener('click', function () { unlock(); setMuted(!muted); b.blur(); }); paint(); }

  /* 브라우저는 사람이 한 번 누른 뒤에야 소리를 낸다 */
  function unlock() {
    if (!init()) return;
    if (ac.state === 'suspended' && !document.hidden) { var p = ac.resume(); if (p && p.then) p.then(startBgm).catch(function () {}); }
    unlocked = true; startBgm();
  }
  ['pointerdown', 'keydown', 'touchend'].forEach(function (ev) { document.addEventListener(ev, unlock, { capture: true, passive: true }); });
  document.addEventListener('visibilitychange', function () {
    if (!ac) return;
    if (document.hidden) { try { ac.suspend(); } catch (e) {} } else if (unlocked) { var p = ac.resume(); if (p && p.then) p.then(startBgm).catch(function () {}); }
  });

  window.SfpcSound = {
    bgm: function (name, opt) { if (!SONGS[name]) return; opt = opt || {}; want = { name: name, tempo: opt.tempo || 0, shift: opt.shift || 0 }; startBgm(); },
    stop: function () { want = null; stopBgm(); },
    sfx: sfx, note: note, beat: beat, beatStop: beatStop, beatClock: beatClock, bind: bind,
    mute: setMuted, isMuted: function () { return muted; }, ready: ready,
    _songs: SONGS, _seq: seq
  };
})();
