<?php
/* ═══════════════════════════════════════════════
   layout.php — 채점 시스템 화면의 공통 껍데기.
   기존 layout.php(타자 연습)는 그대로 두고, 새 화면은 이 파일을 쓴다.

     page_head(['title'=>…, 'root'=>…, 'user'=>…, 'nav'=>'problems'])
     … 내용 …
     page_foot();

   nav 값 — 학생: problems | tags | results | lessons | assessments
            관리자: a_problems | a_sets | a_progress
   ═══════════════════════════════════════════════ */

require_once __DIR__ . '/Parsedown.php';
require_once __DIR__ . '/sfpc_lib.php';   /* SFPC 대회 기능 — 메뉴와 운영 갈래에 쓴다 */

/* 마크다운 → HTML.
   문제 설명은 관리자만 작성하므로 HTML 태그를 그대로 허용한다
   (글자 색·크기처럼 마크다운에 없는 표현을 쓸 수 있게). */
function md(?string $src): string {
  static $pd = null;
  if ($pd === null) { $pd = new Parsedown(); $pd->setBreaksEnabled(true); }
  $html = $pd->text((string)$src);
  /* 체험 서버에서는 누구나 관리자로 들어오므로, 쓴 HTML 중 안전한 것만 남긴다 */
  return DEMO_MODE ? safe_html($html) : $html;
}

/* HTML 에서 안전한 것만 남긴다 (체험 서버용).
   글자 색 · 크기 같은 꾸밈은 살리고, 스크립트가 돌 수 있는 것은 모두 뺀다.
     · 허용한 태그만 남기고, 나머지 태그는 껍데기만 벗겨 글자는 살린다
     · script · style · iframe 처럼 내용째 위험한 태그는 통째로 지운다
     · on… 이벤트 속성, 허용하지 않은 속성을 지운다
     · href · src 는 http(s) · mailto · 같은 사이트 주소만. style 에서는 url() · expression 을 막는다 */
function safe_html(string $html): string {
  if (trim($html) === '' || !class_exists('DOMDocument')) return $html === '' ? '' : h(strip_tags($html));
  static $keep = ['p','br','hr','b','strong','i','em','u','s','del','ins','mark','small','sub','sup','span','font',
                  'div','blockquote','pre','code','kbd','samp','h1','h2','h3','h4','h5','h6',
                  'ul','ol','li','dl','dt','dd','table','thead','tbody','tfoot','tr','th','td','caption','colgroup','col',
                  'a','img','figure','figcaption','details','summary','center'];
  static $drop = ['script','style','iframe','frame','frameset','object','embed','applet','form','input','button',
                  'select','textarea','option','svg','math','link','meta','base','noscript','template','audio','video','source','canvas'];
  static $attrs = ['href','src','alt','title','width','height','style','class','colspan','rowspan','align','valign',
                   'color','size','face','start','type','open','lang','dir'];

  $doc = new DOMDocument();
  $prev = libxml_use_internal_errors(true);
  $doc->loadHTML('<?xml encoding="utf-8"?><div id="__safe">' . $html . '</div>', LIBXML_HTML_NOIMPLIED | LIBXML_HTML_NODEFDTD);
  libxml_clear_errors();
  libxml_use_internal_errors($prev);
  $root = $doc->getElementById('__safe');
  if (!$root) return h(strip_tags($html));

  $okUrl = function (string $u): bool {
    $u = trim(preg_replace('/[\x00-\x20]+/', '', html_entity_decode($u, ENT_QUOTES | ENT_HTML5, 'UTF-8')));
    if ($u === '' || $u[0] === '#' || $u[0] === '/' || $u[0] === '?' || str_starts_with($u, './') || str_starts_with($u, '../')) return true;
    return (bool)preg_match('#^(https?:|mailto:)#i', $u) || !preg_match('#^[a-z][a-z0-9+.-]*:#i', $u);
  };
  $clean = function (DOMNode $node) use (&$clean, $keep, $drop, $attrs, $okUrl): void {
    for ($c = $node->firstChild; $c !== null; $c = $next) {
      $next = $c->nextSibling;
      if ($c instanceof DOMComment || $c instanceof DOMProcessingInstruction) { $node->removeChild($c); continue; }
      if (!($c instanceof DOMElement)) continue;
      $tag = strtolower($c->tagName);
      if (in_array($tag, $drop, true)) { $node->removeChild($c); continue; }
      $clean($c);
      if (!in_array($tag, $keep, true)) {           /* 껍데기만 벗긴다 */
        while ($c->firstChild) $node->insertBefore($c->firstChild, $c);
        $node->removeChild($c);
        continue;
      }
      foreach (iterator_to_array($c->attributes) as $a) {
        $n = strtolower($a->name); $v = $a->value;
        $bad = !in_array($n, $attrs, true)
            || (($n === 'href' || $n === 'src') && !$okUrl($v))
            || ($n === 'style' && preg_match('/url\s*\(|expression|javascript:|behavior|@import|-moz-binding/i', html_entity_decode($v)));
        if ($bad) $c->removeAttribute($a->name);
      }
      if ($tag === 'a' && $c->hasAttribute('href')) { $c->setAttribute('rel', 'noopener nofollow'); }
    }
  };
  $clean($root);
  $out = '';
  foreach (iterator_to_array($root->childNodes) as $ch) $out .= $doc->saveHTML($ch);
  return $out;
}

/* ★ 정적 자원 주소에 파일이 바뀐 시각을 붙인다.
   js/css 는 이름이 그대로라 브라우저가 예전 것을 계속 쓴다.
   실제로 judge.js 를 고친 뒤 캐시된 옛 파일 때문에 회원 관리가 전부 멎은 적이 있다.
   고칠 때마다 값이 달라지므로 새로 받아 가고, 안 바뀌면 캐시를 그대로 쓴다. */
function asset(string $path, string $root = ''): string {
  $file = __DIR__ . '/' . ltrim($path, '/');
  $v = is_file($file) ? filemtime($file) : time();
  return h($root . $path) . '?v=' . $v;
}

/* 화면에 보일 사이트 이름. 운영 > 설정에서 바꾼다.
   비어 있으면 프로그램 이름을 그대로 쓴다. */
function site_name(): string {
  $n = trim(setting('site_name'));
  return $n !== '' ? $n : APP_NAME;
}

/* 로고·파비콘은 uploads/site/ 에 둔다. 값이 비면 올리지 않은 것이다. */
function site_image_url(string $key, string $root = ''): string {
  $f = trim(setting($key));
  if ($f === '') return '';
  $abs = UPLOAD_DIR . '/site/' . $f;
  if (!is_file($abs)) return '';
  return h($root . 'uploads/site/' . $f) . '?v=' . filemtime($abs);
}

/* 메뉴는 학생과 관리자가 같다.
   [이름, 학생이 갈 곳, 관리자가 갈 곳, 로그인 없이 볼 수 있는지, 관리자 전용인지]
   1.17.0 — 공지사항 · 문제 모음 · 수업 · 평가는 교사도 학생과 같은 화면으로 간다.
   그 화면이 교사에게만 관리 버튼 · 정보를 더 보여 준다 (예전 admin/ 목록은 이리로 넘겨 준다). */
const JNAV = [
  'sfpc'        => ['SFPC',      'sfpc.php',        'sfpc.php',                        true,  false],   /* 운영 > SFPC > 설정에서 끌 수 있다 */
  'notices'     => ['공지사항',   'notices.php',     'notices.php',                     true,  false],
  'problems'    => ['문제 모음',  'problems.php',    'problems.php',                    true,  false],
  'tags'        => ['출처·분류',  'tags.php',        'tags.php',                        true,  false],
  'results'     => ['채점 결과',  'results.php',     'results.php',                     true,  false],
  'lessons'     => ['수업',      'lessons.php',     'lessons.php',                     false, false],
  'assessments' => ['평가',      'assessments.php', 'assessments.php',                 false, false],
  'ops'         => ['운영',      '',                'admin/users.php',                false, true],
];

/* 교사 화면 ↔ 학생 화면 전환 주소 (1.17.0).
   루트 화면에서는 지금 보던 화면에 그대로 머문다 (주소의 view 값만 바꾼다).
   admin/ 화면에는 학생용이 없으므로 학생 화면으로 갈 때는 첫 화면으로 간다. */
function view_switch_url(string $root, string $to): string {
  if ($root !== '') return $root . 'index.php?view=' . $to;
  $uri  = (string)($_SERVER['REQUEST_URI'] ?? '');
  $path = basename((string)parse_url($uri, PHP_URL_PATH));
  if ($path === '' || !preg_match('/^[a-z0-9_-]+\.php$/i', $path)) $path = 'index.php';
  parse_str((string)parse_url($uri, PHP_URL_QUERY), $q);
  $q['view'] = $to;
  return $path . '?' . http_build_query($q);
}

/* 운영 화면 안의 갈래.
   콘텐츠(문제·수업·평가)가 아니라 시스템을 다루는 것들을 여기 모은다. */
const OPS_TABS = [
  'users'    => ['회원',  'users.php'],
  'judge'    => ['채점',  'judge.php'],
  'langs'    => ['언어',  'langs.php'],
  'settings' => ['설정',  'settings.php'],
  'sfpc'     => ['SFPC',  'sfpc.php'],
];
function ops_tabs(string $cur): string {
  $out = '<div class="tabbar">';
  foreach (OPS_TABS as $k => [$label, $href]) {
    $out .= '<a class="' . ($cur === $k ? 'on' : '') . '" href="' . h($href) . '">' . h($label) . '</a>';
  }
  return $out . '</div>';
}

/* 로그인하지 않은 사람에게 학번을 그대로 보여주지 않는다.
   10101 이 1학년 1반 1번이라는 것은 학교 사람이면 안다. */
function mask_id(string $s): string {
  $n = mb_strlen($s);
  if ($n <= 2) return str_repeat('*', $n);
  $keep = $n <= 4 ? 1 : 3;
  return mb_substr($s, 0, $keep) . str_repeat('*', $n - $keep);
}

function page_head(array $o): void {
  $root  = $o['root'] ?? '';
  $u     = $o['user'] ?? null;
  $nav   = $o['nav'] ?? '';
  sfpc_char_gate($u, $root);
  $nav = sfpc_site_gate($u, (string)$nav, $root);   /* SFPC 사이트에서는 기존 KAIT-CLASS 화면을 운영진만 쓴다 */   /* SFPC 팀 계정은 캐릭터를 만들기 전에는 다른 화면으로 가지 못한다 */
  $site  = site_name();
  $title = ($o['title'] ?? '') !== '' ? $o['title'] . ' · ' . $site : $site;
  $isAdmin  = ($u['role'] ?? '') === 'admin';
  /* admin/ 아래 화면은 언제나 관리자 메뉴, 그 밖에서는 세션에 기억된 선택을 따른다 */
  $inAdminDir  = ($o['root'] ?? '') === '../';
  $isAdminArea = $isAdmin && ($inAdminDir || teacher_view($u));
  $here = $_SERVER['REQUEST_URI'] ?? '/';
  /* 로그인 화면에서 다시 "로그인"을 누르면 돌아갈 주소가 겹겹이 싸이던 것 — 로그인 화면에서는 이미 받은 next 를 그대로 쓴다 */
  if (basename((string)($_SERVER['SCRIPT_NAME'] ?? '')) === 'login.php') $here = (string)($_GET['next'] ?? '/');
  ?><!DOCTYPE html>
<html lang="ko">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title><?= h($title) ?></title>
<?php $fav = site_image_url('favicon', $root); if ($fav !== ''): ?>
<link rel="icon" href="<?= $fav ?>">
<?php endif; ?>
<link rel="stylesheet" href="<?= asset('style.css', $root) ?>">
<?php if (sfpc_site()): /* [SFPC] 사이트 색을 보라로 — 파랑 램프(--b25 ~ --b900)를 보라 램프로 바꿔 끼운다. 첫 화면 · 대회 안내의 보라와 같은 계열 (11/29) */ ?>
<link rel="stylesheet" href="<?= asset('sfpc_purple.css', $root) ?>">
<?php if (sfpc_dark() && !$inAdminDir): /* [SFPC] 어두운 테마 — 첫 화면 · SFPC 안내와 같은 색. 운영 화면(admin/)은 밝은 채로 둔다 (12/10) */ ?>
<link rel="stylesheet" href="<?= asset('sfpc_dark.css', $root) ?>">
<script>document.documentElement.classList.add('sfpc-dark');</script>
<?php endif; ?>
<?php endif; ?>
<script>window.API = <?= json_encode($root . 'api.php') ?>;</script>
<script src="<?= asset('sfpc_clip.js', $root) ?>"></script><?php /* 이 사이트 안에서 복사한 글을 기억한다 — 붙여넣기를 막은 문제 화면에서도 내부 복사는 되게 (12/23) */ ?>
</head>
<body>

<?php if (DEMO_MODE): ?>
<div class="demobar">체험 서버입니다 · 매일 새벽 4시에 처음 상태로 돌아갑니다 · 비밀번호 바꾸기 · 사이트 설정 · 파일 올리기는 쓸 수 없습니다</div>
<?php endif; ?>
<?php /* 관리자 화면은 위쪽 메뉴 띠를 어둡게 (1.5.0) — 학생 화면과 한눈에 구분되게.
         메뉴가 두 줄로 넘어가지 않게 로고 옆 '관리자' 표시 · 이름 옆 '(나의 활동)' 은 뺐다 (1.6.1) */ ?>
<?php if (sfpc_stage_bar($u, (string)$nav, $root)): /* 공부하기 · 준비하기 안에서는 그 단계의 띠가 공용 메뉴를 대신한다 (sfpc_lib.php) */ else: ?>
<header class="top<?= $isAdminArea ? ' is-admin' : '' ?>">
  <div class="top-in">
    <?php $logo = site_image_url('logo', $root); ?>
    <a class="brand<?= $logo !== '' ? ' haslogo' : '' ?>" href="<?= h($root) ?>index.php">
      <?php if ($logo !== ''): ?><img src="<?= $logo ?>" alt="<?= h($site) ?>">
      <?php else: ?><?= h($site) ?><?php endif; ?>
    </a>
    <nav class="mainnav">
      <?php $sfSite = sfpc_site(); ?>
      <?php if ($sfSite): /* SFPC 사이트의 메뉴 (sfpc_lib.php 의 SFPC_NAV) */ ?>
        <?php if (sfpc_about_open()): /* 대회 안내 — 공개했을 때만 메뉴 맨 앞에 */ ?>
          <a class="<?= $nav === 'sfpc_about' ? 'on' : '' ?>" href="<?= h($root) ?>sfpc_about.php">SFPC 안내</a>
        <?php endif; ?>
        <?php foreach (SFPC_NAV as $k => [$label, $href]): ?>
          <a class="<?= $nav === $k ? 'on' : '' ?>" href="<?= h($root . $href) ?>"><?= h($label) ?></a>
          <?php if ($k === 'sfpc' && (sfpc_kichul_open() || ($isAdmin && sfpc_kichul_set() > 0))): /* [기출문제] 접수 다음 자리 — 공개 전에는 운영진에게만 */ ?>
            <a class="<?= $nav === 'sfpc_kichul' ? 'on' : '' ?>" href="<?= h($root) ?>sfpc_kichul.php">기출문제</a>
          <?php endif; ?>
        <?php endforeach; ?>
        <?php if (($u['source'] ?? '') === SFPC_ACCOUNT_SOURCE): ?>
          <a class="<?= $nav === 'sfpc_me' ? 'on' : '' ?>" href="<?= h($root) ?>sfpc_me.php">우리 팀</a>
        <?php endif; ?>
        <?php if ($u && (($u['source'] ?? '') === SFPC_ACCOUNT_SOURCE || $isAdmin || sfpc_coach($u))): /* 문의 — 새 답(운영진에게는 새 문의)이 있으면 빨간 점 */ ?>
          <a class="<?= $nav === 'sfpc_ask' ? 'on' : '' ?>" href="<?= h($root) ?>sfpc_ask.php">문의<?= sfpc_qna_dot($u) ?></a>
        <?php endif; ?>
      <?php endif; ?>
      <?php foreach (JNAV as $k => [$label, $sHref, $aHref, $guestOk, $adminOnly]): ?>
        <?php
          if ($sfSite && ($k === 'sfpc' || (!$isAdmin && in_array($k, SFPC_STAFF_NAV, true)))) continue;
          if ($k === 'sfpc' && sfpc_setting('sfpc_menu_on') !== '1') continue;
          if (!$u && !$guestOk) continue;
          if ($adminOnly && ($u['role'] ?? '') !== 'admin') continue;
          $href = ($isAdminArea && $aHref !== '') ? $aHref : $sHref;
          if ($href === '') continue;
        ?>
        <a class="<?= $nav === $k ? 'on' : '' ?>" href="<?= h($root . $href) ?>"><?= h($label) ?></a>
      <?php endforeach; ?>
      <?php if (play_menu_on()): /* KAIT-PLAY 는 로그인 없이 쓰므로 누구에게나 보인다. 새 탭으로 연다 */ ?>
        <a class="navplay" href="/play/" target="_blank" rel="noopener" title="KAIT-PLAY 코딩 게임 (새 탭)">KAIT-PLAY<svg width="11" height="11" viewBox="0 0 12 12" aria-hidden="true"><path d="M4.5 2H2v8h8V7.5M7 2h3v3M10 2 5.5 6.5" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round"/></svg></a>
      <?php endif; ?>
    </nav>
    <?php if ($u): ?>
      <a class="who" href="<?= h($root) ?><?= (sfpc_site() && !$isAdmin) ? ((($u['source'] ?? '') === SFPC_ACCOUNT_SOURCE) ? 'sfpc_me.php' : 'sfpc_teams.php') : 'user.php' ?>" title="<?= (sfpc_site() && !$isAdmin) ? '내 화면' : '나의 활동' ?>"
         ><b><?= h($u['name'] !== '' ? $u['name'] : $u['login_id']) ?></b></a>
      <div class="util">
        <?php if ($isAdmin): ?>
          <?php if ($isAdminArea): ?>
            <a href="<?= h(view_switch_url($root, 'student')) ?>" title="교사용 버튼과 정보를 감추고 학생에게 보이는 대로 봅니다">학생 화면</a>
          <?php else: ?>
            <a class="viewmark" href="<?= h(view_switch_url($root, 'admin')) ?>">교사 화면으로</a>
          <?php endif; ?>
        <?php endif; ?>
        <a href="<?= h($root) ?>password.php">비밀번호</a>
        <a href="<?= h($root) ?>logout.php">로그아웃</a>
      </div>
    <?php else: ?>
      <a class="btn sm primary" href="<?= h($root) ?>login.php?next=<?= rawurlencode($here) ?>">로그인</a>
    <?php endif; ?>
  </div>
</header>
<?php endif; ?>
<?php /* 교사가 학생 화면으로 보는 중이면 띠로 알린다 (1.17.0).
         교사용 버튼이 모두 감춰지므로, 로그인이 풀린 것으로 착각하지 않게. */ ?>
<?php if ($isAdmin && !$isAdminArea): ?>
<div class="viewbar">학생 화면으로 보는 중입니다 · 교사용 버튼과 정보가 감춰져 있습니다
  <a href="<?= h(view_switch_url($root, 'admin')) ?>">교사 화면으로 돌아가기</a></div>
<?php endif; ?>
<?php /* 교사용 AI 도우미 (1.8.0) — 교사 계정에만, 켜 두었고 키가 있을 때만. 체험 서버에서는 언제나 끈다.
         ai_lib.php 를 매 화면 불러오지 않으려고 같은 조건을 여기서 바로 본다 (ai_enabled() 와 같게 유지). */ ?>
<?php if ($isAdmin && !DEMO_MODE && setting('ai_on') === '1' && trim(setting('ai_key')) !== ''): ?>
<script>window.KAIT_AI = <?= json_encode(['url' => $root . 'ai.php', 'root' => $root], JSON_UNESCAPED_SLASHES) ?>;</script>
<script src="<?= asset('ai.js', $root) ?>" defer></script>
<?php endif; ?>
<?php
}

/* 페이지 링크. 현재 주소의 다른 조건(검색·분류)은 그대로 유지한다. */
function pager(int $page, int $pages, string $param = 'p'): string {
  if ($pages <= 1) return '';
  $q = $_GET; unset($q[$param]);
  $url = fn(int $n) => '?' . http_build_query($q + [$param => $n]);

  $out = '<nav class="pager">';
  $out .= $page > 1
    ? '<a class="btn sm" href="' . h($url($page - 1)) . '">이전</a>'
    : '<span class="btn sm" aria-disabled="true">이전</span>';

  /* 현재 쪽 앞뒤 두 개씩, 처음과 끝은 항상 */
  $show = [1, $pages];
  for ($i = $page - 2; $i <= $page + 2; $i++) if ($i >= 1 && $i <= $pages) $show[] = $i;
  $show = array_values(array_unique($show)); sort($show);

  $prev = 0;
  foreach ($show as $n) {
    if ($prev && $n > $prev + 1) $out .= '<span class="gap">…</span>';
    $out .= $n === $page
      ? '<span class="btn sm on">' . $n . '</span>'
      : '<a class="btn sm" href="' . h($url($n)) . '">' . $n . '</a>';
    $prev = $n;
  }

  $out .= $page < $pages
    ? '<a class="btn sm" href="' . h($url($page + 1)) . '">다음</a>'
    : '<span class="btn sm" aria-disabled="true">다음</span>';
  return $out . '</nav>';
}

/* 꼬리말.
   위쪽은 설치한 학교가 운영 > 설정에서 채우는 자리,
   아래쪽은 프로그램과 라이선스 표기다.

   ★ 아래쪽은 설정으로 지울 수 없게 해 두었다.
     KAIT-CLASS 자체의 저작권 표기는 라이선스(PolyForm Noncommercial)의 조건이다.
     Pretendard(OFL 1.1) · CodeMirror(MIT) · Parsedown(MIT) 은
     모두 저작권 표시를 요구하고, Judge0 는 GPL 이다.
     지울 수 있게 만들면 라이선스를 어기는 길을 열어 주는 셈이 된다. */
function page_foot(string $root = '', bool $bare = false): void {
  /* [SFPC] $bare — 꼬리말 없이 문서만 닫는다. SFPC 첫 화면(sfpc_landing.php)만 쓴다:
     화면 전체를 한 장으로 채우려고, 저작권자(KAIT · 문광식)의 허락을 받아 첫 화면에서만 뺐다 (2026-11-29).
     다른 모든 화면의 꼬리말 표기는 그대로 둔다 — 다른 곳에서 이 인자를 쓰지 말 것. */
  if ($bare) { echo "</body>\n</html>\n"; return; }
  $extra = trim(setting('footer_extra'));
  ?>
<?php /* [SFPC] 운영진에게만 — 서버에 문제가 있으면 "서버 모니터링" · "운영", 답을 기다리는 문의가 있으면 "문의함" · "문의" 가 빨갛게 깜빡인다. 30초마다 다시 묻는다. */
  $__a = sfpc_site() ? me() : null;
  if ($__a && is_admin($__a)): ?>
<script>
(function () {
  var init = <?= json_encode(['srv' => sfpc_server_trouble(), 'qna' => sfpc_qna_badge($__a)], JSON_UNESCAPED_UNICODE | JSON_HEX_TAG) ?>, url = <?= json_encode($root . 'sfpc_alarm.php') ?>;
  function mark(sel, on, why) {
    document.querySelectorAll(sel).forEach(function (a) {
      a.classList.toggle('sfpc-blink', !!on);
      if (on) a.setAttribute('title', why); else if (a.getAttribute('title') === a.dataset.blinkWhy) a.removeAttribute('title');
      a.dataset.blinkWhy = on ? why : '';
    });
  }
  function paint(a) {
    mark('a[href$="sfpc_monitor.php"], .top nav a[href$="admin/users.php"]', a.srv, a.srv || '');
    mark('a[href$="sfpc_ask.php"]', a.qna > 0, '답을 기다리는 문의 ' + a.qna + '건');
  }
  paint(init);
  setInterval(function () {
    if (document.hidden) return;
    fetch(url, {credentials: 'same-origin', cache: 'no-store'}).then(function (r) { return r.ok ? r.json() : null; }).then(function (a) { if (a && 'srv' in a) paint(a); }).catch(function () {});
  }, 30000);
})();
</script>
<?php elseif ($__a && sfpc_coach($__a) && !sfpc_my_team($__a)):
    $__f = sfpc_qna_fresh($__a); $__onAsk = basename((string)($_SERVER['SCRIPT_NAME'] ?? '')) === 'sfpc_ask.php'; ?>
<?php if ($__f && !$__onAsk): ?>
<dialog class="sfpc-ansdlg" id="sfpcAnsDlg" aria-labelledby="sfpcAnsT">
  <p class="k">&gt; new message_</p>
  <h2 id="sfpcAnsT">새 답변이 도착했습니다</h2>
  <p class="d">"<?= h($__f['title']) ?>" 글에 운영진이 답했습니다.</p>
  <div class="b"><button type="button" class="btn sm" id="sfpcAnsX">닫기</button><a class="btn primary sm" href="<?= h($root) ?>sfpc_ask.php?id=<?= (int)$__f['id'] ?>">답변 보기 &gt;</a></div>
</dialog>
<?php endif; ?>
<script>
(function () {
  var n = <?= (int)sfpc_qna_badge($__a) ?>, url = <?= json_encode($root . 'sfpc_alarm.php') ?>;
  function paint(k) { document.querySelectorAll('.top a[href$="sfpc_ask.php"]').forEach(function (a) { a.classList.toggle('sfpc-blink', k > 0); if (k > 0) a.title = '새 답변 ' + k + '건'; }); }
  paint(n);
  var d = document.getElementById('sfpcAnsDlg'), key = 'sfpcAnsSeen', tag = <?= json_encode($__f ? $__f['id'] . '@' . $__f['updated_at'] : '') ?>, seen = '';
  try { seen = localStorage.getItem(key) || ''; } catch (e) {}
  if (d && tag && seen !== tag && d.showModal) {
    try { localStorage.setItem(key, tag); } catch (e) {}
    d.showModal();
    document.getElementById('sfpcAnsX').onclick = function () { d.close(); };
    d.addEventListener('click', function (e) { if (e.target === d) d.close(); });
  }
  setInterval(function () {
    if (document.hidden) return;
    fetch(url, {credentials: 'same-origin', cache: 'no-store'}).then(function (r) { return r.ok ? r.json() : null; }).then(function (a) { if (a && 'ans' in a) paint(a.ans); }).catch(function () {});
  }, 60000);
})();
</script>
<?php endif; ?>
<footer class="foot">
  <div class="foot-in">
    <?php if ($extra !== ''): ?>
      <div class="foot-extra"><?= md($extra) ?></div>
    <?php endif; ?>
    <?php if (sfpc_site()): /* SFPC 사이트 — 저작권은 KAIT. 바탕이 된 프로그램과 라이선스 표기는 조건이라 한 줄로 남긴다 */ ?>
    <div class="small foot-app">
      © <?= h(APP_COPYRIGHT_YEAR) ?> <a href="https://kait.re.kr" target="_blank" rel="noopener">한국정보교사연합회(KAIT)</a>
      <span class="sep">·</span>
      <span title="v<?= h(APP_VERSION) ?>"><?= h(APP_NAME) ?> v<?= h(app_version_short()) ?></span>(<?php foreach (APP_OWNERS as $i => $o): if (!str_starts_with($o['url'], 'mailto:')) continue; ?><a href="<?= h($o['url']) ?>" title="메일 보내기"><?= h($o['name']) ?></a><?php endforeach; ?>)를 바탕으로 만들었습니다
      <span class="sep">·</span>
      <a href="<?= h(APP_LICENSE_URL) ?>" target="_blank" rel="noopener" title="<?= h(APP_LICENSE_NAME) ?>">비상업 라이선스</a>
      <span class="sep">·</span>
      소스 <a href="<?= h(APP_REPO) ?>" target="_blank" rel="noopener"><?= h(preg_replace('#^https?://#', '', APP_REPO)) ?></a>
    </div>
    <?php else: ?>
    <div class="small foot-app">
      <span title="v<?= h(APP_VERSION) ?>"><?= h(APP_NAME) ?> v<?= h(app_version_short()) ?></span>
      <span class="sep">·</span>
      © <?= h(APP_COPYRIGHT_YEAR) ?>
      <?php foreach (APP_OWNERS as $i => $o): $mail = str_starts_with($o['url'], 'mailto:'); ?><?= $i ? ' · ' : ' ' ?><a href="<?= h($o['url']) ?>"<?= $mail ? ' title="메일 보내기"' : ' target="_blank" rel="noopener"' ?>><?= h($o['name']) ?></a><?php endforeach; ?>
      <span class="sep">·</span>
      <a href="<?= h(APP_LICENSE_URL) ?>" target="_blank" rel="noopener" title="<?= h(APP_LICENSE_NAME) ?>">비상업 라이선스</a>
      <span class="sep">·</span>
      소스 <a href="<?= h(APP_REPO) ?>" target="_blank" rel="noopener"><?= h(preg_replace('#^https?://#', '', APP_REPO)) ?></a>
    </div>
    <?php endif; ?>
    <div class="small foot-lic">
      글꼴 <a href="https://github.com/orioncactus/pretendard" target="_blank" rel="noopener">Pretendard</a> (SIL OFL 1.1)
      · <a href="https://github.com/quiple/galmuri" target="_blank" rel="noopener">Galmuri</a> (SIL OFL 1.1)
      <span class="sep">·</span>
      편집기 <a href="https://codemirror.net/5/" target="_blank" rel="noopener">CodeMirror 5</a> (MIT)
      <span class="sep">·</span>
      마크다운 <a href="https://github.com/erusev/parsedown" target="_blank" rel="noopener">Parsedown</a> (MIT)
      <span class="sep">·</span>
      채점 <a href="https://judge0.com/" target="_blank" rel="noopener">Judge0</a> (GPL)
    </div>
  </div>
</footer>
</body>
</html>
<?php }

/* 수업·평가에서 낸 제출 표시 (1.5.0, 1.6.1 에 results.php 에서 옮김 — 채점 결과 · 나의 활동) — 모두에게는 종류만, 관리자에게는 이름까지 (누르면 현황표).
   이름에는 반 이름 같은 것이 들어갈 수 있어 밖에는 내보이지 않는다. */
function set_mark(?array $u, $setId, ?string $type, ?string $title): string {
  if (!$setId || !$type) return '';
  $name = SET_TYPE_NAME[$type] ?? '';
  $cls  = 'setmark ' . ($type === 'assessment' ? 'is-assess' : 'is-lesson');
  if (is_admin($u)) {
    return ' <a class="' . $cls . '" href="admin/progress.php?id=' . (int)$setId . '" title="' . h($name . ' · ' . $title) . ' — 현황표">'
         . h($name . ' · ' . $title) . '</a>';
  }
  return ' <span class="' . $cls . '">' . h($name) . '</span>';
}

/* 판정 배지.
   색만으로 구분하면 색각 이상이 있는 학생이 알아보기 어렵다.
   그래서 기호와 글자를 항상 함께 붙인다. */
const VERDICT_MARK = [
  'AC' => '✓', 'WA' => '✕', 'TLE' => '⏱', 'MLE' => '▣',
  'RE' => '⚠', 'CE' => '⚠', 'IE' => '⚠',
];
function verdict_badge(?string $v, ?string $state = null): string {
  if ($state === 'pending' || $state === 'judging') {
    return '<span class="v v-wait">◌ 채점 중</span>';
  }
  if ($v === null || $v === '') return '<span class="v v-wait">-</span>';
  $label = VERDICT_NAME[$v] ?? $v;
  $mark  = VERDICT_MARK[$v] ?? '';
  return '<span class="v v-' . h($v) . '" title="' . h($label) . '">'
       . h($mark . ' ' . $v) . '</span>';
}
