<?php
/* ═══════════════════════════════════════════════
   sfpc.php — SFPC 대회 안내와 참가 접수의 첫 화면

   큰 버튼 둘(학생 팀 / 교사·예비교사 팀)로 신청을 가른다.
   로그인하지 않았거나 지도교사 정보가 없으면 sfpc_join.php 를 거쳐 양식으로 간다.
   ═══════════════════════════════════════════════ */
declare(strict_types=1);
require __DIR__ . '/guard.php';
require __DIR__ . '/layout.php';
$u     = me();
$coach = sfpc_coach($u);
$myTeam = sfpc_preview() === null ? sfpc_my_team($u) : null;   /* 팀 계정으로 들어온 경우 — 신청 버튼 대신 우리 팀으로 가는 길을 보여 준다 */
$state = sfpc_apply_state();
$canApply = sfpc_can_edit($u);
$mine  = $coach ? array_filter(sfpc_teams_of((int)$u['id']), fn($t) => $t['status'] !== 'canceled') : [];
/* 운영진 미리 보기(?as=) — 방문자 눈으로 본다: 기간 밖이면 버튼이 잠기고, 운영진용 안내는 나오지 않는다 */
$pv = sfpc_preview();
if ($pv !== null) { $canApply = ($state === 'open'); $mine = []; }

/* 버튼이 갈 곳 — 지도교사 정보가 있으면 바로 양식, 없으면 가입부터 */
$go = function (string $kind) use ($coach): string {
  $form = 'sfpc_team.php?kind=' . $kind;
  return $coach ? $form : 'sfpc_join.php?next=' . rawurlencode($form);
};
$host     = sfpc_setting('sfpc_host_region');
$schedule = trim(sfpc_setting('sfpc_schedule'));
$contact  = trim(sfpc_setting('sfpc_contact'));

/* 일정: 설정의 "대회 일정" 글에서 '이름: 값' 줄을 뽑아 줄마다 그린다. 못 뽑으면 글 그대로 */
$sched = [];
foreach (preg_split('/\R/u', $schedule) as $ln) {
  $ln = trim(preg_replace('/^[-*\d.\s]+/u', '', trim($ln)) ?? '');
  if ($ln !== '' && preg_match('/^(.{1,12}?)\s*[:：]\s*(.+)$/u', str_replace('**', '', $ln), $m)) $sched[] = [$m[1], $m[2]];
}
page_head(['title' => sfpc_setting('sfpc_title'), 'root' => '', 'user' => $u, 'nav' => 'sfpc']);
sfpc_css();
sfpc_preview_bar();
?>
<style>
@font-face{font-family:'Galmuri11'; font-style:normal; font-weight:700; font-display:swap; src:url('<?= asset('fonts/Galmuri11-Bold.woff2') ?>') format('woff2')}
</style>
<div class="abx apx">
  <?php /* 신청 단추에 마우스를 올리면 테두리에 전기가 흐른다 — 테두리 한 겹을 이 필터로 일그러뜨린다 */ ?>
  <svg class="apx-zapdef" width="0" height="0" aria-hidden="true" focusable="false"><filter id="apxZap" x="-10%" y="-10%" width="120%" height="120%">
    <feTurbulence type="fractalNoise" baseFrequency="0.035 0.6" numOctaves="2" seed="1" result="n"><animate attributeName="seed" values="1;8;3;12;5;9" dur="0.42s" calcMode="discrete" repeatCount="indefinite"/></feTurbulence>
    <feDisplacementMap in="SourceGraphic" in2="n" scale="9" xChannelSelector="R" yChannelSelector="G"/></filter></svg>
  <div class="abx-in">
    <?php if ($state !== 'open' && is_admin($u) && $pv === null): ?>
      <p class="abx-warn">접수 기간이 아닙니다. 운영진은 기간 밖에서도 신청 화면을 눌러 볼 수 있습니다.</p>
    <?php endif; ?>

    <header class="abx-head">
      <p class="cmd">&gt; school friends programming challenge_</p>
      <h1><?= h(sfpc_setting('sfpc_title')) ?> <em>참가 접수</em></h1>
      <p class="lead">프로그래밍에 관심 있는 학생이라면 누구나, 친구들과 팀을 이뤄 도전합니다.<br>순위 경쟁보다 함께 문제를 해결하는 경험을 나눕니다.</p>
      <dl class="abx-spec">
        <div><dt>지금</dt><dd><?php if ($state === 'open'): ?><b class="apx-st on">접수 중</b><?php elseif ($state === 'before'): ?><b class="apx-st wait">접수 예정</b><?php else: ?><b class="apx-st end">접수 마감</b><?php endif; ?></dd></div>
        <div><dt>접수 기간</dt><dd><?= h(sfpc_period_text()) ?></dd></div>
        <?php if (sfpc_region_open() && $state !== 'before'): ?><div><dt>접수 현황</dt><dd><a href="sfpc_region.php">&gt; 지역별 현황 보기</a></dd></div><?php endif; ?>
        <div><dt>참가 방법</dt><dd><?= h($host) ?> 학생 팀은 현장 참가, 그 밖의 팀은 온라인 참가</dd></div>
      </dl>
    </header>

    <?php if ($mine): ?>
      <p class="apx-mine"><span><b><?= h($coach['name']) ?></b> 선생님이 신청한 팀이 <b><?= count($mine) ?></b>개 있습니다.</span><a href="sfpc_teams.php">&gt; 내 팀 보기</a></p>
    <?php endif; ?>

    <section>
      <?php if ($myTeam): ?>
      <h2><i>01</i><?= h($myTeam['team_name']) ?> 팀으로 들어와 있습니다</h2>
      <div class="apx-pick">
        <a href="sfpc_me.php"><span class="who">우리 팀</span><b>우리 팀 화면</b><span class="d">팀원과 일정을 보고, 공부하기 · 준비하기 · 도전하기로 갑니다.</span><span class="go">&gt; 우리 팀으로 가기</span></a>
        <a href="sfpc_char.php" class="alt"><span class="who">캐릭터</span><b>캐릭터 꾸미기</b><span class="d">도전하기 화면과 스코어보드에 나올 우리 팀 캐릭터를 만듭니다.</span><span class="go">&gt; 캐릭터 꾸미러 가기</span></a>
      </div>
      <p class="abx-sub">팀원이나 팀 이름을 바꾸려면 지도 선생님께 말씀드리세요. (팀 계정 <?= h(sfpc_account_id($myTeam)) ?>)</p>
      <?php else: ?>
      <h2><i>01</i><?= $canApply ? '어떤 팀으로 신청하시나요?' : ($state === 'before' ? '참가 신청은 접수 기간에 열립니다' : '참가 접수가 마감되었습니다') ?></h2>
      <div class="apx-pick<?= $canApply ? '' : ' off' ?>">
        <a href="<?= h($go('student')) ?>">
          <span class="tag"><i>지도교사는 여기</i> 학생들이 참가합니다</span>
          <span class="who">중학교 · 일반고 · 특목/특성화고 학생 모두 여기</span><b>학생 팀</b>
          <span class="pips"><u></u><u></u><u class="o"></u><u class="o"></u><em>+</em><u class="c"></u></span>
          <span class="d">학생 2~4명이 한 팀입니다. 소속 학교 정보 선생님이 지도교사로 신청합니다. 정식참가 · 시범참가 학생 팀 모두 여기서 신청합니다.</span>
          <span class="go"><?= $canApply ? '&gt; 학생 팀 신청하기' : ($state === 'before' ? '접수 기간에 열립니다' : '접수가 마감되었습니다') ?></span>
        </a>
        <a href="<?= h($go('teacher')) ?>" class="alt"<?= $canApply ? ' id="apxTeacher"' : '' ?>>
          <span class="tag"><i>교사가 직접 참가</i> 선생님이 문제를 풉니다</span>
          <span class="who">현직 교사 · 예비교사 본인</span><b>교사 · 예비교사 팀</b>
          <span class="pips"><u class="c"></u><u class="c o"></u><u class="c o"></u><u class="c o"></u></span>
          <span class="d">현직 정보 교사, 사범대 컴퓨터교육과 재학생 · 졸업생 1~4명이 한 팀이 되어 직접 문제를 풉니다. 학생을 지도하는 선생님은 왼쪽 학생 팀입니다.</span>
          <span class="go"><?= $canApply ? '&gt; 교사 팀 신청하기' : ($state === 'before' ? '접수 기간에 열립니다' : '접수가 마감되었습니다') ?></span>
        </a>
      </div>
      <?php if ($canApply): /* 교사 팀 단추는 한 번 묻는다 — 학생을 지도하는 선생님이 잘못 누르는 일이 많다. 스크립트가 안 되면 그냥 넘어간다. */ ?>
      <dialog class="apx-ask" id="apxAsk" aria-labelledby="apxAskT">
        <p class="t" id="apxAskT">선생님이 직접 문제를 푸는 팀입니다</p>
        <p>교사 · 예비교사 팀은 <b>선생님 본인이 참가자</b>가 되는 팀입니다.<br>학생을 지도해서 참가시키는 경우에는 <b>학생 팀</b>으로 신청해 주세요.</p>
        <div class="acts">
          <a class="s" href="<?= h($go('student')) ?>">&lt; 학생 팀으로 신청</a>
          <a class="k" href="<?= h($go('teacher')) ?>" id="apxAskGo">교사 팀 계속 &gt;</a>
        </div>
        <button type="button" class="x" id="apxAskX" aria-label="닫기">×</button>
      </dialog>
      <script>
      (function () {
        var a = document.getElementById('apxTeacher'), d = document.getElementById('apxAsk');
        if (!a || !d || typeof d.showModal !== 'function') return;
        a.addEventListener('click', function (e) { e.preventDefault(); d.showModal(); });
        document.getElementById('apxAskX').addEventListener('click', function () { d.close(); });
        d.addEventListener('click', function (e) { if (e.target === d) d.close(); });   /* 바깥을 누르면 닫힘 */
      })();
      </script>
      <?php endif; ?>
      <p class="abx-sub">
        <?php if (!$u): ?>이미 신청하셨나요? <a href="login.php?next=<?= rawurlencode(sfpc_path('sfpc_teams.php')) ?>">로그인해서 내 팀 보기</a> · <?php endif; ?>
        한 선생님이 여러 팀을 신청할 수 있고, 접수 기간에는 언제든 고칠 수 있습니다.
      </p>
      <?php endif; ?>
    </section>

    <section>
      <h2><i>02</i>신청 순서</h2>
      <ol class="abx-stage apx-steps">
        <li><span class="s">STEP 1</span><b>지도교사 가입</b><span class="d">아이디와 연락처를 등록합니다.</span></li>
        <li><span class="s">STEP 2</span><b>팀 신청</b><span class="d">지역 · 학교 · 팀명 · 팀원을 입력합니다.</span></li>
        <li><span class="s">STEP 3</span><b>확인과 수정</b><span class="d">마감 전까지 내 팀에서 고칩니다.</span></li>
        <li><span class="s">STEP 4</span><b>팀 계정</b><span class="d">내 팀에서 비밀번호를 정해 팀원에게 전합니다.</span></li>
      </ol>
    </section>

    <?php $aboutOn = sfpc_about_open(); /* 대회 안내 화면을 공개했으면 대회 설명은 그 화면에 있다 — 여기는 신청에 필요한 것만 */ ?>
    <?php if (!$aboutOn): ?>
    <section>
      <h2><i>03</i>SFPC는 무엇인가요</h2>
      <ul class="abx-rule">
        <li><b>누구나</b><span>수업에서 배운 프로그래밍만으로 풀 수 있는 문제부터 시작합니다. 출력문만 알아도 풀 수 있는 문제가 많습니다.</span></li>
        <li><b>친구와 함께</b><span>학생 2~4명이 한 팀이 되어 같이 문제를 해결합니다.</span></li>
        <li><b>AI 사용 금지</b><span>팀 간의 순위는 어느 곳에서도 볼 수 없습니다. AI를 사용할 이유가 전혀 없습니다.</span></li>
        <li><b>선생님이 만드는 SFPC</b><span>전국의 정보 교사들이 문제를 내고 운영합니다. 신청도 지도교사가 합니다.</span></li>
      </ul>
    </section>
    <section>
      <h2><i>04</i>참가 구분과 방법</h2>
      <div class="abx-two">
        <div class="abx-box">
          <p class="cap">CLASS · 참가 구분</p>
          <div class="cls"><b class="p">정식참가자</b><span>일반고 학생<br>'공부하기'를 수료한 중학생</span></div>
          <div class="cls"><b class="o">시범참가자</b><span>그 밖의 중학생<br>특목/특성화고<br>교사 · 예비교사</span></div>
        </div>
        <div class="abx-box">
          <p class="cap">WHERE · 참가 방법</p>
          <div class="cls"><b class="p"><?= h($host) ?> 지역</b><span>현장에서 참가합니다.<br>신청할 때 상의 사이즈를 함께 받습니다.</span></div>
          <div class="cls"><b class="o">그 밖의 지역</b><span>온라인으로 참가합니다.</span></div>
        </div>
      </div>
    </section>
    <?php endif; ?>

    <section>
      <h2><i><?= $aboutOn ? '03' : '05' ?></i>일정</h2>
      <?php if ($sched): ?>
        <ul class="abx-save apx-sched">
          <?php foreach ($sched as [$name, $when]): ?><li><span><b><?= h($name) ?></b><span class="dots"></span><span class="go"><?= h($when) ?></span></span></li><?php endforeach; ?>
        </ul>
      <?php elseif ($schedule !== ''): ?><div class="md abx-md"><?= md($schedule) ?></div>
      <?php else: ?><p class="abx-sub">공부하기 · 준비하기 · 도전하기 일정은 곧 알려 드립니다.</p><?php endif; ?>
      <?php if ($aboutOn): ?><p class="abx-sub">SFPC가 무엇인지, 참가 구분과 팀 구성은 <a href="sfpc_about.php">SFPC 안내</a>에서 볼 수 있습니다.</p><?php endif; ?>
    </section>

    <footer class="abx-foot">
      <p><?php if ($contact !== ''): ?>문의 <a href="mailto:<?= h($contact) ?>"><?= h($contact) ?></a><br><?php endif; ?>
        <a href="sfpc_study.php">공부하기</a> · <a href="sfpc_ready.php">준비하기</a> · <a href="sfpc_contest.php">도전하기</a> · <a href="sfpc_board.php">스코어보드</a>는 일정에 맞춰 열립니다.</p>
      <?php if ($canApply && !$myTeam): ?><a class="abx-go" href="<?= h($go('student')) ?>">&gt; 학생 팀 신청하기</a><?php endif; ?>
    </footer>
  </div>
</div>
<?php page_foot(); ?>
