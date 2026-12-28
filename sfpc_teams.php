<?php
/* ═══════════════════════════════════════════════
   sfpc_teams.php — 내 팀. 지도교사가 신청한 팀을 보고, 고치고, 취소한다.

   ?coach=계정번호 — 운영진이 그 지도교사의 화면을 본다 (보기만 한다. 버튼은 나오지 않는다).
   "제 화면에 팀이 안 보여요" 같은 문의에 답할 때, 비밀번호를 묻지 않고 확인하려는 것이다.
   ═══════════════════════════════════════════════ */
declare(strict_types=1);
require __DIR__ . '/guard.php';
require __DIR__ . '/layout.php';
$u = need_login();
sfpc_coach_only($u);
/* 운영진이 다른 지도교사의 화면을 보는 경우 */
$viewAs = is_admin($u) ? (int)($_GET['coach'] ?? 0) : 0;
if ($viewAs) {
  $coach = one("SELECT * FROM sfpc_coaches WHERE user_id = ?", [$viewAs]);
  if (!$coach) { header('Location: admin/sfpc.php?tab=coaches'); exit; }
} else {
  $coach = sfpc_coach($u);
  if (!$coach) { header('Location: sfpc_join.php?next=sfpc_teams.php'); exit; }
}
$ownerId = $viewAs ?: (int)$u['id'];

/* 보는 중에는 아무것도 바꾸지 못한다. 그 교사에게 버튼이 보일지는 접수 기간으로만 정해진다. */
$canEdit = $viewAs ? false : sfpc_can_edit($u);
$wouldEdit = sfpc_apply_state() === 'open';

/* 취소 · 취소 철회 */
if ($_SERVER['REQUEST_METHOD'] === 'POST' && !$viewAs) {
  $t   = sfpc_team((int)($_POST['id'] ?? 0));
  $act = (string)($_POST['act'] ?? '');
  if (!sfpc_csrf_ok())                                   redirect_with('', '화면을 연 지 오래되었습니다. 다시 시도해 주세요.');
  if (!$t || (int)$t['coach_user_id'] !== (int)$u['id']) redirect_with('', '팀을 찾지 못했습니다.');
  /* 팀 계정 비밀번호 — 접수 기간과 상관없이, 운영진이 계정을 공개한 뒤에 쓸 수 있다 */
  if ($act === 'pw' || $act === 'pw_random') {
    if (!sfpc_account_open())        redirect_with('', '아직 팀 계정을 나눠 드리기 전입니다.');
    if ($t['status'] !== 'submitted') redirect_with('', '접수가 취소된 팀은 계정을 쓸 수 없습니다.');
    $pw = $act === 'pw_random' ? sfpc_random_pw() : (string)($_POST['pw'] ?? '');
    /* 비밀번호 오류는 그 팀 칸 안에 보여 준다 (12/28) — 맨 위에 띄우면 화면이 팀 칸으로 내려가 있어 보이지 않았다 */
    $pwFail = function (string $m) use ($t) { $_SESSION['sfpc_pw_err'] = ['team' => (int)$t['id'], 'msg' => $m]; header('Location: sfpc_teams.php#team-' . (int)$t['id']); exit; };
    if ($act === 'pw' && $pw !== (string)($_POST['pw2'] ?? '')) $pwFail('두 비밀번호가 서로 다릅니다. 똑같이 두 번 입력해 주세요. 비밀번호는 바뀌지 않았습니다.');
    $e = sfpc_account_set_pw($t, $pw, $u);
    if ($e !== '') $pwFail($e);
    /* 무작위 비밀번호는 그 팀 칸 안에 한 번만 크게 보여 준다 (다음 화면에서 꺼내고 지운다) */
    if ($act === 'pw_random') $_SESSION['sfpc_pw_once'] = ['team' => (int)$t['id'], 'pw' => $pw];
    $_SESSION['flash'] = ['msg' => '"' . $t['team_name'] . '" 팀 계정 ' . sfpc_account_id($t)
      . ($act === 'pw_random' ? ' 의 새 비밀번호를 만들었습니다. 아래 팀 칸에서 언제든 다시 볼 수 있습니다.' : ' 의 비밀번호를 정했습니다.'), 'err' => ''];
    header('Location: sfpc_teams.php#team-' . (int)$t['id']); exit;
  }
  if (!$canEdit)                                         redirect_with('', '접수 기간이 아니어서 바꿀 수 없습니다.');
  if ($act === 'cancel' && $t['status'] === 'submitted') {
    /* 실수로 누르지 않게 — "취소"라고 직접 적어야 한다 */
    if (trim((string)($_POST['word'] ?? '')) !== '취소') redirect_with('', '접수를 취소하려면 입력 칸에 "취소"라고 적어 주세요. 취소되지 않았습니다.');
    db()->prepare("UPDATE sfpc_teams SET status = 'canceled', updated_at = ? WHERE id = ?")->execute([now(), $t['id']]);
    sfpc_log((int)$t['id'], (int)$u['id'], $u, 'cancel', '지도교사가 신청을 취소');
    sfpc_account_sync((int)$t['id']);
    redirect_with('"' . $t['team_name'] . '" 팀 신청을 취소했습니다.');
  }
  if ($act === 'restore' && $t['status'] === 'canceled') {
    if (sfpc_team_name_taken((string)$t['team_name'], (int)$t['id'])) redirect_with('', '취소해 둔 사이에 "' . $t['team_name'] . '" 팀명으로 다른 팀이 접수했습니다. 운영진에게 문의해 주세요.');
    db()->prepare("UPDATE sfpc_teams SET status = 'submitted', updated_at = ? WHERE id = ?")->execute([now(), $t['id']]);
    sfpc_log((int)$t['id'], (int)$u['id'], $u, 'restore', '지도교사가 다시 접수');
    sfpc_account_sync((int)$t['id']);
    redirect_with('"' . $t['team_name'] . '" 팀을 다시 접수했습니다.');
  }
  redirect_with('', '처리할 수 없는 요청입니다.');
}

[$msg, $err] = flash_take();
$pwErr = $_SESSION['sfpc_pw_err'] ?? null; unset($_SESSION['sfpc_pw_err']);   /* 팀 계정 비밀번호 오류 — 한 번만 보여 준다 */
$applied = !empty($_SESSION['sfpc_applied']); unset($_SESSION['sfpc_applied']);
$fresh = $viewAs ? null : sfpc_qna_fresh($u);
$pwOnce = $_SESSION['sfpc_pw_once'] ?? null; unset($_SESSION['sfpc_pw_once']);
if (!$viewAs) sfpc_pw_fill($u, (int)$u['id']);   /* 비밀번호가 아직 없는 내 팀에는 사이트가 만들어 준다 (12/22). 이미 정한 팀은 건드리지 않는다 */
$teams = sfpc_teams_of($ownerId);
$state = sfpc_apply_state();
$accOpen = sfpc_account_open();

page_head(['title' => '내 팀', 'root' => '', 'user' => $u, 'nav' => 'sfpc']);
sfpc_css();
?>
<?php if ($viewAs): ?>
  <div class="sfpc-pvbar"><b><?= h($coach['name']) ?> 선생님의 화면 · 보기 전용</b>
    <span>이 선생님이 로그인하면 보는 "내 팀" 화면입니다.
      <?= $wouldEdit ? '지금은 접수 기간이라 선생님 화면에는 팀마다 수정 · 신청 취소 버튼이 함께 보입니다.' : '지금은 접수 기간이 아니라 선생님 화면에도 수정 버튼이 없습니다.' ?>
      <a href="admin/sfpc.php?tab=coaches&q=<?= rawurlencode((string)col("SELECT login_id FROM users WHERE id = ?", [$viewAs])) ?>">지도교사 관리로 돌아가기</a></span></div>
<?php endif; ?>
<div class="wrap narrow">
  <div class="phead">
    <h1>내 팀</h1>
    <span class="sub"><?= h(sfpc_setting('sfpc_title')) ?> · 접수 <?= h(sfpc_period_text()) ?></span>
  </div>

  <?php if ($fresh): ?>
    <a class="sfpc-ansbar" href="sfpc_ask.php?id=<?= (int)$fresh['id'] ?>"><span>문의하신 글에 새 답변이 도착했습니다 <small>"<?= h($fresh['title']) ?>"</small></span><b>답변 보기 &gt;</b></a>
  <?php endif; ?>
  <?php if ($msg): ?><div class="note ok"><?= h($msg) ?></div><?php endif; ?>
  <?php if (!$viewAs) echo sfpc_chat_box($applied ? 'done' : 'box'); ?>
  <?php if ($err): ?><div class="note err"><?= h($err) ?></div><?php endif; ?>
  <?php if ($state === 'closed'): ?>
    <div class="note info">접수가 마감되어 내용을 고칠 수 없습니다. 바꿔야 할 것이 있으면 운영진에게 문의해 주세요.</div>
  <?php elseif ($state === 'before'): ?>
    <div class="note info">아직 접수 기간이 아닙니다.</div>
  <?php endif; ?>

  <?php if (!$viewAs && sfpc_verify_due($coach)): ?>
    <div class="note warn">이메일 인증이 아직 끝나지 않았습니다. SFPC 안내를 <b><?= h($coach['email']) ?></b> 로 보내 드리니, 받을 수 있는 주소인지 확인해 주세요.
      <a class="btn sm" href="sfpc_verify.php?next=sfpc_teams.php" style="margin-left:6px">이메일 인증하기</a></div>
  <?php endif; ?>

  <?php if ($accOpen && $teams):
    /* 비밀번호를 아직 정하지 않은 팀이 있으면 크게 알린다 — 정해야 팀원이 로그인할 수 있다 */
    $noPw = array_values(array_filter($teams, fn($x) => $x['status'] === 'submitted' && ($x['account_pw_at'] ?? '') === ''));
    if ($noPw): ?>
    <div class="sfpc-pwneed" role="alert">
      <div><b>팀 계정 비밀번호를 정해 주세요<?= count($noPw) > 1 ? ' · ' . count($noPw) . '팀' : '' ?></b>
        <span>비밀번호를 정해야 팀원이 로그인해서 <?= sfpc_setting('sfpc_kichul_open') === '1' ? '기출문제를 풀 수 있습니다' : '대회에 참가할 수 있습니다' ?>.
          아직 정하지 않은 팀: <?= h(implode(', ', array_map(fn($x) => $x['team_name'], $noPw))) ?></span></div>
      <?php if (!$viewAs): ?><a class="btn primary" href="#team-<?= (int)$noPw[0]['id'] ?>">비밀번호 정하러 가기 ↓</a><?php endif; ?>
    </div>
    <?php else: ?>
    <div class="note info">팀 계정이 준비되었습니다. 아이디와 비밀번호를 팀원에게 알려 주세요.
      팀원은 <a href="login.php">로그인</a> 화면에서 그 계정으로 들어옵니다.</div>
    <?php endif; ?>
  <?php endif; ?>

  <div class="sfpc-ro">
    <span>신청인 <b><?= h($coach['name']) ?></b></span>
    <span>연락처 <b><?= h($coach['phone']) ?></b></span>
    <?php if ($coach['email'] !== ''): ?><span><?= h($coach['email']) ?><?= sfpc_verified($coach) ? ' <span class="sfpc-flag ok">인증됨</span>' : (sfpc_mail_on() ? ' <span class="sfpc-flag">미인증</span>' : '') ?></span><?php endif; ?>
    <?php if (!$viewAs): ?><a class="btn sm" href="sfpc_join.php?next=sfpc_teams.php">내 정보 수정</a><?php endif; ?>
  </div>

  <?php if (!$teams): ?>
    <div class="empty">아직 신청한 팀이 없습니다.</div>
  <?php else: foreach ($teams as $t):
    $members = sfpc_team_members((int)$t['id']);
    $off = $t['status'] !== 'submitted'; ?>
    <div id="team-<?= (int)$t['id'] ?>" class="sfpc-team<?= $off ? ' off' : '' ?>">
      <div class="sfpc-team-h">
        <h2><?= h($t['team_name']) ?></h2>
        <?= sfpc_status_badge($t) ?>
        <?php if ($t['status'] === 'submitted'): ?><span class="sfpc-flag tr-<?= h($t['track']) ?>"><?= h(SFPC_TRACK_NAME[$t['track']] ?? '') ?></span><?php endif; ?>
        <span class="sfpc-no">접수번호 <b><?= h(sfpc_team_no($t)) ?></b></span>
        <span class="grow"></span>
        <?php if ($canEdit && $t['status'] === 'submitted'): ?>
          <a class="btn sm" href="sfpc_team.php?id=<?= (int)$t['id'] ?>">수정</a>
          <button class="btn sm danger js-cancel-open" type="button" aria-expanded="false" aria-controls="cancel-<?= (int)$t['id'] ?>">접수 취소</button>
        <?php elseif ($canEdit && $t['status'] === 'canceled'): ?>
          <form method="post">
            <?= sfpc_csrf_field() ?><input type="hidden" name="id" value="<?= (int)$t['id'] ?>">
            <button class="btn sm" name="act" value="restore">다시 접수</button>
          </form>
        <?php endif; ?>
      </div>
      <?php if ($canEdit && $t['status'] === 'submitted'): ?>
        <form method="post" class="sfpc-cancel sfpc-hide" id="cancel-<?= (int)$t['id'] ?>">
          <?= sfpc_csrf_field() ?><input type="hidden" name="id" value="<?= (int)$t['id'] ?>"><input type="hidden" name="act" value="cancel">
          <p><b>"<?= h($t['team_name']) ?>" 팀의 접수를 취소합니다.</b> 팀 계정으로 로그인할 수 없게 됩니다. 접수 기간 안에는 "다시 접수"로 같은 접수 번호 그대로 되살릴 수 있고, 기간이 지나면 운영진만 되살릴 수 있습니다.</p>
          <div class="r">
            <label for="cw-<?= (int)$t['id'] ?>" class="small">정말 취소하려면 <b>취소</b> 라고 입력하세요</label>
            <input type="text" id="cw-<?= (int)$t['id'] ?>" name="word" maxlength="4" autocomplete="off" class="js-cancel-word">
            <button class="btn sm danger" disabled>접수 취소하기</button>
            <button class="btn sm js-cancel-close" type="button">그만두기</button>
          </div>
        </form>
      <?php endif; ?>
      <p class="meta">
        <?= h($t['region']) ?> · <?= h(SFPC_CATS[$t['category']]['label'] ?? $t['category']) ?> · <?= h($t['school_name']) ?>
        · <?= (int)$t['onsite'] ? '현장 참가' : '온라인 참가' ?>
      </p>
      <?php if ($t['status'] === 'submitted' && $t['track'] === 'observer' && $t['category'] === 'middle'): ?>
        <p class="sfpc-trnote">지금은 <b>시범참가자</b>입니다. '공부하기'를 수료하면 <b>정식참가자</b>가 됩니다.</p>
      <?php elseif ($t['status'] === 'submitted' && $t['track'] === 'observer'): ?>
        <p class="sfpc-trnote"><b>시범참가자</b>는 SFPC에 똑같이 참가하지만, 스코어보드에는 정식참가자만 표시됩니다.</p>
      <?php endif; ?>
      <p class="mem">
        <?php foreach ($members as $m): ?>
          <span><?= h($m['name']) ?><?= $m['grade'] ? ' <span class="muted small">' . (int)$m['grade'] . '학년</span>' : '' ?><?= ((int)$t['onsite'] && $m['shirt'] !== '') ? ' <span class="muted small">' . h($m['shirt']) . '</span>' : '' ?></span>
        <?php endforeach; ?>
      </p>
      <?php if ($t['status'] === 'rejected' && $t['admin_memo'] !== ''): ?>
        <p class="meta bad-text">반려 사유: <?= h($t['admin_memo']) ?></p>
      <?php endif; ?>
      <?php if ($accOpen && $t['status'] === 'submitted'): $hasPw = ($t['account_pw_at'] ?? '') !== ''; ?>
        <div class="sfpc-acc<?= $hasPw ? '' : ' need' ?>">
          <div class="sfpc-acc-h">
            <span class="lab">팀 계정</span>
            <code class="id"><?= h(sfpc_account_id($t)) ?></code>
            <?php $pwNow = $hasPw ? sfpc_pw_show($t) : ''; ?>
            <?php if ($hasPw && $pwNow !== ''): ?>
              <span class="st ok sfpc-pwshow">비밀번호 <code class="pw" data-pw="<?= h($pwNow) ?>">••••••••</code>
                <button type="button" class="btn sm js-pwsee" aria-pressed="false">보기</button>
                <button type="button" class="btn sm js-pwcopy">복사</button></span>
            <?php elseif ($hasPw): ?><span class="st ok">비밀번호 정함 · <?= h(substr((string)$t['account_pw_at'], 5, 11)) ?> <span class="small muted">(직접 정한 비밀번호라 여기서 볼 수 없습니다)</span></span>
            <?php else: ?><span class="st no"><b class="sfpc-acc-badge">비밀번호를 정해 주세요</b> 정하기 전에는 팀원이 로그인할 수 없습니다</span><?php endif; ?>
          </div>
          <?php if (!$viewAs && $pwOnce && $pwNow === '' && (int)$pwOnce['team'] === (int)$t['id']): ?>
            <div class="sfpc-pwonce" role="status">
              <span class="cap">새 비밀번호</span>
              <code id="pwOnce"><?= h($pwOnce['pw']) ?></code>
              <button type="button" class="btn sm" onclick="navigator.clipboard && navigator.clipboard.writeText(document.getElementById('pwOnce').textContent).then(function(){ this.textContent='복사했습니다'; }.bind(this))">복사</button>
              <p>지금 적어 두세요. 이 화면을 벗어나거나 새로 고치면 다시 볼 수 없습니다. 팀원에게 아이디 <b><?= h(sfpc_account_id($t)) ?></b> 와 이 비밀번호를 알려 주세요.</p>
            </div>
          <?php endif; ?>
          <?php if (!$viewAs): ?>
          <?php $pwE = ($pwErr && (int)$pwErr['team'] === (int)$t['id']) ? (string)$pwErr['msg'] : ''; ?>
          <details<?= (!$hasPw || $pwE !== '') ? ' open' : '' ?>>
            <summary><?= $hasPw ? '비밀번호 바꾸기' : '비밀번호 정하기' ?></summary>
            <form method="post" class="sfpc-acc-f" style="margin-bottom:8px">
              <?= sfpc_csrf_field() ?><input type="hidden" name="id" value="<?= (int)$t['id'] ?>">
              <button class="btn sm primary" name="act" value="pw_random"<?= $hasPw ? ' onclick="return confirm(\'새 비밀번호를 만들까요?\n지금 쓰는 비밀번호로는 더 로그인할 수 없게 됩니다. 팀원에게 새 비밀번호를 다시 알려 주어야 합니다.\')"' : '' ?>>새 비밀번호 만들기 (사이트가 무작위로)</button>
            </form>
            <form method="post" class="sfpc-acc-f js-pwform" autocomplete="off">
              <p class="pw-err" role="alert"<?= $pwE === '' ? ' hidden' : '' ?>><?= h($pwE) ?></p>
              <?= sfpc_csrf_field() ?><input type="hidden" name="id" value="<?= (int)$t['id'] ?>">
              <input type="password" name="pw" placeholder="새 비밀번호 (<?= SFPC_PW_MIN ?>자 이상)" minlength="<?= SFPC_PW_MIN ?>" maxlength="72" autocomplete="new-password" aria-label="새 비밀번호">
              <input type="password" name="pw2" placeholder="한 번 더" maxlength="72" autocomplete="new-password" aria-label="새 비밀번호 확인">
              <button class="btn sm primary" name="act" value="pw">이 비밀번호로 정하기</button>
              <span class="or">또는</span>
              <button class="btn sm js-pwrand" type="button">무작위로 만들기</button>
              <span class="rand-note" hidden>무작위 비밀번호를 두 칸에 넣었습니다. 눈 모양을 눌러 확인하고 적어 둔 뒤 "이 비밀번호로 정하기"를 누르세요.</span>
            </form>
            <p class="hint">팀원들이 이 아이디와 비밀번호로 함께 로그인합니다. 정한 비밀번호는 이 화면과 "팀 정보 복사하기" 글에 그대로 보이니, <b>다른 곳에서 쓰는 비밀번호는 쓰지 마세요.</b></p>
          </details>
          <?php endif; ?>
          <?php /* 팀원에게 그대로 전할 글 (12/18) */ ?>
          <details class="sfpc-share"<?= $hasPw ? ' open' : '' ?>>
            <summary>팀 정보 복사하기</summary>
            <p class="hint"><?= $pwNow !== '' ? '팀원에게 보낼 글입니다. 팀 ID와 비밀번호가 들어 있으니 그대로 복사해 전해 주세요.' : '팀원에게 보낼 글입니다. 복사한 뒤 <b>비밀번호만 직접 적어서</b> 전해 주세요. (위에서 "새 비밀번호 만들기"를 누르면 비밀번호까지 자동으로 들어갑니다)' ?></p>
            <pre class="sfpc-share-t"><?= h(sfpc_team_share_text($t, $members)) ?></pre>
            <button type="button" class="btn sm primary js-share-copy">복사하기</button>
          </details>
        </div>
      <?php endif; ?>
    </div>
  <?php endforeach; endif; ?>

  <script>
  /* 팀 계정 비밀번호 보기 · 복사 (12/22) */
  document.querySelectorAll('.sfpc-pwshow').forEach(function (box) {
    var c = box.querySelector('.pw'), see = box.querySelector('.js-pwsee'), cp = box.querySelector('.js-pwcopy');
    see.addEventListener('click', function () { var on = see.getAttribute('aria-pressed') !== 'true'; see.setAttribute('aria-pressed', on ? 'true' : 'false'); see.textContent = on ? '가리기' : '보기'; c.textContent = on ? c.dataset.pw : '••••••••'; });
    cp.addEventListener('click', function () { if (navigator.clipboard && navigator.clipboard.writeText) navigator.clipboard.writeText(c.dataset.pw).then(function () { cp.textContent = '복사했습니다'; setTimeout(function () { cp.textContent = '복사'; }, 2000); }); });
  });
  /* 팀 정보 복사하기 — 글 상자의 내용을 그대로 복사한다 */
  document.querySelectorAll('.js-share-copy').forEach(function (b) {
    b.addEventListener('click', function () {
      var pre = b.parentNode.querySelector('.sfpc-share-t'), txt = pre.textContent, done = function () { b.textContent = '복사했습니다'; setTimeout(function () { b.textContent = '복사하기'; }, 2000); };
      var old = function () { var r = document.createRange(); r.selectNodeContents(pre); var s = window.getSelection(); s.removeAllRanges(); s.addRange(r); try { document.execCommand('copy'); done(); } catch (e) { b.textContent = '글을 직접 선택해 복사해 주세요'; } };
      if (navigator.clipboard && navigator.clipboard.writeText) navigator.clipboard.writeText(txt).then(done, old); else old();
    });
  });
  </script>
  <?php if ($canEdit): ?>
    <div class="btnrow" style="margin-top:18px">
      <a class="btn primary" href="sfpc_team.php?kind=student">학생 팀 추가</a>
      <a class="btn" href="sfpc_team.php?kind=teacher">교사 · 예비교사 팀 추가</a>
    </div>
  <?php endif; ?>
</div>
<?php sfpc_pw_eye(); ?>
<script>
(function () {
  'use strict';
  document.querySelectorAll('.js-cancel-open').forEach(function (b) {
    var box = document.getElementById(b.getAttribute('aria-controls')), inp = box.querySelector('.js-cancel-word'), go = box.querySelector('button.danger');
    function set(on) { box.classList.toggle('sfpc-hide', !on); b.setAttribute('aria-expanded', on ? 'true' : 'false'); if (on) inp.focus(); else { inp.value = ''; go.disabled = true; } }
    b.addEventListener('click', function () { set(box.classList.contains('sfpc-hide')); });
    box.querySelector('.js-cancel-close').addEventListener('click', function () { set(false); b.focus(); });
    inp.addEventListener('input', function () { go.disabled = inp.value.trim() !== '취소'; });
  });
})();
</script>
<?php page_foot(); ?>
