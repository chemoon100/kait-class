<?php
/* ═══════════════════════════════════════════════
   sfpc_about.php — 대회 안내

   SFPC 가 어떤 대회인지, 올해 일정 · 참가 구분 · 팀 구성 · 지난 대회를 한 화면에 모은다.
   위쪽 블록(일정 · 참가 구분 · 팀 구성 · 진행 순서 · 지난 대회 · 영상)은 설정에서 값을 가져와 그린다.
   운영 > SFPC > 설정의 "대회 안내"에 적은 글(마크다운)은 "더 알아 두기"로 그 아래에 나온다.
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
$host  = sfpc_setting('sfpc_host_region');
$contact = trim(sfpc_setting('sfpc_contact'));
/* 지도교사 채팅방 링크는 팀(학생) 계정에게는 보이지 않는다 (12/18) */
$chatUrl = ($u && ($u['source'] ?? '') === SFPC_ACCOUNT_SOURCE) ? '' : sfpc_chat_url();

/* 일정: 설정의 "대회 일정" 글에서 '이름: 값' 줄을 뽑아 칸으로 그린다. 못 뽑으면 접수 기간만 */
$steps = [];
foreach (preg_split('/\R/u', (string)sfpc_setting('sfpc_schedule')) as $ln) {
  $ln = trim(preg_replace('/^[-*\d.\s]+/u', '', trim($ln)) ?? '');
  if ($ln !== '' && preg_match('/^(.{1,12}?)\s*[:：]\s*(.+)$/u', str_replace('**', '', $ln), $m)) $steps[] = [$m[1], $m[2]];
}
if (!$steps) $steps[] = ['접수', sfpc_period_text()];
$past = [['2021', '제주', 'https://sfpc.kr/2021sfpc/', '스코어보드'], ['2022', '경북', 'https://sfpc.kr/2022sfpc/', '스코어보드'],
         ['2023', '전북', 'https://sfpc.kr/2023sfpc/', '스코어보드'], ['2024', '충남', 'https://sfpc.kr/2024sfpc/', '스코어보드'],
         ['2025', '세종', 'https://youtu.be/N0jy7OsP4pY', '스코어보드 영상']];

page_head(['title' => 'SFPC 안내 · ' . sfpc_setting('sfpc_title'), 'root' => '', 'user' => $u, 'nav' => 'sfpc_about']);
sfpc_css();
/* 진행 단계 설명 — 일정 칸 아래에 붙인다 */
$desc = ['접수' => '지도교사가 가입하고 팀을 신청합니다. 마감 전까지 고칠 수 있습니다.',
         '공부하기' => '기초 문제를 풀며 준비합니다. 중학생 팀은 수료하면 정식참가자가 됩니다.',
         '준비하기' => '도전하기와 같은 환경에서 미리 경험해 봅니다.',
         '도전하기' => '결과는 스코어보드에서 봅니다.'];
?>
<style>
@font-face{font-family:'Galmuri11'; font-style:normal; font-weight:700; font-display:swap; src:url('<?= asset('fonts/Galmuri11-Bold.woff2') ?>') format('woff2')}
</style>
<div class="abx">
  <div class="abx-in">
    <?php if (!$open): ?>
      <p class="abx-warn">아직 공개하지 않은 화면입니다. 운영진에게만 보입니다. 공개와 내용 수정은 <a href="admin/sfpc.php?tab=settings">운영 &gt; SFPC &gt; 설정</a>의 "SFPC 안내"에서 합니다.</p>
    <?php endif; ?>

    <?php $poster = is_file(__DIR__ . '/sfpc_poster_2026.jpg');   /* 포스터 — 머리 글 옆(좁은 화면에서는 아래)에 작게. 누르면 크게 열린다 */ ?>
    <header class="abx-head<?= $poster ? ' abx-head-p' : '' ?>">
     <div class="t">
      <p class="cmd">&gt; school friends programming challenge_</p>
      <h1><?= h(sfpc_setting('sfpc_title')) ?></h1>
      <p class="lead">프로그래밍에 관심 있는 학생이라면 누구나, 친구들과 팀을 이뤄 도전합니다.<br>순위 경쟁보다 함께 문제를 해결하는 경험을 나눕니다.</p>
      <dl class="abx-spec">
        <div><dt>참가 접수</dt><dd><?= h(sfpc_period_text()) ?></dd></div>
        <div><dt>참가 방법</dt><dd><?= h($host) ?> 학생 팀은 현장 참가, 그 밖의 팀은 온라인 참가</dd></div>
        <div><dt>사용 언어</dt><dd>C/C++, Python</dd></div>
      </dl>
     </div>
     <?php if ($poster): ?>
      <figure class="abx-poster">
        <button type="button" id="abxPosterBtn" aria-label="포스터 크게 보기"><img src="<?= asset('sfpc_poster_2026_s.jpg') ?>" width="520" height="736" alt="<?= h(sfpc_setting('sfpc_title')) ?> 포스터 — 일시 2027년 1월 4일~15일, 장소 청주대학교 및 온라인(ZOOM), 신청 2026년 11월 30일~2027년 1월 12일 sfpc.kr"></button>
        <figcaption><span>&gt; 누르면 확대 !</span><span class="dl"><a href="<?= asset('sfpc_poster_2026.png') ?>" download="2026-SFPC-poster.png">포스터 내려받기</a><?php if (is_file(__DIR__ . '/sfpc_notice_2026.pdf')): ?><a href="<?= asset('sfpc_notice_2026.pdf') ?>" download="KAIT-2026-SFPC-충북-개최-안내.pdf">공문 내려받기</a><?php endif; ?></span><?php if ($chatUrl !== ''): ?><a class="chat" href="<?= h($chatUrl) ?>" target="_blank" rel="noopener">&gt; 지도교사 채팅방 (카카오톡)</a><?php endif; ?></figcaption>
      </figure>
      <dialog class="abx-poster-big" id="abxPosterBig" aria-label="포스터">
        <img src="<?= asset('sfpc_poster_2026.jpg') ?>" width="1000" height="1414" alt="" loading="lazy">
        <button type="button" id="abxPosterX" aria-label="닫기">닫기 ×</button>
      </dialog>
      <script>
      (function () { var d = document.getElementById('abxPosterBig'), b = document.getElementById('abxPosterBtn'); if (!d || !b || !d.showModal) return;
        b.addEventListener('click', function () { d.showModal(); });
        document.getElementById('abxPosterX').addEventListener('click', function () { d.close(); });
        d.addEventListener('click', function (e) { if (e.target === d) d.close(); }); })();
      </script>
     <?php endif; ?>
    </header>

    <section>
      <h2><i>01</i>일정</h2>
      <ol class="abx-stage">
        <?php foreach ($steps as $i => [$name, $when]): ?>
          <li><span class="s"><?= isset($desc[$name]) ? 'STAGE ' . $i : 'INFO' ?></span><b><?= h($name) ?></b><span class="w"><?= h($when) ?></span>
            <?php if (isset($desc[$name])): ?><span class="d"><?= h($desc[$name]) ?></span><?php endif; ?></li>
        <?php endforeach; ?>
      </ol>
    </section>

    <section>
      <h2><i>02</i>SFPC는 무엇인가요</h2>
      <ul class="abx-rule">
        <li><b>누구나</b><span>출력문만 알아도 풀 수 있는 문제부터 시작합니다. 문턱을 낮췄습니다.</span></li>
        <li><b>친구와 함께</b><span>순위와 시상보다 도전과 협력. 팀을 이뤄 같이 문제를 해결합니다.</span></li>
        <li><b>AI 사용 금지</b><span>팀 간의 순위는 어느 곳에서도 볼 수 없습니다. AI를 사용할 이유가 전혀 없습니다.</span></li>
        <li><b>선생님이 만드는 SFPC</b><span>전국의 정보 교사들이 직접 문제를 내고 운영합니다.</span></li>
      </ul>
    </section>

    <section>
      <h2><i>03</i>누가, 어떻게 참가하나요</h2>
      <div class="abx-two">
        <div class="abx-box">
          <p class="cap">PARTY · 팀 구성</p>
          <div class="party"><span class="pips"><u></u><u></u><u class="o"></u><u class="o"></u><em>+</em><u class="c"></u></span>
            <b>학생 팀</b><span>학생 2~4명 + 지도교사 1명. 지도교사는 소속 학교 정보 선생님이고, 신청도 지도교사가 합니다.</span></div>
          <div class="party"><span class="pips"><u class="c"></u><u class="c o"></u><u class="c o"></u><u class="c o"></u></span>
            <b>교사 · 예비교사 팀</b><span>1~4명. 현직 정보 교사, 사범대 컴퓨터교육과 재학생 · 졸업생.</span></div>
        </div>
        <div class="abx-box">
          <p class="cap">CLASS · 참가 구분</p>
          <div class="cls"><b class="p">정식참가자</b><span>일반고 학생<br>'공부하기'를 수료한 중학생</span></div>
          <div class="cls"><b class="o">시범참가자</b><span>그 밖의 중학생<br>특목/특성화고<br>교사 · 예비교사</span></div>
          <p class="note">SFPC에 똑같이 참가하지만, 정식참가자만 스코어보드에 표시됩니다.</p>
        </div>
      </div>
    </section>

    <section>
      <h2><i>04</i>지난 SFPC</h2>
      <ul class="abx-save">
        <?php foreach ($past as [$y, $where, $href, $what]): ?>
          <li><a href="<?= h($href) ?>" target="_blank" rel="noopener"><span class="y"><?= h($y) ?></span><b><?= h($where) ?></b><span class="dots"></span><span class="go"><?= h($what) ?> ▶</span></a></li>
        <?php endforeach; ?>
      </ul>
      <p class="abx-sub">기출 문항과 해설 영상은 <a href="https://www.kait.re.kr/sfpc-history" target="_blank" rel="noopener">한국정보교사연합회 누리집</a>에 연도별로 있습니다.</p>
    </section>

    <section>
      <h2><i>05</i>영상과 자료</h2>
      <div class="abx-two">
        <a class="abx-video" href="https://youtu.be/N0jy7OsP4pY" target="_blank" rel="noopener">
          <span class="thumb" style="background-image:url('https://i.ytimg.com/vi/N0jy7OsP4pY/hqdefault.jpg')"><i>▶ PLAY</i></span>
          <b>2025 SFPC 세종 · 스코어보드와 수상팀</b></a>
        <a class="abx-video" href="https://www.youtube.com/playlist?list=PLA3BiFRc9ApkZCxDpIY2RysZ2dPkOGeHb" target="_blank" rel="noopener">
          <span class="thumb t2" style="background-image:url('https://i.ytimg.com/vi/-PVMEyGjRbE/hqdefault.jpg')"><i>▶ PLAY · 영상 5개</i></span>
          <b>2025 SFPC 도전하기 · 문제 해설 모음</b></a>
      </div>
      <p class="abx-links">
        <a href="https://drive.google.com/drive/folders/1HT8arC6Yc4mtItiXFne5u0fjeYD_tK2-?usp=sharing" target="_blank" rel="noopener">2025 기출 문항</a>
        <a href="https://www.kait.re.kr/sfpc" target="_blank" rel="noopener">스케치 · 중계 영상</a>
        <a href="https://www.youtube.com/@kaiteachers" target="_blank" rel="noopener">KAIT 유튜브</a>
        <a href="https://www.kait.re.kr/sfpc교재" target="_blank" rel="noopener">교재</a>
      </p>
    </section>

    <?php if ($body !== ''): ?>
    <section>
      <h2><i>06</i>더 알아 두기</h2>
      <div class="md abx-md"><?= md($body) ?></div>
    </section>
    <?php endif; ?>

    <footer class="abx-foot">
      <p>주최 한국정보교사연합회(KAIT)<?php if ($contact !== ''): ?><br>문의 <a href="mailto:<?= h($contact) ?>"><?= h($contact) ?></a><?php endif; ?><?php if ($chatUrl !== ''): ?><br><a class="abx-chat" href="<?= h($chatUrl) ?>" target="_blank" rel="noopener">&gt; 지도교사 채팅방 (카카오톡)</a><?php endif; ?></p>
      <a class="abx-go" href="sfpc.php">&gt; <?= $state === 'open' ? '참가 신청하기' : ($state === 'before' ? '접수 안내 보기' : '접수 화면 보기') ?></a>
    </footer>
  </div>
</div>
<?php page_foot(); ?>
