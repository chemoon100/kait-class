<?php
/* ═══════════════════════════════════════════════
   sfpc_about.php — 대회 안내

   SFPC 가 어떤 대회인지, 올해 일정 · 참가 구분 · 팀 구성을 한 화면에 모은다 (11/29 검토 의견:
   대회 설명이 접수 화면에 섞여 있어 따로 떼어 달라).
   본문은 운영 > SFPC > 설정의 "대회 안내"에서 마크다운으로 고친다. 비워 두면 기본 글이 나온다.
   공개 전(sfpc_about_open 이 꺼져 있을 때)에는 운영진만 볼 수 있다.
   ═══════════════════════════════════════════════ */
declare(strict_types=1);
require __DIR__ . '/guard.php';
require __DIR__ . '/layout.php';
$u = me();
$open = sfpc_about_open();
if (!$open && !is_admin($u)) { header('Location: sfpc.php'); exit; }
$body  = trim(sfpc_setting('sfpc_about'));
$state = sfpc_apply_state();

page_head(['title' => '대회 안내 · ' . sfpc_setting('sfpc_title'), 'root' => '', 'user' => $u, 'nav' => 'sfpc_about']);
sfpc_css();
?>
<section class="sfpc-band">
  <div class="sfpc-band-in">
    <p class="k">School Friends Programming Challenge · 학교 친구 프로그래밍 챌린지</p>
    <h1><?= h(sfpc_setting('sfpc_title')) ?> 대회 안내</h1>
    <p class="lead">프로그래밍에 관심 있는 학생이라면 누구나 친구들과 팀을 이뤄 도전하는 대회입니다.
      순위 경쟁보다 함께 문제를 해결하는 경험을 나눕니다.</p>
  </div>
</section>
<div class="wrap sfpc sfpc-about">
  <?php if (!$open): ?>
    <div class="note warn">아직 공개하지 않은 화면입니다. 운영진에게만 보입니다. 공개와 내용 수정은 <a href="admin/sfpc.php?tab=settings">운영 &gt; SFPC &gt; 설정</a>의 "대회 안내"에서 합니다.</div>
  <?php endif; ?>
  <div class="md sfpc-about-md"><?= md($body !== '' ? $body : sfpc_about_default()) ?></div>
  <p class="sfpc-about-go">
    <a class="btn primary big" href="sfpc.php"><?= $state === 'open' ? '참가 신청하러 가기 →' : ($state === 'before' ? '접수 안내 보기 →' : '접수 화면 보기 →') ?></a>
  </p>
</div>
<?php page_foot(); ?>
