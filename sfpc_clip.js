/* ═══════════════════════════════════════════════
   sfpc_clip.js — "이 사이트 안에서 복사한 글"을 기억한다 (12/23)

   붙여넣기를 막은 문제 화면에서도, 이 사이트 안에서 복사 · 잘라내기 · 고르기 한 글은 붙여넣을 수 있다 (judge.js 가 묻는다).
   억울하게 막히는 일이 없도록 사이트의 모든 화면에서 적어 둔다.
     · 적는 것은 글의 지문(길이 + 해시)뿐이다. 글 자체는 어디에도 저장하지 않는다. 공백 · 줄바꿈 차이는 무시한다.
     · 브라우저 저장소에 두어 다른 문제 · 다른 탭에서도 통한다. 저장소를 못 쓰는 브라우저(시크릿 창 등)에서는 화면 안에서만 기억한다.
     · 입력 칸(실행 입력값 · 문의 글 등)에서 복사한 것은 적지 않는다 — 바깥 글을 거기 붙였다가 다시 복사해 오는 길을 막는다.
       (읽기만 하는 칸은 적는다. 코딩 창은 judge.js 가 직접 적는다.)
     · 마우스로 고르기만 한 글도 적는다 — 끌어다 놓기, 가운데 단추 붙여넣기(리눅스)를 위해서다.
   ═══════════════════════════════════════════════ */
(function () {
  'use strict';
  if (window.SfpcClip) return;
  var KEY = 'sfpcCopied', MAX = 600, TTL = 7 * 24 * 3600 * 1000, mem = [];
  function printOf(s) {
    s = String(s == null ? '' : s).replace(/\s+/g, '');
    if (s === '') return '';
    var h1 = 5381, h2 = 52711;
    for (var i = 0; i < s.length; i++) { var c = s.charCodeAt(i); h1 = ((h1 << 5) + h1 + c) | 0; h2 = ((h2 << 5) + h2 ^ c) | 0; }
    return s.length + ':' + (h1 >>> 0).toString(36) + (h2 >>> 0).toString(36);
  }
  function list() {
    var a = []; try { a = JSON.parse(localStorage.getItem(KEY) || '[]'); } catch (e) {}
    if (!Array.isArray(a)) a = [];
    var now = Date.now(), seen = {};
    return a.concat(mem).filter(function (x) { if (!x || !x.p || now - x.t >= TTL || seen[x.p]) return false; seen[x.p] = 1; return true; });
  }
  function remember(text) {
    var p = printOf(text); if (p === '') return;
    var it = { p: p, t: Date.now() };
    mem = mem.filter(function (x) { return x.p !== p; }); mem.push(it); if (mem.length > MAX) mem = mem.slice(-MAX);
    try { var a = list().filter(function (x) { return x.p !== p; }); a.push(it); localStorage.setItem(KEY, JSON.stringify(a.slice(-MAX))); } catch (e) {}
  }
  function known(text) {
    var p = printOf(text); if (p === '') return false;
    return list().some(function (x) { return x.p === p; });
  }
  /* 지금 고른 글 — 입력 칸 안이면 '' (읽기만 하는 칸은 그 안의 고른 글) */
  /* 글자판의 초점이 입력 칸 · 코딩 창에 남아 있어도, 화면의 글(문제 · 예제)을 고른 것이면 그 글 — 입력 칸 안의 값은 들어가지 않는다 */
  function pagePick() {
    var sel = window.getSelection ? window.getSelection() : null;
    if (!sel || !sel.rangeCount || sel.isCollapsed) return '';
    var r = sel.getRangeAt(0), n = r.commonAncestorContainer; n = n && n.nodeType === 1 ? n : (n ? n.parentNode : null);
    if (!n || !n.closest || n.closest('.CodeMirror, input, textarea, [contenteditable=""], [contenteditable="true"]')) return '';
    return r.toString();
  }
  function picked() {
    var a = document.activeElement, tag = a && a.tagName;
    if (a && a.closest && a.closest('.CodeMirror')) return pagePick();              /* 코딩 창의 글은 judge.js 가 적는다 */
    if (tag === 'INPUT' || tag === 'TEXTAREA') {
      if (!a.readOnly) return pagePick();
      try { return String(a.value).slice(a.selectionStart, a.selectionEnd); } catch (e) { return ''; }
    }
    if (a && a.isContentEditable) return pagePick();
    var sel = window.getSelection ? window.getSelection() : null;
    return sel ? String(sel) : '';
  }
  function note() { remember(picked()); }
  document.addEventListener('copy', note, true);
  document.addEventListener('cut', note, true);
  document.addEventListener('dragstart', note, true);
  var t = 0;
  document.addEventListener('selectionchange', function () { clearTimeout(t); t = setTimeout(note, 200); });
  /* 예제의 복사 단추 */
  document.addEventListener('click', function (e) {
    var b = e.target && e.target.closest ? e.target.closest('.copybtn') : null;
    var blk = b ? b.closest('.sblock') : null, pre = blk ? blk.querySelector('pre') : null;
    if (pre) remember(pre.textContent);
  }, true);
  window.SfpcClip = { remember: remember, known: known };
})();
