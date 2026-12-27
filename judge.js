/* ═══════════════════════════════════════════════
   화면들이 함께 쓰는 최소한의 도우미.
   window.API 는 layout.php 가 심어 준다.
   ═══════════════════════════════════════════════ */
const $ = id => document.getElementById(id);
const esc = s => String(s ?? '').replace(/[&<>"]/g, m => ({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;'}[m]));
const sleep = ms => new Promise(r => setTimeout(r, ms));

/* 한 반이 동시에 쓰면 저장이 잠깐 밀릴 수 있다.
   그런 일시적인 실패는 학생에게 보여주지 말고 조용히 다시 시도한다.
   서버가 retry:true 를 주거나, 응답이 JSON 이 아니거나, 연결이 끊긴 경우가 대상. */
async function api(action, data, tries = 4){
  let lastMsg = '요청을 처리하지 못했습니다';

  for (let attempt = 1; attempt <= tries; attempt++){
    let j = null, netFail = false;

    try{
      const r = await fetch(window.API + '?action=' + action, {
        method:'POST',
        headers:{'Content-Type':'application/json','X-Requested-With':'fetch'},
        body: JSON.stringify(data || {})
      });
      const text = await r.text();
      try{
        j = JSON.parse(text);
      }catch(_){
        /* JSON 이 아니면 서버가 오류 페이지를 보낸 것 — 다시 시도할 값어치가 있다 */
        j = { ok:false, error:'서버가 응답하지 않습니다', retry:true };
      }
    }catch(_){
      netFail = true;
    }

    if (netFail){
      lastMsg = '연결이 불안정합니다';
    } else if (j.ok){
      return j;
    } else {
      lastMsg = j.error || lastMsg;
      /* 권한 없음·기간 지남처럼 다시 해도 소용없는 오류는 즉시 알린다 */
      if (!j.retry) throw new Error(lastMsg);
    }

    if (attempt < tries){
      /* 모두가 같은 순간에 몰리지 않도록 간격을 조금씩 흩어 준다 */
      await sleep(300 * attempt + Math.random() * 300);
    }
  }
  throw new Error(lastMsg);
}

/* 목록에서 흔히 쓰는 꼴: 확인 → API 호출 → 페이지 새로고침 */
async function apiThenReload(action, data, confirmMsg){
  if (confirmMsg && !confirm(confirmMsg)) return;
  try{ await api(action, data); location.reload(); }
  catch(e){ alert(e.message); }
}

/* ═══════════════════════════════════════════════
   judge.js — 코드 입력란과 제출 처리

   문제 화면과 평가 화면이 같이 쓴다.

   두 가지를 따로 본다 — 예전에는 하나로 묶여 있어 수업에서는 붙여넣기를
   막을 방법이 아예 없었다.
     data-assess  = "1"  평가다. 통과 횟수를 세고 회차를 관리한다
     data-nopaste = "1"  붙여넣기와 드래그 앤 드롭을 막는다
                         (평가는 언제나, 수업은 묶음 설정에 따라)

   키 입력 수·편집 시간·막힌 붙여넣기 횟수는 언제나 함께 보낸다.
   붙여넣기를 허용한 묶음에서도 기록은 남겨 두어야 나중에 확인할 수 있다.
   ═══════════════════════════════════════════════ */
(function () {
  var box = document.getElementById('submitBox');
  if (!box) return;

  var apiUrl   = window.API;
  var pid      = parseInt(box.dataset.problem, 10);
  var setId    = box.dataset.set ? parseInt(box.dataset.set, 10) : null;
  var assess   = box.dataset.assess === '1';
  var noPaste  = box.dataset.nopaste === '1';
  /* 안내 문구는 서버가 내려 준다 — 수업과 평가가 다르게 나가야 한다 */
  var pasteWhy = box.dataset.pastemsg || '붙여넣기를 할 수 없습니다. 직접 입력하세요.';
  var ta       = document.getElementById('code');
  var langSel  = document.getElementById('lang');
  var btn      = document.getElementById('submitBtn');
  var out      = document.getElementById('result');
  var pasteMsg = document.getElementById('pasteMsg');
  var after    = document.getElementById('afterBtns');

  var keystrokes = 0, pasteBlocked = 0, startedAt = Date.now(), timer = null;
  /* [SFPC] 큰 코딩 창(tall) · 쓰던 코드와 지난 제출 불러오기(keep). 서버가 켜 줄 때만 — 평가에서는 keep 이 꺼져 있다 */
  var tall     = box.dataset.tall === '1';
  var keep     = box.dataset.keep === '1' && !assess;
  var splitEl  = document.getElementById('probSplit');

  /* ═══ 편집기 ═══════════════════════════════════
     CodeMirror 를 textarea 위에 씌운다. 스크립트가 안 뜨면 평범한 textarea 가
     그대로 남아 학생이 코드를 쓸 수 있다 — 평가 중에 입력조차 못 하는 일을 막는다. */
  var ed = null;

  var MODE = {
    python:'text/x-python', c:'text/x-csrc', cpp:'text/x-c++src',
    java:'text/x-java', csharp:'text/x-csharp', kotlin:'text/x-kotlin',
    javascript:'text/javascript', typescript:'text/typescript',
    go:'text/x-go', rust:'text/x-rustsrc', ruby:'text/x-ruby',
    swift:'text/x-swift', pascal:'text/x-pascal', sql:'text/x-sql',
    shell:'text/x-sh', r:'text/x-rsrc'
  };
  function modeOf(langKey) {
    var m = (window.LANG_MODES || {})[langKey] || '';
    return MODE[m] || null;      /* 모르는 언어는 색칠 없이 그냥 글자로 */
  }

  function getCode() { return ed ? ed.getValue() : ta.value; }
  function setCode(v) { if (ed) ed.setValue(v); else ta.value = v; }

  /* 입력란을 비우고 되돌리기(Ctrl+Z) 기록까지 지운다.
     기록이 남으면 Ctrl+Z 한 번에 방금 낸 코드가 통째로 돌아와,
     다시 치지 않고 회차를 채울 수 있다. */
  function resetCode() {
    if (ed) {
      ed.setValue('');
      ed.clearHistory();
    } else {
      /* 편집기가 뜨지 않은 경우: 브라우저 입력칸의 되돌리기 기록은 지울 방법이 없어
         같은 입력칸을 새것으로 바꿔 끼운다 (붙여넣기 차단 등 이벤트는 다시 붙인다) */
      var fresh = ta.cloneNode(false);
      fresh.value = '';
      ta.parentNode.replaceChild(fresh, ta);
      ta = fresh;
      bindTextarea();
      fitEditor();
    }
  }
  function focusCode() { if (ed) ed.focus(); else ta.focus(); }

  function countKey(e) {
    if (e.key && (e.key.length === 1 || e.key === 'Enter' || e.key === 'Backspace')) keystrokes++;
  }
  /* 화면 안에서 복사한 글은 붙여넣을 수 있다 (12/20 · 12/23).
     이 사이트 안에서 복사 · 잘라내기 · 고르기 한 글의 지문을 sfpc_clip.js 가 적어 둔다 (사이트의 모든 화면에서).
     붙여넣으려는 글이 그 가운데 하나와 같으면 막지 않는다. 다른 창 · 다른 사이트에서 복사한 글은 적힌 것이 없으므로 막힌다.
     코딩 창에서 복사 · 잘라내기 · 고르기 한 것은 여기서 적는다 (편집기는 고른 글을 따로 들고 있어서). */
  var ClipLocal = (function () {                                  /* sfpc_clip.js 를 못 읽었을 때: 이 화면 안에서만 기억한다 */
    var m = {}; function k(s) { return String(s == null ? '' : s).replace(/\s+/g, ''); }
    return { remember: function (s) { s = k(s); if (s !== '') m[s] = 1; }, known: function (s) { s = k(s); return s !== '' && m[s] === 1; } };
  })();
  var Clip = {                                                    /* 부를 때마다 찾는다 — 두 곳에 모두 적고, 어느 한 곳에라도 있으면 안의 글이다 */
    remember: function (s) { ClipLocal.remember(s); if (window.SfpcClip) window.SfpcClip.remember(s); },
    known: function (s) { return ClipLocal.known(s) || !!(window.SfpcClip && window.SfpcClip.known(s)); }
  };
  function edPicked(lineIfNone) {
    if (ed) {
      var sel = ed.getSelections ? ed.getSelections().join('\n') : ed.getSelection();
      if (sel === '' && lineIfNone) { var cur = ed.getCursor(); sel = ed.getLine(cur.line) + '\n'; }   /* 고른 것 없이 복사하면 그 줄 */
      return sel;
    }
    return ta.value.slice(ta.selectionStart, ta.selectionEnd);
  }
  function onCopy(e) {
    var t = e.target, inEd = ed ? ed.getWrapperElement().contains(t) : t === ta;
    if (inEd) Clip.remember(edPicked(true));
  }
  document.addEventListener('copy', onCopy, true);
  document.addEventListener('cut', onCopy, true);
  /* 붙여넣기를 막을 때 띄우는 창 (12/23) — "확인"을 눌러야 닫힌다. 바깥을 누르거나 Esc 로는 닫히지 않는다.
     창이 떠 있는 동안의 시도는 창을 더 띄우지 않고 세기만 한다. 뜨는 순간 서버에도 한 줄 남긴다 (제출하지 않아도 남게). */
  var pasteModal = box.dataset.pastemodal === '1', modalEl = null, lastLog = 0;
  function logTry(kind) {
    if (!pasteModal || modalEl) return;                           /* 창이 이미 떠 있으면 같은 시도로 본다 */
    try { fetch(apiUrl + '?action=paste_try', { method: 'POST', headers: {'Content-Type': 'application/json'}, body: JSON.stringify({ problem_id: pid, set_id: setId, kind: kind }) }).catch(function () {}); } catch (x) {}
  }
  function pasteAlert() {
    if (modalEl) return;
    modalEl = document.createElement('div'); modalEl.className = 'sfpc-ai-modal'; modalEl.setAttribute('role', 'alertdialog'); modalEl.setAttribute('aria-modal', 'true'); modalEl.setAttribute('aria-labelledby', 'aiPasteT');
    var lines = (box.dataset.pastetext || pasteWhy).split('\n');
    modalEl.innerHTML = '<div class="in"><div class="ic" aria-hidden="true">!</div><h2 id="aiPasteT"></h2><div class="body"></div><button type="button" class="ok">확인</button></div>';
    modalEl.querySelector('h2').textContent = lines[0];
    lines.slice(1).forEach(function (l) { var p = document.createElement('p'); p.textContent = l; modalEl.querySelector('.body').appendChild(p); });
    document.body.appendChild(modalEl);
    var okBtn = modalEl.querySelector('.ok');
    function close() { document.removeEventListener('keydown', trap, true); modalEl.remove(); modalEl = null; focusCode(); }
    function trap(e) {                                             /* 창이 떠 있는 동안에는 확인 단추만 쓸 수 있다 */
      if (e.target === okBtn && (e.key === 'Enter' || e.key === ' ')) return;
      e.preventDefault(); e.stopPropagation(); okBtn.focus();
    }
    document.addEventListener('keydown', trap, true);
    okBtn.addEventListener('click', close);
    setTimeout(function () { if (modalEl) okBtn.focus(); }, 0);
  }
  function pasteGate(e) {
    var cd = e && (e.clipboardData || window.clipboardData), text = '', files = 0;
    try { text = cd ? cd.getData('text') : ''; files = cd && cd.files ? cd.files.length : 0; } catch (x) {}
    if (Clip.known(text)) return;                                  /* 이 사이트 안에서 복사한 글 */
    if (text.replace(/\s+/g, '') === '' && !files) { if (e && e.preventDefault) e.preventDefault(); if (e) e.codemirrorIgnore = true; return; }   /* 빈 클립보드 — 붙일 것이 없다 */
    blockPaste(e, 'paste');
  }
  /* 끌어다 놓기 — 코딩 창 안에서 끌어 옮기는 것, 이 사이트의 글을 끌어 오는 것은 둔다 */
  function dropGate(e) {
    var dt = e && e.dataTransfer, text = '', files = 0;
    try { text = dt ? dt.getData('text') : ''; files = dt && dt.files ? dt.files.length : 0; } catch (x) {}
    if (!files && text !== '' && (Clip.known(text) || (ed && text === ed.getSelection()))) return;
    blockPaste(e, 'drop');
  }
  function blockPaste(e, kind) {
    if (e && e.preventDefault) e.preventDefault();
    if (e) e.codemirrorIgnore = true;
    pasteBlocked++;
    logTry(kind || 'paste');
    if (pasteModal) { pasteAlert(); return; }
    if (pasteMsg) {
      pasteMsg.textContent = pasteWhy;
      clearTimeout(pasteMsg._t);
      pasteMsg._t = setTimeout(function () { pasteMsg.textContent = ''; }, 3000);
    }
  }

  if (window.CodeMirror) {
    ed = CodeMirror.fromTextArea(ta, {
      lineNumbers: true,
      mode: modeOf(langSel.value),
      indentUnit: 4, tabSize: 4, indentWithTabs: false,
      matchBrackets: true, autoCloseBrackets: true, styleActiveLine: true,
      lineWrapping: false,
      extraKeys: {
        Tab: function (cm) {
          if (cm.somethingSelected()) cm.indentSelection('add');
          else cm.execCommand('insertSoftTab');
        },
        'Shift-Tab': function (cm) { cm.indentSelection('subtract'); },
        'Ctrl-Enter': function () { btn.click(); },
        'Cmd-Enter':  function () { btn.click(); }
      }
    });
    ed.on('keydown', function (cm, e) { countKey(e); });
    /* 코드창과 버튼 줄을 묶은 테두리에 초점 표시 */
    var frame = document.getElementById('edFrame');
    if (frame) {
      ed.on('focus', function () { frame.classList.add('focus'); });
      ed.on('blur',  function () { frame.classList.remove('focus'); });
    }
    if (noPaste) {
      ed.on('paste', function (cm, e) { pasteGate(e); });
      ed.on('drop',  function (cm, e) { dropGate(e); });
    }
    /* 코딩 창에서 고른 글 · 끌기 시작한 글도 적어 둔다 (끌어 옮기기, 가운데 단추 붙여넣기) */
    var selT = 0;
    ed.on('cursorActivity', function () { if (!ed.somethingSelected()) return; clearTimeout(selT); selT = setTimeout(function () { Clip.remember(edPicked(false)); }, 200); });
    ed.on('dragstart', function () { Clip.remember(edPicked(false)); });

    /* ── [SFPC] 편집기 손질 (12/27) ─────────────────────────────
       · Backspace: 줄 맨 앞 들여쓰기 안에서는 한 번에 한 단계(4칸)씩 지운다.
       · 따옴표: 문자열 안에서 치는 따옴표는 닫는 것 하나만 넣는다 ("합계: 뒤에서 " 를 치면 "" 가 되던 것).
       · Ctrl+/ 주석 켜고 끄기, Alt+↑↓ 줄 옮기기.
       · 들여쓰기 안내선, 고른 이름과 같은 이름 강조, 실행 오류가 난 줄 표시(markErr). */
    var IND = 4;
    function leadOnly(cm) { var c = cm.getCursor(); return !cm.somethingSelected() && c.ch > 0 && /^ +$/.test(cm.getLine(c.line).slice(0, c.ch)); }
    function quoteKey(q) {
      return function (cm) {
        if (cm.somethingSelected() || cm.getOption('readOnly')) return CodeMirror.Pass;
        var c = cm.getCursor(), line = cm.getLine(c.line);
        if (line.charAt(c.ch) === q) return CodeMirror.Pass;                       /* 바로 뒤가 같은 따옴표면 넘어가기(원래 동작) */
        var tok = cm.getTokenAt(c), isStr = /\bstring\b/.test(tok.type || '');
        if (!isStr) return CodeMirror.Pass;
        var body = tok.string.replace(/^[A-Za-z]{1,2}(?=['"])/, ''), open = body.charAt(0);
        var closed = body.length >= 2 && body.charAt(body.length - 1) === open && body.charAt(body.length - 2) !== '\\';
        if (c.ch < tok.end || !closed) { cm.replaceSelection(q); return; }          /* 문자열 안, 또는 아직 닫히지 않은 문자열의 끝 → 하나만 */
        return CodeMirror.Pass;
      };
    }
    function cmtMark() { return /^(py|python)/.test(String(langSel.value)) ? '#' : '//'; }
    function toggleComment(cm) {
      var mk = cmtMark(), from = cm.getCursor('from').line, to = cm.getCursor('to'), end = to.line - (to.ch === 0 && to.line > from ? 1 : 0), i, all = true, any = false;
      var re = new RegExp('^(\\s*)' + mk.replace(/\//g, '\\/') + ' ?');
      for (i = from; i <= end; i++) { var l = cm.getLine(i); if (l.trim() === '') continue; any = true; if (!re.test(l)) all = false; }
      if (!any) return;
      cm.operation(function () {
        var min = 1e9; for (i = from; i <= end; i++) { var t = cm.getLine(i); if (t.trim() !== '') min = Math.min(min, t.match(/^\s*/)[0].length); }
        for (i = from; i <= end; i++) {
          var l2 = cm.getLine(i); if (l2.trim() === '') continue;
          if (all) { var m = re.exec(l2); cm.replaceRange('', { line: i, ch: m[1].length }, { line: i, ch: m[0].length }); }
          else cm.replaceRange(mk + ' ', { line: i, ch: min });
        }
      });
    }
    function moveLines(cm, dir) {
      var a = cm.getCursor('anchor'), h = cm.getCursor('head'), from = Math.min(a.line, h.line), to = Math.max(a.line, h.line);
      if ((a.line > h.line ? a : h).ch === 0 && to > from) to--;
      if ((dir < 0 && from === 0) || (dir > 0 && to === cm.lastLine())) return;
      cm.operation(function () {
        if (dir < 0) { var up = cm.getLine(from - 1); cm.replaceRange('', { line: from - 1, ch: 0 }, { line: from, ch: 0 }); cm.replaceRange('\n' + up, { line: to - 1, ch: cm.getLine(to - 1).length }); }
        else { var dn = cm.getLine(to + 1); cm.replaceRange('', { line: to, ch: cm.getLine(to).length }, { line: to + 1, ch: dn.length }); cm.replaceRange(dn + '\n', { line: from, ch: 0 }); }
        cm.setSelection({ line: a.line + dir, ch: a.ch }, { line: h.line + dir, ch: h.ch });
      });
    }
    var km = {
      Backspace: function (cm) {
        if (!leadOnly(cm)) return CodeMirror.Pass;
        var c = cm.getCursor(), back = ((c.ch - 1) % IND) + 1;
        cm.replaceRange('', { line: c.line, ch: c.ch - back }, c);
      },
      'Ctrl-/': toggleComment, 'Cmd-/': toggleComment,
      'Alt-Up': function (cm) { moveLines(cm, -1); }, 'Alt-Down': function (cm) { moveLines(cm, 1); }
    };
    km["'\"'"] = quoteKey('"'); km["'''"] = quoteKey("'");
    ed.addKeyMap(km);
    /* 들여쓰기 안내선 — 줄 맨 앞의 공백 4칸마다 */
    ed.addOverlay({ token: function (st) {
      var lv = st.pos / IND;      /* 이웃한 칸이 한 덩어리로 합쳐지지 않게 번갈아 다른 이름을 준다 */
      if (st.string.slice(0, st.pos).trim() === '' && st.pos % IND === 0 && st.match('    ')) return 'indent-guide ig' + (lv % 2);
      st.skipToEnd(); return null;
    } });
    /* 같은 이름 강조 — 이름 하나를 골랐을 때(두 번 누르기 등) */
    var sameOv = null, sameT = 0;
    ed.on('cursorActivity', function () {
      clearTimeout(sameT);
      sameT = setTimeout(function () {
        var w = ed.somethingSelected() && ed.listSelections().length === 1 ? ed.getSelection() : '';
        if (sameOv) { ed.removeOverlay(sameOv); sameOv = null; }
        if (!/^[A-Za-z_][A-Za-z0-9_]{0,40}$/.test(w)) return;
        var re = new RegExp('^' + w + '(?![A-Za-z0-9_])');
        sameOv = { token: function (st) {
          if ((st.pos === 0 || !/[A-Za-z0-9_]/.test(st.string.charAt(st.pos - 1))) && st.match(re)) return 'samename';
          st.next(); return null;
        } };
        ed.addOverlay(sameOv);
      }, 120);
    });
    ed.on('change', function () { markErr(''); });
  }

  /* 실행 오류 글에서 줄 번호를 찾아 그 줄을 빨갛게 표시한다. 빈 글이면 지운다. (Python: line N · C/C++: 파일:N:열: error) */
  var errLines = [];
  function markErr(text) {
    if (!ed) return;
    errLines.forEach(function (h) { ed.removeLineClass(h, 'background', 'cm-errline'); ed.removeLineClass(h, 'gutter', 'cm-errgut'); }); errLines = [];
    if (!text) return;
    var n = 0, m, re1 = /File "[^"]*", line (\d+)/g, last = null;
    while ((m = re1.exec(text))) last = m;
    if (last) n = parseInt(last[1], 10);
    else { m = /(?:^|[\s\/])[\w.\-]+\.(?:c|cc|cpp|cxx):(\d+):\d+: (?:fatal )?error/m.exec(text); if (m) n = parseInt(m[1], 10); }
    if (!(n >= 1 && n <= ed.lineCount())) return;
    var h = ed.getLineHandle(n - 1); ed.addLineClass(h, 'background', 'cm-errline'); ed.addLineClass(h, 'gutter', 'cm-errgut'); errLines.push(h);
  }

  /* textarea 에 거는 이벤트. 편집기가 있든 없든 건다.
     되돌리기 기록을 지우려고 입력칸을 새것으로 바꿔 끼울 때 다시 부른다 (resetCode). */
  function bindTextarea() {
    if (!ed) {
      /* 편집기가 없을 때의 최소 동작: Tab 은 공백 네 칸 */
      ta.addEventListener('keydown', function (e) {
        if (e.key !== 'Tab') return;
        e.preventDefault();
        var s = ta.selectionStart, t = ta.selectionEnd;
        ta.value = ta.value.slice(0, s) + '    ' + ta.value.slice(t);
        ta.selectionStart = ta.selectionEnd = s + 4;
      });
      ta.addEventListener('input', function () { fitEditor(); });
    }
    ta.addEventListener('keydown', countKey);
    if (noPaste) {
      ta.addEventListener('paste', pasteGate);
      ta.addEventListener('drop',  dropGate);
    }
    /* 편집기가 없을 때를 위한 Ctrl+Enter */
    ta.addEventListener('keydown', function (e) {
      if ((e.ctrlKey || e.metaKey) && e.key === 'Enter') { e.preventDefault(); btn.click(); }
    });
  }
  bindTextarea();

  /* ── 편집기 높이 ──
     코드 줄 수 + 1줄 (최소 7줄). 줄이 늘고 줄 때마다 따라간다.
     수업에서 코드와 실행 결과를 한 화면에 함께 보려는 것. */
  var MIN_ROWS = 7, EXTRA_ROWS = 1;
  /* [SFPC] 큰 코딩 창: 높이를 화면에 맞춰 고정하고, 긴 코드는 창 안에서 스크롤한다.
     나란히 볼 때는 화면 바닥까지, 넓게 볼 때는 화면 높이 거의 전부.
     좁은 화면(980px 이하, 휴대폰)은 예전처럼 줄 수를 따라간다. */
  function tallHeight() {
    if (!tall || !ed || !splitEl || window.innerWidth <= 980) return 0;
    var fr = document.getElementById('edFrame'), bar = fr.querySelector('.edbar');
    var barH = bar ? bar.offsetHeight : 46;
    if (splitEl.classList.contains('wide')) return Math.max(320, window.innerHeight - barH - 110);
    /* 문제를 막 열었을 때(맨 위) 코딩 창과 제출 단추가 화면 바닥에 딱 닿는 높이.
       문제가 길어 아래로 내려가면 오른쪽 칸이 화면 위에 붙고, 그 아래 남는 자리에 채점 결과 · 실행 결과가 나온다. */
    var pane = box.closest('.pane');
    var above = fr.getBoundingClientRect().top - pane.getBoundingClientRect().top + pane.scrollTop;
    var paneTop = splitEl.getBoundingClientRect().top + window.pageYOffset;
    return Math.max(300, window.innerHeight - paneTop - above - barH - 14);
  }
  function fitEditor() {
    var th = tallHeight();
    if (th) { ed.getWrapperElement().style.minHeight = '0'; ed.setSize(null, th); return; }
    if (ed) {
      var rows = Math.max(ed.lineCount() + EXTRA_ROWS, MIN_ROWS);
      /* 높이를 딱 정해 주어야 줄 번호 칸이 바닥까지 이어진다.
         + 8 은 줄 영역 위아래 여백(4px씩). 긴 줄이 있으면 가로 스크롤바가 남는 1줄 위에 놓인다. */
      ed.getWrapperElement().style.minHeight = '0';
      ed.setSize(null, Math.ceil(rows * ed.defaultTextHeight()) + 8);
    } else {
      var n  = ta.value.split('\n').length;
      var fs = parseFloat(ta.style.fontSize) || 13.5;
      ta.style.minHeight = Math.ceil(Math.max(n + EXTRA_ROWS, MIN_ROWS) * fs * 1.6 + 26) + 'px';
    }
  }
  if (ed) {
    var lastLines = -1;
    ed.on('change', function () {
      if (ed.lineCount() !== lastLines) { lastLines = ed.lineCount(); fitEditor(); }
    });
  }   /* 편집기가 없을 때는 bindTextarea 가 input 이벤트에 건다 */
  fitEditor();

  /* ── 글자 크기 ── */
  (function () {
    var box2 = document.getElementById('fsBtns');
    if (!box2) return;
    box2.hidden = false;
    var size = 13.5;
    try { size = parseFloat(localStorage.getItem('edFontSize')) || 13.5; } catch (e) {}

    function apply() {
      size = Math.max(11, Math.min(24, size));
      document.documentElement.style.setProperty('--edfs', size + 'px');
      ta.style.fontSize = size + 'px';
      if (ed) ed.refresh();
      fitEditor();   /* 글자 크기가 바뀌면 한 줄 높이도 바뀐다 */
      try { localStorage.setItem('edFontSize', String(size)); } catch (e) {}
    }
    window.SfpcEdFont = { get: function () { return size; }, set: function (v) { size = parseFloat(v) || 13.5; apply(); return size; } };   /* [SFPC] 꾸미기 창의 글씨 크기 */
    document.getElementById('fsUp').addEventListener('click', function () { size += 1; apply(); });
    document.getElementById('fsDown').addEventListener('click', function () { size -= 1; apply(); });
    apply();
  })();

  /* [SFPC] 넓게 보기 — 문제 · 예제 아래에 코딩 창을 크게. 고른 모양은 이 컴퓨터에 기억한다 */
  (function () {
    var wb = document.getElementById('wideBtn');
    if (!tall || !wb || !splitEl) return;
    function paint() {
      var w = splitEl.classList.contains('wide');
      wb.textContent = w ? '나란히 보기' : '넓게 보기';
      wb.title = w ? '문제와 코딩 창을 좌우로 놓습니다' : '문제 아래에 코딩 창을 크게 놓습니다';
      wb.hidden = window.innerWidth <= 980;
      if (ed) ed.refresh();
      fitEditor();
    }
    try { if (localStorage.getItem('sfpcWide') === '1') splitEl.classList.add('wide'); } catch (e) {}
    wb.addEventListener('click', function () {
      var w = splitEl.classList.toggle('wide');
      try { localStorage.setItem('sfpcWide', w ? '1' : '0'); } catch (e) {}
      paint();
      if (w) document.getElementById('edFrame').scrollIntoView({ block: 'end' });
    });
    var rt = null;
    window.addEventListener('resize', function () { clearTimeout(rt); rt = setTimeout(paint, 120); });
    paint();
    setTimeout(fitEditor, 300);   /* 글꼴이 늦게 뜨면 줄 높이가 달라진다 */
  })();

  /* [SFPC] 쓰던 코드 · 이전 제출
     ① 쓰는 중인 코드는 이 브라우저에 저절로 보관한다 (계정 · 문제 · 묶음별). 새로 고치거나 다른 문제에 다녀와도 남아 있다.
     ② '이전 제출' 을 누르면 그 코드와 언어가 들어온다. 되돌리기는 Ctrl+Z.
     ③ 문제를 열었을 때 보관된 코드가 없으면 마지막 제출을 불러온다.
     붙여넣기를 막은 묶음에서도 쓴다 — 자기가 친 코드를 이어 쓰는 것이다. 평가에서는 쓰지 않는다. */
  (function () {
    if (!keep) return;
    var KEY = 'sfpcDraft:' + (box.dataset.uid || '0') + ':' + pid + ':' + (setId || 0);
    var msg = document.getElementById('keepMsg'), clr = document.getElementById('keepClear'), prev = document.getElementById('prevSubs');
    var saveT = null, quiet = false;
    function say(t) { if (msg) msg.textContent = t || ''; if (clr) clr.hidden = getCode() === ''; fitEditor(); /* 안내 줄이 생기면 창 높이를 다시 맞춘다 */ }
    function save() {
      var c = getCode();
      try {
        if (c.trim() === '') localStorage.removeItem(KEY);
        else if (c.length < 200000) localStorage.setItem(KEY, JSON.stringify({ l: langSel.value, c: c, t: Date.now() }));
      } catch (e) {}
      if (clr) clr.hidden = c === '';
    }
    function later() { if (quiet) return; clearTimeout(saveT); saveT = setTimeout(save, 500); }
    function put(code, lang, fresh) {
      if (lang && langSel.querySelector('option[value="' + lang + '"]')) {
        langSel.value = lang;
        if (ed) ed.setOption('mode', modeOf(lang));
      }
      quiet = true; setCode(code); quiet = false;
      if (fresh && ed) ed.clearHistory();   /* 처음 불러온 것은 되돌리기의 바닥 — Ctrl+Z 로 빈 창이 되지 않게 */
      if (!ed) fitEditor();
      save();
    }
    function fetchSub(id, done) {
      fetch(apiUrl + '?action=my_source&id=' + id + '&pid=' + pid)
        .then(function (r) { return r.json(); })
        .then(function (j) { if (j.ok) done(j); else say(j.error || '불러오지 못했습니다'); })
        .catch(function () { say('불러오지 못했습니다. 다시 눌러 주세요.'); });
    }
    if (ed) ed.on('change', later); else document.addEventListener('input', function (e) { if (e.target && e.target.id === 'code') later(); });
    langSel.addEventListener('change', later);
    window.addEventListener('pagehide', function () { clearTimeout(saveT); save(); });

    if (prev) prev.addEventListener('click', function (e) {
      var b = e.target.closest ? e.target.closest('.pchip') : null;
      if (!b) return;
      var when = b.textContent.replace(/\s+/g, ' ').trim();
      fetchSub(b.dataset.sub, function (j) { put(j.source, j.lang, false); say(when + ' 을 불러왔습니다 · 되돌리려면 Ctrl+Z'); focusCode(); });
    });
    if (clr) clr.addEventListener('click', function () { setCode(''); save(); say('비웠습니다 · 되돌리려면 Ctrl+Z'); focusCode(); });

    var d = null;
    try { d = JSON.parse(localStorage.getItem(KEY) || 'null'); } catch (e) {}
    if (d && typeof d.c === 'string' && d.c.trim() !== '') { put(d.c, d.l, true); say('쓰던 코드를 불러왔습니다'); }
    else {
      var first = prev ? prev.querySelector('.pchip') : null;
      if (first) fetchSub(first.dataset.sub, function (j) { if (getCode() === '') { put(j.source, j.lang, true); say('마지막 제출을 불러왔습니다'); } });
    }
  })();

  /* 언어를 바꾸면 문법 색칠도 따라간다. 코드는 저장하지 않으므로 그대로 둔다. */
  langSel.addEventListener('change', function () {
    if (ed) ed.setOption('mode', modeOf(langSel.value));
  });

  /* ── 결과 표시 ── */
  function show(html) {
    out.innerHTML = html; out.hidden = false;
    if (tall && out.scrollIntoView) out.scrollIntoView({ block: 'nearest' });   /* [SFPC] 붙어 있는 칸 안에서 결과가 보이게 */
  }

  /* 채점이 진행 중인지 (제출 ~ 결과가 나올 때까지).
     실행을 눌러도 이 동안에는 결과 상자를 숨기지 않는다 — 판정을 못 보고 지나치지 않게. */
  var judging = false;

  /* [실행]을 누르면 지난 채점 결과를 치운다 (1.16.0).
     코드를 고친 뒤 실행하는 것이라 예전 판정이 남아 있으면 지금 코드의 결과로 착각하기 쉽다.
     기록은 '내 제출'에 남고, 틀린 곳 비교도 거기서 다시 볼 수 있다. */
  function hideResult() {
    if (judging) return;
    out.hidden = true; out.innerHTML = '';
  }

  function esc(s) {
    return String(s == null ? '' : s)
      .replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;');
  }

  /* 평가에서 통과했을 때 — 다음 회차를 위해 입력란을 비운다.
     붙여넣기가 막혀 있으므로, 비우면 다시 손으로 쳐야 한다.
     학생이 자기 코드를 확인할 시간을 주려고 자동으로 지우지 않고 버튼을 둔다. */
  function nextRound() {
    resetCode();
    keystrokes = 0; pasteBlocked = 0; startedAt = Date.now();
    out.hidden = true; out.innerHTML = '';
    if (after) after.innerHTML = '';
    if (typeof freeBtn === 'function') freeBtn(); else btn.disabled = false;
    focusCode();
  }

  function renderResult(j) {
    var mark = {AC:'✓', WA:'✕', TLE:'⏱', MLE:'▣', RE:'⚠', CE:'⚠', IE:'⚠'}[j.verdict] || '';
    var h = '<div class="rbox ' + (j.verdict === 'AC' ? 'ok' : 'bad') + '">';
    h += '<div class="rhead"><span class="v v-' + esc(j.verdict) + '">'
       + esc(mark + ' ' + j.verdict) + '</span> <b>' + esc(j.label) + '</b></div>';

    var meta = [];
    if (j.time !== null) meta.push(j.time.toFixed(3) + ' 초');
    if (j.memory) meta.push(j.memory.toLocaleString() + ' KB');
    if (meta.length) h += '<div class="rmeta">' + esc(meta.join('  ·  ')) + '</div>';

    if (j.message && j.message.trim() !== '') {
      h += '<pre class="rmsg">' + esc(j.message.trim()) + '</pre>';
    }

    /* 평가에서 통과했을 때 회차 진행 상황을 함께 적는다 */
    if (assess && j.verdict === 'AC' && j.assess) {
      h += '<div class="rmeta">' + j.assess.ac + ' / ' + j.assess.need + '회 통과</div>';
    }

    /* 틀렸을 때 어긋난 자리를 보여준다 */
    if (j.diff) h += diffHtml(j.diff);

    h += '</div>';
    show(h);
  }

  /* 입력 · 기대 출력 · 내 출력을 나란히.
     처음 갈리는 줄에 표시를 해서 눈에 들어오게 한다. */
  function diffHtml(d) {
    if (d.mode === 'toolong') {
      return '<div class="diffbox"><p class="dnote only">출력이 너무 길어 비교를 보여주지 않습니다.</p></div>';
    }

    function lines(rows, more1, more2) {
      var s = '<div class="dlines">';
      if (more1) s += '<div class="dmore">…</div>';
      rows.forEach(function (r) {
        s += '<div class="dline' + (r.d ? ' on' : '') + '">'
           + '<span class="dn">' + r.n + '</span>'
           + '<span class="dt">' + (r.t === '' ? '<i>(빈 줄)</i>' : esc(r.t)) + '</span></div>';
      });
      if (!rows.length) s += '<div class="dline"><span class="dn"></span><span class="dt"><i>(출력 없음)</i></span></div>';
      if (more2) s += '<div class="dmore">…</div>';
      return s + '</div>';
    }

    var h = '<div class="diffbox">';
    /* 문구 (1.6.1): 입력 칸이 있을 때만 '아래 입력에 대한' 을 붙인다 */
    var hasIn = d.input !== undefined && d.input !== null && d.input !== '';
    h += '<div class="dhead">' + (hasIn ? '아래 입력에 대한 ' : '') + '출력 결과가 '
       + (d.line ? d.line + '번째 줄부터 ' : '') + '다릅니다.</div>';

    if (hasIn) {
      h += '<div class="dsec"><div class="dcap">입력</div>'
         + '<pre class="dpre">' + esc(d.input) + '</pre></div>';
    }
    h += '<div class="dcols">'
       + '<div class="dsec"><div class="dcap">기대한 출력'
       + '<span class="small muted"> ' + d.exp_n + '줄</span></div>'
       + lines(d.exp, d.before, d.after) + '</div>'
       + '<div class="dsec"><div class="dcap">내 출력'
       + '<span class="small muted"> ' + d.got_n + '줄</span></div>'
       + lines(d.got, d.before, d.after) + '</div>'
       + '</div>';

    if (d.mode === 'window') {
      h += '<p class="dnote">출력이 길어 다른 부분 앞뒤만 보여줍니다.</p>';
    }
    return h + '</div>';
  }

  /* 통과한 뒤에는 제출 버튼을 잠그고, 다음에 할 일을 그 옆에 띄운다.
     평가에서 같은 코드를 그대로 다시 눌러 회차를 채우는 것을 막기 위해서다. */
  function afterAC(a) {
    btn.disabled = true;
    if (!after) return;
    if (a.ac >= a.need) {
      after.innerHTML = '<a class="btn primary" href="set.php?id=' + setId + '">문제 목록으로</a>'
        + '<span class="small muted">' + a.need + '회를 모두 통과했습니다</span>';
    } else {
      after.innerHTML = '<button class="btn primary" type="button" id="nextBtn">다음 회차 시작</button>'
        + '<span class="small muted">코드를 처음부터 다시 입력합니다</span>';
      document.getElementById('nextBtn').addEventListener('click', nextRound);
    }
  }

  /* ── 다시 제출까지의 시간 (12/23) ──
     같은 문제는 COOL 초에 한 번 낼 수 있다 (서버가 막는다). 왜 못 누르는지 보이도록, 제출 단추가 그 시간 동안 차오르는 게이지가 된다.
     채점이 끝나도 시간이 남았으면 단추는 잠겨 있고, 시간이 다 되어도 채점 중이면 잠겨 있다. */
  var COOL = parseInt(box.dataset.cool || '0', 10) || 0, coolUntil = 0, coolT = 0, btnText = btn.textContent, wantFree = !btn.disabled;
  function paintBtn() {
    var left = coolUntil - Date.now();
    if (left > 0) {
      btn.disabled = true; btn.classList.add('cooling');
      btn.style.setProperty('--cool', Math.max(0, Math.min(100, 100 - left / (COOL * 10))).toFixed(1) + '%');
      btn.textContent = '다시 제출까지 ' + Math.ceil(left / 1000) + '초';
      return;
    }
    clearInterval(coolT); coolT = 0; coolUntil = 0;
    btn.classList.remove('cooling'); btn.style.removeProperty('--cool'); btn.textContent = btnText;
    btn.disabled = !wantFree;
  }
  function startCool(sec) {
    if (!COOL || sec <= 0) return;
    coolUntil = Date.now() + sec * 1000; clearInterval(coolT); coolT = setInterval(paintBtn, 100); paintBtn();
  }
  function freeBtn() { wantFree = true; paintBtn(); }             /* 단추를 푼다 — 시간이 남았으면 그때까지는 잠긴 채 */
  function lockBtn() { wantFree = false; btn.disabled = true; }
  if (parseFloat(box.dataset.coolleft || '0') > 0) startCool(parseFloat(box.dataset.coolleft));   /* 방금 내고 새로 고친 경우 */

  /* ── 결과가 나올 때까지 물어본다 ── */
  function poll(id, tries) {
    fetch(apiUrl + '?action=poll&id=' + id)
      .then(function (r) { return r.json(); })
      .then(function (j) {
        if (!j.ok) { judging = false; show('<div class="note err">' + esc(j.error) + '</div>'); freeBtn(); return; }
        if (!j.done) {
          if (tries > 180) {
            judging = false;
            show('<div class="note err">채점이 너무 오래 걸립니다. 선생님께 알려주세요.</div>');
            freeBtn(); return;
          }
          setTimeout(function () { poll(id, tries + 1); }, 1000);
          return;
        }
        judging = false;
        renderResult(j);
        if (assess && j.verdict === 'AC' && j.assess) afterAC(j.assess);
        else freeBtn();
        /* [SFPC] 월드의 마지막 문제를 맞히면 보스로 가는 단추를 제출 단추 옆에 띄운다 */
        if (!assess && j.verdict === 'AC' && box.dataset.boss && after) {
          after.innerHTML = '<a class="btn bossgo" id="bossGo" href="' + box.dataset.boss + '">보스에게 도전 →</a>';
        }
        /* [SFPC] 공부하기: 맞히면 '다음 문제' 단추를 보이고, 미니맵의 지금 칸을 맞힌 칸으로 바꾼다 (12/23) */
        if (!assess && j.verdict === 'AC') {
          var nb = document.getElementById('navBtns');           /* 이동 단추를 서버에서 다시 받는다 — 보스가 열렸는지는 서버가 안다 (12/24) */
          if (nb) {
            var ng = document.getElementById('nextGo'); if (ng) ng.classList.add('lit');
            fetch(location.href, { credentials: 'same-origin' }).then(function (r) { return r.text(); }).then(function (t) {
              var d = new DOMParser().parseFromString(t, 'text/html').getElementById('navBtns'); if (d && d.innerHTML !== '') nb.innerHTML = d.innerHTML;
            }).catch(function () {});
          }
          var mc = document.querySelector('#sfMini .c.cur'); if (mc) mc.classList.add('ok');
        }
        /* 채점이 끝나면 목록을 새로 읽어 최근 제출에 반영한다 */
        if (window.refreshMySubs) window.refreshMySubs();
      })
      .catch(function () {
        setTimeout(function () { poll(id, tries + 1); }, 2000);
      });
  }

  /* ── 제출 ── */
  btn.addEventListener('click', function () {
    if (getCode().trim() === '') { show('<div class="note err">코드를 입력하세요.</div>'); return; }
    lockBtn();
    judging = true;
    if (after) after.innerHTML = '';
    show('<div class="rbox wait"><div class="rhead"><span class="v v-wait">◌ 채점 중</span>'
       + ' <b>제출했습니다</b></div></div>');

    fetch(apiUrl + '?action=submit', {
      method: 'POST', headers: {'Content-Type': 'application/json'},
      body: JSON.stringify({
        problem_id: pid, set_id: setId, lang: langSel.value, source: getCode(),
        keystrokes: keystrokes, paste_blocked: pasteBlocked,
        edit_ms: Date.now() - startedAt
      })
    })
      .then(function (r) { return r.json(); })
      .then(function (j) {
        if (!j.ok) {
          judging = false; show('<div class="note err">' + esc(j.error) + '</div>');
          var m = /(\d+)초 뒤에 다시 제출/.exec(j.error || ''); if (m) startCool(parseInt(m[1], 10));   /* 너무 빨리 다시 냈다 — 남은 시간을 단추에 */
          freeBtn(); return;
        }
        startCool(COOL);
        poll(j.id, 0);
      })
      .catch(function () {
        judging = false;
        show('<div class="note err">제출하지 못했습니다. 잠시 뒤 다시 시도하세요.</div>');
        freeBtn();
      });
  });


  /* ═══ 직접 실행 ═══════════════════════════════════
     학생이 자기 입력으로 코드를 돌려 본다. 채점이 아니므로 판정을 말하지 않고,
     테스트케이스도 건드리지 않는다.
     처음 [실행하기]를 누르면 입력 | 출력이 열리고 첫 번째 입력 예시를 채워 곧바로 실행한다.
     그 뒤로는 같은 버튼이 [실행]이 되어 누를 때마다 실행만 한다 — 입력은 학생이 고친 그대로 둔다.
     출력 상자는 늘 보이고, 상태·시간·메모리는 '출력' 옆 한 줄에, 오류는 출력 상자 아래 따로 보인다. */
  (function () {
    var toggle = document.getElementById('runToggle');
    var rbox   = document.getElementById('runBox');
    var rin    = document.getElementById('runInput');
    var rhint  = document.getElementById('runHint');
    var rbtn   = toggle;   /* 실행 버튼은 이제 이것 하나 */
    var rstat  = document.getElementById('runStatus');
    var rmeta  = document.getElementById('runMeta');
    var rout   = document.getElementById('runOut');
    var rerr   = document.getElementById('runErr');
    if (!toggle || !rbox) return;
    var rerrPre = rerr.querySelector('pre');
    var seq = 0;   /* 앞선 실행의 늦은 응답이 새 결과를 덮지 않게 */

    function status(text, cls) {
      rstat.textContent = text || '';
      rstat.className = 'runstat' + (cls ? ' ' + cls : '');
    }
    function clearOut() {
      rmeta.textContent = '';
      rout.textContent = ''; rout.classList.remove('empty');
      rerrPre.textContent = ''; rerr.hidden = true;
    }
    function fail(msg) {
      status(msg, 'bad'); rbtn.disabled = false;
    }

    function render(j) {
      status(j.label || '실행 결과', j.ok_run ? 'ok' : 'bad');
      var meta = [];
      if (j.time !== null && j.time !== undefined) meta.push(j.time.toFixed(3) + '초');
      if (j.memory) meta.push(j.memory.toLocaleString() + 'KB');
      rmeta.textContent = meta.join('   ');

      if (j.stdout !== null && j.stdout !== undefined && j.stdout !== '') {
        rout.textContent = j.stdout;
      } else if (j.ok_run) {
        rout.textContent = '(출력이 없습니다)'; rout.classList.add('empty');
      }
      var errs = [];
      if (j.stderr && j.stderr.trim() !== '')   errs.push(j.stderr.replace(/\s+$/, ''));
      if (j.message && j.message.trim() !== '') errs.push(j.message.trim());
      if (errs.length) { rerrPre.textContent = errs.join('\n\n'); rerr.hidden = false; }
      markErr(errs.join('\n'));
    }

    function poll(id, tries, my) {
      fetch(apiUrl + '?action=run_poll&id=' + id)
        .then(function (r) { return r.json(); })
        .then(function (j) {
          if (my !== seq) return;
          if (!j.ok) { fail(j.error); return; }
          if (!j.done) {
            if (tries > 120) { fail('실행이 너무 오래 걸립니다.'); return; }
            setTimeout(function () { poll(id, tries + 1, my); }, 700);
            return;
          }
          render(j);
          rbtn.disabled = false;
        })
        .catch(function () { if (my === seq) setTimeout(function () { poll(id, tries + 1, my); }, 1500); });
    }

    function run() {
      var my = ++seq;
      clearOut(); markErr('');
      hideResult();
      if (getCode().trim() === '') { fail('코드를 입력하세요.'); return; }
      rbtn.disabled = true;
      status('실행 중…', 'wait');

      fetch(apiUrl + '?action=run', {
        method: 'POST', headers: {'Content-Type': 'application/json'},
        body: JSON.stringify({
          problem_id: pid, set_id: setId, lang: langSel.value,
          source: getCode(), stdin: rin.value
        })
      })
        .then(function (r) { return r.json(); })
        .then(function (j) {
          if (my !== seq) return;
          if (!j.ok) { fail(j.error); return; }
          poll(j.id, 0, my);
        })
        .catch(function () { if (my === seq) fail('실행을 시작하지 못했습니다.'); });
    }

    /* [SFPC] 예시 한 번에 실행 (12/27) — 공개된 예시를 모두 돌려 기대 출력과 견준다.
       예시가 있는 문제는 [실행하기]가 먼저 이것을 한다. "직접 입력" 탭으로 가면 예전처럼 내가 정한 입력으로 돌린다. */
    var rtabs = document.getElementById('runTabs'), rsbox = document.getElementById('runSamples'), rsum = document.getElementById('runSum');
    var SAMPLES = []; try { SAMPLES = rtabs ? JSON.parse(rtabs.getAttribute('data-samples') || '[]') : []; } catch (e) { SAMPLES = []; }
    var mode = SAMPLES.length ? 's' : 'c', opened = false;
    function norm(t) { return String(t == null ? '' : t).replace(/\r\n?/g, '\n').split('\n').map(function (l) { return l.replace(/\s+$/, ''); }).join('\n').replace(/\n+$/, ''); }   /* 채점과 같은 기준: 줄 끝 공백 · 맨 끝 빈 줄은 보지 않는다 */
    function setMode(m) {
      mode = m;
      if (rtabs) rtabs.querySelectorAll('.rt').forEach(function (t) { var on = t.dataset.mode === m; t.classList.toggle('on', on); t.setAttribute('aria-selected', on ? 'true' : 'false'); });
      if (rsbox) rsbox.hidden = m !== 's';
      rbox.hidden = m !== 'c';
      if (rsum) rsum.hidden = m !== 's';
      if (rhint && rhint.dataset.s) rhint.textContent = m === 's' ? rhint.dataset.s : rhint.dataset.c;
    }
    function card(i) {
      var c = document.createElement('div'); c.className = 'rs wait';
      c.innerHTML = '<div class="rsh"><b>예시 ' + (SAMPLES.length > 1 ? i + 1 : '') + '</b><span class="rsv">실행 중…</span><span class="rsm"></span></div>'
        + '<div class="rsg"><div><span class="cap">입력</span><pre class="runout"></pre></div><div><span class="cap">기대 출력</span><pre class="runout"></pre></div><div><span class="cap">내 출력</span><pre class="runout mine"></pre></div></div><div class="rsn" hidden></div>';
      var pre = c.querySelectorAll('pre'); pre[0].textContent = SAMPLES[i]['in'] === '' ? '(입력 없음)' : SAMPLES[i]['in']; if (SAMPLES[i]['in'] === '') pre[0].classList.add('empty'); pre[1].textContent = SAMPLES[i].out;
      return c;
    }
    function fillCard(c, i, j) {
      var v = c.querySelector('.rsv'), m = c.querySelector('.rsm'), mine = c.querySelector('pre.mine'), note = c.querySelector('.rsn'), meta = [];
      if (j.time !== null && j.time !== undefined) meta.push(j.time.toFixed(3) + '초'); m.textContent = meta.join(' ');
      var errs = []; if (j.stderr && j.stderr.trim() !== '') errs.push(j.stderr.replace(/\s+$/, '')); if (j.message && j.message.trim() !== '') errs.push(j.message.trim());
      if (!j.ok_run) {
        c.className = 'rs err'; v.textContent = '⚠ ' + (j.label || '실행 오류'); mine.textContent = j.stdout || ''; note.hidden = false; note.className = 'rsn err'; note.textContent = errs.join('\n\n') || '실행하지 못했습니다.';
        markErr(errs.join('\n')); return false;
      }
      var want = norm(SAMPLES[i].out).split('\n'), got = norm(j.stdout).split('\n'), same = norm(SAMPLES[i].out) === norm(j.stdout);
      mine.textContent = '';
      if (norm(j.stdout) === '') { mine.textContent = '(출력이 없습니다)'; mine.classList.add('empty'); }
      else got.forEach(function (ln, k) { var sp = document.createElement('span'); sp.textContent = ln; sp.className = 'ln' + (!same && ln !== want[k] ? ' dl' : ''); mine.appendChild(sp); });
      if (same) { c.className = 'rs ok'; v.textContent = '✓ 일치'; return true; }
      c.className = 'rs bad'; v.textContent = '✕ 다름';
      var k = 0; while (k < want.length && k < got.length && want[k] === got[k]) k++;
      var why = got.length !== want.length && k >= Math.min(want.length, got.length) ? '줄 수가 다릅니다 (기대 ' + want.length + '줄, 내 출력 ' + (norm(j.stdout) === '' ? 0 : got.length) + '줄).' : (k + 1) + '번째 줄이 다릅니다.';
      var squash = function (t) { return norm(t).replace(/\s+/g, ''); };
      if (squash(SAMPLES[i].out) === squash(j.stdout)) why += ' 글자는 같고 공백이나 줄바꿈만 다릅니다.';
      else if (squash(SAMPLES[i].out).toLowerCase() === squash(j.stdout).toLowerCase()) why += ' 대문자 · 소문자를 확인하세요.';
      note.hidden = false; note.className = 'rsn'; note.textContent = why;
      return false;
    }
    function pollOne(id, tries, my, done) {
      fetch(apiUrl + '?action=run_poll&id=' + id).then(function (r) { return r.json(); }).then(function (j) {
        if (my !== seq) return;
        if (!j.ok) { done({ ok_run: false, label: j.error }); return; }
        if (!j.done) { if (tries > 120) { done({ ok_run: false, label: '실행이 너무 오래 걸립니다' }); return; } setTimeout(function () { pollOne(id, tries + 1, my, done); }, 600); return; }
        done(j);
      }).catch(function () { if (my === seq) setTimeout(function () { pollOne(id, tries + 1, my, done); }, 1500); });
    }
    function runSamples() {
      var my = ++seq; hideResult(); markErr('');
      rsbox.textContent = ''; rsum.textContent = ''; rsum.className = 'small muted';
      if (getCode().trim() === '') { rsum.textContent = '코드를 입력하세요.'; rsum.className = 'small warnmsg'; return; }
      rbtn.disabled = true;
      var cards = SAMPLES.map(function (x, i) { var c = card(i); rsbox.appendChild(c); return c; }), left = SAMPLES.length, okN = 0;
      fetch(apiUrl + '?action=run_samples', { method: 'POST', headers: {'Content-Type': 'application/json'}, body: JSON.stringify({ problem_id: pid, set_id: setId, lang: langSel.value, source: getCode() }) })
        .then(function (r) { return r.json(); })
        .then(function (j) {
          if (my !== seq) return;
          if (!j.ok) { rsbox.textContent = ''; rsum.textContent = j.error; rsum.className = 'small warnmsg'; rbtn.disabled = false; return; }
          j.ids.forEach(function (id, i) {
            if (!cards[i]) return;
            pollOne(id, 0, my, function (res) {
              if (fillCard(cards[i], i, res)) okN++;
              if (--left === 0) {
                rbtn.disabled = false;
                rsum.textContent = '예시 ' + SAMPLES.length + '개 가운데 ' + okN + '개 일치' + (okN === SAMPLES.length ? ' — 이제 제출해 보세요.' : '');
                rsum.className = 'small ' + (okN === SAMPLES.length ? 'okmsg' : 'warnmsg');
              }
            });
          });
        })
        .catch(function () { if (my === seq) { rsbox.textContent = ''; rsum.textContent = '실행을 시작하지 못했습니다.'; rsum.className = 'small warnmsg'; rbtn.disabled = false; } });
    }
    if (rtabs) rtabs.addEventListener('click', function (e) {
      var t = e.target.closest ? e.target.closest('.rt') : null; if (!t) return;      /* 실행 중에도 탭은 오갈 수 있다 (실행 단추만 잠겨 있다) */
      setMode(t.dataset.mode);
      if (t.dataset.mode === 'c' && rin.value === '' && !rin.dataset.touched) { rin.value = rbox.getAttribute('data-sample') || ''; rin.dataset.touched = '1'; }
    });

    toggle.addEventListener('click', function () {
      if (rbtn.disabled) return;   /* 앞 실행이 아직 끝나지 않았으면 기다린다 */
      if (!opened) {
        /* 처음 한 번만: 연다. 예시가 있으면 예시로 확인, 없으면 빈 입력으로 직접 실행 */
        opened = true;
        if (rtabs) rtabs.hidden = false;
        rin.value = rbox.getAttribute('data-sample') || ''; rin.dataset.touched = '1';
        toggle.textContent = '실행';
        toggle.classList.add('on');
        toggle.setAttribute('aria-expanded', 'true');
        if (rhint) rhint.hidden = false;
        setMode(mode);
      }
      if (mode === 's') runSamples(); else run();
    });
  })();

})();
