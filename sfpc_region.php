<?php
/* ═══════════════════════════════════════════════
   sfpc_region.php — 지역별 접수 현황

   17개 시도의 접수 팀 · 인원을 지도와 표로 보여 준다. 누구나 본다 (로그인 필요 없음).
   · 숫자는 접수 자료에서 바로 센다 — 취소 · 반려한 팀은 빼고.
   · 표에는 지역마다 가장 먼저 접수한 학교 이름을 하나 적는다 (학생 팀만. 교사 · 예비교사 팀은 학교가 없다). 팀명은 내놓지 않는다.
   · 지도는 sfpc_region_map.js 의 좌표로 그린다. 접수한 팀이 있는 지역은 켜지고 없는 지역은 어둡다 (팀 수로 밝기를 나누지 않는다). 지역에 마우스를 올리면(휴대폰은 누르면) 그 지역이 떠오르고 옆 칸에 구분별 숫자가 나온다.
   · 스크립트가 꺼져 있어도 아래 표는 그대로 보인다.
   공개 전(sfpc_region_open 이 꺼져 있을 때)에는 운영진만 볼 수 있다. 운영 > SFPC > 설정에서 켠다.
   ═══════════════════════════════════════════════ */
declare(strict_types=1);
require __DIR__ . '/guard.php';
require __DIR__ . '/layout.php';
$u = me();
$open = sfpc_region_open();
if (!$open && !is_admin($u)) { header('Location: sfpc.php'); exit; }
$host = sfpc_setting('sfpc_host_region');

/* 지역 × 참가 구분별 [팀, 명] */
$cats = array_keys(SFPC_CATS);
$data = [];
foreach (SFPC_REGIONS as $r) $data[$r] = array_fill(0, count($cats), [0, 0]);
foreach (all("SELECT t.region, t.category, COUNT(*) AS teams,
                     SUM((SELECT COUNT(*) FROM sfpc_members m WHERE m.team_id = t.id)) AS people
              FROM sfpc_teams t WHERE t.contest = ? AND t.status = 'submitted' GROUP BY t.region, t.category", [SFPC_CONTEST]) as $row) {
  $i = array_search($row['category'], $cats, true);
  if ($i === false || !isset($data[$row['region']])) continue;
  $data[$row['region']][$i] = [(int)$row['teams'], (int)$row['people']];
}
$sum = fn(array $cells) => array_reduce($cells, fn($a, $c) => [$a[0] + $c[0], $a[1] + $c[1]], [0, 0]);
$rowSum = array_map($sum, $data);
$colSum = [];
foreach ($cats as $i => $_) $colSum[$i] = $sum(array_column($data, $i));
$total = $sum($rowSum);
$regionsIn = count(array_filter($rowSum, fn($c) => $c[0] > 0));
/* 지역마다 가장 먼저 접수한 학교 — 학생 팀 가운데 접수가 가장 이른 팀의 학교. 취소 · 반려한 팀은 건너뛴다.
   목록에 없어 직접 입력한 학교는 운영진이 확인하기 전이라 이름 대신 '확인 중'으로 적는다. */
$first = [];
foreach (all("SELECT region, school_name, school_manual FROM sfpc_teams
              WHERE contest = ? AND status = 'submitted' AND kind = 'student' ORDER BY created_at, id", [SFPC_CONTEST]) as $row) {
  if (!isset($first[$row['region']])) $first[$row['region']] = (int)$row['school_manual'] ? '' : (string)$row['school_name'];
}
$cell = fn(array $c) => $c[0] ? $c[0] . '팀 <span>' . $c[1] . '명</span>' : '·';

page_head(['title' => '지역별 접수 현황 · ' . sfpc_setting('sfpc_title'), 'root' => '', 'user' => $u, 'nav' => 'sfpc']);
sfpc_css();
?>
<style>
@font-face{font-family:'Galmuri11'; font-style:normal; font-weight:700; font-display:swap; src:url('<?= asset('fonts/Galmuri11-Bold.woff2') ?>') format('woff2')}
.rgx .abx-in{max-width:1240px; padding-top:44px}
.rgx .abx-head h1 em{font-style:normal; color:var(--teal)}
.rgx .abx-head .lead{font-size:15px; margin-top:14px; color:#B8B2E6}
.rgx-tot{display:flex; flex-wrap:wrap; margin:24px 0 0; border-top:1px dashed var(--vdim); border-bottom:1px dashed var(--vdim)}
.rgx-tot div{padding:12px 26px 12px 0; margin-right:26px; border-right:1px dashed var(--vdim)}
.rgx-tot div:last-child{border-right:0}
.rgx-tot dt{font:700 11px/1.6 var(--px); color:var(--violet)}
.rgx-tot dd{margin:0; font:700 24px/1.3 var(--px); color:#fff}
.rgx-tot dd small{font-size:12px; color:var(--vsoft); margin-left:3px}

.rgx-stage[hidden]{display:none}
.rgx-stage{display:grid; grid-template-columns:minmax(0, 1fr) 320px; gap:26px; margin-top:34px; align-items:start}
.rgx-map{position:relative; overflow:hidden; border:1px solid var(--vdim); background:radial-gradient(ellipse at 50% 58%, rgba(127,119,221,.20), rgba(20,10,36,0) 62%)}
.rgx-map svg{display:block; width:100%; height:auto; overflow:visible; touch-action:manipulation}
.rgx-map::before,.rgx-map::after{content:''; position:absolute; width:18px; height:18px; border:2px solid var(--teal); pointer-events:none; z-index:2}
.rgx-map::before{left:-1px; top:-1px; border-right:0; border-bottom:0} .rgx-map::after{right:-1px; bottom:-1px; border-left:0; border-top:0}
.rgx-scan{position:absolute; left:0; right:0; top:0; height:90px; pointer-events:none; background:linear-gradient(to bottom, rgba(93,202,165,0), rgba(93,202,165,.05) 70%, rgba(159,245,218,.30) 98%, rgba(93,202,165,0)); animation:rgxScan 6s linear infinite; mix-blend-mode:screen}
@keyframes rgxScan{from{top:-90px} to{top:100%}}
.rgx-hud{position:absolute; left:14px; top:12px; text-shadow:0 0 6px rgba(93,202,165,.6); font:700 10px/1.7 var(--px); color:var(--teal); pointer-events:none; z-index:2; letter-spacing:.06em}
.rgx-hud b{color:var(--gold); font-weight:700} .rgx-hud i{font-style:normal; animation:rgxBlink 1s steps(1) infinite}
@keyframes rgxBlink{50%{opacity:0}}
.rgx-hint{margin:0; padding:0 0 10px; font:700 11px/1.6 var(--px); color:var(--violet); text-align:center}

/* 지도 — 비스듬히 내려다본 전선 지도. 지역마다 옆면 세 겹 + 윗면, 윗면이 위로 떠오른다 */
.rgx-floor line{stroke:#7F77DD; stroke-width:1; opacity:.24}
.rg{cursor:pointer; outline:none; --lift:-7px; --wire:#7F77DD; --fill:rgba(127,119,221,.10)}
.rg .lay{transition:transform .16s cubic-bezier(.2,.9,.3,1.4)}
.rg .s0 use,.rg .s1 use,.rg .s2 use{fill:#120922; fill-opacity:.82; stroke:var(--wire); stroke-opacity:.38; stroke-width:1; stroke-linejoin:round}
.rg .s1{transform:translateY(calc(var(--lift) / 3))} .rg .s2{transform:translateY(calc(var(--lift) * 2 / 3))}
.rg .tp{transform:translateY(var(--lift))}
.rg .tp .face{fill:var(--fill)}
/* 테두리 — 켜진 지역끼리 붙어 있어도 갈라져 보이게, 밝은 선(rim) 밑에 어두운 띠(gap)를 깐다 */
.rg .tp .gap{fill:none; stroke:#140A24; stroke-width:0; stroke-linejoin:round}
.rg.l1 .tp .gap,.rg.on .tp .gap{stroke-width:4.2; stroke-opacity:.92}
.rg .tp .rim{fill:none; stroke:var(--wire); stroke-width:1.2; stroke-linejoin:round}
/* 테두리를 따라 흐르는 전류 */
.rg .tp .cur{fill:none; stroke:#C9FFF0; stroke-width:1.6; stroke-linecap:round; stroke-dasharray:10 150; animation:rgxFlow 3.2s linear infinite; filter:url(#rgxGlow)}
.rg:nth-child(3n) .tp .cur{animation-duration:4.1s; stroke-dasharray:6 110} .rg:nth-child(3n+1) .tp .cur{animation-duration:2.6s; animation-direction:reverse}
@keyframes rgxFlow{to{stroke-dashoffset:-320}}
.rg .tp .rgb{display:none; fill:none; stroke-width:1.4}
.rg .lb text{font:700 11px/1 var(--px); fill:#EEEDFE; text-anchor:middle; paint-order:stroke; stroke:rgba(20,10,36,.85); stroke-width:3px; stroke-linejoin:round; pointer-events:none}
.rg .lb .c{font-size:10px; fill:var(--gold)}
.rg.l0{--wire:#4A3F8A; --fill:rgba(42,31,76,.35)} .rg.l0 .lb text{fill:#8C84C6} .rg.l0 .tp .cur{stroke:#7F77DD; opacity:.7}
.rg.l1{--wire:#A19AEC; --fill:rgba(132,124,226,.54)}
@media (hover:hover){ #rgxLand.jit{filter:url(#rgxJit)} }
/* 한 지역을 가리키는 동안 나머지는 색을 뺀다 */
.rg .tp .face,.rg .tp .rim,.rg .lay use{transition:fill .18s, stroke .18s, stroke-opacity .18s}
.rg .lb,.rg .tp .cur,.rgx-flag{transition:opacity .18s}
#rgxLand.dim .rg:not(.on){--wire:#40356E; --fill:rgba(30,20,56,.34)}
#rgxLand.dim .rg:not(.on) .lay use{stroke-opacity:.3}
#rgxLand.dim .rg:not(.on) .tp .cur{opacity:0}
#rgxLand.dim .rg:not(.on) .lb{opacity:.42}
.rgx-flag.dim{opacity:.25}
/* 광역시는 도보다 조금 높다 — 높이는 팀 수가 아니라 광역시냐 도냐만 뜻한다. 같은 색으로 켜져도 턱이 져서 구분된다 */
.rg.metro{--lift:-12px}
/* 올렸을 때 — 떠오르고, 색이 갈라지고, 치지직 */
.rg.on{--lift:-30px; --wire:#C9FFF0; --fill:rgba(93,202,165,.42)}
.rg.metro.on{--lift:-34px}
.rg .tp .zp{display:none; fill:none; stroke:#C9FFF0; stroke-width:2}
.rg.on .tp .zp{display:block; filter:url(#rgxZap)}
.rg.on .tp .cur{stroke:#fff; stroke-width:2.4; stroke-dasharray:18 46; animation-duration:.7s}
.rg.on .tp .rgb{display:block; animation:rgxSplit .12s steps(2) infinite}
.rg.on .tp .rgb.a{stroke:#FF4FD8} .rg.on .tp .rgb.b{stroke:#3CF2FF; animation-direction:reverse}
@keyframes rgxSplit{from{transform:translate(-3px,1px); opacity:.9} to{transform:translate(3px,-1px); opacity:.35}}
.rg.on .tp{animation:rgxBuzz .09s steps(2) infinite}
@keyframes rgxBuzz{from{translate:-.8px 0} to{translate:.8px .6px}}
.rg.on .tp .face{animation:rgxFlick .5s steps(1) 1}
@keyframes rgxFlick{0%{fill:rgba(255,255,255,.85)} 12%{fill:rgba(93,202,165,.08)} 24%{fill:rgba(255,255,255,.5)} 40%{fill:rgba(93,202,165,.15)} 55%{fill:rgba(201,255,240,.55)} 70%,100%{}}
.rg.on .s0 use,.rg.on .s1 use,.rg.on .s2 use{stroke-opacity:.8; fill:#0B1F1A}
.rg.on .lb text{fill:#fff}
#rgxSparks polyline{fill:none; stroke:#fff; stroke-width:1.4; stroke-linejoin:bevel; filter:url(#rgxGlow); pointer-events:none}
#rgxSparks polyline.t{stroke:#9FF5DA}
.rgx-flag{pointer-events:none}
.rgx-flag text{font:700 10px/1 var(--px); fill:#140A24; text-anchor:middle}

/* 옆 칸 */
.rgx-side{position:sticky; top:20px}
.rgx-card{border:1px solid var(--violet); background:rgba(127,119,221,.07); padding:20px 20px 16px}
.rgx-card .k{font:700 11px/1 var(--px); color:var(--teal)}
.rgx-card h2{margin:10px 0 0; font:700 30px/1.2 var(--px); color:#fff; display:flex; align-items:center; gap:10px}
.rgx-card h2 .tag{font-size:10px; color:#140A24; background:var(--gold); padding:4px 6px; border:0; border-radius:0}
.rgx-card h2 .tag[hidden]{display:none}
.rgx-card .sum{margin:6px 0 16px; font:700 15px/1.4 var(--px); color:var(--gold)}
.rgx-card .sum.zero{color:#8C84C6}
.rgx-card ul{list-style:none; margin:0; padding:0; border-top:1px dashed var(--vdim)}
.rgx-card li{display:grid; grid-template-columns:104px 1fr auto; gap:10px; align-items:center; padding:9px 0; border-bottom:1px dashed var(--vdim); font-size:14px}
.rgx-card li .n{color:#EEEDFE}
.rgx-card li .bar{height:8px; background:#22173E}
.rgx-card li .bar i{display:block; height:100%; width:0; background:var(--violet); transition:width .25s}
.rgx-card li .v{font:700 12px/1 var(--px); color:#fff; white-space:nowrap; min-width:74px; text-align:right}
.rgx-card li.z .n,.rgx-card li.z .v{color:#6F68A8}
.rgx-card .back{margin:12px 0 0; appearance:none; border:0; background:none; padding:0; font:700 11px/1.6 var(--px); color:var(--violet); cursor:pointer}
.rgx-card .back:hover{color:var(--gold)}
.rgx-card .back[hidden]{display:none}
.rgx-chips{display:grid; grid-template-columns:repeat(4, 1fr); gap:6px; margin-top:14px}
.rgx-chips button{appearance:none; border:1px dashed var(--vdim); border-radius:0; background:transparent; color:var(--vsoft); padding:8px 4px 7px; cursor:pointer; font:700 12px/1.2 var(--px); text-align:center}
.rgx-chips button b{display:block; margin-top:4px; font-size:11px; color:var(--gold); font-weight:700}
.rgx-chips button.z{color:#6F68A8} .rgx-chips button.z b{color:#4B4380}
.rgx-chips button.host{border-style:solid; border-color:var(--gold)}
.rgx-chips button.on,.rgx-chips button:hover,.rgx-chips button:focus-visible{border-style:solid; border-color:var(--teal); background:rgba(93,202,165,.14); color:#fff; outline:none}

.rgx-scroll{overflow-x:auto}
table.rgx-grid{border-collapse:collapse; width:100%; min-width:860px; font-size:14px; background:none}
table.rgx-grid th,table.rgx-grid td{padding:9px 12px; text-align:right; border:0; border-bottom:1px dashed var(--vdim); white-space:nowrap; background:none; color:var(--vsoft)}
table.rgx-grid th{font:700 11px/1.4 var(--px); color:var(--violet); border-bottom:1px solid var(--violet)}
table.rgx-grid th:first-child,table.rgx-grid td:first-child{text-align:left; font-family:var(--px); font-weight:700; color:#EEEDFE}
table.rgx-grid td.z{color:#4B4380}
table.rgx-grid th.fs,table.rgx-grid td.fs{text-align:left; padding-left:22px}
table.rgx-grid td.fs{color:#EEEDFE}
table.rgx-grid td.fs.wait{color:#5A5296; font-size:13px}
table.rgx-grid td span{color:#9D96D6; margin-left:5px; font-size:13px}
table.rgx-grid tbody tr{cursor:pointer}
table.rgx-grid tbody tr.on td,table.rgx-grid tbody tr:hover td{background:rgba(93,202,165,.12)}
table.rgx-grid tfoot td{border-top:1px solid var(--violet); border-bottom:0; color:#fff; font-weight:700}
table.rgx-grid .hostmark{margin-left:8px; font-size:10px; color:#140A24; background:var(--gold); padding:3px 5px}
.rgx-src{margin:40px 0 0; padding-top:14px; border-top:1px dashed var(--vdim); font-size:12px; color:#6F68A8}

@media (max-width:900px){
  .rgx-stage{grid-template-columns:1fr; gap:22px}
  .rgx-side{position:static}
  .rgx-chips{grid-template-columns:repeat(6, 1fr)}
}
@media (max-width:520px){
  .rgx-chips{grid-template-columns:repeat(4, 1fr)}
  .rgx-tot div{padding-right:16px; margin-right:16px}
  .rgx-tot dd{font-size:19px}
}
@media (prefers-reduced-motion:reduce){
  .rg .lay,.rgx-card li .bar i{transition:none}
  .rgx-scan,.rg .tp .cur,.rg.on .tp,.rg.on .tp .rgb,.rg.on .tp .face,.rgx-hud i{animation:none}
  #rgxLand.jit{filter:none}
}
</style>
<div class="abx rgx">
  <div class="abx-in">
    <?php if (!$open): ?>
      <p class="abx-warn">아직 공개하지 않은 화면입니다. 운영진에게만 보입니다. <a href="admin/sfpc.php?tab=settings">운영 &gt; SFPC &gt; 설정</a>의 "지역별 접수 현황"에서 공개합니다.</p>
    <?php endif; ?>

    <header class="abx-head">
      <p class="cmd">&gt; where are you from_</p>
      <h1>지역별 <em>접수 현황</em></h1>
      <p class="lead"><?= h(sfpc_setting('sfpc_title')) ?> · 접수 <?= h(sfpc_period_text()) ?> · 취소한 팀은 세지 않습니다. <a href="sfpc.php">&lt; 접수 화면으로</a></p>
      <dl class="rgx-tot">
        <div><dt>접수 팀</dt><dd><?= $total[0] ?><small>팀</small></dd></div>
        <div><dt>참가 인원</dt><dd><?= $total[1] ?><small>명</small></dd></div>
        <div><dt>참가 지역</dt><dd><?= $regionsIn ?><small>/ <?= count(SFPC_REGIONS) ?></small></dd></div>
      </dl>
    </header>

    <div class="rgx-stage" id="rgxStage" hidden>
      <div class="rgx-map">
        <div class="rgx-hud">&gt; KR.MAP // LIVE<i>_</i><br>TARGET: <b id="rgxHud">ALL</b></div>
        <svg id="rgxMap" viewBox="0 0 900 700" role="group" aria-label="시도별 접수 현황 지도">
          <defs id="rgxDefs">
            <filter id="rgxGlow" x="-30%" y="-30%" width="160%" height="160%"><feGaussianBlur stdDeviation="2.2" result="b"/><feMerge><feMergeNode in="b"/><feMergeNode in="SourceGraphic"/></feMerge></filter>
            <filter id="rgxJit" x="-2%" y="-2%" width="104%" height="104%"><feTurbulence type="fractalNoise" baseFrequency=".035 .9" numOctaves="1" seed="1" result="n"><animate attributeName="seed" values="1;7;3;9;5;2;8;4" dur=".9s" calcMode="discrete" repeatCount="indefinite"/></feTurbulence><feDisplacementMap in="SourceGraphic" in2="n" scale="2.2" xChannelSelector="R" yChannelSelector="G"/></filter>
            <filter id="rgxZap" x="-20%" y="-20%" width="140%" height="140%"><feTurbulence type="fractalNoise" baseFrequency=".08 .5" numOctaves="2" seed="2" result="n"><animate attributeName="seed" values="2;11;5;17;8;13;3;19" dur=".4s" calcMode="discrete" repeatCount="indefinite"/></feTurbulence><feDisplacementMap in="SourceGraphic" in2="n" scale="7" xChannelSelector="R" yChannelSelector="G" result="d"/><feGaussianBlur in="d" stdDeviation="2.5" result="b"/><feMerge><feMergeNode in="b"/><feMergeNode in="d"/></feMerge></filter>
          </defs>
          <g class="rgx-floor" id="rgxFloor"></g>
          <g id="rgxLand" class="jit"><g id="rgxWalls"></g><g id="rgxTops"></g></g>
          <g id="rgxSparks"></g>
          <g class="rgx-flag" id="rgxFlag"></g>
        </svg>
        <div class="rgx-scan"></div>
        <p class="rgx-hint">지역에 마우스를 올리거나 눌러 보세요</p>
      </div>

      <aside class="rgx-side">
        <div class="rgx-card" aria-live="polite">
          <div class="k" id="rgxK">&gt; 전국</div>
          <h2><span id="rgxName">전국</span><span class="tag" id="rgxTag" hidden>개최지</span></h2>
          <div class="sum" id="rgxSum"></div>
          <ul id="rgxCats"></ul>
          <button type="button" class="back" id="rgxBack" hidden>&lt; 전국 합계로</button>
        </div>
        <div class="rgx-chips" id="rgxChips"></div>
      </aside>
    </div>

    <section>
      <h2><i>02</i>표로 보기</h2>
      <div class="rgx-scroll"><table class="rgx-grid" id="rgxGrid">
        <thead><tr><th>지역</th><?php foreach (SFPC_CATS as $c): ?><th><?= h($c['label']) ?></th><?php endforeach; ?><th>합계</th><th class="fs">첫 접수 학교</th></tr></thead>
        <tbody>
        <?php foreach (SFPC_REGIONS as $r): ?>
          <tr data-k="<?= h($r) ?>"><td><?= h($r) ?><?= $r === $host ? '<span class="hostmark">개최지</span>' : '' ?></td>
            <?php foreach ($data[$r] as $c): ?><td class="<?= $c[0] ? '' : 'z' ?>"><?= $cell($c) ?></td><?php endforeach; ?>
            <td class="<?= $rowSum[$r][0] ? '' : 'z' ?>"><?= $cell($rowSum[$r]) ?></td>
            <?php if (!isset($first[$r])): ?><td class="fs wait">첫 학교를 기다립니다</td>
            <?php elseif ($first[$r] === ''): ?><td class="fs wait">확인 중</td>
            <?php else: ?><td class="fs"><?= h($first[$r]) ?></td><?php endif; ?></tr>
        <?php endforeach; ?>
        </tbody>
        <tfoot><tr><td>합계</td><?php foreach ($colSum as $c): ?><td><?= $cell($c) ?></td><?php endforeach; ?><td><?= $cell($total) ?></td><td class="fs"></td></tr></tfoot>
      </table></div>
    </section>

    <p class="rgx-src">지도 경계: 통계청 센서스용 행정구역경계(2013)를 단순화한 것 (southkorea/southkorea-maps). 작은 섬은 덜어 냈고, 먼 섬은 안쪽으로 당겨 그렸습니다.</p>
  </div>
</div>

<script src="<?= asset('sfpc_region_map.js') ?>"></script>
<script>
(function () {
  var MAP = window.SFPC_KR_MAP;
  if (!MAP || !document.createElementNS) return;   /* 지도를 못 그리면 표만 남는다 */
  const CATS = <?= json_encode(array_values(array_map(fn($c) => $c['label'], SFPC_CATS)), JSON_UNESCAPED_UNICODE) ?>;
  const ORDER = <?= json_encode(SFPC_REGIONS, JSON_UNESCAPED_UNICODE) ?>.filter(k => MAP.r[k]);
  const METRO = ['서울','부산','대구','인천','광주','대전','울산','세종'];
  const HOST = <?= json_encode($host, JSON_UNESCAPED_UNICODE) ?>;
  const DATA = <?= json_encode($data, JSON_UNESCAPED_UNICODE) ?>;   /* 지역마다 구분별 [팀, 명] */
  const NS = 'http://www.w3.org/2000/svg';
  const el = (n, a = {}, t) => { const e = document.createElementNS(NS, n); for (const k in a) e.setAttribute(k, a[k]); if (t != null) e.textContent = t; return e; };
  const $ = id => document.getElementById(id);
  let pinned = null, shown = null, raised = null, moving = false;
  const row = k => DATA[k] || CATS.map(() => [0, 0]);
  const tot = k => row(k).reduce((a, c) => [a[0] + c[0], a[1] + c[1]], [0, 0]);

  /* 지도 그리기 — 옆면(W)은 아래층, 윗면(G)은 위층. 먼 곳부터 그리고, 떠오른 지역의 윗면만 맨 나중에 그린다.
     그래야 충남이 올라올 때 대전 · 세종이 그 위가 아니라 아래에 남는다. */
  const G = {}, W = {};
  const sameRegion = (e, k) => { const t = e.relatedTarget && e.relatedTarget.closest && e.relatedTarget.closest('.rg'); return !!t && t.dataset.k === k; };
  /* 색은 두 가지뿐 — 접수한 팀이 있으면 켜지고(l1), 없으면 어둡다(l0). 팀 수로 밝기를 나누면 인구가 많은 지역만 밝아진다. 숫자는 이름표 · 옆 칸 · 표에 있다 */
  const level = n => n ? 1 : 0;
  for (const k of ORDER) {
    const t = tot(k), lv = level(t[0]);
    $('rgxDefs').append(el('path', { id: 'rgxP-' + k, d: MAP.r[k].d, 'fill-rule': 'evenodd' }));
    const cls = 'rg l' + lv + (k === HOST ? ' host' : '') + (METRO.includes(k) ? ' metro' : '');
    const w = el('g', { class: cls, 'data-k': k });
    for (const c of ['s0', 's1', 's2']) { const lay = el('g', { class: 'lay ' + c }); lay.append(el('use', { href: '#rgxP-' + k })); w.append(lay); }
    const g = el('g', { class: cls, tabindex: 0, role: 'button', 'data-k': k, 'aria-label': k + ' ' + t[0] + '팀 ' + t[1] + '명' });
    const tp = el('g', { class: 'lay tp' });
    for (const c of ['rgb a', 'rgb b', 'face', 'gap', 'rim', 'zp', 'cur']) tp.append(el('use', { class: c, href: '#rgxP-' + k }));
    const lb = el('g', { class: 'lb' }), [x, y] = MAP.r[k].l;
    lb.append(el('text', { x, y: y + 4 }, k));
    if (!METRO.includes(k)) lb.append(el('text', { class: 'c', x, y: y + 17 }, t[0] ? t[0] + '팀' : ''));
    tp.append(lb); g.append(tp); W[k] = w; G[k] = g;
    for (const e of [w, g]) {
      e.addEventListener('pointerenter', ev => { if (ev.pointerType === 'mouse') show(k); });
      e.addEventListener('pointerleave', ev => { if (ev.pointerType === 'mouse' && !sameRegion(ev, k)) show(pinned); });
      e.addEventListener('click', () => pin(k));
    }
    /* 글쇠로 옮겨 왔을 때만 초점으로 보여 준다 — 누르는 도중에 순서를 바꾸면 누름이 취소된다 */
    g.addEventListener('focus', () => { if (!moving && g.matches(':focus-visible')) show(k); });
    g.addEventListener('blur', () => { if (!moving) show(pinned); });
    g.addEventListener('keydown', e => { if (e.key === 'Enter' || e.key === ' ') { e.preventDefault(); pin(k); } });
  }
  /* 먼 곳부터. 광역시는 도보다 높으니 도를 다 그린 뒤에 얹는다 */
  const far = (a, b) => MAP.r[a].l[1] - MAP.r[b].l[1];
  const depth = [...ORDER.filter(k => !METRO.includes(k)).sort(far), ...ORDER.filter(k => METRO.includes(k)).sort(far)];
  function stack(up) {   /* 먼 곳부터 차례로. up 이 있으면 그 윗면만 맨 위로 */
    const had = document.activeElement; moving = true;
    for (const k of depth) $('rgxWalls').append(W[k]);
    for (const k of depth) if (k !== up) $('rgxTops').append(G[k]);
    if (up) $('rgxTops').append(G[up]);
    if (had && had.closest && had.closest('#rgxLand')) had.focus({ preventScroll: true });
    moving = false;
  }
  $('rgxMap').setAttribute('viewBox', MAP.vb.join(' '));
  $('rgxFloor').append(...MAP.grid.map(([x1, y1, x2, y2]) => el('line', { x1, y1, x2, y2 })));
  if (G[HOST] && HOST === '충북') {   /* 개최지 깃발 — 지도 자료의 자리는 충북 것이다 */
    const [x, y] = [MAP.flag[0], MAP.flag[1] - 34];
    $('rgxFlag').append(el('path', { d: `M${x},${y + 22}V${y}`, stroke: '#FAC775', 'stroke-width': 2 }), el('path', { d: `M${x},${y}h44v15h-44z`, fill: '#FAC775' }), el('text', { x: x + 22, y: y + 11 }, '개최지'));
  }
  stack(null);

  /* 옆 칸의 단추들 — 지도에서 짚기 어려운 좁은 지역도 여기서 고른다 */
  for (const k of ORDER) {
    const t = tot(k), b = document.createElement('button'); b.type = 'button'; b.dataset.k = k;
    b.append(k, Object.assign(document.createElement('b'), { textContent: t[0] ? t[0] + '팀' : '·' }));
    if (k === HOST) b.classList.add('host');
    if (!t[0]) b.classList.add('z');
    b.addEventListener('pointerenter', e => { if (e.pointerType === 'mouse') show(k); });
    b.addEventListener('pointerleave', e => { if (e.pointerType === 'mouse') show(pinned); });
    b.addEventListener('focus', () => show(k)); b.addEventListener('blur', () => show(pinned));
    b.addEventListener('click', () => pin(k));
    $('rgxChips').append(b);
  }
  $('rgxBack').addEventListener('click', () => pin(null));
  document.querySelectorAll('#rgxGrid tbody tr').forEach(tr => tr.addEventListener('click', () => { if (!G[tr.dataset.k]) return; pin(tr.dataset.k); if (pinned) $('rgxMap').scrollIntoView({ behavior: 'smooth', block: 'center' }); }));

  /* 치지직 — 올라온 지역의 테두리를 따라 짧은 번개를 계속 새로 그린다 */
  let sparkT = 0;
  const still = matchMedia('(prefers-reduced-motion: reduce)').matches;
  function sparks(k) {
    clearInterval(sparkT); $('rgxSparks').replaceChildren();
    if (!k || still) return;
    const p = $('rgxP-' + k), L = p.getTotalLength(), up = METRO.includes(k) ? 34 : 30;
    const draw = () => {
      const out = [];
      for (let n = 0; n < 4; n++) {
        let at = Math.random() * L, prev = null; const pts = [];
        for (let i = 0; i < 7; i++) {
          const q = p.getPointAtLength((at + i * (5 + Math.random() * 9)) % L);
          if (prev && Math.hypot(q.x - prev.x, q.y - prev.y) > 30) break;
          prev = q; pts.push((q.x + (Math.random() - .5) * 13).toFixed(1) + ',' + (q.y - up + (Math.random() - .5) * 13).toFixed(1));
        }
        if (pts.length > 2) out.push(el('polyline', { points: pts.join(' '), class: n % 2 ? 't' : '' }));
      }
      $('rgxSparks').replaceChildren(...out);
    };
    draw(); sparkT = setInterval(draw, 70);
  }
  document.addEventListener('visibilitychange', () => { if (document.hidden) clearInterval(sparkT); else if (shown) sparks(shown); });

  function pin(k) { pinned = (pinned === k) ? null : k; show(pinned); }

  function show(k) {
    if (shown !== k) sparks(k);
    shown = k; $('rgxHud').textContent = k ? k + ' // ' + tot(k)[0] + ' TEAMS' : 'ALL';
    for (const r in G) { G[r].classList.toggle('on', r === k); W[r].classList.toggle('on', r === k); }
    $('rgxLand').classList.toggle('dim', !!k); $('rgxFlag').classList.toggle('dim', !!k && k !== HOST);
    if (k && raised !== k) { raised = k; stack(k); }
    document.querySelectorAll('#rgxChips button').forEach(b => b.classList.toggle('on', b.dataset.k === k));
    document.querySelectorAll('#rgxGrid tbody tr').forEach(tr => tr.classList.toggle('on', tr.dataset.k === k));
    const cats = k ? row(k) : CATS.map((_, i) => ORDER.reduce((a, r) => [a[0] + row(r)[i][0], a[1] + row(r)[i][1]], [0, 0]));
    const t = cats.reduce((a, c) => [a[0] + c[0], a[1] + c[1]], [0, 0]);
    const top = Math.max(1, ...cats.map(c => c[0]));
    $('rgxK').textContent = k ? '> 지역' : '> 전국';
    $('rgxName').textContent = k || '전국';
    $('rgxTag').hidden = k !== HOST;
    $('rgxSum').textContent = t[0] ? `${t[0]}팀 · ${t[1]}명` : '아직 접수한 팀이 없습니다';
    $('rgxSum').classList.toggle('zero', !t[0]);
    $('rgxCats').replaceChildren(...CATS.map((n, i) => {
      const li = document.createElement('li'); if (!cats[i][0]) li.className = 'z';
      const a = Object.assign(document.createElement('span'), { className: 'n', textContent: n });
      const b = document.createElement('span'); b.className = 'bar'; const bi = document.createElement('i'); bi.style.width = (cats[i][0] / top * 100) + '%'; b.append(bi);
      const c = Object.assign(document.createElement('span'), { className: 'v', textContent: cats[i][0] ? cats[i][0] + '팀 ' + cats[i][1] + '명' : '·' });
      li.append(a, b, c); return li;
    }));
    $('rgxBack').hidden = !pinned;
  }
  $('rgxStage').hidden = false;
  show(null);
})();
</script>
<?php page_foot(); ?>
