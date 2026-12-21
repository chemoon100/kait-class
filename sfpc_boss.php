<?php
/* ═══════════════════════════════════════════════
   sfpc_boss.php?b=N — 보스와의 대결. 보스마다 게임이 다르다 (sfpc_boss_game — 연타 · 카드 정렬 …, 12/21).

   · 보스마다 두 번까지 도전하고 더 좋은 기록이 남는다. 기록은 100점 만점의 점수로 바꾸고, 순위는 모든 보스 점수의 합 (sfpc_rank.php).
   · 카드 정렬은 뒤집은 순서를 서버가 그대로 따라가 보고 점수를 준다 (브라우저가 준 점수는 믿지 않는다).
   · 아래는 연타의 규칙:
   · 끝났을 때 SFPC_MASH_MIN(5)번 이하면 무효 — 실수로 시작했거나 꺼 버린 판이다. 기록하지 않고 몇 번이든 다시 한다.
     6번 이상이면 그 판이 확정된다 (중간에 창을 닫아도 그때까지 센 것으로 확정).
   · 횟수는 브라우저가 세고 끝에 한 번만 보낸다 — 누르는 동안 서버와 주고받지 않는다.
   · 보스는 관문이라 지나야 다음 월드가 열린다. "넘어가기"는 0점으로 길만 연다 (나중에 도전할 수 있다).
   ═══════════════════════════════════════════════ */
declare(strict_types=1);
require __DIR__ . '/guard.php';
require __DIR__ . '/layout.php';
$u = need_login();
$team = sfpc_my_team($u);
if (!$team && !is_admin($u)) { header('Location: sfpc_study.php'); exit; }
if (sfpc_setting('sfpc_study_open') !== '1' && !is_admin($u)) { header('Location: sfpc_study.php'); exit; }

$b = (int)($_GET['b'] ?? 0); $total = sfpc_boss_count(); $SEC = sfpc_mash_sec(); $game = sfpc_boss_game($b);
if ($b < 1 || $b > $total) { header('Location: sfpc_study.php'); exit; }
[$kind, $bname] = sfpc_boss_kind($b);
$probIds = array_map('intval', array_column(sfpc_study_problems(), 'id'));
$nSolved = count(array_intersect($probIds, sfpc_study_solved((int)$u['id'])));
if (!is_admin($u) && ($nSolved < sfpc_boss_need($b) || sfpc_boss_passed((int)$team['id']) < $b - 1)) { header('Location: sfpc_study.php'); exit; }

const SFPC_MASH_GRACE = 25;        /* 카운트다운과 통신을 넉넉히 봐준다(초) */
const SFPC_MASH_MAX_PER_SEC = 30;  /* 터무니없는 숫자가 들어오는 것만 막는다 */

/* 이 보스를 끝낸 뒤 갈 곳 — 마지막 보스이고 수료했으면 축하 화면 */
$after = function () use ($team, $b, $total): string {
  $t = $team ? sfpc_team((int)$team['id']) : null;
  return ($t && $b === $total && sfpc_study_check($t)) ? 'sfpc_grad.php' : 'sfpc_study.php';
};

/* 게임을 시작할 때 브라우저에 주는 것 */
$gameData = [
  'maze'  => fn() => ['grid' => SFPC_MAZE],
  'box'   => fn() => ['grid' => SFPC_BOX],
  'type'  => fn() => ['words' => sfpc_type_words(), 'sec' => SFPC_TYPE_SEC, 'full' => SFPC_TYPE_FULL],
  'catch' => fn() => ['sec' => SFPC_CATCH_SEC, 'each' => SFPC_CATCH_EACH, 'bombs' => SFPC_CATCH_BOMBS, 'lives' => SFPC_CATCH_LIVES],
];
$NEWGAME = isset($gameData[$game]);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
  if (!sfpc_csrf_ok()) jout(['ok' => false, 'error' => '화면을 새로 고친 뒤 다시 해 주세요.']);
  if (!$team) jout(['ok' => false, 'error' => '운영진 미리 보기에서는 기록이 남지 않습니다.']);
  $act = (string)($_POST['act'] ?? '');
  $row = sfpc_mash_rows((int)$team['id'])[$b] ?? null;
  $st  = sfpc_boss_state($row);
  $tries = $row ? (int)$row['tries'] : 0;
  $sum = fn() => (int)col("SELECT COALESCE(SUM(score),0) FROM sfpc_mash WHERE contest = ? AND team_id = ? AND round = 1 AND skip = 0 AND removed_at = '' AND ended_at <> ''", [SFPC_CONTEST, $team['id']]);
  /* 한 판을 기록한다 — 도전 횟수를 하나 쓰고, 처음이거나 더 좋은 점수일 때만 기록을 바꾼다 */
  $record = function (int $score, int $cnt, string $detail) use ($row, $st, $tries, $sum, $after): array {
    $better = $st !== 'done' || $score > (int)$row['score'] || $row['removed_at'] !== '';
    if ($better) db()->prepare("UPDATE sfpc_mash SET cnt = ?, score = ?, detail = ?, tries = ?, ended_at = ?, skip = 0, removed_at = '', cur_at = '' WHERE id = ?")
                     ->execute([$cnt, $score, $detail, $tries + 1, $st === 'done' && $row['removed_at'] === '' ? $row['ended_at'] : now(), $row['id']]);
    else db()->prepare("UPDATE sfpc_mash SET tries = ?, cur_at = '' WHERE id = ?")->execute([$tries + 1, $row['id']]);
    return ['ok' => true, 'score' => $score, 'best' => $better ? $score : (int)$row['score'], 'bestCnt' => $better ? $cnt : (int)$row['cnt'], 'better' => $better,
            'bestText' => $better ? $detail : (string)$row['detail'],
            'left' => max(0, SFPC_BOSS_TRIES - $tries - 1), 'total' => $sum(), 'next' => $after()];
  };
  if ($act === 'start') {
    if ($st === 'done' && $tries >= SFPC_BOSS_TRIES) jout(['ok' => false, 'error' => '이 보스와는 ' . SFPC_BOSS_TRIES . '번 모두 싸웠습니다.']);
    if ($row) db()->prepare("UPDATE sfpc_mash SET cur_at = ? WHERE id = ?")->execute([now(), $row['id']]);
    else {
      try { db()->prepare("INSERT INTO sfpc_mash(contest, team_id, boss, round, cnt, started_at, cur_at) VALUES(?,?,?,1,0,?,?)")->execute([SFPC_CONTEST, $team['id'], $b, now(), now()]); }
      catch (Throwable $e) { jout(['ok' => false, 'error' => '다른 화면에서 이미 시작했습니다. 새로 고친 뒤 다시 해 주세요.']); }
    }
    $id = $row ? (int)$row['id'] : (int)db()->lastInsertId();
    jout(['ok' => true, 'id' => $id, 'sec' => $SEC] + ($game === 'cards' ? ['cards' => sfpc_cards_start($b)] : []) + (isset($gameData[$game]) ? ['data' => $gameData[$game]()] : []));
  }
  if ($act === 'finish') {
    if (!$row || (int)$row['id'] !== (int)($_POST['id'] ?? 0) || $row['cur_at'] === '') jout(['ok' => false, 'error' => '이미 끝난 판입니다.']);
    if ($game === 'cards') {
      $start = sfpc_cards_start($b); $moves = json_decode((string)($_POST['moves'] ?? ''), true);
      $n = is_array($moves) ? sfpc_cards_replay($start, $moves) : -1;
      if ($n < 0) jout(['ok' => false, 'error' => '아직 순서대로 놓이지 않았습니다. 화면을 새로 고친 뒤 다시 해 주세요.']);
      $min = sfpc_cards_min($start);
      jout($record(sfpc_cards_score($n, $min), $n, '뒤집기 ' . $n . '번 (가장 적게 ' . $min . '번)') + ['cnt' => $n, 'over' => $n - $min]);
    }
    $el  = time() - strtotime($row['cur_at']);
    if ($game === 'maze' || $game === 'box') {          /* 걸음을 그대로 따라가 본다 */
      $n = $game === 'maze' ? sfpc_maze_replay((string)($_POST['moves'] ?? '')) : sfpc_box_replay((string)($_POST['moves'] ?? ''));
      if ($n < 0) jout(['ok' => false, 'error' => '끝까지 가지 못한 기록입니다. 화면을 새로 고친 뒤 다시 해 주세요.']);
      $min = $game === 'maze' ? sfpc_maze_min() : SFPC_BOX_MIN; $over = $n - $min;
      $score = $game === 'maze' ? sfpc_maze_score($n, $min) : sfpc_box_score($n, $min);
      $txt = $game === 'maze' ? $n . '걸음' : $n . '번 움직임';
      $msg = $txt . ' · ' . $score . '점! ' . ($over <= 0 ? ($game === 'maze' ? '가장 짧은 길입니다. 완벽합니다!' : '가장 적은 횟수입니다. 완벽합니다!')
           : ($game === 'maze' ? '가장 짧은 길보다 ' . $over . '걸음 더 걸었습니다.' : '가장 적은 횟수보다 ' . $over . '번 더 움직였습니다.'));
      jout($record($score, $n, $txt) + ['cnt' => $n, 'msg' => $msg, 'over' => $over]);
    }
    if ($game === 'type') {
      $n = max(0, min((int)($_POST['n'] ?? 0), count(SFPC_TYPE_WORDS) * 2, ($el + 2) * 3));     /* 1초에 낱말 3개보다 빠를 수는 없다 */
      if ($el > SFPC_TYPE_SEC + SFPC_MASH_GRACE + 30) $n = 0;
      if ($n < 1) { db()->prepare("UPDATE sfpc_mash SET cur_at = '' WHERE id = ?")->execute([$row['id']]); jout(['ok' => true, 'void' => true, 'msg' => '낱말을 하나도 치지 못한 판은 기록하지 않습니다. 다시 도전하세요!']); }
      $score = sfpc_type_score($n);
      jout($record($score, $n, '낱말 ' . $n . '개') + ['cnt' => $n, 'msg' => '낱말 ' . $n . '개 · ' . $score . '점!' . ($n >= SFPC_TYPE_FULL ? ' 보스를 물리쳤습니다.' : ' (' . SFPC_TYPE_FULL . '개면 100점)')]);
    }
    if ($game === 'catch') {
      $sum = 0; $got = [];
      for ($v = 1; $v <= 5; $v++) { $c = max(0, min(SFPC_CATCH_EACH, (int)($_POST['c' . $v] ?? 0))); $got[] = $c; $sum += $c * $v; }
      $bombs = max(0, min(SFPC_CATCH_LIVES, (int)($_POST['bombs'] ?? 0)));
      $sum = (int)min($sum, ceil(SFPC_CATCH_EACH * 15 * min(1, ($el + 4) / SFPC_CATCH_SEC)));   /* 그 시간에 떨어진 것보다 많이 받을 수는 없다 */
      if ($el > SFPC_CATCH_SEC + SFPC_MASH_GRACE + 30) $sum = 0;
      if ($sum < 1 && $bombs < 1) { db()->prepare("UPDATE sfpc_mash SET cur_at = '' WHERE id = ?")->execute([$row['id']]); jout(['ok' => true, 'void' => true, 'msg' => '하나도 받지 못한 판은 기록하지 않습니다. 다시 도전하세요!']); }
      $score = sfpc_catch_score($sum);
      jout($record($score, $sum, '받은 값 ' . $sum . ' · 폭탄 ' . $bombs . '개') + ['cnt' => $sum, 'msg' => '받은 값의 합 ' . $sum . ' · ' . $score . '점!' . ($bombs >= SFPC_CATCH_LIVES ? ' 폭탄을 ' . SFPC_CATCH_LIVES . '번 받아 끝났습니다.' : '')]);
    }
    $cnt = max(0, min((int)($_POST['cnt'] ?? 0), $SEC * SFPC_MASH_MAX_PER_SEC));
    if ($el > $SEC + SFPC_MASH_GRACE + 30) $cnt = 0;
    if ($cnt <= SFPC_MASH_MIN) {                    /* 무효 — 도전 횟수를 쓰지 않는다. 전의 기록 · 넘어간 상태도 그대로 */
      db()->prepare("UPDATE sfpc_mash SET cur_at = '' WHERE id = ?")->execute([$row['id']]);
      jout(['ok' => true, 'void' => true, 'cnt' => $cnt, 'min' => SFPC_MASH_MIN]);
    }
    jout($record(sfpc_mash_score($cnt), $cnt, '연타 ' . $cnt . '회') + ['cnt' => $cnt]);
  }
  if ($act === 'skip') {
    if ($st === 'done') jout(['ok' => false, 'error' => '이미 기록이 있는 보스입니다.']);
    if ($row) db()->prepare("UPDATE sfpc_mash SET skip = 1, cnt = 0, score = 0, cur_at = '', ended_at = ? WHERE id = ?")->execute([now(), $row['id']]);
    else db()->prepare("INSERT INTO sfpc_mash(contest, team_id, boss, round, cnt, started_at, ended_at, skip) VALUES(?,?,?,1,0,?,?,1)")->execute([SFPC_CONTEST, $team['id'], $b, now(), now()]);
    jout(['ok' => true, 'next' => $after()]);
  }
  jout(['ok' => false, 'error' => '알 수 없는 요청입니다.']);
}

$row  = $team ? (sfpc_mash_rows((int)$team['id'])[$b] ?? null) : null;
$st   = sfpc_boss_state($row);
$mine = $st === 'done' ? ($row['removed_at'] === '' ? (int)$row['cnt'] : 0) : null;
$mineScore = $st === 'done' && $row['removed_at'] === '' ? (int)$row['score'] : null;
$left = $st === 'done' ? max(0, SFPC_BOSS_TRIES - (int)$row['tries']) : SFPC_BOSS_TRIES;
$sumAll = $team ? (int)col("SELECT COALESCE(SUM(score),0) FROM sfpc_mash WHERE contest = ? AND team_id = ? AND round = 1 AND skip = 0 AND removed_at = '' AND ended_at <> ''", [SFPC_CONTEST, $team['id']]) : 0;
$char = $team ? sfpc_char_of($team) : sfpc_char_default((int)$u['id']);
$nextUrl = $after();

page_head(['title' => 'BOSS ' . $b . ' · ' . $bname, 'root' => '', 'user' => $u, 'nav' => 'sfpc_study']);
sfpc_css();
?>
<div class="sfpc-world sfpc-arena">
  <div class="sfpc-arena-h">
    <span class="tag">WORLD <?= $b ?> BOSS</span>
    <h1><?= h($bname) ?></h1>
    <?php if ($game === 'maze'): ?>
    <p>방향키로 로봇을 움직여 <b>열쇠</b>를 줍고 <b>문</b>까지 가세요. 걸음 수가 적을수록 점수가 높습니다. 두 번까지 도전하고 더 좋은 기록이 남습니다.</p>
    <?php elseif ($game === 'box'): ?>
    <p>방향키로 로봇을 움직여 <b>상자</b>를 모두 <b>노란 자리</b>에 밀어 넣으세요. 적게 움직일수록 점수가 높습니다. <kbd>Z</kbd> 무르기 · <kbd>X</kbd> 처음부터 — 되돌려도 움직인 횟수는 줄지 않습니다.</p>
    <?php elseif ($game === 'type'): ?>
    <p>큰 네모에 뜨는 낱말을 <?= SFPC_TYPE_SEC ?>초 동안 최대한 많이 치세요. 다 치면 바로 다음 낱말이 나옵니다. 한/영 상태와 상관없이 영어 자판 그대로 치면 됩니다.</p>
    <?php elseif ($game === 'catch'): ?>
    <p>← → 로 움직여 떨어지는 숫자를 받으세요. 받은 숫자만큼 점수가 오릅니다. <b>폭탄</b>을 <?= SFPC_CATCH_LIVES ?>번 받으면 끝납니다. <?= SFPC_CATCH_SEC ?>초, 두 번까지 도전.</p>
    <?php elseif ($game === 'cards'): ?>
    <p>카드를 작은 수부터 차례로 놓으세요. <b>이어진 카드 몇 장을 골라 통째로 뒤집을 수 있습니다.</b> 적게 뒤집을수록 점수가 높습니다. 두 번까지 도전하고 더 좋은 기록이 남습니다.</p>
    <?php else: ?>
    <p>스페이스를 <?= $SEC ?>초 동안 최대한 많이 누르세요. 두 번까지 도전하고 더 좋은 기록이 남습니다. 꾹 누르고 있는 것은 세지 않습니다.</p>
    <?php endif; ?>
  </div>
  <?php if ($NEWGAME): ?>
  <canvas id="gm" width="1000" height="460" tabindex="0" role="img" aria-label="<?= h(SFPC_GAMES[$game]) ?> 게임 화면"></canvas>
  <?php if ($game !== 'type'): ?>
  <div class="sfpc-pad" id="gmPad" aria-label="화면 단추">
    <?php if ($game !== 'catch'): ?><button type="button" data-k="ArrowUp">▲</button><?php endif; ?>
    <button type="button" data-k="ArrowLeft">◀</button>
    <?php if ($game !== 'catch'): ?><button type="button" data-k="ArrowDown">▼</button><?php endif; ?>
    <button type="button" data-k="ArrowRight">▶</button>
    <?php if ($game === 'box'): ?><button type="button" data-k="z" class="w">무르기</button><button type="button" data-k="x" class="w">처음부터</button><?php endif; ?>
  </div>
  <?php endif; ?>
  <?php elseif ($game === 'cards'): ?>
  <canvas id="ar" width="1000" height="230" role="img" aria-label="보스와 우리 팀 캐릭터가 마주 선 모습"></canvas>
  <div class="sfpc-cards" id="cdBox" aria-label="카드 일곱 장. 방향키로 옮기고 스페이스로 고릅니다.">
    <div class="row" id="cdRow"></div>
    <p class="how">← → 로 옮기고 <kbd>스페이스</kbd>로 <b>첫 카드</b>를 고른 뒤, 다시 옮겨 <b>끝 카드</b>를 고르면 그 사이가 뒤집힙니다. 카드를 눌러도 됩니다. <kbd>Esc</kbd> 고르기 취소</p>
  </div>
  <?php else: ?>
  <canvas id="ar" width="1000" height="420" role="img" aria-label="보스와 우리 팀 캐릭터가 마주 선 모습"></canvas>
  <?php endif; ?>
  <div class="sfpc-arena-ui">
    <div class="score"><span>이 보스 <b id="r1"><?= $mineScore === null ? '–' : $mineScore ?></b>점<small id="r1d"><?= $mine === null ? '' : ' (' . h($NEWGAME ? (string)$row['detail'] : ($game === 'cards' ? '뒤집기 ' . $mine . '번' : $mine . '회')) . ')' ?></small></span><span class="sum">우리 팀 합계 <b id="rs"><?= $sumAll ?></b>점</span></div>
    <button type="button" class="big" id="arBtn"></button>
    <?php if ($team): ?><button type="button" class="again" id="arAgain" hidden></button><?php endif; ?>
    <p class="msg" id="arMsg" aria-live="polite"><?= $st === 'skip' ? '넘어간 보스입니다 (0점). 지금 도전하면 기록이 남습니다.' : '' ?></p>
    <p class="links"><a href="sfpc_study.php">← 지도로</a><a href="sfpc_rank.php">보스 순위 보기</a>
      <?php if ($team && $st === ''): ?><button type="button" class="skip" id="arSkip">넘어가기 (0점)</button><?php endif; ?></p>
  </div>
</div>
<script src="<?= asset('sfpc_char.js') ?>"></script>
<script src="<?= asset('sfpc_boss.js') ?>"></script>
<?php if ($NEWGAME): ?>
<script>
window.SFPC_GAME = <?= json_encode([
  'game' => $game, 'kind' => $kind, 'me' => $char, 'done' => $st === 'done', 'team' => (bool)$team, 'next' => $nextUrl, 'left' => $left,
  'csrf' => sfpc_csrf_field(),
  'init' => $game === 'maze' || $game === 'box' ? $gameData[$game]() : null,                       /* 시작 전에도 판을 보여 준다 */
  'preview' => $team ? null : $gameData[$game]() + ['min' => $game === 'maze' ? sfpc_maze_min() : ($game === 'box' ? SFPC_BOX_MIN : 0)],   /* 운영진 연습: 서버를 거치지 않는다 */
], JSON_UNESCAPED_UNICODE) ?>;
</script>
<script src="<?= asset('sfpc_games.js') ?>"></script>
<?php elseif ($game === 'cards'): ?>
<script>
(function () {
  'use strict';
  var KIND = <?= json_encode($kind) ?>, ME = <?= json_encode($char) ?>, DONE = <?= $st === 'done' ? 'true' : 'false' ?>, TEAM = <?= $team ? 'true' : 'false' ?>, NEXT = <?= json_encode($nextUrl) ?>, LEFT = <?= (int)$left ?>;
  var PREVIEW = <?= $team ? 'null' : json_encode(['cards' => sfpc_cards_start($b), 'min' => sfpc_cards_min(sfpc_cards_start($b))]) ?>;   /* 운영진 연습: 서버를 거치지 않는다 */
  var CSRF = document.createElement('div'); CSRF.innerHTML = <?= json_encode(sfpc_csrf_field()) ?>; var tokIn = CSRF.querySelector('input');
  var cv = document.getElementById('ar'), g = cv.getContext('2d'), btn = document.getElementById('arBtn'), again = document.getElementById('arAgain'), msg = document.getElementById('arMsg'), skip = document.getElementById('arSkip'), rowEl = document.getElementById('cdRow');
  var still = window.matchMedia('(prefers-reduced-motion: reduce)').matches;
  var state = 'idle', cards = [], moves = [], cur = 0, anchor = -1, id = 0, tk = 0, hit = 0, lunge = 0, down = false, flipAt = [-1, -1, 0];

  function post(data) {
    var fd = new FormData(); fd.append(tokIn.name, tokIn.value); for (var k in data) fd.append(k, data[k]);
    return fetch(location.href, { method: 'POST', body: fd, credentials: 'same-origin' }).then(function (r) { return r.json(); });
  }
  function sorted() { for (var i = 1; i < cards.length; i++) if (cards[i - 1] > cards[i]) return false; return cards.length > 0; }
  function render() {
    rowEl.innerHTML = '';
    cards.forEach(function (v, i) {
      var b = document.createElement('button'); b.type = 'button'; b.textContent = v;
      var lo = anchor < 0 ? -1 : Math.min(anchor, cur), hi = anchor < 0 ? -1 : Math.max(anchor, cur);
      b.className = 'cd' + (i === cur && state === 'play' ? ' cur' : '') + (i === anchor ? ' anc' : '') + (i >= lo && i <= hi && anchor >= 0 ? ' sel' : '')
                  + (flipAt[2] > 0 && i >= flipAt[0] && i <= flipAt[1] ? ' flip' : '') + (state !== 'play' ? ' off' : '');
      b.setAttribute('aria-label', (i + 1) + '번째 카드, 숫자 ' + v);
      b.addEventListener('click', function () { if (state === 'play') { cur = i; pick(); } });
      rowEl.appendChild(b);
    });
  }
  function label() {
    if (state === 'idle') {
      btn.disabled = false;
      btn.textContent = !TEAM ? '운영진 연습 시작 (스페이스) · 기록 없음' : (DONE ? (NEXT === 'sfpc_grad.php' ? '수료 축하 보러 가기 →' : '지도로 돌아가기 →') : '시작 (스페이스)');
      btn.classList.toggle('go', TEAM && DONE);
    }
    if (state === 'play') { btn.disabled = true; btn.textContent = '뒤집은 횟수 ' + moves.length + '번'; btn.classList.remove('go'); }
    if (again) { again.hidden = !(state === 'idle' && DONE && LEFT > 0); again.textContent = '한 번 더 도전 (남은 기회 ' + LEFT + '번)'; }
    if (skip) skip.hidden = state !== 'idle' || DONE;
  }
  function begin(list) { cards = list.slice(); moves = []; cur = 0; anchor = -1; down = false; state = 'play'; msg.textContent = '첫 카드를 고르세요.'; label(); render(); }
  function start(force) {
    if (state !== 'idle') return;
    if (!TEAM) { begin(PREVIEW.cards); return; }
    if (DONE && !force) { location.href = NEXT; return; }
    btn.disabled = true; msg.textContent = '';
    post({ act: 'start' }).then(function (j) {
      if (!j.ok) { msg.textContent = j.error; label(); return; }
      id = j.id; begin(j.cards);
    }).catch(function () { msg.textContent = '서버에 닿지 못했습니다. 다시 눌러 주세요.'; label(); });
  }
  function pick() {
    if (state !== 'play') return;
    if (anchor < 0) { anchor = cur; msg.textContent = '끝 카드를 고르세요. (같은 카드를 다시 고르면 취소)'; render(); return; }
    if (anchor === cur) { anchor = -1; msg.textContent = '첫 카드를 고르세요.'; render(); return; }
    var lo = Math.min(anchor, cur), hi = Math.max(anchor, cur);
    var part = cards.slice(lo, hi + 1).reverse(); for (var k = 0; k < part.length; k++) cards[lo + k] = part[k];
    moves.push([lo, hi]); anchor = -1; flipAt = [lo, hi, 1]; hit = 1; lunge = 1;
    msg.textContent = '첫 카드를 고르세요.'; label(); render();
    setTimeout(function () { flipAt[2] = 0; render(); }, 260);
    if (sorted()) finish();
  }
  function finish() {
    down = true;
    if (!TEAM) { state = 'idle'; msg.textContent = moves.length + '번 뒤집었습니다. 가장 적게는 ' + PREVIEW.min + '번입니다. (운영진 연습 — 기록에 남지 않습니다)'; label(); render(); return; }
    state = 'sending'; btn.disabled = true; btn.textContent = '기록하는 중…'; render();
    post({ act: 'finish', id: id, moves: JSON.stringify(moves) }).then(function (j) {
      state = 'idle';
      if (!j.ok) { msg.textContent = j.error; label(); return; }
      DONE = true; NEXT = j.next; LEFT = j.left;
      document.getElementById('r1').textContent = j.best; document.getElementById('r1d').textContent = ' (뒤집기 ' + j.bestCnt + '번)'; document.getElementById('rs').textContent = j.total;
      msg.textContent = j.cnt + '번 뒤집어 ' + j.score + '점! ' + (j.over === 0 ? '가장 적은 횟수입니다. 완벽합니다!' : '가장 적은 횟수보다 ' + j.over + '번 더 뒤집었습니다.')
                      + (j.better ? '' : ' (전의 기록 ' + j.best + '점이 더 좋아 그대로 둡니다)') + (j.left > 0 && j.over > 0 ? ' 한 번 더 도전할 수 있습니다.' : '');
      label(); render(); btn.focus();
    }).catch(function () { state = 'play'; msg.textContent = '기록을 보내지 못했습니다. 다시 보내는 중…'; setTimeout(finish, 1500); });
  }
  document.addEventListener('keydown', function (e) {
    if (e.code === 'Space' || e.key === ' ') { e.preventDefault(); if (e.repeat) return; if (state === 'idle') { if (!DONE || !TEAM) start(false); } else pick(); return; }
    if (state !== 'play') return;
    if (e.key === 'ArrowLeft') { e.preventDefault(); cur = Math.max(0, cur - 1); render(); }
    else if (e.key === 'ArrowRight') { e.preventDefault(); cur = Math.min(cards.length - 1, cur + 1); render(); }
    else if (e.key === 'Enter') { e.preventDefault(); pick(); }
    else if (e.key === 'Escape') { anchor = -1; msg.textContent = '첫 카드를 고르세요.'; render(); }
  });
  btn.addEventListener('click', function () { if (state === 'idle') start(false); });
  if (again) again.addEventListener('click', function () { if (state === 'idle') start(true); });
  if (skip) skip.addEventListener('click', function () {
    if (state !== 'idle' || !confirm('이 보스를 넘어갈까요?\n이 보스의 기록은 0점이 됩니다. 나중에 지도에서 돌아와 도전할 수 있습니다.')) return;
    post({ act: 'skip' }).then(function (j) { if (j.ok) location.href = j.next; else msg.textContent = j.error; });
  });
  function frame() {
    tk++; g.clearRect(0, 0, 1000, 230);
    g.fillStyle = '#26215C'; g.fillRect(0, 222, 1000, 4);
    var bob = still || down ? 0 : Math.round(Math.sin(tk / 18) * 4);
    SfpcBoss.draw(g, KIND, 660, 20 + bob + (down ? 18 : 0), 13, tk, { hit: hit, down: down });
    SfpcChar.draw(g, ME, 250 + Math.round(lunge * 40), 116 - Math.round(lunge * 8), 6, 1, tk);
    hit = Math.max(0, hit - .12); lunge = Math.max(0, lunge - .2);
    if (!document.hidden) requestAnimationFrame(frame);
  }
  document.addEventListener('visibilitychange', function () { if (!document.hidden) requestAnimationFrame(frame); });
  cards = PREVIEW ? PREVIEW.cards.slice() : <?= json_encode(sfpc_cards_start($b)) ?>;   /* 시작 전에도 섞인 모습을 보여 준다 */
  label(); render(); requestAnimationFrame(frame);
})();
</script>
<?php else: ?>
<script>
(function () {
  'use strict';
  var KIND = <?= json_encode($kind) ?>, ME = <?= json_encode($char) ?>, SEC = <?= (int)$SEC ?>, DONE = <?= $st === 'done' ? 'true' : 'false' ?>, TEAM = <?= $team ? 'true' : 'false' ?>, NEXT = <?= json_encode($nextUrl) ?>, LEFT = <?= (int)$left ?>;
  var again = document.getElementById('arAgain');
  var CSRF = document.createElement('div'); CSRF.innerHTML = <?= json_encode(sfpc_csrf_field()) ?>; var tokIn = CSRF.querySelector('input');
  var cv = document.getElementById('ar'), g = cv.getContext('2d'), btn = document.getElementById('arBtn'), msg = document.getElementById('arMsg'), skip = document.getElementById('arSkip');
  var still = window.matchMedia('(prefers-reduced-motion: reduce)').matches;
  var state = 'idle', cnt = <?= (int)$mine ?>, id = 0, t0 = 0, cdAt = 0, hit = 0, lunge = 0, tk = 0, pops = [], TARGET = SEC * 7, down = DONE && cnt >= TARGET;

  function post(data) {
    var fd = new FormData(); fd.append(tokIn.name, tokIn.value); for (var k in data) fd.append(k, data[k]);
    return fetch(location.href, { method: 'POST', body: fd, credentials: 'same-origin' }).then(function (r) { return r.json(); });
  }
  function label() {
    if (state === 'idle') { btn.disabled = false; btn.textContent = !TEAM ? '운영진 연습 시작 (스페이스) · 기록 없음' : (DONE ? (NEXT === 'sfpc_grad.php' ? '수료 축하 보러 가기 →' : '지도로 돌아가기 →') : '시작 (스페이스)'); btn.classList.toggle('go', DONE); }
    if (state === 'count') { btn.disabled = true; btn.textContent = '준비…'; }
    if (state === 'play') { btn.disabled = false; btn.textContent = '여기를 두드려도 됩니다 (스페이스)'; }
    if (again) { again.hidden = !(state === 'idle' && DONE && LEFT > 0); again.textContent = '한 번 더 도전 (남은 기회 ' + LEFT + '번)'; }
    if (skip) skip.hidden = state !== 'idle' || DONE;
  }
  function start(force) {
    if (state !== 'idle') return;
    if (!TEAM) {   /* 운영진 연습: 서버를 거치지 않는다 — 기록도 순위도 없다. 몇 번이든 다시 할 수 있다 */
      cnt = 0; down = false; msg.textContent = ''; state = 'count'; cdAt = performance.now(); label(); return;
    }
    if (DONE && !force) { location.href = NEXT; return; }
    btn.disabled = true; msg.textContent = '';
    post({ act: 'start' }).then(function (j) {
      if (!j.ok) { msg.textContent = j.error; label(); return; }
      id = j.id; SEC = j.sec; cnt = 0; down = false; state = 'count'; cdAt = performance.now(); label();
    }).catch(function () { msg.textContent = '서버에 닿지 못했습니다. 다시 눌러 주세요.'; label(); });
  }
  function finish(beacon) {
    if (state !== 'play') return;
    if (!TEAM) { state = 'idle'; msg.textContent = cnt + '회! (운영진 연습 — 기록에 남지 않습니다. 다시 하려면 시작을 누르세요)'; label(); return; }
    state = 'sending';
    if (beacon && navigator.sendBeacon) { var fd = new FormData(); fd.append(tokIn.name, tokIn.value); fd.append('act', 'finish'); fd.append('id', id); fd.append('cnt', cnt); navigator.sendBeacon(location.href, fd); return; }
    btn.disabled = true; btn.textContent = '기록하는 중…';
    post({ act: 'finish', id: id, cnt: cnt }).then(function (j) {
      state = 'idle';
      if (!j.ok) { msg.textContent = j.error; label(); return; }
      if (j.void) { cnt = 0; msg.textContent = j.min + '번 이하는 기록하지 않습니다. 다시 도전하세요!'; label(); return; }
      DONE = true; NEXT = j.next; LEFT = j.left; down = j.cnt >= TARGET;   /* 체력을 다 깎았을 때만 쓰러진다 — 못 깎아도 다음으로는 넘어간다 */
      document.getElementById('r1').textContent = j.best; document.getElementById('r1d').textContent = ' (' + j.bestCnt + '회)'; document.getElementById('rs').textContent = j.total;
      msg.textContent = j.cnt + '회 · ' + j.score + '점! ' + (j.cnt >= TARGET ? '보스를 물리쳤습니다.' : '시간 종료 — 보스가 버텼지만 길은 열렸습니다. (' + TARGET + '회면 100점)')
                      + (j.better ? '' : ' 전의 기록 ' + j.best + '점이 더 좋아 그대로 둡니다.') + ' 우리 팀 합계는 ' + j.total + '점입니다.';
      label(); btn.focus();
    }).catch(function () { state = 'play'; msg.textContent = '기록을 보내지 못했습니다. 다시 보내는 중…'; setTimeout(function () { finish(false); }, 1500); });
  }
  function tap() {
    if (state !== 'play') return;
    cnt++; hit = 1; lunge = 1;
    if (pops.length < 30) pops.push({ x: 640 + Math.random() * 180, y: 150 + Math.random() * 120, l: 1, v: cnt });
    if (cnt >= TARGET) down = true;
  }
  document.addEventListener('keydown', function (e) {
    if (e.code !== 'Space' && e.key !== ' ') return;
    e.preventDefault(); if (e.repeat) return;                    /* 꾹 누르기는 세지 않는다 */
    if (state === 'idle') { if (!DONE || !TEAM) start(false); } else tap();    /* 끝난 뒤의 스페이스로 화면이 넘어가 버리지 않게, 이동은 버튼으로만 */
  });
  btn.addEventListener('pointerdown', function (e) { if (state === 'play') { e.preventDefault(); tap(); } });
  btn.addEventListener('click', function () { if (state === 'idle') start(false); });
  if (again) again.addEventListener('click', function () { if (state === 'idle') start(true); });
  btn.addEventListener('keydown', function (e) { if (e.key === 'Enter' && state === 'idle' && DONE) location.href = NEXT; });
  if (skip) skip.addEventListener('click', function () {
    if (state !== 'idle' || !confirm('이 보스를 넘어갈까요?\n이 보스의 기록은 0점이 됩니다. 나중에 지도에서 돌아와 도전할 수 있습니다.')) return;
    post({ act: 'skip' }).then(function (j) { if (j.ok) location.href = j.next; else msg.textContent = j.error; });
  });
  window.addEventListener('pagehide', function () { finish(true); });
  function text(s, x, y, size, col, al) { g.font = '700 ' + size + 'px Galmuri11, monospace'; g.fillStyle = col; g.textAlign = al || 'center'; g.fillText(s, x, y); }
  function frame(now) {
    tk++; g.clearRect(0, 0, 1000, 420);
    g.fillStyle = '#26215C'; g.fillRect(0, 372, 1000, 4);
    var left = SEC, hp = 1;
    if (state === 'count') { var c = 3 - Math.floor((now - cdAt) / 1000); if (c <= 0) { state = 'play'; t0 = now; label(); } else text(String(c), 500, 230, 120, '#FAC775'); }
    if (state === 'play' || state === 'sending') { left = Math.max(0, SEC - (now - t0) / 1000); if (state === 'play' && left <= 0) finish(false); }
    hp = Math.max(0, 1 - cnt / TARGET);
    /* 체력 막대 — 보기용이다. 0 이 되어도 계속 셀 수 있다 */
    g.fillStyle = '#2A2150'; g.fillRect(560, 40, 380, 18); g.fillStyle = hp > .3 ? '#E24B4A' : '#EF9F27'; g.fillRect(560, 40, 380 * hp, 18);
    text(down ? 'OVERKILL!' : 'BOSS HP', 940, 30, 14, down ? '#FAC775' : '#AFA9EC', 'right');
    /* 남은 시간과 횟수 */
    g.fillStyle = '#2A2150'; g.fillRect(60, 40, 380, 18); g.fillStyle = '#5DCAA5'; g.fillRect(60, 40, 380 * (left / SEC), 18);
    text((state === 'play' ? left.toFixed(1) : SEC.toFixed(1)) + '초', 60, 30, 14, '#AFA9EC', 'left');
    text(String(cnt), 250, 150, 84, '#fff'); text('회', 250, 182, 16, '#AFA9EC');
    /* 보스 */
    var bob = still || down ? 0 : Math.round(Math.sin(tk / 18) * 5);
    SfpcBoss.draw(g, KIND, 640, 120 + bob + (down ? 26 : 0), 15, tk, { hit: hit, down: down });
    /* 우리 캐릭터 — 칠 때마다 앞으로 */
    SfpcChar.draw(g, ME, 300 + Math.round(lunge * 46), 250 - Math.round(lunge * 10), 7, 1, tk);
    pops = pops.filter(function (p) { g.globalAlpha = p.l; text('+1', p.x, p.y - (1 - p.l) * 40, 18, '#FAC775'); g.globalAlpha = 1; p.l -= .05; return p.l > 0; });
    hit = Math.max(0, hit - .2); lunge = Math.max(0, lunge - .25);
    if (!document.hidden) requestAnimationFrame(frame);
  }
  document.addEventListener('visibilitychange', function () { if (!document.hidden) requestAnimationFrame(frame); });
  label(); requestAnimationFrame(frame);
})();
</script>
<?php endif; ?>
<?php page_foot();
