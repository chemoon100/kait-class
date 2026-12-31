<?php
/* problem.php — 문제를 읽고 코드를 제출하는 화면
   ?no=1001            문제 모음에서 자유롭게 풀기
   ?no=1001&set=3      수업 또는 평가 안에서 풀기 */
declare(strict_types=1);
require_once __DIR__ . '/guard.php';
require_once __DIR__ . '/layout.php';
$u = me();   /* 문제는 로그인하지 않아도 볼 수 있다 */
/* [SFPC] 기출문제를 로그인 없이 풀기 (12/28) — 기출 묶음 안이면 방문자 계정으로 본다. 위쪽 메뉴에는 로그인하지 않은 것으로 보인다. */
$uHead = $u; $sfAnon = false;
if (!$u && function_exists('sfpc_anon_ok') && sfpc_anon_ok((int)($_GET['set'] ?? 0))) { $u = sfpc_anon_me(false); $sfAnon = true; }

$no = (int)($_GET['no'] ?? 0);
$p  = one("SELECT * FROM problems WHERE prob_no = ?", [$no]);
if (!$p) { header('Location: problems.php'); exit; }
$pid = (int)$p['id'];

/* 잠긴 문제는 관리자와, 그 문제가 담긴 수업·평가 참여자만 볼 수 있다 */
if (!problem_visible($u, $p, !empty($_GET['set']) ? (int)$_GET['set'] : null)) {
  header('Location: problems.php'); exit;
}

/* 교사 화면 버튼의 열기 · 잠그기 (1.17.0) — 교사만. 처리한 뒤 같은 주소로 다시 이동한다 */
if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
  $do = (string)($_POST['do'] ?? '');
  if (!is_admin($u) || ($do !== 'open' && $do !== 'lock')) { header('Location: problems.php'); exit; }
  db()->prepare("UPDATE problems SET active = ? WHERE id = ?")->execute([$do === 'open' ? 1 : 0, $pid]);
  redirect_with($do === 'open' ? '열었습니다. 문제 모음에 보입니다.'
                               : '잠갔습니다. 문제 모음에 보이지 않습니다.');
}
$tv = teacher_view($u);
[$flashMsg, $flashErr] = $tv ? flash_take() : ['', ''];

/* ── 묶음 안에서 들어온 경우 ─────────────────── */
$set = null; $isAssess = false; $need = 0; $canSubmit = true; $setId = null;
/* 붙여넣기 차단 — 평가는 언제나 막고, 수업은 묶음마다 정한다.
   묶음 밖에서 자유롭게 푸는 경우는 막지 않는다. */
$noPaste = false;
if ($u && !empty($_GET['set'])) {
  $set = student_set_or_null($u, (int)$_GET['set']);
  if ($set) {
    $sp = one("SELECT required_ac FROM set_problems WHERE set_id=? AND problem_id=?",
              [$set['id'], $pid]);
    if (!$sp) { $set = null; }                    /* 이 묶음의 문제가 아니다 */
    else {
      $setId     = (int)$set['id'];
      $isAssess  = $set['set_type'] === 'assessment';
      $noPaste   = $isAssess || (int)($set['no_paste'] ?? 0) === 1;
      $need      = $isAssess ? (int)$sp['required_ac'] : 1;
      $canSubmit = set_open_for($u, $set);
    }
  }
}

/* [SFPC] 준비하기 · 도전하기(대회) 묶음은 KAIT-CLASS 의 평가 묶음을 쓰지만, 평가의 제약은 두지 않는다 (12/17):
   붙여넣기를 막지 않고, 맞힌 뒤에도 다시 제출할 수 있고, "N회 통과" 표시를 하지 않는다. 쓰던 코드와 지난 제출도 불러온다. */
if ($set && function_exists('sfpc_site') && sfpc_site() && sfpc_round_by_set((int)$set['id'])) {
  $isAssess = false; $noPaste = false; $need = 1;
}
/* [SFPC] 기출문제 · 공부하기 · 준비하기 · 도전하기의 붙여넣기는 운영 > SFPC > 설정의 스위치를 따른다 (묶음의 "붙여넣기 막기"보다 먼저) */
if ($set && function_exists('sfpc_site') && sfpc_site() && ($pa = sfpc_paste_allowed((int)$set['id'])) !== null) $noPaste = !$pa;

/* 묶음 안이면 그 묶음에서 허용한 언어만, 아니면 전체 */
$allowLangs = $set ? set_langs($set) : array_keys(langs());
/* [SFPC] 전용 사이트: 코딩 창을 화면 높이에 맞춰 크게 쓰고('넓게 보기' 로 세로 배치), 쓰던 코드 · 지난 제출을 다시 불러온다.
   평가 묶음에서는 불러오지 않는다 — 통과한 뒤 코드를 비우고 다시 치게 하는 것이 평가다. */
$sfTall = function_exists('sfpc_site') && sfpc_site();
$sfKeep = $sfTall && !$isAssess;
/* [SFPC] 공부하기에서 월드의 마지막 문제면, 맞힌 뒤 '보스에게 도전' 단추를 띄운다 (11/29) */
$sfBoss = '';
if ($sfTall && $set && (int)$set['id'] === (int)sfpc_setting('sfpc_study_set')) {
  foreach (sfpc_study_problems() as $i => $sp) {
    if ((int)$sp['id'] === (int)$p['id'] && sfpc_boss_after($i) > 0) $sfBoss = 'sfpc_boss.php?b=' . sfpc_boss_after($i);
  }
}

/* [SFPC] 공부하기: 문법 설명 단추(파트마다 Python · C/C++) · 맞힌 뒤의 '다음 문제' 단추 · 미니맵 (12/23) */
$sfIdx = -1; $sfPart = 0; $sfGuides = []; $sfNext = ''; $sfMini = ''; $sfAdmin = false; $sfRange = [0, 0];
if ($sfTall && $u && $set && (int)$set['id'] === (int)sfpc_setting('sfpc_study_set') && ($sfIdx = sfpc_study_index((int)$p['id'])) >= 0) {
  $sfProbs = sfpc_study_problems(); $sfAdmin = is_admin($u);
  $sfPart = sfpc_world_of($sfIdx) + 1; $sfGuides = sfpc_guides($sfPart); $sfRange = sfpc_part_range($sfPart);
  $sfMini = sfpc_mini_map($u, $sfIdx);
}

/* 편집기 문법 모드 — 운영 > 언어에서 정한 값을 그대로 넘긴다 */
$langModes = [];
foreach (langs() as $k => $L) $langModes[$k] = $L['editor'];

$samples = all("SELECT input, expected FROM testcases
                WHERE problem_id = ? AND is_sample = 1 ORDER BY seq, id", [$pid]);
$hasTc   = (int)col("SELECT COUNT(*) FROM testcases WHERE problem_id = ?", [$pid]) > 0;
$tags    = tags_of($pid);

/* 내 제출 — 묶음 안이면 그 묶음 것만, 아니면 수업·자유 풀이만 */
$mine = []; $myAc = 0; $solved = false;
if (!$u) {
  /* 로그인하지 않았으면 개인 기록이 없다 */
} elseif ($setId) {
  $mine = all("SELECT id, lang, state, verdict, max_time, created_at
               FROM submissions WHERE user_id=? AND problem_id=? AND set_id=?
               ORDER BY id DESC LIMIT 10", [$u['id'], $pid, $setId]);
  $myAc = ac_count_in_set((int)$u['id'], $pid, $setId);
} else {
  $mine = all("SELECT id, lang, state, verdict, max_time, created_at
               FROM submissions WHERE user_id=? AND problem_id=?
               ORDER BY id DESC LIMIT 10", [$u['id'], $pid]);
}
if ($u) {
  $solved = (bool)col("SELECT 1 FROM submissions WHERE user_id=? AND problem_id=? AND verdict='AC' LIMIT 1",
                      [$u['id'], $pid]);
}

/* 같은 문제를 방금 냈으면, 다시 낼 수 있을 때까지 남은 초 (제출 단추의 게이지가 이어서 센다) */
$coolLeft = 0;
if ($u) { $lastSub = col("SELECT created_at FROM submissions WHERE user_id = ? AND problem_id = ? ORDER BY id DESC LIMIT 1", [$u['id'], $pid]);
  if ($lastSub) $coolLeft = max(0, SUBMIT_COOLDOWN - (time() - strtotime((string)$lastSub))); }
/* [SFPC] AI 사용 금지 안내 — 기출문제 · 공부하기 · 준비하기 · 도전하기 (12/23) */
$aiStage = ($set && function_exists('sfpc_site') && sfpc_site()) ? sfpc_ai_stage((int)$set['id']) : '';

page_head(['title' => $p['prob_no'] . '. ' . $p['title'], 'root' => '', 'user' => $uHead,
            'nav' => $set ? ($isAssess ? 'assessments' : 'lessons') : 'problems']);
if ($aiStage !== '') { sfpc_css(); sfpc_ai_notice($aiStage, $u, sfpc_ai_key((int)$set['id'])); }
?>
<div class="wrap">

  <div class="phead">
    <span class="pno" style="font-size:20px"><?= (int)$p['prob_no'] ?></span>
    <h1><?= h($p['title']) ?></h1>
    <?php if ($isAssess): ?>
    <?php elseif ($solved): ?>
      <span class="v v-AC">✓ 해결</span>
    <?php endif; ?>
    <div class="grow"></div>
    <?php if ($tv): /* 교사 화면에만 (1.17.0) — 제출 기록은 수업 · 평가 안이면 그 묶음의 기록, 아니면 채점 결과 */ ?>
      <div class="tbtns">
        <a class="btn" href="admin/problem.php?id=<?= $pid ?>">수정</a>
        <a class="btn" href="admin/testcases.php?id=<?= $pid ?>">테스트케이스</a>
        <a class="btn" href="<?= $setId ? 'admin/submissions.php?set_id=' . $setId . '&amp;problem_id=' . $pid
                                         : 'results.php?prob=' . (int)$p['prob_no'] ?>">제출 기록</a>
        <form method="post">
          <button class="btn<?= (int)$p['active'] ? '' : ' primary' ?>" type="submit" name="do"
                  value="<?= (int)$p['active'] ? 'lock' : 'open' ?>"><?= (int)$p['active'] ? '잠그기' : '열기' ?></button>
        </form>
      </div>
    <?php endif; ?>
    <?php /* [SFPC] "목록"은 그 단계의 화면으로 (12/31) — set.php 는 로그인해야 열려, 로그인 없이 기출을 푸는 방문자가 로그인 화면으로 튕겼다 */
      $listHref = $set ? 'set.php?id=' . $setId : 'problems.php';
      if ($set && function_exists('sfpc_site') && sfpc_site()) {
        if ($setId === sfpc_kichul_set()) $listHref = 'sfpc_kichul.php?y=' . intdiv((int)$p['prob_no'], 1000) . '&s=' . (intdiv((int)$p['prob_no'], 100) % 10);
        else $listHref = ['sfpc_study' => 'sfpc_study.php', 'sfpc_ready' => 'sfpc_ready.php', 'sfpc_contest' => 'sfpc_contest.php', 'sfpc_practice' => 'sfpc_practice.php'][sfpc_set_stage($setId)] ?? $listHref;
      } ?>
    <a class="btn" href="<?= h($listHref) ?>">목록</a>
  </div>

  <?php if ($flashMsg): ?><div class="note ok"><?= h($flashMsg) ?></div><?php endif; ?>
  <?php if ($flashErr): ?><div class="note err"><?= h($flashErr) ?></div><?php endif; ?>

  <?php if ((int)$p['active'] === 0 && (is_admin($u) || !(function_exists('sfpc_site') && sfpc_site()))):   /* [SFPC] 운영진에게만 — 학생 · 방문자에게는 뜻 없는 안내다 */ ?>
    <div class="note info">이 문제는 잠겨 있어 문제 모음에 보이지 않습니다.</div>
  <?php endif; ?>

  <div class="limits">
    <span>시간 제한 <b><?= rtrim(rtrim(number_format((float)$p['time_limit'], 1), '0'), '.') ?>초</b></span>
    <span>메모리 제한 <b><?= (int)round($p['memory_limit'] / 1000) ?>MB</b></span>
    <?php foreach ($tags as $t): ?>
      <?php /* [SFPC] 분류 표지 — 문제 모음은 운영진만 보므로, 그 밖에는 기출 목록으로 보내거나(기출 문제) 글자만 보여 준다 (12/31) */
        if (function_exists('sfpc_site') && sfpc_site() && !is_admin($u)):
          if ($set && $setId === sfpc_kichul_set()): ?><a class="tag" href="sfpc_kichul.php?y=<?= intdiv((int)$p['prob_no'], 1000) ?>&amp;s=<?= intdiv((int)$p['prob_no'], 100) % 10 ?>"><?= h($t) ?></a>
          <?php else: ?><span class="tag"><?= h($t) ?></span><?php endif;
        else: ?><a class="tag" href="problems.php?tag=<?= rawurlencode($t) ?>"><?= h($t) ?></a><?php endif; ?>
    <?php endforeach; ?>
    <?php if ($sfPart > 0 && ($sfAdmin || trim(implode('', $sfGuides)) !== '')): /* [SFPC] 문법 설명 — 설명이 있는 언어만 (관리자 권한 계정에게는 빈 것도: 눌러서 쓴다) */ ?>
      <span class="sfpc-guide-btns">
        <?php foreach (SFPC_GUIDE_LANGS as $gk => $gl): $gEmpty = trim($sfGuides[$gk]) === ''; if ($gEmpty && !$sfAdmin) continue; ?>
          <button type="button" class="btn sm sfpc-guide-btn<?= $gEmpty ? ' empty' : '' ?>" data-lang="<?= h($gk) ?>"><span aria-hidden="true">📖</span> 문법 설명 · <?= h($gl) ?></button>
        <?php endforeach; ?>
      </span>
    <?php endif; ?>
  </div>

  <div class="split<?= $sfTall ? ' sfpc-tall' : '' ?>" id="probSplit">
    <!-- ── 왼쪽: 문제 ── -->
    <section class="pane">
      <h2 class="ph"><span class="emo" aria-hidden="true">📝</span>문제 설명</h2>
      <div class="md"><?= md($p['description']) ?></div>

      <?php if (trim((string)$p['input_desc']) !== ''): ?>
        <h2 class="ph"><span class="emo" aria-hidden="true">📥</span>입력</h2>
        <div class="md"><?= md($p['input_desc']) ?></div>
      <?php endif; ?>

      <?php if (trim((string)$p['output_desc']) !== ''): ?>
        <h2 class="ph"><span class="emo" aria-hidden="true">📤</span>출력</h2>
        <div class="md"><?= md($p['output_desc']) ?></div>
      <?php endif; ?>

      <?php if ($samples): ?>
        <h2 class="ph"><span class="emo" aria-hidden="true">💡</span>예시</h2>
        <?php foreach ($samples as $i => $s): ?>
          <div class="sample">
            <div class="sblock">
              <div class="cap">
                입력 <?= count($samples) > 1 ? $i + 1 : '' ?>
                <button class="copybtn" type="button" title="복사" aria-label="입력 복사">
                  <svg viewBox="0 0 24 24" width="13" height="13" fill="none" stroke="currentColor"
                     stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                <rect x="9" y="9" width="13" height="13" rx="2"/>
                <path d="M5 15H4a2 2 0 0 1-2-2V4a2 2 0 0 1 2-2h9a2 2 0 0 1 2 2v1"/>
              </svg>
                </button>
              </div>
              <pre><?= h($s['input']) ?></pre>
            </div>
            <div class="sblock">
              <div class="cap">
                출력 <?= count($samples) > 1 ? $i + 1 : '' ?>
                <button class="copybtn" type="button" title="복사" aria-label="출력 복사">
                  <svg viewBox="0 0 24 24" width="13" height="13" fill="none" stroke="currentColor"
                     stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                <rect x="9" y="9" width="13" height="13" rx="2"/>
                <path d="M5 15H4a2 2 0 0 1-2-2V4a2 2 0 0 1 2-2h9a2 2 0 0 1 2 2v1"/>
              </svg>
                </button>
              </div>
              <pre><?= h($s['expected']) ?></pre>
            </div>
          </div>
        <?php endforeach; ?>
      <?php endif; ?>
    </section>

    <!-- ── 오른쪽: 제출 ── -->
    <section class="pane">
      <?php if ($isAssess): ?>
        <div class="note <?= $myAc >= $need ? 'ok' : 'info' ?>" id="acNote">
          <?php if ($myAc >= $need): ?>
            <b><?= $need ?>회</b> 모두 통과 완료
          <?php else: ?>
            통과 조건 <b><?= $need ?>회</b> 중 <b><?= $myAc ?>회</b> 통과하였습니다.
          <?php endif; ?>
        </div>
      <?php endif; ?>

      <?php if ($set): ?><?= admin_preview_note($u, $set) ?><?php endif; ?>
      <?php if (!$u): ?>
        <div class="loginbox">
          <b>문제를 풀려면 로그인해야 합니다.</b>
          <p class="small muted">문제와 채점 결과는 누구나 볼 수 있지만, 제출은 회원만 가능합니다.</p>
          <a class="btn primary" href="login.php?next=<?= rawurlencode($_SERVER['REQUEST_URI'] ?? '/') ?>">로그인</a>
        </div>
      <?php elseif (!$hasTc): ?>
        <div class="note err">이 문제는 아직 채점 준비가 되지 않았습니다.</div>
      <?php elseif (!$canSubmit): ?>
        <div class="note err">
          <?= set_state($set) === 'before' ? '아직 시작 전이라' : '종료되어' ?>
          제출할 수 없습니다.
        </div>
      <?php else: ?>
        <div id="submitBox" data-problem="<?= $pid ?>"
             data-set="<?= $setId !== null ? $setId : '' ?>"
             data-assess="<?= $isAssess ? '1' : '0' ?>"
             data-nopaste="<?= $noPaste ? '1' : '0' ?>"
             data-cool="<?= (int)SUBMIT_COOLDOWN ?>" data-coolleft="<?= (int)$coolLeft ?>"<?php if ($aiStage !== ''): ?>
             data-pastemodal="1" data-pastetext="<?= h(sfpc_ai_paste_text($aiStage)) ?>"<?php endif; ?>
             data-boss="<?= $sfIdx >= 0 ? '' : h($sfBoss) ?>" data-nav="<?= $sfIdx >= 0 ? '1' : '0' ?>" data-tall="<?= $sfTall ? '1' : '0' ?>" data-keep="<?= $sfKeep ? '1' : '0' ?>" data-uid="<?= (int)$u['id'] ?>"
             data-pastemsg="<?= h($isAssess
                 ? '이 평가에서는 붙여넣기를 할 수 없습니다. 직접 입력하세요.'
                 : (function_exists('sfpc_site') && sfpc_site() ? '바깥에서 복사한 글은 붙여넣을 수 없습니다. (이 화면의 코드 · 예제는 됩니다)' : '이 수업에서는 붙여넣기를 할 수 없습니다. 직접 입력하세요.')) ?>">
          <div class="subhead">
            <label for="lang">언어</label>
            <select id="lang" style="width:auto">
              <?php foreach ($allowLangs as $k): ?>
                <option value="<?= h($k) ?>"><?= h(langs()[$k]['label']) ?></option>
              <?php endforeach; ?>
            </select>
            <div class="grow"></div>
            <?php if ($sfTall): ?><button class="btn sm" type="button" id="wideBtn" hidden title="문제 아래에 코딩 창을 크게 놓습니다">넓게 보기</button><?php endif; ?>
            <span class="fsbtns" id="fsBtns" hidden>
              <button class="btn sm" type="button" id="fsDown" title="글자 작게">−</button>
              <button class="btn sm" type="button" id="fsUp" title="글자 크게">＋</button>
            </span>
            <span class="small muted">Ctrl + Enter 로도 제출</span>
          </div>

          <?php
            /* 편집기가 비어 있을 때만 보이는 안내.
               실제로 붙여넣기를 시도한 순간에는 아래 pasteMsg 가 알려 준다. */
            $ph = !$noPaste ? '여기에 코드를 작성하세요'
                : ($isAssess ? '이 평가에서는 붙여넣기를 할 수 없습니다. 직접 입력하세요.'
                             : (function_exists('sfpc_site') && sfpc_site() ? '바깥에서 복사한 글은 붙여넣을 수 없습니다. (이 화면의 코드 · 예제는 됩니다)' : '이 수업에서는 붙여넣기를 할 수 없습니다. 직접 입력하세요.'));
          ?>
          <?php if ($sfKeep): /* [SFPC] 이전 제출 — 누르면 그 코드와 언어가 편집기에 들어온다 */ ?>
          <div class="prevrow">
            <div class="prevsubs" id="prevSubs"><?php if ($mine): ?><span class="cap">이전 제출</span><?php foreach (array_slice($mine, 0, 6) as $m): ?><button type="button" class="pchip" data-sub="<?= (int)$m['id'] ?>" title="이 코드를 불러옵니다"><?= h(substr((string)$m['created_at'], 5, 11)) ?> <b class="pv-<?= h((string)($m['verdict'] ?: 'wait')) ?>"><?= h((string)($m['verdict'] ?: '채점 중')) ?></b> <?= h(lang_label($m['lang'])) ?></button><?php endforeach; endif; ?></div>
            <span class="small muted" id="keepMsg" aria-live="polite"></span>
            <button type="button" class="btn sm" id="keepClear" hidden>비우기</button>
          </div>
          <?php endif; ?>
          <!-- 코드창 + 버튼 줄을 한 테두리 안에 — 코드와 입력·출력 사이를 줄인다 -->
          <div class="edframe" id="edFrame">
            <textarea id="code" class="editor" spellcheck="false"
                      placeholder="<?= h($ph) ?>"></textarea>
            <div class="btnrow edbar">
              <button class="btn primary" id="submitBtn" type="button">제출하기</button>
              <span class="sfpc-nextbox" id="nextBox"><span id="afterBtns"><?php if ($sfBoss !== '' && $solved && $sfIdx < 0): /* 공부하기 묶음이 아닌데 보스가 걸린 옛 경우 */ ?><a class="btn bossgo" id="bossGo" href="<?= h($sfBoss) ?>">보스에게 도전 →</a><?php endif; ?></span><?php
                if ($sfIdx >= 0): /* [SFPC] 이전 · 다음 문제 — 맞히지 않아도 늘 보인다. 월드의 마지막 문제에서는 보스 단추 (12/24). 올려 두면 미니맵이 뜬다 */
                ?><span id="navBtns"><?= sfpc_study_nav($u, $sfIdx) ?></span><?php endif;
                if ($sfMini !== ''): ?><button type="button" class="btn sm sfpc-mini-btn" id="miniBtn" aria-controls="sfMini" aria-expanded="false" title="지금 어디인지 봅니다">지도</button><?php endif; ?></span>
              <button class="btn" id="runToggle" type="button" aria-expanded="false" aria-controls="runBox">실행하기</button>
              <span class="small muted runhint" id="runHint" hidden<?= $samples ? ' data-s="예시만 확인합니다. 채점은 더 많은 경우로 합니다." data-c="채점이 아니며, 맞았는지 알려주지 않습니다."' : '' ?>>채점이 아니며, 맞았는지 알려주지 않습니다.</span>
              <span class="small warnmsg" id="pasteMsg"></span>
            </div>
          </div>
          <div id="result" hidden></div>

          <!-- ── 직접 실행 ─────────────────────────
               채점이 아니라 내가 정한 입력으로 돌려만 보는 것.
               처음 [실행하기]를 누르면 첫 번째 입력 예시를 채워 곧바로 실행하고,
               그 뒤로는 버튼이 [실행]으로 바뀌어 누를 때마다 실행만 한다 (닫히지 않음).
               [입력] [출력] 상자를 나란히 두어 코드와 결과가 한 화면에 들어오게 한다. -->
          <?php if ($samples): /* [SFPC] 예시 한 번에 실행 (12/27) — 공개된 예시를 모두 돌려 기대 출력과 견준다. 채점이 아니다 */ ?>
          <div class="runtabs" id="runTabs" hidden role="tablist" aria-label="실행 방법"
               data-samples="<?= h(json_encode(array_map(fn($x) => ['in' => (string)$x['input'], 'out' => (string)$x['expected']], array_slice($samples, 0, 5)), JSON_UNESCAPED_UNICODE)) ?>">
            <button type="button" class="rt on" role="tab" data-mode="s" aria-selected="true">예시로 확인</button>
            <button type="button" class="rt" role="tab" data-mode="c" aria-selected="false">직접 입력</button>
            <span class="small muted" id="runSum" aria-live="polite"></span>
          </div>
          <div class="runsamples" id="runSamples" hidden></div>
          <?php endif; ?>
          <div class="runbox" id="runBox" hidden
               data-sample="<?= h($samples ? (string)$samples[0]['input'] : '') ?>">
            <div class="iobox">
              <div class="iohead">
                <label class="cap" for="runInput">입력</label>
                <span class="small muted">입력값을 지정할 수 있습니다.</span>
              </div>
              <textarea id="runInput" class="code" rows="4" spellcheck="false"></textarea>
            </div>
            <div class="iobox">
              <div class="iohead runhead">
                <span class="cap">출력</span>
                <span class="runstat" id="runStatus" aria-live="polite"></span>
              </div>
              <pre class="runout" id="runOut"></pre>
            </div>
            <!-- 시간 · 메모리는 출력 상자 아래 오른쪽 — 제목 줄이 한 줄로 끝나 입력·출력 상자 높이가 맞는다 -->
            <div class="runmeta" id="runMeta"></div>
            <div class="runerr" id="runErr" hidden>
              <div class="cap">오류</div>
              <pre class="runout"></pre>
            </div>
          </div>
        </div>
      <?php endif; ?>

      <?php if ($u): ?>
      <div class="sec" id="mySubs">
        <h2><span class="emo" aria-hidden="true">📋</span>내 제출</h2>
        <?php if ($sfAnon): ?><p class="small muted">로그인하지 않고 푸는 중입니다. 기록은 이 브라우저에서만 보이고 며칠 뒤 지워집니다. <a href="login.php?next=<?= rawurlencode($_SERVER['REQUEST_URI'] ?? '/') ?>">로그인</a>하면 기록이 남고 채점을 기다리지 않습니다.</p><?php endif; ?>
        <?php if (!$mine): ?>
          <p class="small muted">아직 제출한 적이 없습니다.</p>
        <?php else: ?>
          <table class="list compact">
            <tbody>
            <?php foreach ($mine as $m): ?>
              <tr>
                <td class="num"><?= substr((string)$m['created_at'], 5, 11) ?></td>
                <td><?= verdict_badge($m['verdict'], $m['state']) ?></td>
                <td class="num"><?php if ($sfAnon): ?><?= h(lang_label($m['lang'])) ?><?php else: ?><a class="codelink" href="results.php?id=<?= (int)$m['id'] ?>"><?= h(lang_label($m['lang'])) ?></a><?php endif; ?></td>
                <td class="num right"><?= $m['max_time'] !== null
                      ? number_format((float)$m['max_time'], 3) . 's' : '' ?></td>
              </tr>
            <?php endforeach; ?>
            </tbody>
          </table>
        <?php endif; ?>
      </div>
      <?php endif; ?>
    </section>
  </div>

</div>

<script>
/* 예제 입출력 복사 */
document.querySelectorAll('.copybtn').forEach(function (b) {
  b.addEventListener('click', function () {
    var text = b.closest('.sblock').querySelector('pre').textContent;
    var done = function () {
      b.classList.add('done');
      setTimeout(function () { b.classList.remove('done'); }, 1200);
    };
    if (navigator.clipboard && navigator.clipboard.writeText) {
      navigator.clipboard.writeText(text).then(done).catch(function () {});
    } else {
      /* http 로 접속하면 clipboard API 가 막힌다 — 옛 방식으로 대신한다 */
      var t = document.createElement('textarea');
      t.value = text; t.style.position = 'fixed'; t.style.opacity = '0';
      document.body.appendChild(t); t.select();
      try { document.execCommand('copy'); done(); } catch (e) {}
      document.body.removeChild(t);
    }
  });
});

/* 채점이 끝나면 내 제출 목록과 진행률만 새로 읽어 온다 */
window.refreshMySubs = function () {
  fetch(location.href).then(function (r) { return r.text(); }).then(function (html) {
    var d = document.createElement('div');
    d.innerHTML = html;
    var a = d.querySelector('#mySubs'), b = document.getElementById('mySubs');
    if (a && b) b.innerHTML = a.innerHTML;
    var pa = d.querySelector('#prevSubs'), pb = document.getElementById('prevSubs');   /* [SFPC] 이전 제출 줄 */
    if (pa && pb) pb.innerHTML = pa.innerHTML;
    var ph = d.querySelector('.phead'), me = document.querySelector('.phead');
    if (ph && me) me.innerHTML = ph.innerHTML;
    var an = d.querySelector('#acNote'), ao = document.getElementById('acNote');
    if (an && ao) { ao.innerHTML = an.innerHTML; ao.className = an.className; }
  }).catch(function () {});
};
</script>
<?php if ($sfMini !== ''): /* [SFPC] 미니맵 — 다음 문제 · 보스 단추에 올리면(휴대폰은 '지도' 단추) 뜬다. 코딩 창이 넘치는 것을 자르므로 화면 기준으로 자리를 잡는다 (12/23) */ ?>
<?= $sfMini ?>
<script>
(function () {
  var box = document.getElementById('nextBox'), mini = document.getElementById('sfMini'), btn = document.getElementById('miniBtn');
  if (!box || !mini) return;
  var t = 0, pinned = false;
  function place() {
    var r = box.getBoundingClientRect(); mini.hidden = false;
    var w = mini.offsetWidth, hgt = mini.offsetHeight, x = Math.max(8, Math.min(r.left, innerWidth - w - 8));
    var y = r.top - hgt - 6; if (y < 8) y = Math.min(innerHeight - hgt - 8, r.bottom + 6);
    mini.style.left = x + 'px'; mini.style.top = Math.max(8, y) + 'px';
  }
  function show() { clearTimeout(t); place(); if (btn) btn.setAttribute('aria-expanded', 'true'); }
  function hide() { mini.hidden = true; pinned = false; if (btn) btn.setAttribute('aria-expanded', 'false'); }
  function later() { if (pinned) return; clearTimeout(t); t = setTimeout(hide, 220); }
  function hasGo() { return !!box.querySelector('a.btn'); }             /* 다음 문제 · 보스 단추가 보일 때만 올려서 연다 */
  box.addEventListener('mouseenter', function () { if (hasGo()) show(); });
  box.addEventListener('mouseleave', later);
  box.addEventListener('focusin', function (e) { if (e.target.tagName === 'A') show(); });
  box.addEventListener('focusout', later);
  mini.addEventListener('mouseenter', function () { clearTimeout(t); });
  mini.addEventListener('mouseleave', later);
  if (btn) btn.addEventListener('click', function () { if (mini.hidden || !pinned) { pinned = true; show(); } else hide(); });
  document.addEventListener('keydown', function (e) { if (e.key === 'Escape' && !mini.hidden) hide(); });
  document.addEventListener('click', function (e) { if (!mini.hidden && pinned && !mini.contains(e.target) && !box.contains(e.target)) hide(); });
  window.addEventListener('scroll', function () { if (!mini.hidden) place(); }, { passive: true });
  window.addEventListener('resize', function () { if (!mini.hidden) place(); });
})();
</script>
<?php endif; ?>
<?php
/* [SFPC] 문법 설명 창 — 파트마다 Python · C/C++. 관리자 권한 계정은 이 창에서 바로 고친다 (12/23)
   (12/27) 지나온 파트의 설명도 탭으로 다시 볼 수 있다. 팀 계정은 지금 파트까지만, 관리자 권한 계정은 모든 파트. */
$sfGAll = [];
if ($sfPart > 0) {
  $sfGMax = $sfAdmin ? sfpc_boss_count() + 1 : $sfPart;
  for ($gp = 1; $gp <= max($sfPart, $sfGMax); $gp++) {
    $gg = $gp === $sfPart ? $sfGuides : sfpc_guides($gp); $gr = sfpc_part_range($gp);
    if ($gr[0] > $gr[1]) continue;
    if ($sfAdmin || $gp === $sfPart || trim(implode('', $gg)) !== '') $sfGAll[$gp] = ['g' => $gg, 'r' => $gr];
  }
}
if ($sfPart > 0 && ($sfAdmin || array_filter($sfGAll, fn($x) => trim(implode('', $x['g'])) !== ''))): ?>
<div class="sfpc-guide-modal" id="sfGuide" hidden role="dialog" aria-modal="true" aria-labelledby="sfGuideT" data-part="<?= (int)$sfPart ?>">
  <div class="in">
    <div class="hd">
      <h2 id="sfGuideT">문법 설명</h2>
      <span class="sub" id="sfGuideSub">WORLD <?= (int)$sfPart ?> · <?= (int)$sfRange[0] ?>~<?= (int)$sfRange[1] ?>번</span>
      <span class="tabs" role="tablist">
        <?php foreach (SFPC_GUIDE_LANGS as $gk => $gl): ?>
          <button type="button" role="tab" class="tab" data-lang="<?= h($gk) ?>"><?= h($gl) ?></button>
        <?php endforeach; ?>
      </span>
      <span class="grow"></span>
      <?php if ($sfAdmin): ?><button type="button" class="btn sm" id="sfGuideEdit">수정</button><?php endif; ?>
      <button type="button" class="x" id="sfGuideX" aria-label="닫기">×</button>
    </div>
    <div class="parts" role="tablist" aria-label="파트"<?= count($sfGAll) < 2 ? ' hidden' : '' ?>>
      <?php foreach ($sfGAll as $gp => $gx): ?>
        <button type="button" role="tab" class="pt<?= $gp === $sfPart ? ' now' : '' ?>" data-part="<?= (int)$gp ?>" data-range="<?= (int)$gx['r'][0] ?>~<?= (int)$gx['r'][1] ?>">WORLD <?= (int)$gp ?></button>
      <?php endforeach; ?>
    </div>
    <?php foreach ($sfGAll as $gp => $gx): foreach (SFPC_GUIDE_LANGS as $gk => $gl): ?>
      <div class="body md" data-part="<?= (int)$gp ?>" data-lang="<?= h($gk) ?>"<?= trim($gx['g'][$gk]) === '' ? ' data-empty="1"' : '' ?> hidden><?= trim($gx['g'][$gk]) === '' ? '<p class="none">아직 설명이 없습니다.</p>' : md($gx['g'][$gk]) ?></div>
    <?php endforeach; endforeach; ?>
    <?php if ($sfAdmin): ?>
      <div class="edit" id="sfGuideForm" hidden>
        <textarea id="sfGuideSrc" class="code" rows="16" spellcheck="false" placeholder="마크다운으로 씁니다. 코드는 ``` 세 개로 감쌉니다."></textarea>
        <div class="btnrow">
          <button type="button" class="btn primary" id="sfGuideSave">저장</button>
          <button type="button" class="btn" id="sfGuideCancel">취소</button>
          <span class="small muted" id="sfGuideMsg" aria-live="polite"></span>
        </div>
        <p class="small muted">이 설명은 <b id="sfGuideWhere"></b>의 모든 문제에서 같은 단추로 열립니다. 비워서 저장하면 학생에게는 보이지 않습니다.</p>
      </div>
    <?php endif; ?>
  </div>
</div>
<script>
(function () {
  var m = document.getElementById('sfGuide'); if (!m) return;
  var SRC = <?= $sfAdmin ? json_encode(array_map(fn($x) => $x['g'], $sfGAll), JSON_UNESCAPED_UNICODE) : 'null' ?>, PART0 = <?= (int)$sfPart ?>, part = PART0, lang = '', last = null;
  var tabs = m.querySelectorAll('.tab'), pts = m.querySelectorAll('.pt'), bodies = m.querySelectorAll('.body'), form = document.getElementById('sfGuideForm'), src = document.getElementById('sfGuideSrc'),
      editBtn = document.getElementById('sfGuideEdit'), msg = document.getElementById('sfGuideMsg'), sub = document.getElementById('sfGuideSub'), where = document.getElementById('sfGuideWhere');
  function editing() { return !!form && !form.hidden; }
  function bodyOf(p, l) { return m.querySelector('.body[data-part="' + p + '"][data-lang="' + l + '"]'); }
  function has(p, l) { var b = bodyOf(p, l); return !!b && !b.hasAttribute('data-empty'); }
  function cur() { return SRC && SRC[part] ? (SRC[part][lang] || '') : ''; }
  function dirty() { return editing() && src.value !== cur(); }
  function pick(p, l) {
    part = p;
    if (!form && !has(p, l)) tabs.forEach(function (t) { if (has(p, t.dataset.lang)) l = t.dataset.lang; });      /* 그 언어의 설명이 없으면 있는 쪽으로 */
    lang = l;
    tabs.forEach(function (t) { var on = t.dataset.lang === l; t.classList.toggle('on', on); t.setAttribute('aria-selected', on ? 'true' : 'false'); t.hidden = !form && !has(p, t.dataset.lang); });
    pts.forEach(function (t) { var on = parseInt(t.dataset.part, 10) === p; t.classList.toggle('on', on); t.setAttribute('aria-selected', on ? 'true' : 'false'); if (on) { sub.textContent = 'WORLD ' + p + ' · ' + t.dataset.range + '번'; if (where) where.textContent = 'WORLD ' + p + '(' + t.dataset.range + '번)'; } });
    bodies.forEach(function (b) { b.hidden = editing() || b.dataset.lang !== l || parseInt(b.dataset.part, 10) !== p; if (!b.hidden) b.scrollTop = 0; });
    if (editing()) src.value = cur();
  }
  function stopEdit() { if (!form) return; form.hidden = true; editBtn.hidden = false; msg.textContent = ''; pick(part, lang); }
  function open(l, from) { last = from || null; m.hidden = false; document.documentElement.classList.add('sfpc-guide-open'); if (form) stopEdit(); pick(PART0, l); m.querySelector('.x').focus(); }
  function close() { if (dirty() && !confirm('고친 내용을 저장하지 않고 닫을까요?')) return; if (form) stopEdit(); m.hidden = true; document.documentElement.classList.remove('sfpc-guide-open'); if (last) last.focus(); }
  document.querySelectorAll('.sfpc-guide-btn').forEach(function (b) { b.addEventListener('click', function () { open(b.dataset.lang, b); }); });
  tabs.forEach(function (t) { t.addEventListener('click', function () {
    if (dirty() && !confirm('고친 내용을 저장하지 않고 다른 언어로 넘어갈까요?')) return;
    pick(part, t.dataset.lang); }); });
  pts.forEach(function (t) { t.addEventListener('click', function () {
    if (dirty() && !confirm('고친 내용을 저장하지 않고 다른 파트로 넘어갈까요?')) return;
    pick(parseInt(t.dataset.part, 10), lang); }); });
  document.getElementById('sfGuideX').addEventListener('click', close);
  m.addEventListener('mousedown', function (e) { if (e.target === m && !editing()) close(); });
  document.addEventListener('keydown', function (e) { if (e.key === 'Escape' && !m.hidden) { e.stopPropagation(); close(); } }, true);
  if (!form) return;
  editBtn.addEventListener('click', function () { form.hidden = false; editBtn.hidden = true; pick(part, lang); src.focus(); });
  document.getElementById('sfGuideCancel').addEventListener('click', stopEdit);
  document.getElementById('sfGuideSave').addEventListener('click', function () {
    var l = lang, p = part, text = src.value, save = this; save.disabled = true; msg.textContent = '저장하는 중…';
    fetch(window.API + '?action=sfpc_guide_save', { method: 'POST', headers: { 'Content-Type': 'application/json', 'X-Requested-With': 'fetch' }, body: JSON.stringify({ part: p, lang: l, body: text }) })
      .then(function (r) { return r.json(); })
      .then(function (j) {
        save.disabled = false;
        if (!j.ok) { msg.textContent = j.error || '저장하지 못했습니다.'; return; }
        if (!SRC[p]) SRC[p] = {};
        SRC[p][l] = j.empty ? '' : text;
        var b = bodyOf(p, l); b.innerHTML = j.empty ? '<p class="none">아직 설명이 없습니다.</p>' : j.html; if (j.empty) b.setAttribute('data-empty', '1'); else b.removeAttribute('data-empty');
        if (p === PART0) { var ob = document.querySelector('.sfpc-guide-btn[data-lang="' + l + '"]'); if (ob) ob.classList.toggle('empty', !!j.empty); }
        stopEdit();
      })
      .catch(function () { save.disabled = false; msg.textContent = '저장하지 못했습니다. 다시 눌러 주세요.'; });
  });
})();
</script>
<?php endif; ?>
<script>window.LANG_MODES = <?= json_encode($langModes, JSON_UNESCAPED_UNICODE) ?>;</script>
<link rel="stylesheet" href="<?= asset('cm/cm.css') ?>">
<script src="<?= asset('cm/cm.js') ?>"></script>
<script src="<?= asset('judge.js') ?>"></script>
<?php if (sfpc_site() && sfpc_setting('sfpc_power') === '1'): /* [SFPC] 코딩 창 꾸미기 — 테마 5가지 · 파워 모드(칠 때 효과 · 흔들림, 처음엔 꺼짐). 학생이 '꾸미기' 단추로 고른다 (12/11) */ ?>
<script src="<?= asset('sfpc_power.js') ?>"></script>
<?php endif; ?>
<?php page_foot(); ?>
