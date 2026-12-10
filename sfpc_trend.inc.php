<?php
/* [SFPC] 접수 추이 그래프 — 운영 > SFPC > 접수 현황 안에서만 불린다 (운영진만). 읽기만 한다.
   날짜별로 그날까지 접수된 팀 수와 참가 인원(팀원 수)을 선 두 개로 그린다. 지금 접수 상태인 팀만 세고(취소한 팀은 뺀다),
   팀은 처음 접수한 날에 넣는다. 인원은 지금 팀원 수 기준이라, 팀원을 고치면 지난 날의 숫자도 같이 바뀐다. */
function sfpc_trend_svg(): string {
  $fromD = substr((string)sfpc_setting('sfpc_apply_from'), 0, 10);
  $toD   = substr((string)sfpc_setting('sfpc_apply_to'), 0, 10);
  $today = date('Y-m-d');
  $rows = all("SELECT substr(t.created_at, 1, 10) AS d, COUNT(*) AS teams,
                      COALESCE(SUM((SELECT COUNT(*) FROM sfpc_members m WHERE m.team_id = t.id)), 0) AS people
               FROM sfpc_teams t WHERE t.contest = ? AND t.status = 'submitted' GROUP BY d ORDER BY d", [SFPC_CONTEST]);
  if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $fromD) || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $toD) || $toD < $fromD) return '';
  $start = $fromD;
  if ($rows && $rows[0]['d'] < $start) $start = $rows[0]['d'];          /* 접수 시작 전에 운영진이 넣은 팀 */
  $end = max($toD, $today < $toD ? $toD : min($today, date('Y-m-d', strtotime($toD) + 86400 * 14)));
  $nDays = (int)round((strtotime($end) - strtotime($start)) / 86400) + 1;
  if ($nDays < 2 || $nDays > 200) return '';
  $add = []; foreach ($rows as $r) $add[$r['d']] = [(int)$r['teams'], (int)$r['people']];
  $pts = []; $ct = 0; $cp = 0; $last = min($today, $end);
  for ($i = 0; $i < $nDays; $i++) {
    $d = date('Y-m-d', strtotime($start) + 86400 * $i);
    if ($d > $last) break;
    if (isset($add[$d])) { $ct += $add[$d][0]; $cp += $add[$d][1]; }
    $pts[] = [$i, $d, $ct, $cp];
  }
  if (!$pts) return '';
  $W = 1120; $H = 520; $L = 64; $R = 36; $T = 92; $B = 70; $pw = $W - $L - $R; $ph = $H - $T - $B;
  $maxV = max(10, $cp);
  $step = 1; foreach ([2, 5, 10, 20, 25, 50, 100, 200, 250, 500, 1000, 2000] as $s) { $step = $s; if ($maxV / $s <= 6) break; }
  $top = (int)(ceil($maxV * 1.12 / $step) * $step);
  $x = fn(int $i) => round($L + $pw * $i / ($nDays - 1), 1);
  $y = fn(int $v) => round($T + $ph - $ph * $v / $top, 1);
  $wd = ['일', '월', '화', '수', '목', '금', '토'];
  $md = fn(string $d) => (int)substr($d, 5, 2) . '/' . (int)substr($d, 8, 2);
  $blue = '#3B6FE0'; $red = '#D8483B'; $ink = '#1F1B3A'; $dim = '#7A7693'; $grid = '#E4E2EE';
  $o = '<svg xmlns="http://www.w3.org/2000/svg" id="sfpcTrend" viewBox="0 0 ' . $W . ' ' . $H . '" width="' . $W . '" height="' . $H . '" role="img" aria-label="날짜별 접수 추이: '
     . h($md($pts[count($pts) - 1][1])) . ' 현재 ' . $ct . '팀 ' . $cp . '명" font-family="Pretendard, \'Apple SD Gothic Neo\', \'Malgun Gothic\', sans-serif">';
  $o .= '<rect width="' . $W . '" height="' . $H . '" fill="#fff"/>';
  $o .= '<text x="' . $L . '" y="38" font-size="22" font-weight="700" fill="' . $ink . '">' . h(sfpc_setting('sfpc_title')) . ' 접수 추이</text>';
  $o .= '<text x="' . $L . '" y="62" font-size="13" fill="' . $dim . '">참가 팀 수 · 참가 인원(팀원) — 그날까지 접수된 누적, 취소한 팀 제외</text>';
  /* 범례 */
  $lx = $W - $R - 250;
  $o .= '<circle cx="' . $lx . '" cy="33" r="6" fill="' . $blue . '"/><text x="' . ($lx + 12) . '" y="38" font-size="14" fill="' . $ink . '">참가 팀 수</text>';
  $o .= '<circle cx="' . ($lx + 110) . '" cy="33" r="6" fill="' . $red . '"/><text x="' . ($lx + 122) . '" y="38" font-size="14" fill="' . $ink . '">참가 인원</text>';
  $o .= '<text x="' . ($W - $R) . '" y="62" font-size="13" text-anchor="end" fill="' . $dim . '">' . h($md($pts[count($pts) - 1][1])) . ' 현재  ' . $ct . '팀 · ' . $cp . '명</text>';
  /* 가로 눈금 */
  for ($v = 0; $v <= $top; $v += $step) {
    $yy = $y($v);
    $o .= '<line x1="' . $L . '" y1="' . $yy . '" x2="' . ($W - $R) . '" y2="' . $yy . '" stroke="' . ($v ? $grid : '#8E8AA6') . '" stroke-width="1"/>';
    $o .= '<text x="' . ($L - 10) . '" y="' . ($yy + 4) . '" font-size="12" text-anchor="end" fill="' . $dim . '">' . $v . '</text>';
  }
  /* 세로 눈금: 월요일마다 + 첫날 */
  for ($i = 0; $i < $nDays; $i++) {
    $d = date('Y-m-d', strtotime($start) + 86400 * $i); $w = (int)date('w', strtotime($d));
    if ($w !== 1 && $i !== 0 && $i !== $nDays - 1) continue;
    if ($i !== 0 && $i < 3) continue;                      /* 첫날 바로 옆 월요일은 글자가 겹친다 */
    if ($i !== $nDays - 1 && $i > $nDays - 4) continue;    /* 마지막 날 바로 옆도 */
    $xx = $x($i);
    if ($i && $i !== $nDays - 1) $o .= '<line x1="' . $xx . '" y1="' . $T . '" x2="' . $xx . '" y2="' . ($T + $ph) . '" stroke="' . $grid . '" stroke-width="1"/>';
    $o .= '<text x="' . $xx . '" y="' . ($T + $ph + 42) . '" font-size="12" text-anchor="middle" fill="' . $dim . '">' . $md($d) . '(' . $wd[$w] . ')</text>';
  }
  /* 마감일 */
  $ci = (int)round((strtotime($toD) - strtotime($start)) / 86400);
  if ($ci >= 0 && $ci < $nDays) {
    $xx = $x($ci);
    $o .= '<line x1="' . $xx . '" y1="' . ($T - 6) . '" x2="' . $xx . '" y2="' . ($T + $ph) . '" stroke="#B8860B" stroke-width="1.5" stroke-dasharray="5 4"/>';
    $o .= '<text x="' . ($xx - 6) . '" y="' . ($T + 8) . '" font-size="12" font-weight="700" text-anchor="end" fill="#8A6508">접수 마감 ' . $md($toD) . '</text>';
  }
  /* 선 */
  $pa = fn(int $k) => implode(' ', array_map(fn($p) => $x($p[0]) . ',' . $y($p[$k]), $pts));
  if (count($pts) > 1) {
    $o .= '<polyline points="' . $pa(3) . '" fill="none" stroke="' . $red . '" stroke-width="2.5" stroke-linejoin="round" stroke-linecap="round"/>';
    $o .= '<polyline points="' . $pa(2) . '" fill="none" stroke="' . $blue . '" stroke-width="2.5" stroke-linejoin="round" stroke-linecap="round"/>';
  }
  /* 점과 숫자 — 날이 많아 촘촘해지면 숫자는 값이 바뀐 날과 마지막 날에만 */
  $dense = count($pts) > 24; $n = count($pts);
  foreach ($pts as $k => $p) {
    [$i, $d, $t, $pp] = $p; $xx = $x($i); $yt = $y($t); $yp = $y($pp);
    $chgT = $k === 0 || $pts[$k - 1][2] !== $t || $k === $n - 1;
    $chgP = $k === 0 || $pts[$k - 1][3] !== $pp || $k === $n - 1;
    $o .= '<circle cx="' . $xx . '" cy="' . $yp . '" r="3.6" fill="' . $red . '"/><circle cx="' . $xx . '" cy="' . $yt . '" r="3.6" fill="' . $blue . '"/>';
    $lastPt = $k === $n - 1; $fs = $lastPt ? 15 : 12; $fw = $lastPt ? ' font-weight="700"' : '';
    $near = ($yt - $yp) < 26;                                  /* 두 선이 붙어 있으면 팀 수는 점 아래에 */
    if (!$dense || $chgP) $o .= '<text x="' . $xx . '" y="' . ($yp - 9) . '" font-size="' . $fs . '"' . $fw . ' text-anchor="middle" fill="' . $red . '" stroke="#fff" stroke-width="3" paint-order="stroke" stroke-linejoin="round">' . $pp . '</text>';
    if (!$dense || $chgT) $o .= '<text x="' . $xx . '" y="' . ($near ? $yt + 18 : $yt - 9) . '" font-size="' . $fs . '"' . $fw . ' text-anchor="middle" fill="' . $blue . '" stroke="#fff" stroke-width="3" paint-order="stroke" stroke-linejoin="round">' . $t . '</text>';
  }
  $o .= '<text x="' . $L . '" y="' . ($H - 10) . '" font-size="11" fill="#A7A4BA">' . h(date('Y-m-d H:i')) . ' 기준 · 운영진용</text>';
  return $o . '</svg>';
}
