<?php
/* ═══════════════════════════════════════════════
   admin/sfpc.php — 운영 > SFPC

     ?tab=summary   접수 현황 (지역 · 참가 구분별 집계, 오프라인 참가 인원과 상의 사이즈)
     ?tab=teams     팀 목록 (찾기 · 참가 자격 · 반려 · 메모 · 내려받기 · 신청 내용 고치기 · 팀별 변경 기록)
     ?tab=coaches   지도교사 (정보 고치기 · 비밀번호 다시 정하기 · 계정 만들기 · 대신 팀 넣기)
     ?tab=accounts  팀 계정 (비밀번호를 정했는지 · 한 번이라도 로그인했는지 · 마지막으로 들어온 때)
     ?tab=log       변경 기록 (누가 언제 무엇을 바꿨는지)
     ?tab=schools   학교 목록 (나이스에서 받기 · CSV 올리기)
     ?tab=settings  접수 기간 · 안내 문구 · 화면 공개
   ═══════════════════════════════════════════════ */
declare(strict_types=1);
require_once __DIR__ . '/../guard.php';
require_once __DIR__ . '/../layout.php';
$me = need_admin('../');

const SFPC_TABS = ['summary' => '접수 현황', 'teams' => '팀 목록', 'coaches' => '지도교사', 'accounts' => '팀 계정', 'study' => '공부하기', 'arena' => '준비 · 도전', 'rejudge' => '재채점', 'log' => '변경 기록',
                  'schools' => '학교 목록', 'settings' => '설정'];
const SFPC_COACH_ID_RE = '/^[A-Za-z][A-Za-z0-9_.-]{3,19}$/';
$tab = (string)($_GET['tab'] ?? 'summary');
if (!isset(SFPC_TABS[$tab])) $tab = 'summary';

/* ── 팀 목록 조건 (화면과 내려받기가 같이 쓴다) ── */
function sfpc_admin_filter(): array {
  $where = ["t.contest = ?"]; $args = [SFPC_CONTEST];
  $f = [
    'region'   => (string)($_GET['region'] ?? ''),
    'category' => (string)($_GET['category'] ?? ''),
    'status'   => (string)($_GET['status'] ?? 'submitted'),
    'flag'     => (string)($_GET['flag'] ?? ''),
    'q'        => sfpc_clean((string)($_GET['q'] ?? ''), 30),
    'day'      => (string)($_GET['day'] ?? ''),          /* 접수한 날 (YYYY-MM-DD) — 접수 현황의 날짜별 표에서 넘어온다 */
  ];
  if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $f['day'])) { $where[] = "substr(t.created_at, 1, 10) = ?"; $args[] = $f['day']; } else $f['day'] = '';
  if (in_array($f['region'], SFPC_REGIONS, true)) { $where[] = "t.region = ?";   $args[] = $f['region']; } else $f['region'] = '';
  if (isset(SFPC_CATS[$f['category']]))           { $where[] = "t.category = ?"; $args[] = $f['category']; } else $f['category'] = '';
  if (isset(SFPC_STATUS_NAME[$f['status']]))      { $where[] = "t.status = ?";   $args[] = $f['status']; } else $f['status'] = 'all';
  if ($f['flag'] === 'manual')      $where[] = "t.school_manual = 1";
  elseif ($f['flag'] === 'onsite')  $where[] = "t.onsite = 1";
  elseif ($f['flag'] === 'participant' || $f['flag'] === 'observer') { $where[] = "t.track = ?"; $args[] = $f['flag']; }
  else $f['flag'] = '';
  if ($f['q'] !== '') {
    $like = '%' . strtr($f['q'], ['\\' => '\\\\', '%' => '\\%', '_' => '\\_']) . '%';
    $where[] = "(t.team_name LIKE ? ESCAPE '\\' OR t.school_name LIKE ? ESCAPE '\\' OR c.name LIKE ? ESCAPE '\\'
                 OR EXISTS(SELECT 1 FROM sfpc_members m WHERE m.team_id = t.id AND m.name LIKE ? ESCAPE '\\'))";
    array_push($args, $like, $like, $like, $like);
  }
  return [$f, implode(' AND ', $where), $args];
}
function sfpc_admin_teams(string $where, array $args): array {
  $teams = all("SELECT t.*, c.name AS coach_name, c.phone AS coach_phone, c.email AS coach_email, u.login_id AS coach_login
                FROM sfpc_teams t
                LEFT JOIN sfpc_coaches c ON c.user_id = t.coach_user_id
                LEFT JOIN users u ON u.id = t.coach_user_id
                WHERE $where ORDER BY t.id", $args);
  $byTeam = [];
  foreach (all("SELECT m.* FROM sfpc_members m JOIN sfpc_teams t ON t.id = m.team_id
                WHERE t.contest = ? ORDER BY m.team_id, m.seq", [SFPC_CONTEST]) as $m) {
    $byTeam[(int)$m['team_id']][] = $m;
  }
  foreach ($teams as &$t) $t['members'] = $byTeam[(int)$t['id']] ?? [];
  return $teams;
}

/* ── 내려받기 (CSV — 엑셀에서 바로 열린다) ── */
function sfpc_csv_cell($v): string {
  $s = (string)$v;
  /* 엑셀이 수식으로 읽을 수 있는 글자로 시작하면 글자로 고정한다 */
  if ($s !== '' && strpbrk($s[0], "=+-@\t\r") !== false) $s = "'" . $s;
  return '"' . str_replace('"', '""', $s) . '"';
}
function sfpc_csv_out(string $file, array $head, array $rows): never {
  while (ob_get_level() > 0) ob_end_clean();
  header('Content-Type: text/csv; charset=utf-8');
  header('Content-Disposition: attachment; filename="' . $file . '"');
  header('Cache-Control: no-store');
  echo "\xEF\xBB\xBF";                                   /* 엑셀이 한글을 깨뜨리지 않게 */
  echo implode(',', array_map('sfpc_csv_cell', $head)) . "\r\n";
  foreach ($rows as $r) echo implode(',', array_map('sfpc_csv_cell', $r)) . "\r\n";
  exit;
}
/* 팀 계정 현황 — 접수된 팀마다 계정 · 비밀번호 · 첫 로그인 · 마지막 로그인 · 캐릭터 · 공부하기.
   $f: '' 모두 · never 한 번도 로그인 안 함 · nopw 비밀번호를 안 정함 · now 최근 5분 안에 활동 */
const SFPC_ACC_FILTER = ['' => '모두', 'never' => '한 번도 로그인 안 함', 'nopw' => '비밀번호를 안 정함', 'now' => '지금 들어와 있음'];
function sfpc_admin_accounts(string $f = ''): array {
  $rows = all("SELECT t.*, c.name AS coach_name, c.phone AS coach_phone, c.email AS coach_email,
                      s.first_at, s.last_at, s.page
               FROM sfpc_teams t
               LEFT JOIN sfpc_coaches c ON c.user_id = t.coach_user_id
               LEFT JOIN sfpc_seen s ON s.user_id = t.account_user_id
               WHERE t.contest = ? AND t.status = 'submitted' ORDER BY t.id", [SFPC_CONTEST]);
  $solved = [];
  try {
    $sset = sfpc_study_set(false);
    if ($sset) foreach (all("SELECT s.user_id, COUNT(DISTINCT s.problem_id) n FROM submissions s JOIN set_problems sp ON sp.problem_id = s.problem_id AND sp.set_id = ?
                  WHERE s.verdict = 'AC' GROUP BY s.user_id", [$sset['id']]) as $r) $solved[(int)$r['user_id']] = (int)$r['n'];
  } catch (Throwable $e) {}
  $tot = ['all' => 0, 'pw' => 0, 'seen' => 0, 'never' => 0, 'now' => 0];
  $out = [];
  $nowCut = date('Y-m-d H:i:s', time() - 300);
  foreach ($rows as $t) {
    $t['acc']    = sfpc_account_id($t);
    $t['has_pw'] = ($t['account_pw_at'] ?? '') !== '';
    $t['seen']   = (string)($t['first_at'] ?? '') !== '';
    $t['is_now'] = $t['seen'] && $t['last_at'] >= $nowCut;
    $t['solved'] = $solved[(int)($t['account_user_id'] ?? 0)] ?? 0;
    $tot['all']++; $tot['pw'] += (int)$t['has_pw']; $tot['seen'] += (int)$t['seen']; $tot['never'] += (int)!$t['seen']; $tot['now'] += (int)$t['is_now'];
    if (($f === 'never' && $t['seen']) || ($f === 'nopw' && $t['has_pw']) || ($f === 'now' && !$t['is_now'])) continue;
    $out[] = $t;
  }
  return [$out, $tot];
}
if (($_GET['export'] ?? '') === 'accounts') {
  $f = (string)($_GET['f'] ?? ''); if (!isset(SFPC_ACC_FILTER[$f])) $f = '';
  [$accs] = sfpc_admin_accounts($f);
  $rows = [];
  foreach ($accs as $t) {
    $rows[] = [sfpc_team_no($t), $t['acc'], $t['team_name'], $t['school_name'], $t['region'], SFPC_CATS[$t['category']]['label'] ?? '',
               $t['coach_name'], $t['coach_phone'], $t['coach_email'], $t['has_pw'] ? '정함' : '', $t['seen'] ? $t['first_at'] : '', $t['seen'] ? $t['last_at'] : ''];
  }
  sfpc_csv_out('sfpc-accounts-' . ($f !== '' ? $f . '-' : '') . date('Ymd-Hi') . '.csv',
    ['접수번호', '팀계정', '팀명', '학교', '지역', '참가구분', '지도교사', '연락처', '이메일', '비밀번호', '첫로그인', '마지막로그인'], $rows);
}
if (isset($_GET['export'])) {
  /* 바깥 스코어보드에 미리 넣을 목록 — 팀(ID · 팀명 · 학교 · 참가 구분 · 정식 여부)과 대회별 문제(번호 · 글자 · 제목) */
  /* 준비 · 대회 탭에서 온 것만 — 팀 목록 탭의 "팀 명단 내려받기"도 export=teams 라서, 탭을 보지 않으면 명단 대신 이 JSON 이 나간다 */
  if (($_GET['tab'] ?? '') === 'arena' && in_array($_GET['export'], ['teams', 'teams_csv', 'problems'], true)) {
    $json = function (string $file, array $data): never {
      while (ob_get_level() > 0) ob_end_clean();
      header('Content-Type: application/json; charset=utf-8'); header('Content-Disposition: attachment; filename="' . $file . '"'); header('Cache-Control: no-store');
      echo json_encode($data, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT); exit;
    };
    if ($_GET['export'] === 'problems') {
      $r = sfpc_round((int)($_GET['r'] ?? 0)); if (!$r) { http_response_code(404); exit; }
      $ep = sfpc_set_problems((int)$r['set_id']); $el = sfpc_labels($ep);
      $out = []; foreach ($ep as $i => $pp) $out[] = ['id' => (string)$pp['id'], 'label' => $el[$i]['label'], 'name' => $pp['title']];
      $json('sfpc-contest-' . (int)$r['id'] . '-problems.json', ['contest_id' => (string)$r['id'], 'contest_name' => $r['title'], 'start' => $r['from_at'], 'end' => $r['to_at'], 'problems' => $out]);
    }
    $rows = all("SELECT * FROM sfpc_teams WHERE contest = ? AND status = 'submitted' ORDER BY id", [SFPC_CONTEST]);
    if ($_GET['export'] === 'teams') {
      $json('sfpc-teams-' . date('Ymd-Hi') . '.json', array_map(fn($t) => ['id' => (string)$t['id'], 'name' => $t['team_name'], 'school' => $t['school_name'], 'region' => $t['region'],
        'category' => SFPC_CATS[$t['category']]['label'] ?? '', 'official' => $t['kind'] === 'student' && $t['track'] === 'participant', 'observer' => $t['kind'] === 'teacher',
        'account' => (int)$t['account_user_id'] > 0], $rows));
    }
    sfpc_csv_out('sfpc-teams-for-scoreboard-' . date('Ymd-Hi') . '.csv', ['팀 ID', '팀명', '학교', '지역', '참가 구분', '정식 여부', '접수번호'],
      array_map(fn($t) => [$t['id'], $t['team_name'], $t['school_name'], $t['region'], SFPC_CATS[$t['category']]['label'] ?? '',
        $t['kind'] === 'teacher' ? '옵저버(교사 · 예비교사)' : ($t['track'] === 'participant' ? '정식참가' : '시범참가'), sfpc_team_no($t)], $rows));
  }
  [, $where, $args] = sfpc_admin_filter();
  $teams = sfpc_admin_teams($where, $args);
  $stamp = date('Ymd-Hi');
  $way = fn($t) => (int)$t['onsite'] ? '오프라인' : '온라인';
  if ($_GET['export'] === 'members') {
    $rows = [];
    foreach ($teams as $t) foreach ($t['members'] as $m) {
      $rows[] = [sfpc_team_no($t), SFPC_STATUS_NAME[$t['status']] ?? '', $t['region'], SFPC_CATS[$t['category']]['label'] ?? '',
                 SFPC_TRACK_NAME[$t['track']] ?? '', $way($t), $t['school_name'], $t['team_name'],
                 $m['seq'], $m['name'], $m['grade'] ?: '', (int)$t['onsite'] ? $m['shirt'] : '', $t['coach_name'], $t['coach_phone']];
    }
    sfpc_csv_out("sfpc-members-$stamp.csv",
      ['접수번호','상태','지역','참가구분','참가자격','참가방식','학교','팀명','순번','이름','학년','상의사이즈','지도교사','연락처'], $rows);
  }
  $rows = [];
  foreach ($teams as $t) {
    $names = implode(', ', array_map(fn($m) => $m['name'] . ($m['grade'] ? '(' . $m['grade'] . ')' : ''), $t['members']));
    $rows[] = [sfpc_team_no($t), SFPC_STATUS_NAME[$t['status']] ?? '', $t['region'], SFPC_CATS[$t['category']]['label'] ?? '',
               SFPC_TRACK_NAME[$t['track']] ?? '', $way($t), $t['school_name'], (int)$t['school_manual'] ? '직접 입력' : '',
               $t['team_name'], count($t['members']), $names, $t['coach_name'], $t['coach_phone'], $t['coach_email'],
               $t['coach_login'], sfpc_account_id($t), ($t['account_pw_at'] ?? '') !== '' ? '정함' : '', $t['created_at'], $t['updated_at'], $t['admin_memo']];
  }
  sfpc_csv_out("sfpc-teams-$stamp.csv",
    ['접수번호','상태','지역','참가구분','참가자격','참가방식','학교','학교확인','팀명','인원','팀원','지도교사','연락처','이메일',
     '지도교사아이디','팀계정','팀비밀번호','접수일시','수정일시','메모'], $rows);
}

/* ── 학교 목록 받기 ───────────────────────────── */
/* 나이스 교육정보 개방 포털 '학교기본정보'. 중학교 · 고등학교만 받는다. [넣은 수, 오류 문구] */
function sfpc_neis_fetch(string $key): array {
  if (!function_exists('curl_init')) return [0, '서버에 curl 이 없어 받아올 수 없습니다. CSV 로 올려 주세요.'];
  @set_time_limit(180);
  $rows = [];
  foreach (['중학교', '고등학교'] as $kind) {
    for ($page = 1; $page <= 20; $page++) {
      $url = 'https://open.neis.go.kr/hub/schoolInfo?' . http_build_query([
        'KEY' => $key, 'Type' => 'json', 'pIndex' => $page, 'pSize' => 1000, 'SCHUL_KND_SC_NM' => $kind]);
      $ch = curl_init($url);
      curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 30, CURLOPT_CONNECTTIMEOUT => 10]);
      $body = curl_exec($ch);
      $cerr = curl_error($ch);
      curl_close($ch);
      if ($body === false) return [0, '나이스에 연결하지 못했습니다: ' . $cerr];
      $j = json_decode((string)$body, true);
      if (!is_array($j)) return [0, '나이스의 응답을 읽지 못했습니다.'];
      if (isset($j['RESULT'])) {                          /* 데이터 없음 또는 오류 */
        $code = (string)($j['RESULT']['CODE'] ?? '');
        if ($code === 'INFO-200') break;                   /* 더 없음 */
        return [0, '나이스 오류: ' . (string)($j['RESULT']['MESSAGE'] ?? $code)];
      }
      $got = $j['schoolInfo'][1]['row'] ?? [];
      if (!is_array($got) || !$got) break;
      foreach ($got as $r) $rows[] = $r;
      if (count($got) < 1000) break;
    }
  }
  if (!$rows) return [0, '받은 학교가 없습니다. 인증키를 확인해 주세요.'];
  $n = tx(function (PDO $d) use ($rows) {
    $n = 0;
    foreach ($rows as $r) {
      if (sfpc_school_put($d, (string)($r['SD_SCHUL_CODE'] ?? ''), (string)($r['SCHUL_NM'] ?? ''),
                          (string)($r['LCTN_SC_NM'] ?? ($r['ATPT_OFCDC_SC_NM'] ?? '')), (string)($r['SCHUL_KND_SC_NM'] ?? ''),
                          (string)($r['HS_SC_NM'] ?? ''), (string)($r['ORG_RDNMA'] ?? ''))) $n++;
    }
    return $n;
  });
  return [(int)$n, ''];
}
/* CSV 올리기 — 첫 줄의 열 이름으로 칸을 찾는다 (나이스 · 학교알리미에서 받은 파일의 이름들을 함께 받는다) */
function sfpc_school_csv(string $path): array {
  $raw = (string)file_get_contents($path);
  if (str_starts_with($raw, "\xEF\xBB\xBF")) $raw = substr($raw, 3);
  if (!mb_check_encoding($raw, 'UTF-8')) $raw = (string)@iconv('CP949', 'UTF-8//IGNORE', $raw);   /* 엑셀에서 저장한 CSV */
  $fp = fopen('php://temp', 'r+'); fwrite($fp, $raw); rewind($fp);
  $head = fgetcsv($fp, 0, ',', '"', '');
  if (!$head) return [0, '파일이 비어 있습니다.'];
  $head = array_map(fn($h) => preg_replace('/\s+/u', '', (string)$h), $head);
  $pickCol = function (array $names) use ($head): int {
    foreach ($names as $n) { $i = array_search($n, $head, true); if ($i !== false) return (int)$i; }
    return -1;
  };
  $cName   = $pickCol(['학교명', 'SCHUL_NM']);
  $cRegion = $pickCol(['소재지명', '시도명', '시도', '지역', 'LCTN_SC_NM', '시도교육청명', 'ATPT_OFCDC_SC_NM']);
  $cKind   = $pickCol(['학교종류명', '학교급구분', '학교급', 'SCHUL_KND_SC_NM']);
  $cState  = $pickCol(['운영상태']);                      /* 공공데이터포털 표준데이터 — 폐교를 거른다 */
  $cType   = $pickCol(['고등학교구분명', '고교유형', 'HS_SC_NM']);
  $cAddr   = $pickCol(['도로명주소', '주소', 'ORG_RDNMA']);
  $cCode   = $pickCol(['행정표준코드', '표준학교코드', '학교코드', '학교ID', 'SD_SCHUL_CODE']);
  if ($cName < 0 || $cRegion < 0 || $cKind < 0) {
    return [0, '열 이름을 찾지 못했습니다. 첫 줄에 "학교명", "소재지명"(또는 시도), "학교종류명"(또는 학교급)이 있어야 합니다.'];
  }
  $rows = [];
  while (($r = fgetcsv($fp, 0, ',', '"', '')) !== false) $rows[] = $r;
  fclose($fp);
  $n = tx(function (PDO $d) use ($rows, $cName, $cRegion, $cKind, $cType, $cAddr, $cCode, $cState) {
    $n = 0;
    foreach ($rows as $r) {
      $g = fn(int $i) => $i >= 0 ? (string)($r[$i] ?? '') : '';
      if ($cState >= 0 && trim($g($cState)) !== '운영') continue;
      if (sfpc_school_put($d, $g($cCode), $g($cName), $g($cRegion), $g($cKind), $g($cType), $g($cAddr))) $n++;
    }
    return $n;
  });
  return [(int)$n, $n ? '' : '넣을 수 있는 중학교 · 고등학교가 없었습니다. 열 내용을 확인해 주세요.'];
}

/* ── 저장 처리 ───────────────────────────────── */
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
  if (!sfpc_csrf_ok()) redirect_with('', '화면을 연 지 오래되었습니다. 다시 시도해 주세요.');
  $act = (string)($_POST['act'] ?? '');

  /* 안내 문구 미리 보기 — 저장하지 않고, 적은 마크다운이 화면에 어떻게 나오는지만 돌려준다 */
  if ($act === 'preview') {
    jout(['ok' => true, 'html' => md(mb_substr((string)($_POST['text'] ?? ''), 0, 20000))]);
  }

  if ($act === 'team') {
    $t = sfpc_team((int)($_POST['id'] ?? 0));
    if (!$t) redirect_with('', '팀을 찾지 못했습니다.');
    $track  = (string)($_POST['track'] ?? '');
    $status = (string)($_POST['status'] ?? '');
    $memo   = sfpc_clean((string)($_POST['memo'] ?? ''), 200);
    if (!isset(SFPC_TRACK_NAME[$track]) || !isset(SFPC_STATUS_NAME[$status])) redirect_with('', '값을 확인해 주세요.');
    if ($status === 'submitted' && $t['status'] !== 'submitted' && sfpc_team_name_taken((string)$t['team_name'], (int)$t['id'])) {
      redirect_with('', '"' . $t['team_name'] . '" 팀명으로 접수된 다른 팀이 있어 되살릴 수 없습니다. 팀명을 먼저 바꿔 주세요.');
    }
    db()->prepare("UPDATE sfpc_teams SET track = ?, status = ?, admin_memo = ?, updated_at = ? WHERE id = ?")
        ->execute([$track, $status, $memo, now(), $t['id']]);
    $chg = [];
    if ($t['track'] !== $track)   $chg[] = '참가 자격: ' . SFPC_TRACK_NAME[$t['track']] . ' → ' . SFPC_TRACK_NAME[$track];
    if ($t['status'] !== $status) $chg[] = '상태: ' . SFPC_STATUS_NAME[$t['status']] . ' → ' . SFPC_STATUS_NAME[$status];
    if ($t['admin_memo'] !== $memo) $chg[] = '메모: ' . ($t['admin_memo'] !== '' ? $t['admin_memo'] : '없음') . ' → ' . ($memo !== '' ? $memo : '없음');
    if ($chg) sfpc_log((int)$t['id'], (int)$t['coach_user_id'], $me, 'admin', implode("\n", $chg));
    sfpc_account_sync((int)$t['id']);   /* 취소 · 반려하면 팀 계정 로그인도 막힌다 */
    redirect_with(sfpc_team_no($t) . ' "' . $t['team_name'] . '" 팀을 고쳤습니다.');
  }

  /* 참가 구분이 바뀐 팀의 계정 이름을 다시 매긴다 */
  if ($act === 'team_reissue') {
    $t = sfpc_team((int)($_POST['id'] ?? 0));
    if (!$t) redirect_with('', '팀을 찾지 못했습니다.');
    $old = sfpc_account_id($t);
    $e = sfpc_account_reissue($t, $me);
    if ($e !== '') redirect_with('', $e);
    redirect_with(sfpc_team_no($t) . ' "' . $t['team_name'] . '" 팀 계정을 다시 발급했습니다: ' . $old . ' → ' . sfpc_account_id(sfpc_team((int)$t['id'])) . ' (비밀번호는 그대로입니다. 지도교사에게 새 이름을 알려 주세요.)');
  }

  /* 팀 계정 비밀번호를 무작위로 새로 만든다 — 지도교사와 연락이 안 될 때 운영진이 대신 */
  if ($act === 'team_pw') {
    $t = sfpc_team((int)($_POST['id'] ?? 0));
    if (!$t) redirect_with('', '팀을 찾지 못했습니다.');
    if ($t['status'] !== 'submitted') redirect_with('', '접수 완료 상태인 팀만 계정을 쓸 수 있습니다.');
    $pw = sfpc_random_pw();
    $e = sfpc_account_set_pw($t, $pw, $me);
    if ($e !== '') redirect_with('', $e);
    redirect_with(sfpc_team_no($t) . ' "' . $t['team_name'] . '" 팀 계정 ' . sfpc_account_id($t) . ' 의 새 비밀번호를 만들었습니다. 지도교사의 "내 팀" 화면과 이 팀의 칸에서 볼 수 있습니다.');
  }
  /* 비밀번호가 아직 없는 접수 팀 모두에 무작위 비밀번호를 만들어 준다 (12/22). 이미 정한 팀은 건드리지 않는다 */
  if ($act === 'pw_fill') {
    $n = sfpc_pw_fill($me);
    redirect_with($n ? $n . '팀에 비밀번호를 만들어 주었습니다. 지도교사가 "내 팀"에서 볼 수 있습니다.' : '', $n ? '' : (sfpc_account_open() ? '비밀번호가 없는 팀이 없습니다.' : '팀 계정을 나눠 주기 전입니다.'));
  }
  /* 보여 주려고 보관해 둔 비밀번호를 모두 지운다 (대회가 끝난 뒤). 로그인은 그대로 된다 */
  if ($act === 'pw_wipe') {
    $n = sfpc_pw_wipe();
    sfpc_log(null, null, $me, 'admin', '보관한 팀 계정 비밀번호 ' . $n . '개를 지움');
    redirect_with('보관해 둔 비밀번호 ' . $n . '개를 지웠습니다. 팀 계정 로그인은 그대로 됩니다.');
  }

  /* 지도교사 정보 고치기 · 비밀번호 다시 정하기 */
  /* 팀 계정 비밀번호 안내 메일 (12/20) — 비밀번호를 안 정한 팀의 지도교사에게, 한 번에 10명씩 */
  if ($act === 'pwneed_mail') {
    require_once dirname(__DIR__) . '/sfpc_mail.php';
    $r = sfpc_pwneed_send();
    sfpc_log(null, null, $me, 'admin', '팀 계정 안내 메일: 보냄 ' . $r['sent'] . ' · 실패 ' . $r['fail'] . ' · 남음 ' . $r['left']);
    $m = '안내 메일을 ' . $r['sent'] . '명에게 보냈습니다.' . ($r['fail'] ? ' 실패 ' . $r['fail'] . '명 (주소를 확인해 주세요).' : '')
       . ($r['left'] ? ' 아직 ' . $r['left'] . '명이 남았습니다 — 한 번 더 눌러 주세요.' : '');
    redirect_with($r['why'] === '' ? $m : '', $r['why'] === '' ? '' : trim(($r['sent'] ? $m . ' ' : '') . $r['why']));
  }
  if ($act === 'coach_save') {
    $uid = (int)($_POST['uid'] ?? 0);
    $c = one("SELECT c.*, u.login_id, u.role FROM sfpc_coaches c JOIN users u ON u.id = c.user_id WHERE c.user_id = ?", [$uid]);
    if (!$c) redirect_with('', '지도교사를 찾지 못했습니다.');
    $name  = sfpc_clean((string)($_POST['name'] ?? ''), 20);
    $phone = sfpc_phone((string)($_POST['phone'] ?? ''));
    $email = trim((string)($_POST['email'] ?? ''));
    $pw    = (string)($_POST['pw'] ?? '');
    if (ustrlen($name) < 2) redirect_with('', '이름을 입력하세요.');
    if ($phone === '')      redirect_with('', '연락처를 확인해 주세요. 예: 010-1234-5678');
    if ($email !== '' && (!filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($email) > 100)) redirect_with('', '이메일 주소를 확인해 주세요.');
    if ($pw !== '' && strlen($pw) < 8) redirect_with('', '새 비밀번호는 8자 이상이어야 합니다.');
    if (sfpc_email_taken($email, $uid)) redirect_with('', '다른 지도교사가 쓰고 있는 이메일 주소입니다.');
    if ($pw !== '' && $c['role'] === 'admin') redirect_with('', '운영진 계정의 비밀번호는 여기서 바꾸지 않습니다.');
    db()->prepare("UPDATE sfpc_coaches SET name = ?, phone = ?, email = ? WHERE user_id = ?")->execute([$name, $phone, $email, $uid]);
    /* 운영진이 전화 등으로 주소를 직접 확인했을 때 — 인증 메일이 닿지 않는 선생님을 위해 */
    /* 주소를 바꾸면 인증은 풀린다 (체크가 그대로 따라온 것은 새 주소를 확인했다는 뜻이 아니다) */
    $wasV = sfpc_verified($c); $same = strcasecmp($c['email'], $email) === 0;
    $nowV = !empty($_POST['verified']) && $email !== '' && ($same || !$wasV);
    if (isset($_POST['verified_shown'])) {
      if ($nowV && !($wasV && $same)) db()->prepare("UPDATE sfpc_coaches SET verified_email = email, verified_at = ? WHERE user_id = ?")->execute([now(), $uid]);
      elseif (!$nowV && $wasV)         db()->prepare("UPDATE sfpc_coaches SET verified_email = '', verified_at = '' WHERE user_id = ?")->execute([$uid]);
    }
    if ($pw !== '') db()->prepare("UPDATE users SET pw_hash = ? WHERE id = ?")->execute([password_hash($pw, PASSWORD_DEFAULT), $uid]);
    $chg = [];
    if ($c['name'] !== $name)   $chg[] = '이름: ' . $c['name'] . ' → ' . $name;
    if ($c['phone'] !== $phone) $chg[] = '연락처: ' . $c['phone'] . ' → ' . $phone;
    if ($c['email'] !== $email) $chg[] = '이메일: ' . ($c['email'] ?: '없음') . ' → ' . ($email ?: '없음');
    if ($pw !== '')             $chg[] = '비밀번호를 다시 정함';
    if (isset($_POST['verified_shown']) && $nowV && !($wasV && $same)) $chg[] = '이메일을 운영진이 확인함으로 표시';
    if (isset($_POST['verified_shown']) && !$nowV && $wasV && $same)   $chg[] = '이메일 인증 표시를 지움';
    if ($chg) sfpc_log(null, $uid, $me, 'coach', implode("\n", $chg));
    redirect_with($name . ' 선생님의 정보를 고쳤습니다.' . ($pw !== '' ? ' 새 비밀번호를 본인에게 알려 주세요.' : ''));
  }

  /* 지도교사 계정 만들기 — 마감 뒤 누락된 팀을 대신 넣어 줄 때, 계정이 없는 교사를 위해 */
  if ($act === 'coach_new') {
    $id    = trim((string)($_POST['id'] ?? ''));
    $pw    = (string)($_POST['pw'] ?? '');
    $name  = sfpc_clean((string)($_POST['name'] ?? ''), 20);
    $phone = sfpc_phone((string)($_POST['phone'] ?? ''));
    $email = trim((string)($_POST['email'] ?? ''));
    if (!preg_match(SFPC_COACH_ID_RE, $id)) redirect_with('', '아이디는 영문으로 시작하는 4~20자여야 합니다.');
    if (strlen($pw) < 8)    redirect_with('', '비밀번호는 8자 이상이어야 합니다.');
    if (ustrlen($name) < 2) redirect_with('', '이름을 입력하세요.');
    if ($phone === '')      redirect_with('', '연락처를 확인해 주세요. 예: 010-1234-5678');
    if ($email !== '' && (!filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($email) > 100)) redirect_with('', '이메일 주소를 확인해 주세요.');
    if (one("SELECT 1 FROM users WHERE login_id = ?", [$id])) redirect_with('', '이미 쓰이고 있는 아이디입니다.');
    if (sfpc_email_taken($email)) redirect_with('', '다른 지도교사가 쓰고 있는 이메일 주소입니다.');
    $uid = (int)tx(function (PDO $d) use ($id, $pw, $name, $phone, $email) {
      $d->prepare("INSERT INTO users(login_id, pw_hash, name, role, group_id, source, approved, created_at)
                   VALUES(?,?,?,'student',NULL,'sfpc',1,?)")->execute([$id, password_hash($pw, PASSWORD_DEFAULT), $name, now()]);
      $uid = (int)$d->lastInsertId();
      $d->prepare("INSERT INTO sfpc_coaches(user_id, name, phone, email, created_at) VALUES(?,?,?,?,?)")
        ->execute([$uid, $name, $phone, $email, now()]);
      return $uid;
    });
    sfpc_log(null, $uid, $me, 'coach', '운영진이 지도교사 계정을 만듦 (아이디 ' . $id . ')');
    $_SESSION['flash'] = ['msg' => $name . ' 선생님의 계정을 만들었습니다. 아이디와 비밀번호를 본인에게 알려 주세요.', 'err' => ''];
    header('Location: sfpc.php?tab=coaches&q=' . rawurlencode($id));
    exit;
  }

  /* 공부하기 — 수료 조건에서 문제 빼기/넣기, 팀을 손으로 수료 처리 · 취소 */
  if ($act === 'study_skip') {
    $pid = (int)($_POST['pid'] ?? 0); $skip = sfpc_study_skip();
    $skip = in_array($pid, $skip, true) ? array_values(array_diff($skip, [$pid])) : array_merge($skip, [$pid]);
    setting_set('sfpc_study_skip', implode(',', $skip));
    redirect_with('수료 조건을 바꿨습니다. 이미 수료한 팀은 그대로 수료입니다.');
  }
  /* 연타 기록 지우기 · 되돌리기 (지운 기록은 순위에서 빠질 뿐 남아 있다) */
  if ($act === 'mash_toggle') {
    $r = one("SELECT * FROM sfpc_mash WHERE id = ?", [(int)($_POST['mid'] ?? 0)]);
    if (!$r) redirect_with('', '기록을 찾지 못했습니다.');
    db()->prepare("UPDATE sfpc_mash SET removed_at = ? WHERE id = ?")->execute([$r['removed_at'] === '' ? now() : '', $r['id']]);
    $t = sfpc_team((int)$r['team_id']);
    if ($t) sfpc_log((int)$t['id'], (int)$t['coach_user_id'], $me, 'study', '연타 기록(보스 ' . $r['boss'] . ' · ' . $r['cnt'] . '회)을 ' . ($r['removed_at'] === '' ? '지움' : '되돌림'));
    redirect_with($r['removed_at'] === '' ? '기록을 지웠습니다. 순위에서 빠집니다. 같은 자리에서 되돌릴 수 있습니다.' : '기록을 되돌렸습니다.');
  }
  if ($act === 'mash_again') {            /* 그 판을 아예 없애 다시 할 수 있게 한다 */
    $r = one("SELECT * FROM sfpc_mash WHERE id = ?", [(int)($_POST['mid'] ?? 0)]);
    if (!$r) redirect_with('', '기록을 찾지 못했습니다.');
    /* 넘어간 표시로 바꾼다 — 길은 열린 채로 두고(이미 다음 월드를 풀고 있을 수 있다) 그 보스만 다시 도전할 수 있게 */
    db()->prepare("UPDATE sfpc_mash SET skip = 1, cnt = 0, score = 0, tries = 0, cur_at = '', detail = '', removed_at = '' WHERE id = ?")->execute([$r['id']]);
    $t = sfpc_team((int)$r['team_id']);
    if ($t) sfpc_log((int)$t['id'], (int)$t['coach_user_id'], $me, 'study', '연타 기록(보스 ' . $r['boss'] . ' · ' . $r['cnt'] . '회)을 없애 다시 할 수 있게 함');
    redirect_with('그 기록을 없앴습니다. 팀이 지도에서 그 보스에게 다시 도전할 수 있습니다.');
  }
  /* ── 준비하기 · 도전하기 ── */
  if ($act === 'ready_conf') {
    setting_set('sfpc_ready_min', (string)max(10, min(300, (int)($_POST['ready_min'] ?? 90))));
    setting_set('sfpc_ready_per_day', (string)max(1, min(20, (int)($_POST['ready_per_day'] ?? 3))));
    redirect_with('준비하기 설정을 저장했습니다. 이미 시작한 판은 그대로입니다.');
  }
  if ($act === 'ready_add') {
    $title = sfpc_clean((string)($_POST['title'] ?? ''), 40);
    if (ustrlen($title) < 2) redirect_with('', '세트 이름을 적어 주세요.');
    $ids = array_keys(sfpc_ready_sets());
    db()->prepare("INSERT INTO sets(set_type, title, start_at, end_at, active, langs, show_diff, visibility, no_paste, created_at) VALUES('lesson',?,NULL,NULL,1,?,0,'all',0,?)")
        ->execute([$title, implode(',', array_keys(langs())), now()]);
    $ids[] = (int)db()->lastInsertId(); setting_set('sfpc_ready_sets', implode(',', $ids));
    redirect_with('"' . $title . '" 세트를 만들었습니다. 문제를 담아 주세요.');
  }
  if ($act === 'ready_drop') {
    $ids = array_keys(sfpc_ready_sets()); $sid = (int)($_POST['set'] ?? 0);
    if (count($ids) < 2) redirect_with('', '세트는 하나 이상 있어야 합니다.');
    setting_set('sfpc_ready_sets', implode(',', array_diff($ids, [$sid])));
    redirect_with('세트를 준비하기에서 뺐습니다. 묶음과 지난 기록은 지워지지 않았습니다.');
  }
  if ($act === 'arena_fill') {            /* 시험용 — 공부하기의 문제를 그대로 담는다 */
    $sid = (int)($_POST['set'] ?? 0);
    if (!in_array(sfpc_set_stage($sid), ['sfpc_ready', 'sfpc_contest', 'sfpc_practice'], true)) redirect_with('', '묶음을 찾지 못했습니다.');
    if (sfpc_set_problems($sid)) redirect_with('', '이미 문제가 담겨 있습니다.');
    $ps = sfpc_study_problems(); if (!$ps) redirect_with('', '공부하기에 문제가 없습니다. 먼저 공부하기 탭에서 연습용 문제를 넣어 주세요.');
    foreach ($ps as $i => $pp) db()->prepare("INSERT INTO set_problems(set_id, problem_id, required_ac, sort) VALUES(?,?,1,?)")->execute([$sid, $pp['id'], $i + 1]);
    redirect_with('공부하기 문제 ' . count($ps) . '개를 시험용으로 담았습니다. 실제 문제가 준비되면 바꿔 주세요.');
  }
  if ($act === 'run_drop') {              /* 판 하나를 없앤다 — 그 팀의 오늘 도전이 하나 돌아온다 */
    db()->prepare("DELETE FROM sfpc_runs WHERE id = ? AND contest = ?")->execute([(int)($_POST['rid'] ?? 0), SFPC_CONTEST]);
    redirect_with('그 판을 없앴습니다.');
  }
  /* ── 전체 알림 · 재채점 ── */
  if ($act === 'live_send') {
    $text = sfpc_clean((string)($_POST['text'] ?? ''), 160);
    if (ustrlen($text) < 2) redirect_with('', '알림 내용을 적어 주세요.');
    db()->prepare("INSERT INTO sfpc_events(contest, kind, text, created_at) VALUES(?,'notice',?,?)")->execute([SFPC_CONTEST, $text, now()]);
    sfpc_log(null, null, $me, 'admin', '전체 알림: ' . $text);
    redirect_with('알림을 보냈습니다. 공부하기 · 준비하기 · 도전하기 · 스코어보드를 열어 둔 화면에 ' . SFPC_LIVE_SEC . '초 안에 뜹니다.');
  }
  if ($act === 'rj_start') {
    $sid = (int)($_POST['set'] ?? 0);
    if (sfpc_set_stage($sid) === '') redirect_with('', '묶음을 고르세요.');
    $bid = sfpc_rejudge_start($sid, (int)($_POST['problem'] ?? 0), (int)($_POST['team_user'] ?? 0), (string)($_POST['scope'] ?? 'all'), !empty($_POST['auto']), (int)$me['id']);
    if (!$bid) redirect_with('', '조건에 맞는 제출이 없습니다 (채점 중이거나 이미 다른 재채점 묶음에 든 제출은 빼고 셉니다).');
    $n = (int)col("SELECT COUNT(*) FROM sfpc_rejudge_item WHERE batch_id = ?", [$bid]);
    sfpc_log(null, null, $me, 'admin', '재채점 묶음 #' . $bid . ' 시작 (' . $n . '건)');
    redirect_with('재채점 묶음 #' . $bid . ' — ' . $n . '건을 다시 채점합니다. 끝날 때까지 순위표는 예전 판정 그대로입니다.');
  }
  if ($act === 'rj_apply' || $act === 'rj_cancel') {
    $b = one("SELECT * FROM sfpc_rejudge WHERE id = ? AND contest = ? AND status = 'running'", [(int)($_POST['bid'] ?? 0), SFPC_CONTEST]);
    if (!$b) redirect_with('', '이미 끝난 묶음입니다.');
    $info = sfpc_rejudge_info((int)$b['id']);
    if ($act === 'rj_apply') {
      if ($info['done'] < $info['total']) redirect_with('', '아직 채점이 끝나지 않았습니다 (' . $info['done'] . ' / ' . $info['total'] . '). 다 끝난 뒤에 적용할 수 있습니다.');
      sfpc_rejudge_apply((int)$b['id']);
      sfpc_log(null, null, $me, 'admin', '재채점 묶음 #' . $b['id'] . ' 적용 (판정이 바뀐 제출 ' . $info['changed'] . '건)');
      redirect_with('적용했습니다. 새 판정이 순위표에 들어갔습니다 (판정이 바뀐 제출 ' . $info['changed'] . '건).');
    }
    if (!sfpc_rejudge_cancel((int)$b['id'])) redirect_with('', '채점기에 넘어가 있는 제출이 있습니다. 잠시 뒤에 다시 눌러 주세요.');
    sfpc_log(null, null, $me, 'admin', '재채점 묶음 #' . $b['id'] . ' 취소');
    redirect_with('취소했습니다. 모든 제출을 예전 판정으로 되돌렸습니다.');
  }
  if ($act === 'round_conf') {
    $r = sfpc_round((int)($_POST['rid'] ?? 0)); if (!$r) redirect_with('', '회차를 찾지 못했습니다.');
    $from = str_replace('T', ' ', trim((string)($_POST['from'] ?? ''))); $to = str_replace('T', ' ', trim((string)($_POST['to'] ?? '')));
    if ($from === '' && $to === '') {
      db()->prepare("UPDATE sfpc_rounds SET from_at = '', to_at = '' WHERE id = ?")->execute([$r['id']]);
      db()->prepare("UPDATE sets SET start_at = NULL, end_at = NULL WHERE id = ?")->execute([$r['set_id']]);
      redirect_with($r['title'] . '의 일시를 비웠습니다.');
    }
    if (!sfpc_ts($from) || !sfpc_ts($to) || sfpc_ts($to) <= sfpc_ts($from)) redirect_with('', '시작과 끝을 날짜와 시각으로 넣어 주세요. 끝이 시작보다 뒤여야 합니다.');
    foreach (sfpc_rounds() as $o) {            /* 대회끼리 시간이 겹치면 안 된다 — 한 팀이 두 대회를 동시에 치를 수 없다 */
      $ot = sfpc_round_time($o);
      if ((int)$o['id'] !== (int)$r['id'] && $ot['state'] !== 'unset' && sfpc_ts($from) < $ot['to'] && sfpc_ts($to) > $ot['from']) redirect_with('', '"' . $o['title'] . '"와 시간이 겹칩니다.');
    }
    db()->prepare("UPDATE sfpc_rounds SET from_at = ?, to_at = ? WHERE id = ?")->execute([substr($from, 0, 16), substr($to, 0, 16), $r['id']]);
    /* 묶음에는 기간을 적지 않는다 — 대회 시간 밖의 제출은 set_state() 가 회차의 일시를 보고 막는다 (12/17) */
    db()->prepare("UPDATE sets SET start_at = NULL, end_at = NULL WHERE id = ?")->execute([$r['set_id']]);
    sfpc_log(null, null, $me, 'admin', $r['title'] . ' 일시: ' . substr($from, 0, 16) . ' ~ ' . substr($to, 0, 16));
    redirect_with($r['title'] . '의 일시를 저장했습니다 (' . intdiv(sfpc_ts($to) - sfpc_ts($from), 60) . '분).');
  }
  if ($act === 'feed_key_new') {
    $key = bin2hex(random_bytes(24));
    setting_set('sfpc_feed_key', hash('sha256', $key));
    $_SESSION['sfpc_feed_key_once'] = $key;
    sfpc_log(null, null, $me, 'admin', '스코어보드 연동 비밀 글자열을 새로 만듦');
    redirect_with('비밀 글자열을 새로 만들었습니다. 아래에 한 번만 보입니다.');
  }
  if ($act === 'feed_conf') {
    $url = trim((string)($_POST['board_url'] ?? ''));
    if ($url !== '' && !preg_match('#^https?://[^\s"\'<>]+$#i', $url)) redirect_with('', '스코어보드 주소는 http:// 나 https:// 로 시작해야 합니다.');
    setting_set('sfpc_board_url', substr($url, 0, 200));
    foreach (['practice_open', 'board_open', 'first_solve'] as $k) setting_set('sfpc_' . $k, !empty($_POST[$k]) ? '1' : '0');
    redirect_with('저장했습니다.');
  }
  if ($act === 'board_conf') {
    $m = sfpc_main_round(); $fz = ($_POST['freeze'] ?? 'off') === 'on' ? max(1, min(600, (int)($_POST['freeze_min'] ?? 60))) : 0;
    if ($m) db()->prepare("UPDATE sfpc_rounds SET freeze_min = ? WHERE id = ?")->execute([$fz, $m['id']]);
    redirect_with($fz ? '끝나기 ' . $fz . '분 전부터 얼립니다.' : '얼리지 않습니다.');
  }
  if ($act === 'board_final') {
    $on = sfpc_setting('sfpc_board_final') === '1';
    setting_set('sfpc_board_final', $on ? '0' : '1');
    sfpc_log(null, null, $me, 'admin', $on ? '스코어보드를 다시 얼림' : '스코어보드 최종 결과 공개');
    redirect_with($on ? '다시 얼렸습니다.' : '최종 결과를 공개했습니다. 스코어보드에 모든 제출의 결과가 보입니다.');
  }
  if ($act === 'study_conf') {
    setting_set('sfpc_boss_every', (string)max(1, min(50, (int)($_POST['boss_every'] ?? 10))));
    /* 보스 자리 · 보스별 게임 (12/21) — 숫자와 쉼표, 게임 이름과 쉼표만 남긴다 */
    setting_set('sfpc_boss_at', implode(',', array_filter(array_map('intval', preg_split('/[\s,]+/', (string)($_POST['boss_at'] ?? ''))), fn($x) => $x > 0)));
    setting_set('sfpc_boss_games', implode(',', array_map(fn($x) => preg_replace('/[^a-z]/', '', strtolower($x)), array_filter(preg_split('/[\s,]+/', (string)($_POST['boss_games'] ?? '')), fn($x) => $x !== ''))));
    setting_set('sfpc_mash_sec', (string)max(5, min(60, (int)($_POST['mash_sec'] ?? 20))));
    redirect_with('저장했습니다.');
  }
  /* 연습용 문제 넣기 — 묶음이 비어 있을 때만. 지도 · 수료 · 연타를 시험해 보는 용도다 */
  if ($act === 'study_demo') {
    if (sfpc_study_problems()) redirect_with('', '이미 문제가 담겨 있습니다.');
    $n = sfpc_demo_problems();
    redirect_with('연습용 문제 ' . $n . '개를 만들어 공부하기에 담았습니다. 교육팀 문제가 준비되면 바꿔 주세요.');
  }
  if ($act === 'study_grant' || $act === 'study_revoke') {
    $t = sfpc_team((int)($_POST['id'] ?? 0));
    if (!$t) redirect_with('', '팀을 찾지 못했습니다.');
    if ($act === 'study_grant') { if ($t['study_done_at'] === '') sfpc_study_grant($t, $me); redirect_with('"' . $t['team_name'] . '" 팀을 수료 처리했습니다.'); }
    db()->prepare("UPDATE sfpc_teams SET study_done_at = '' WHERE id = ?")->execute([$t['id']]);
    sfpc_log((int)$t['id'], (int)$t['coach_user_id'], $me, 'study', '공부하기 수료를 취소 (운영진). 참가 자격은 바꾸지 않았습니다 — 필요하면 팀 관리에서 고칩니다.');
    redirect_with('"' . $t['team_name'] . '" 팀의 수료를 취소했습니다. 참가 자격은 그대로이니 필요하면 팀 목록에서 고쳐 주세요.');
  }

  if ($act === 'settings') {
    $from = str_replace('T', ' ', trim((string)($_POST['apply_from'] ?? '')));
    $to   = str_replace('T', ' ', trim((string)($_POST['apply_to'] ?? '')));
    $host = (string)($_POST['host_region'] ?? '');
    $title = sfpc_clean((string)($_POST['title'] ?? ''), 40);
    if ($title === '')                                 redirect_with('', 'SFPC 이름을 입력하세요.');
    if (!sfpc_ts($from) || !sfpc_ts($to))              redirect_with('', '접수 기간을 날짜와 시각으로 입력하세요.');
    if (sfpc_ts($from) >= sfpc_ts($to))                redirect_with('', '접수 마감이 시작보다 뒤여야 합니다.');
    if (!in_array($host, SFPC_REGIONS, true))          redirect_with('', '개최 지역을 고르세요.');
    /* 대회 안내: 양식에는 기본 글이 채워져 나온다. 손대지 않고 저장했으면 비워 둔다 — 그래야 접수 기간 · 일정을 고칠 때 기본 글이 따라 바뀐다 */
    $nl = fn(string $s): string => trim(str_replace("\r\n", "\n", $s));
    $about = $nl(mb_substr((string)($_POST['about'] ?? ''), 0, 20000));
    if ($about === $nl(sfpc_about_default())) $about = '';   /* 예전 양식(기본 글이 채워져 나오던 때)에서 그대로 저장된 것은 비운다 */
    setting_set('sfpc_title', $title);
    setting_set('sfpc_host_region', $host);
    setting_set('sfpc_apply_from', substr($from, 0, 16));
    setting_set('sfpc_apply_to', substr($to, 0, 16));
    $sd = str_replace('T', ' ', trim((string)($_POST['shirt_due'] ?? '')));
    setting_set('sfpc_shirt_due', ($sd !== '' && sfpc_ts($sd)) ? substr($sd, 0, 16) : '');
    if (isset($_POST['kichul_anon_cap'])) setting_set('sfpc_kichul_anon_cap', (string)max(1, min(500, (int)$_POST['kichul_anon_cap'])));
    if (isset($_POST['onsite_due_sent'])) { $od = str_replace('T', ' ', trim((string)($_POST['onsite_due'] ?? '')));
      setting_set('sfpc_onsite_due', ($od !== '' && sfpc_ts($od)) ? substr($od, 0, 16) : ''); }
    setting_set('sfpc_schedule', trim((string)($_POST['schedule'] ?? '')));
    setting_set('sfpc_privacy', trim((string)($_POST['privacy'] ?? '')));
    setting_set('sfpc_mail_guide', trim(str_replace("\r\n", "\n", (string)($_POST['mail_guide'] ?? ''))));
    if (isset($_POST['ask_mailto'])) {   /* 한 줄에 하나 · 올바른 주소만 남긴다 */
      $ok = [];
      foreach (preg_split('/[\s,;]+/', (string)$_POST['ask_mailto']) as $m) if ($m !== '' && filter_var($m, FILTER_VALIDATE_EMAIL) && !preg_match('/[<>]/', $m)) $ok[strtolower($m)] = $m;
      setting_set('sfpc_ask_mailto', implode("\n", array_slice(array_values($ok), 0, 10)));
    }
    if (isset($_POST['chat_url'])) { $cu = trim((string)$_POST['chat_url']); setting_set('sfpc_chat_url', preg_match('#^https://[^\s<>"\']+$#', $cu) ? substr($cu, 0, 200) : ''); }
    setting_set('sfpc_contact', sfpc_clean((string)($_POST['contact'] ?? ''), 100));
    setting_set('sfpc_about', $about);
    foreach (['site', 'menu_on', 'landing_on', 'account_open', 'study_open', 'ready_open', 'contest_open', 'board_open', 'about_open', 'region_open', 'kichul_open', 'kichul_anon', 'dark', 'power', 'paste_kichul', 'paste_study', 'paste_ready', 'paste_contest'] as $k) setting_set('sfpc_' . $k, !empty($_POST[$k]) ? '1' : '0');
    redirect_with('설정을 저장했습니다.');
  }

  /* 서버 알림 (12/27) — 디스코드 웹후크 주소는 DB 가 아니라 자료 폴더의 파일에 두고, 화면에 다시 보여 주지 않는다 */
  if ($act === 'alert_save' || $act === 'alert_test') {
    if (DEMO_MODE) redirect_with('', DEMO_BLOCKED);
    require_once __DIR__ . '/../sfpc_alert.php';
    $c = sfpc_alert_conf();
    if ($act === 'alert_test') {
      if (!sfpc_alert_on($c)) redirect_with('', '디스코드 주소나 받을 메일을 먼저 저장하세요.');
      $r = sfpc_alert_send('🔔 시험 알림입니다. 이 글이 보이면 서버 알림이 제대로 가고 있습니다.', $c);
      $say = fn(string $k, string $name) => $r[$k] === 'off' ? '' : $name . ' ' . ($r[$k] === '' ? '보냄' : '실패(' . $r[$k] . ')');
      $msg = implode(' · ', array_filter([$say('discord', '디스코드'), $say('mail', '메일')]));
      ($r['discord'] === '' || $r['mail'] === '') ? redirect_with('시험 알림: ' . $msg) : redirect_with('', '시험 알림: ' . $msg);
    }
    $u = rtrim(trim((string)($_POST['alert_discord'] ?? '')), '/');
    if (!empty($_POST['alert_discord_del'])) $c['discord'] = '';
    elseif ($u !== '') {
      if (!preg_match(SFPC_ALERT_DISCORD_RE, $u)) redirect_with('', '디스코드 웹후크 주소가 아닙니다. 디스코드의 "웹후크 URL 복사"로 복사한 주소(https://discord.com/api/webhooks/…)를 그대로 붙여 넣으세요.');
      $c['discord'] = $u;
    }
    $ok = [];
    foreach (preg_split('/[\s,;]+/', (string)($_POST['alert_mailto'] ?? '')) as $m) if ($m !== '' && filter_var($m, FILTER_VALIDATE_EMAIL) && !preg_match('/[<>]/', $m)) $ok[strtolower($m)] = $m;
    $c['mailto'] = array_slice(array_values($ok), 0, 5);
    $w = trim((string)($_POST['alert_watch'] ?? ''));
    if ($w !== '' && !preg_match('#^https?://[A-Za-z0-9.-]+(:\d{1,5})?(/[A-Za-z0-9._~/%-]*)?$#', $w)) redirect_with('', '지켜볼 주소는 https://sfpc.kr/sfpc_health.php 처럼 적어 주세요.');
    $c['watch'] = substr($w, 0, 200);
    $c['min'] = max(1, min(30, (int)($_POST['alert_min'] ?? 2)));
    $c['label'] = substr(preg_replace('/[^A-Za-z0-9.:-]/', '', (string)($_SERVER['HTTP_HOST'] ?? '')), 0, 60);
    if (!sfpc_alert_save($c)) redirect_with('', '설정 파일을 쓰지 못했습니다. 자료 폴더의 권한을 확인해 주세요.');
    redirect_with('서버 알림 설정을 저장했습니다.' . (sfpc_alert_on($c) ? ' "시험 알림 보내기"로 실제로 오는지 확인해 주세요.' : ' 디스코드 주소와 메일이 모두 비어 있어 알림은 꺼져 있습니다.'));
  }

  if ($act === 'neis') {
    if (DEMO_MODE) redirect_with('', DEMO_BLOCKED);
    $key = trim((string)($_POST['neis_key'] ?? ''));
    if ($key === '') $key = sfpc_setting('sfpc_neis_key');
    if ($key === '') redirect_with('', '나이스 인증키를 입력하세요.');
    setting_set('sfpc_neis_key', $key);
    [$n, $e] = sfpc_neis_fetch($key);
    if ($e !== '') redirect_with('', $e);
    setting_set('sfpc_schools_at', now());
    redirect_with('학교 ' . number_format($n) . '곳을 받아 넣었습니다.');
  }

  if ($act === 'bundled') {
    $n = sfpc_schools_load_bundled();
    if (!$n) redirect_with('', '함께 넣어 둔 학교 목록 파일을 읽지 못했습니다.');
    setting_set('sfpc_schools_at', now());
    redirect_with('학교 ' . number_format($n) . '곳을 넣었습니다.');
  }

  if ($act === 'csv') {
    if (DEMO_MODE) redirect_with('', DEMO_BLOCKED);
    $f = $_FILES['file'] ?? null;
    $ferr = $f['error'] ?? UPLOAD_ERR_NO_FILE;
    if ($ferr === UPLOAD_ERR_INI_SIZE || $ferr === UPLOAD_ERR_FORM_SIZE)
      redirect_with('', '파일이 서버가 한 번에 받을 수 있는 크기(' . ini_get('upload_max_filesize') . ')를 넘습니다. 중학교 · 고등학교 줄만 남겨 올려 주세요.');
    if (!$f || $ferr !== UPLOAD_ERR_OK) redirect_with('', '파일을 받지 못했습니다.');
    if ($f['size'] > 8 * 1024 * 1024) redirect_with('', '파일은 8MB 까지 올릴 수 있습니다.');
    [$n, $e] = sfpc_school_csv($f['tmp_name']);
    if ($e !== '') redirect_with('', $e);
    setting_set('sfpc_schools_at', now());
    redirect_with('학교 ' . number_format($n) . '곳을 넣었습니다.');
  }

  redirect_with('', '처리할 수 없는 요청입니다.');
}

[$msg, $err] = flash_take();
$state = sfpc_apply_state();

page_head(['title' => 'SFPC', 'root' => '../', 'user' => $me, 'nav' => 'ops']);
sfpc_css('../');
?>
<div class="wrap">
  <div class="phead">
    <h1>운영</h1>
    <span class="sub"><?= h(sfpc_setting('sfpc_title')) ?> ·
      접수 <?= ['before' => '시작 전', 'open' => '진행 중', 'closed' => '마감'][$state] ?> (<?= h(sfpc_period_text()) ?>)</span>
    <span class="grow"></span>
    <a class="btn sm" href="../sfpc.php">접수 화면 보기</a>
  </div>
  <?= ops_tabs('sfpc') ?>
  <div class="sfpc-subtabs">
    <?php foreach (SFPC_TABS as $k => $label): ?>
      <a class="<?= $tab === $k ? 'on' : '' ?>" href="?tab=<?= h($k) ?>"><?= h($label) ?></a>
    <?php endforeach; ?>
    <a href="../sfpc_ask.php">문의함<?= sfpc_qna_dot($me) ?></a>
    <a href="sfpc_monitor.php">서버 모니터링</a>
  </div>

  <?php if ($msg): ?><div class="note ok"><?= h($msg) ?></div><?php endif; ?>
  <?php if ($err): ?><div class="note err"><?= h($err) ?></div><?php endif; ?>

<?php if ($tab === 'summary'):
  /* ── 접수 현황 ── */
  $rows = all("SELECT t.region, t.category, t.track, t.kind, t.onsite, t.school_manual,
                      (SELECT COUNT(*) FROM sfpc_members m WHERE m.team_id = t.id) AS n
               FROM sfpc_teams t WHERE t.contest = ? AND t.status = 'submitted'", [SFPC_CONTEST]);
  $tot = ['teams' => 0, 'people' => 0, 'participant' => 0, 'observer' => 0, 'onsite_t' => 0, 'onsite_p' => 0, 'manual' => 0];
  $grid = [];   /* [지역][구분] = [팀, 명] */
  /* 정식 · 시범(학생) · 교사 묶음별 [팀, 명]. mid 는 시범 가운데 중학교 — 공부하기를 수료하면 정식으로 넘어간다. */
  $split = ['official' => [0, 0], 'demo' => [0, 0], 'mid' => [0, 0], 'teacher' => [0, 0]];
  foreach ($rows as $r) {
    $sk = $r['kind'] === 'teacher' ? 'teacher' : ($r['track'] === 'participant' ? 'official' : 'demo');
    $split[$sk][0]++; $split[$sk][1] += (int)$r['n'];
    if ($sk === 'demo' && $r['category'] === 'middle') { $split['mid'][0]++; $split['mid'][1] += (int)$r['n']; }
    $tot['teams']++; $tot['people'] += (int)$r['n']; $tot[$r['track']]++;
    if ((int)$r['onsite']) { $tot['onsite_t']++; $tot['onsite_p'] += (int)$r['n']; }
    if ((int)$r['school_manual'] && $r['category'] !== 'preteacher') $tot['manual']++;
    $g = &$grid[$r['region']][$r['category']];
    $g = [($g[0] ?? 0) + 1, ($g[1] ?? 0) + (int)$r['n']];
    unset($g);
  }
  $coaches = (int)col("SELECT COUNT(DISTINCT coach_user_id) FROM sfpc_teams WHERE contest = ? AND status = 'submitted'", [SFPC_CONTEST]);
  /* 백업 상태 — 마지막 백업이 언제였고 잘 됐는지. 하루 반 넘게 없으면 경고로 바꾼다. */
  require_once __DIR__ . '/../sfpc_backup.php';
  $lb = sfpc_backup_last();
  $lbOld = !$lb || !$lb['ok'] || strtotime((string)$lb['at']) < time() - 36 * 3600;
  $lbMailBad = $lb && !in_array($lb['mail'], ['sent', ''], true);
  $shirts = [];
  foreach (all("SELECT m.shirt, COUNT(*) AS n FROM sfpc_members m JOIN sfpc_teams t ON t.id = m.team_id
                WHERE t.contest = ? AND t.status = 'submitted' AND t.onsite = 1 GROUP BY m.shirt", [SFPC_CONTEST]) as $r) {
    $shirts[$r['shirt']] = (int)$r['n'];
  }
  $host = sfpc_setting('sfpc_host_region');
  $cell = fn(?array $g) => $g ? $g[0] . '팀 <span class="muted">' . $g[1] . '명</span>' : '';
?>
  <div class="note <?= $lbOld ? 'warn' : 'info' ?>" id="backupState" style="margin-bottom:14px">
    <?php if (!$lb): ?>
      <b>백업 기록이 없습니다.</b> 서버 터미널에서 <code>sudo -u www-data php sfpc-cli.php backup</code> 으로 한 번 돌려 보세요. (매일 새벽 4시에 저절로 돕니다)
    <?php elseif (!$lb['ok']): ?>
      <b>마지막 백업이 실패했습니다</b> (<?= h($lb['at']) ?>) — <?= h($lb['err']) ?>
    <?php else: ?>
      <b>마지막 백업</b> <?= h(substr($lb['at'], 0, 16)) ?> · <?= h($lb['info']) ?> · <?= number_format($lb['size'] / 1024) ?>KB
      · <?= h(SFPC_BACKUP_MAIL_NAME[$lb['mail']] ?? ('메일 실패: ' . $lb['mail'])) ?>
      <?= $lbOld ? ' · <b>하루 넘게 새 백업이 없습니다</b>' : '' ?>
    <?php endif; ?>
  </div>

  <div class="statgrid">
    <div class="stat"><div class="k">접수 팀</div><div class="v"><?= $tot['teams'] ?></div><div class="s">지도교사 <?= $coaches ?>명</div></div>
    <div class="stat"><div class="k">참가 인원</div><div class="v"><?= $tot['people'] ?></div><div class="s">팀원 기준</div></div>
    <div class="stat"><div class="k">정식참가자</div><div class="v"><?= $split['official'][1] ?></div><div class="s"><?= $split['official'][0] ?>팀 · 아래 표에 구분별 인원</div></div>
    <?php $hostOnline = (int)col("SELECT COUNT(*) FROM sfpc_teams WHERE contest = ? AND status = 'submitted' AND kind = 'student' AND region = ? AND onsite = 0", [SFPC_CONTEST, $host]); ?>
    <div class="stat"><div class="k"><?= h($host) ?> 오프라인 참가</div><div class="v"><?= $tot['onsite_p'] ?></div><div class="s"><?= $tot['onsite_t'] ?>팀 · <?= h($host) ?> 학생 팀 중 온라인 <?= $hostOnline ?>팀</div></div>
  </div>
  <div class="scrollx" style="display:inline-block; max-width:100%; margin-top:14px"><table class="sfpc-grid sfpc-split" id="split" style="min-width:0">
    <thead><tr><th>구분</th><th>팀</th><th>인원</th></tr></thead>
    <tbody>
      <tr><td>정식참가자</td><td><?= $split['official'][0] ?></td><td><b><?= $split['official'][1] ?></b></td></tr>
      <tr><td>시범참가자 (학생)
        <?php if ($split['mid'][0]): ?><br><span class="small muted">이 중 중학교 <?= $split['mid'][0] ?>팀 <?= $split['mid'][1] ?>명은 공부하기를 수료하면 정식참가자가 됩니다</span><?php endif; ?></td>
        <td><?= $split['demo'][0] ?></td><td><b><?= $split['demo'][1] ?></b></td></tr>
      <tr><td>교사 · 예비교사</td><td><?= $split['teacher'][0] ?></td><td><b><?= $split['teacher'][1] ?></b></td></tr>
      <tr class="sum"><td>합계</td><td><?= $tot['teams'] ?></td><td><?= $tot['people'] ?></td></tr>
    </tbody>
  </table></div>
  <?php if ($tot['manual']): ?>
    <p class="small" style="margin:10px 0 0">학교를 직접 입력한 팀이 <b><?= $tot['manual'] ?></b>곳 있습니다.
      <a href="?tab=teams&flag=manual">확인하기</a></p>
  <?php endif; ?>

  <?php
  /* ── 날짜별 접수와 그날의 움직임 — 운영지원팀이 날마다 새로 들어온 팀 · 수정 · 취소를 한눈에 본다. 읽기만 한다.
        변경 기록(sfpc_log)에서 센다: create 새 접수 · edit 지도교사 수정 · admin 운영진 수정 · cancel 취소 · restore 다시 접수 */
  $ACT = ['create' => '새 접수', 'edit' => '수정', 'admin' => '운영진 수정', 'cancel' => '취소', 'restore' => '다시 접수'];
  $today = date('Y-m-d'); $yday = date('Y-m-d', time() - 86400);
  $dsel  = (string)($_GET['day'] ?? '');
  if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $dsel)) $dsel = '';
  $byDay = [];
  foreach (all("SELECT substr(created_at, 1, 10) AS d, action, COUNT(*) AS n, COUNT(DISTINCT team_id) AS teams FROM sfpc_log
                WHERE contest = ? AND team_id IS NOT NULL AND action IN ('create','edit','admin','cancel','restore')
                GROUP BY d, action", [SFPC_CONTEST]) as $r) $byDay[$r['d']][$r['action']] = [(int)$r['n'], (int)$r['teams']];
  $days = [];
  for ($i = 0; $i < 14; $i++) $days[] = date('Y-m-d', time() - 86400 * $i);
  if ($dsel !== '' && !in_array($dsel, $days, true)) $days[] = $dsel;
  $cumAt = fn(string $d) => (int)col("SELECT COUNT(*) FROM sfpc_teams WHERE contest = ? AND status = 'submitted' AND substr(created_at, 1, 10) <= ?", [SFPC_CONTEST, $d]);
  $wd = ['일', '월', '화', '수', '목', '금', '토'];
  /* 아래 목록: 날짜를 골랐으면 그날 것 모두, 아니면 가장 최근 40건 */
  $mvArgs = [SFPC_CONTEST]; $mvWhere = '';
  if ($dsel !== '') { $mvWhere = " AND substr(l.created_at, 1, 10) = ?"; $mvArgs[] = $dsel; }
  $moves = all("SELECT l.id, l.team_id, l.action, l.detail, l.actor_name, l.by_admin, l.created_at,
                       t.team_name, t.region, t.category, t.school_name, t.status, c.name AS coach_name
                FROM sfpc_log l JOIN sfpc_teams t ON t.id = l.team_id LEFT JOIN sfpc_coaches c ON c.user_id = t.coach_user_id
                WHERE l.contest = ? AND l.action IN ('create','edit','admin','cancel','restore')" . $mvWhere . "
                ORDER BY l.id DESC" . ($dsel === '' ? " LIMIT 40" : ""), $mvArgs);
  $n1 = fn(string $d, string $a) => $byDay[$d][$a][0] ?? 0;
  ?>
  <?php require_once __DIR__ . '/../sfpc_trend.inc.php'; $trend = sfpc_trend_svg(); if ($trend !== ''): ?>
  <div class="sec" id="trend">
    <h2>접수 추이</h2>
    <p class="desc">접수 첫날부터 오늘까지, 그날까지 접수된 팀 수와 참가 인원(팀원 수)입니다. 취소한 팀은 빼고, 인원은 지금 팀원 수로 셉니다. <b>운영진에게만 보입니다.</b>
      <button type="button" class="btn sm" id="sfpcTrendDl" style="margin-left:6px">그림으로 내려받기</button></p>
    <div class="scrollx sfpc-trend" style="border:1px solid var(--line, #e4e2ee); border-radius:10px; background:#fff"><?= $trend ?></div>
  </div>
  <script>
  (function () {
    var b = document.getElementById('sfpcTrendDl'), s = document.getElementById('sfpcTrend');
    if (!b || !s) return;
    b.addEventListener('click', function () {
      var w = s.viewBox.baseVal.width, h = s.viewBox.baseVal.height, k = 2;
      var src = new XMLSerializer().serializeToString(s), img = new Image();
      var name = 'SFPC-접수추이-' + new Date().toLocaleDateString('sv') + '.png';
      img.onload = function () {
        var c = document.createElement('canvas'); c.width = w * k; c.height = h * k;
        var g = c.getContext('2d'); g.fillStyle = '#fff'; g.fillRect(0, 0, c.width, c.height); g.drawImage(img, 0, 0, c.width, c.height);
        c.toBlob(function (bl) { var a = document.createElement('a'); a.href = URL.createObjectURL(bl); a.download = name; document.body.appendChild(a); a.click(); a.remove(); setTimeout(function () { URL.revokeObjectURL(a.href); }, 2000); }, 'image/png');
      };
      img.src = 'data:image/svg+xml;charset=utf-8,' + encodeURIComponent(src);
    });
  })();
  </script>
  <?php endif; ?>

  <div class="sec" id="daily">
    <h2>날짜별 접수</h2>
    <p class="desc">오늘 새로 들어온 팀 <b><?= $n1($today, 'create') ?></b> · 수정 <b><?= $n1($today, 'edit') + $n1($today, 'admin') ?></b>건 · 취소 <b><?= $n1($today, 'cancel') ?></b>
      <span class="muted">(어제 새 팀 <?= $n1($yday, 'create') ?> · 수정 <?= $n1($yday, 'edit') + $n1($yday, 'admin') ?>건 · 취소 <?= $n1($yday, 'cancel') ?>)</span>.
      날짜를 누르면 그날의 움직임만 아래에 나옵니다. 최근 14일을 보여 줍니다.</p>
    <div class="scrollx" style="display:inline-block; max-width:100%"><table class="sfpc-grid sfpc-daily" style="min-width:0">
      <thead><tr><th>날짜</th><th>새 접수</th><th>수정</th><th>취소</th><th>다시 접수</th><th>그날까지 접수 팀</th><th></th></tr></thead>
      <tbody>
      <?php foreach ($days as $d):
        $c = $n1($d, 'create'); $e = $n1($d, 'edit') + $n1($d, 'admin'); $x = $n1($d, 'cancel'); $re = $n1($d, 'restore');
        if (!$c && !$e && !$x && !$re && $d !== $today && $d !== $yday && $d !== $dsel) continue;   /* 아무 일 없던 날은 줄이지만 오늘 · 어제는 늘 보인다 */ ?>
        <tr class="<?= $d === $dsel ? 'host' : '' ?>">
          <td><a href="?tab=summary&amp;day=<?= h($d) ?>#daily"><?= h(substr($d, 5)) ?>(<?= $wd[(int)date('w', strtotime($d))] ?>)</a><?= $d === $today ? ' <span class="sfpc-flag">오늘</span>' : ($d === $yday ? ' <span class="sfpc-flag" style="opacity:.7">어제</span>' : '') ?></td>
          <td class="<?= $c ? '' : 'z' ?>"><?= $c ? '<b>' . $c . '</b>팀' : '·' ?></td>
          <td class="<?= $e ? '' : 'z' ?>"><?= $e ? $e . '건' : '·' ?></td>
          <td class="<?= $x ? '' : 'z' ?>"><?= $x ? $x . '팀' : '·' ?></td>
          <td class="<?= $re ? '' : 'z' ?>"><?= $re ? $re . '팀' : '·' ?></td>
          <td><?= $cumAt($d) ?>팀</td>
          <td><?php if ($c): ?><a class="btn sm" href="?tab=teams&amp;status=all&amp;day=<?= h($d) ?>">그날 접수한 팀</a><?php endif; ?></td>
        </tr>
      <?php endforeach; ?>
      </tbody>
    </table></div>

    <h3 style="margin:22px 0 8px; font-size:15px"><?= $dsel !== '' ? h(substr($dsel, 5)) . ' 의 움직임 ' . count($moves) . '건' : '최근 움직임' ?>
      <?php if ($dsel !== ''): ?><a class="btn sm" href="?tab=summary#daily" style="margin-left:8px">최근 것 보기</a><?php endif; ?></h3>
    <?php if (!$moves): ?>
      <div class="empty" style="padding:24px 20px"><?= $dsel !== '' ? '이날은 접수 · 수정 · 취소가 없습니다.' : '아직 접수된 팀이 없습니다.' ?></div>
    <?php else: ?>
      <div class="scrollx" style="border:0"><table class="list sfpc-moves">
        <thead><tr><th>때</th><th>무엇</th><th>팀</th><th>지역 · 구분 · 학교</th><th>지도교사</th><th>내용</th></tr></thead>
        <tbody>
        <?php foreach ($moves as $m): $isToday = substr((string)$m['created_at'], 0, 10) === $today; ?>
          <tr>
            <td class="num small" style="white-space:nowrap"><?= h(substr((string)$m['created_at'], 5, 11)) ?><?= $isToday ? ' <span class="sfpc-flag">오늘</span>' : '' ?></td>
            <td style="white-space:nowrap"><span class="sfpc-flag mv-<?= h($m['action']) ?>"><?= h($ACT[$m['action']] ?? $m['action']) ?></span></td>
            <td><a href="?tab=teams&amp;status=all&amp;q=<?= rawurlencode((string)$m['team_name']) ?>"><b><?= h((string)$m['team_name']) ?></b></a>
              <?php if ($m['status'] !== 'submitted'): ?><span class="small muted">(지금 <?= h(SFPC_STATUS_NAME[$m['status']] ?? $m['status']) ?>)</span><?php endif; ?></td>
            <td class="small"><?= h($m['region'] . ' · ' . (SFPC_CATS[$m['category']]['label'] ?? '') . ' · ' . $m['school_name']) ?></td>
            <td class="small"><?= h((string)$m['coach_name']) ?></td>
            <td class="small muted"><?= $m['action'] === 'create' ? '' : nl2br(h(mb_strimwidth((string)$m['detail'], 0, 160, '…'))) ?><?= (int)$m['by_admin'] && $m['action'] !== 'admin' ? ' <span class="sfpc-flag">운영진 ' . h((string)$m['actor_name']) . '</span>' : '' ?></td>
          </tr>
        <?php endforeach; ?>
        </tbody>
      </table></div>
      <?php if ($dsel === ''): ?><p class="small muted" style="margin:8px 0 0">가장 최근 40건입니다. 그 앞의 것은 날짜를 누르거나 <a href="?tab=log">변경 기록</a>에서 봅니다.</p><?php endif; ?>
    <?php endif; ?>
  </div>

  <div class="sec">
    <h2>지역 · 참가 구분별</h2>
    <p class="desc">취소 · 반려한 팀은 빼고 셉니다.</p>
    <div class="scrollx"><table class="sfpc-grid">
      <thead><tr><th>지역</th>
        <?php foreach (SFPC_CATS as $c): ?><th><?= h($c['label']) ?></th><?php endforeach; ?><th>합계</th></tr></thead>
      <tbody>
      <?php $colSum = []; foreach (SFPC_REGIONS as $r):
        $rowSum = [0, 0]; ?>
        <tr class="<?= $r === $host ? 'host' : '' ?>">
          <td><?= h($r) ?><?= $r === $host ? ' <span class="sfpc-flag">개최지</span>' : '' ?></td>
          <?php foreach (SFPC_CATS as $k => $c): $g = $grid[$r][$k] ?? null;
            if ($g) { $rowSum = [$rowSum[0] + $g[0], $rowSum[1] + $g[1]];
                      $colSum[$k] = [($colSum[$k][0] ?? 0) + $g[0], ($colSum[$k][1] ?? 0) + $g[1]]; } ?>
            <td class="<?= $g ? '' : 'z' ?>"><?= $g ? $cell($g) : '·' ?></td>
          <?php endforeach; ?>
          <td class="<?= $rowSum[0] ? '' : 'z' ?>"><?= $rowSum[0] ? $cell($rowSum) : '·' ?></td>
        </tr>
      <?php endforeach; ?>
        <tr class="sum"><td>합계</td>
          <?php foreach (SFPC_CATS as $k => $c): ?><td><?= isset($colSum[$k]) ? $cell($colSum[$k]) : '·' ?></td><?php endforeach; ?>
          <td><?= $cell([$tot['teams'], $tot['people']]) ?></td></tr>
      </tbody>
    </table></div>
  </div>

  <div class="sec">
    <h2><?= h($host) ?> 오프라인 참가 — 상의 사이즈</h2>
    <p class="desc">현장 참가를 고른 <?= h($host) ?> 학생 팀의 팀원 기준입니다. 지도교사와 온라인 팀은 들어 있지 않습니다.
      <?php $sd = sfpc_setting('sfpc_shirt_due'); ?><?= $sd !== '' ? '티셔츠 조사 마감: <b>' . h($sd) . '</b>' . (sfpc_shirt_closed() ? ' (마감됨 — 이 뒤에 오프라인으로 바꾼 팀은 변경 기록에 표시됩니다)' : '') : '티셔츠 조사 마감일은 설정 탭에서 정합니다.' ?></p>
    <?php if (!$tot['onsite_p']): ?>
      <div class="empty" style="padding:28px 20px">아직 오프라인 참가 팀이 없습니다.</div>
    <?php else: ?>
      <div class="scrollx" style="display:inline-block"><table class="sfpc-grid" style="min-width:0">
        <thead><tr><th>사이즈</th><?php foreach (SFPC_SHIRTS as $s): ?><th><?= h($s) ?></th><?php endforeach; ?><th>합계</th></tr></thead>
        <tbody><tr><td>인원</td>
          <?php foreach (SFPC_SHIRTS as $s): ?><td class="<?= isset($shirts[$s]) ? '' : 'z' ?>"><?= $shirts[$s] ?? '·' ?></td><?php endforeach; ?>
          <td><b><?= $tot['onsite_p'] ?></b></td></tr></tbody>
      </table></div>
    <?php endif; ?>
  </div>

<?php elseif ($tab === 'teams'):
  /* ── 팀 목록 ── */
  [$f, $where, $args] = sfpc_admin_filter();
  $teams = sfpc_admin_teams($where, $args);
  $qs = http_build_query(array_filter(['tab' => 'teams'] + $f, fn($v) => $v !== ''));
  $logs = [];
  foreach (all("SELECT * FROM sfpc_log WHERE contest = ? AND team_id IS NOT NULL ORDER BY id DESC", [SFPC_CONTEST]) as $l) {
    $logs[(int)$l['team_id']][] = $l;
  }
?>
  <form class="searchbar" method="get">
    <input type="hidden" name="tab" value="teams">
    <select name="status" aria-label="상태">
      <option value="all"<?= $f['status'] === 'all' ? ' selected' : '' ?>>모든 상태</option>
      <?php foreach (SFPC_STATUS_NAME as $k => $v): ?><option value="<?= h($k) ?>"<?= $f['status'] === $k ? ' selected' : '' ?>><?= h($v) ?></option><?php endforeach; ?>
    </select>
    <select name="region" aria-label="지역">
      <option value="">모든 지역</option>
      <?php foreach (SFPC_REGIONS as $r): ?><option<?= $f['region'] === $r ? ' selected' : '' ?>><?= h($r) ?></option><?php endforeach; ?>
    </select>
    <select name="category" aria-label="참가 구분">
      <option value="">모든 참가 구분</option>
      <?php foreach (SFPC_CATS as $k => $c): ?><option value="<?= h($k) ?>"<?= $f['category'] === $k ? ' selected' : '' ?>><?= h($c['label']) ?></option><?php endforeach; ?>
    </select>
    <select name="flag" aria-label="조건">
      <option value="">조건 없음</option>
      <option value="participant"<?= $f['flag'] === 'participant' ? ' selected' : '' ?>>정식참가자</option>
      <option value="observer"<?= $f['flag'] === 'observer' ? ' selected' : '' ?>>시범참가자</option>
      <option value="onsite"<?= $f['flag'] === 'onsite' ? ' selected' : '' ?>>오프라인 참가</option>
      <option value="manual"<?= $f['flag'] === 'manual' ? ' selected' : '' ?>>학교 직접 입력</option>
    </select>
    <input type="date" name="day" value="<?= h($f['day']) ?>" aria-label="접수한 날" title="접수한 날로 거르기" style="max-width:160px">
    <input type="text" name="q" value="<?= h($f['q']) ?>" placeholder="팀명 · 학교 · 이름">
    <button class="btn" type="submit">찾기</button>
    <span style="flex:1"></span>
    <a class="btn" href="?<?= h($qs) ?>&export=teams" title="지금 조건에 맞는 팀을 한 줄에 한 팀씩">팀 명단 내려받기</a>
    <a class="btn" href="?<?= h($qs) ?>&export=members" title="지금 조건에 맞는 팀의 팀원을 한 줄에 한 명씩">팀원 명단 내려받기</a>
  </form>

  <?php if (!$teams): ?>
    <div class="empty">조건에 맞는 팀이 없습니다.</div>
  <?php else: ?>
    <p class="small muted" style="margin:0 0 10px"><?= count($teams) ?>팀 · <?= array_sum(array_map(fn($t) => count($t['members']), $teams)) ?>명</p>
    <div class="scrollx" style="border:0"><table class="list">
      <thead><tr><th>접수번호</th><th>팀명 · 팀원</th><th>지역 · 학교</th><th>구분</th><th>지도교사</th><th>상태</th><th></th></tr></thead>
      <tbody>
      <?php foreach ($teams as $t): ?>
        <tr>
          <td class="num"><?= h(sfpc_team_no($t)) ?><div class="small muted" style="font-family:var(--sans); font-weight:400"><?= h(substr((string)$t['created_at'], 5, 11)) ?></div></td>
          <td><b><?= h($t['team_name']) ?></b>
            <div class="sfpc-mem"><?= h(implode(', ', array_map(fn($m) => $m['name'] . ($m['grade'] ? ' ' . $m['grade'] : '') . ((int)$t['onsite'] && $m['shirt'] !== '' ? ' ' . $m['shirt'] : ''), $t['members']))) ?></div></td>
          <td><?= h($t['region']) ?> · <?= h($t['school_name']) ?>
            <?php if ((int)$t['school_manual'] && $t['category'] !== 'preteacher'): ?><span class="sfpc-flag" title="학교 목록에서 고르지 않고 직접 입력했습니다">직접 입력</span><?php endif; ?>
            <?php if ((int)$t['onsite']): ?><span class="sfpc-flag" style="background:var(--b100); color:var(--b700)">오프라인</span><?php endif; ?></td>
          <td class="small"><?= h(SFPC_CATS[$t['category']]['label'] ?? '') ?><div class="muted"><?= h(SFPC_TRACK_NAME[$t['track']] ?? '') ?></div></td>
          <td class="small"><?= h((string)$t['coach_name']) ?> <span class="muted">(<?= h((string)$t['coach_login']) ?>)</span><div class="muted"><?= h((string)$t['coach_phone']) ?></div></td>
          <td><?= sfpc_status_badge($t) ?><?php if ($t['admin_memo'] !== ''): ?><div class="small muted" style="max-width:160px"><?= h($t['admin_memo']) ?></div><?php endif; ?></td>
          <td class="right">
            <details class="panel" style="margin:0; text-align:left; min-width:92px">
              <summary style="padding:6px 11px; font-size:13px">관리</summary>
              <form class="panel-b" method="post" style="min-width:230px">
                <?= sfpc_csrf_field() ?><input type="hidden" name="act" value="team"><input type="hidden" name="id" value="<?= (int)$t['id'] ?>">
                <div class="field"><label>참가 자격</label><select name="track">
                  <?php foreach (SFPC_TRACK_NAME as $k => $v): ?><option value="<?= h($k) ?>"<?= $t['track'] === $k ? ' selected' : '' ?>><?= h($v) ?></option><?php endforeach; ?></select></div>
                <div class="field"><label>상태</label><select name="status">
                  <?php foreach (SFPC_STATUS_NAME as $k => $v): ?><option value="<?= h($k) ?>"<?= $t['status'] === $k ? ' selected' : '' ?>><?= h($v) ?></option><?php endforeach; ?></select></div>
                <div class="field"><label>메모 <span class="hint">반려하면 지도교사에게 보입니다</span></label>
                  <input type="text" name="memo" maxlength="200" value="<?= h($t['admin_memo']) ?>"></div>
                <div class="btnrow"><button class="btn sm primary" type="submit">저장</button>
                  <a class="btn sm" href="../sfpc_team.php?id=<?= (int)$t['id'] ?>">신청 내용 고치기</a>
                  <a class="btn sm" href="?tab=coaches&q=<?= rawurlencode((string)$t['coach_login']) ?>">지도교사</a></div>
                <div class="sfpc-acc" style="margin-top:12px">
                  <div class="sfpc-acc-h"><span class="lab">팀 계정</span> <code class="id"><?= h(sfpc_account_id($t)) ?></code>
                    <?php if (($t['account_pw_at'] ?? '') !== ''): ?><span class="st ok">비밀번호 정함 · <?= h(substr((string)$t['account_pw_at'], 5, 11)) ?></span>
                      <?php if (($pwNow = sfpc_pw_show($t)) !== ''): ?><code class="pw" data-pw="<?= h($pwNow) ?>" style="margin-left:6px">••••••••</code>
                        <button type="button" class="btn sm" onclick="var c=this.previousElementSibling; var on=c.textContent!==c.dataset.pw; c.textContent=on?c.dataset.pw:'••••••••'; this.textContent=on?'가리기':'보기';">보기</button>
                      <?php else: ?><span class="small muted">(볼 수 없는 비밀번호)</span><?php endif; ?>
                    <?php else: ?><span class="st no">비밀번호 없음</span><?php endif; ?></div>
                  <a class="btn sm" href="../sfpc_me.php?team=<?= (int)$t['id'] ?>" target="_blank" rel="noopener" style="margin-top:8px">팀 화면 보기</a>
                  <?php if (sfpc_account_stale($t)): ?>
                    <p class="small" style="margin:8px 0 0; color:#B45309">참가 구분이 바뀌어 계정 이름이 맞지 않습니다. 지금 구분으로는 <code><?= h(sfpc_account_want($t)) ?></code> 입니다.</p>
                    <button class="btn sm" name="act" value="team_reissue" style="margin-top:6px"
                            onclick="return confirm('계정 이름을 <?= h(sfpc_account_want($t)) ?> 로 바꿀까요?\n비밀번호 · 캐릭터 · 기록은 그대로이고, 이전 이름으로는 로그인할 수 없게 됩니다.')">계정 다시 발급</button>
                  <?php endif; ?>
                  <?php if ($t['status'] === 'submitted'): ?>
                    <button class="btn sm" name="act" value="team_pw" style="margin-top:8px"
                            onclick="return confirm('이 팀 계정의 비밀번호를 무작위로 새로 만들까요?\n지금 쓰는 비밀번호는 더 쓸 수 없게 됩니다.')">비밀번호 새로 만들기</button>
                  <?php endif; ?>
                </div>
                <?php $tl = $logs[(int)$t['id']] ?? []; if ($tl): ?>
                  <div class="sfpc-hist">
                    <b>변경 기록 <?= count($tl) ?>건</b>
                    <?php foreach ($tl as $l): ?>
                      <div class="h"><span class="when"><?= h(substr((string)$l['created_at'], 5, 11)) ?></span>
                        <span class="who<?= (int)$l['by_admin'] ? ' adm' : '' ?>"><?= h($l['actor_name']) ?><?= (int)$l['by_admin'] ? ' (운영진)' : '' ?></span>
                        <span class="act"><?= h(SFPC_LOG_NAME[$l['action']] ?? $l['action']) ?></span>
                        <div class="d"><?= nl2br(h($l['detail'])) ?></div></div>
                    <?php endforeach; ?>
                  </div>
                <?php endif; ?>
              </form>
            </details>
          </td>
        </tr>
      <?php endforeach; ?>
      </tbody>
    </table></div>
  <?php endif; ?>

<?php elseif ($tab === 'accounts'):
  /* ── 팀 계정 ── */
  $af = (string)($_GET['f'] ?? ''); if (!isset(SFPC_ACC_FILTER[$af])) $af = '';
  [$accs, $at] = sfpc_admin_accounts($af);
  $accOpen = sfpc_account_open();
  $agoTxt = function (string $at): string {
    $s = max(0, time() - strtotime($at));
    return $s < 60 ? '방금' : ($s < 3600 ? intdiv($s, 60) . '분 전' : ($s < 86400 ? intdiv($s, 3600) . '시간 전' : intdiv($s, 86400) . '일 전'));
  };
?>
  <?php if (!$accOpen): ?>
    <div class="note info">아직 팀 계정을 나눠 주기 전입니다 (설정의 "팀 계정 나눠 주기"가 꺼져 있음). 나눠 준 뒤부터 이 화면에 비밀번호와 로그인 여부가 채워집니다.</div>
  <?php endif; ?>
  <?php /* 팀 계정 비밀번호 안내 메일 (12/20) */
    require_once dirname(__DIR__) . '/sfpc_mail.php';
    $pwT = sfpc_pwneed_targets(); $pwDue = array_values(array_filter($pwT, fn($c) => $c['due']));
    $pwNeed = array_values(array_filter($pwT, fn($c) => $c['teams'])); $pwDone = array_values(array_filter($pwT, fn($c) => !$c['teams']));
    if ($accOpen && $pwT): [$pwSub, $pwBody] = sfpc_pwneed_text($pwNeed[0] ?? $pwT[0]); ?>
  <div class="card pad" id="pwneedMail" style="margin-bottom:14px">
    <h3 style="margin:0 0 6px">팀 계정 안내 메일</h3>
    <p class="small muted" style="margin:0 0 10px">팀을 접수한 지도교사 <b><?= count($pwT) ?>명</b> 모두에게 보냅니다 (비밀번호를 안 정한 팀이 있는 사람 <?= count($pwNeed) ?>명 · <?= array_sum(array_map(fn($c) => count($c['teams']), $pwT)) ?>팀, 다 정한 사람 <?= count($pwDone) ?>명).
      지금 보낼 차례인 사람은 <b><?= count($pwDue) ?>명</b>입니다. 같은 주소로는 <?= SFPC_PWNEED_GAP_DAYS ?>일 안에 다시 보내지 않고, 한 번 누르면 <?= SFPC_PWNEED_BATCH ?>명까지 보냅니다.
      오늘 더 보낼 수 있는 메일: <?= sfpc_mail_on() ? sfpc_mail_left() . '통' : '메일 설정 없음' ?></p>
    <details style="margin-bottom:10px"><summary>받는 사람과 보낼 글 보기</summary>
      <div class="scrollx" style="border:0; margin-top:8px"><table class="list">
        <thead><tr><th>지도교사</th><th>이메일</th><th>비밀번호를 안 정한 팀</th><th>마지막으로 보낸 때</th><th>이번에</th></tr></thead><tbody>
        <?php foreach ($pwT as $c): ?>
          <tr><td><?= h($c['name']) ?></td><td><?= h($c['email']) ?></td><td><?= $c['teams'] ? h(implode(', ', $c['teams'])) : '<span class="muted">모두 정함 (' . (int)$c['n'] . '팀)</span>' ?></td>
            <td class="small"><?= $c['sent_at'] !== '' ? h(substr($c['sent_at'], 5, 11)) : '–' ?></td>
            <td class="small"><?= $c['bad'] ? '<b style="color:#B3261E">보내지 못함 — 주소 확인</b>' . ($c['due'] ? ' (다시 시도)' : '') : ($c['due'] ? '보냄' : '건너뜀 (최근에 보냄)') ?></td></tr>
        <?php endforeach; ?>
        </tbody></table></div>
      <p class="small muted" style="margin:10px 0 4px">제목: <b><?= h($pwSub) ?></b> · 아래는 예시입니다 (이름과 팀 목록만 사람마다 다릅니다).</p>
      <?php if ($pwNeed): ?><p class="small" style="margin:8px 0 4px"><b>① 비밀번호를 안 정한 팀이 있는 사람</b></p>
      <pre class="pwneed-pre" style="white-space:pre-wrap; font:inherit; font-size:14px; line-height:1.6; margin:0; padding:12px 14px; border:1px solid #D8D4F0; border-radius:10px; background:#FAFAFE"><?= h($pwBody) ?></pre><?php endif; ?>
      <?php if ($pwDone): ?><p class="small" style="margin:10px 0 4px"><b>② 비밀번호를 다 정한 사람</b></p>
      <pre class="pwneed-pre" style="white-space:pre-wrap; font:inherit; font-size:14px; line-height:1.6; margin:0; padding:12px 14px; border:1px solid #D8D4F0; border-radius:10px; background:#FAFAFE"><?= h(sfpc_pwneed_text($pwDone[0])[1]) ?></pre><?php endif; ?>
    </details>
    <form method="post" onsubmit="return confirm('지도교사 <?= min(count($pwDue), SFPC_PWNEED_BATCH) ?>명에게 안내 메일을 보냅니다. 보낼까요?')">
      <?= sfpc_csrf_field() ?><input type="hidden" name="act" value="pwneed_mail">
      <button class="btn primary" type="submit"<?= $pwDue && sfpc_mail_on() ? '' : ' disabled' ?>>안내 메일 보내기 (<?= min(count($pwDue), SFPC_PWNEED_BATCH) ?>명)</button>
    </form>
  </div>
  <?php endif; ?>
  <?php /* 팀 계정 비밀번호 보관 (12/22) */
    $pwKept = (int)col("SELECT COUNT(*) FROM sfpc_teams WHERE contest = ? AND account_pw_enc <> ''", [SFPC_CONTEST]);
    $pwNone = (int)col("SELECT COUNT(*) FROM sfpc_teams WHERE contest = ? AND status = 'submitted' AND COALESCE(account_pw_at, '') = ''", [SFPC_CONTEST]);
    $pwSet  = (int)col("SELECT COUNT(*) FROM sfpc_teams WHERE contest = ? AND status = 'submitted' AND COALESCE(account_pw_at, '') <> '' AND account_pw_enc = ''", [SFPC_CONTEST]); ?>
  <div class="card pad" id="pwKeep" style="margin-bottom:14px">
    <h3 style="margin:0 0 6px">팀 계정 비밀번호</h3>
    <p class="small muted" style="margin:0 0 10px">사이트가 비밀번호를 무작위로 만들어 주고, 지도교사가 "내 팀"에서 언제든 다시 봅니다 ("팀 정보 복사하기" 글에도 들어갑니다).
      지금 <b>볼 수 있는 팀 <?= $pwKept ?></b> · 직접 정해 볼 수 없는 팀 <?= $pwSet ?> · <b>비밀번호가 없는 팀 <?= $pwNone ?></b>.
      새로 접수하는 팀과, 지도교사가 "내 팀"을 열었을 때 비밀번호가 없는 팀에는 저절로 만들어집니다. 직접 정해 둔 팀은 건드리지 않습니다.</p>
    <form method="post" style="display:flex; gap:8px; flex-wrap:wrap">
      <?= sfpc_csrf_field() ?>
      <button class="btn sm primary" name="act" value="pw_fill"<?= $accOpen && $pwNone ? '' : ' disabled' ?> onclick="return confirm('비밀번호가 없는 <?= $pwNone ?>팀에 무작위 비밀번호를 만들어 줄까요?')">비밀번호 없는 팀 모두 만들기 (<?= $pwNone ?>팀)</button>
      <button class="btn sm" name="act" value="pw_wipe"<?= $pwKept ? '' : ' disabled' ?> onclick="return confirm('보여 주려고 보관해 둔 비밀번호 <?= $pwKept ?>개를 지울까요?\n로그인은 그대로 되지만, 지도교사 화면에서 더는 볼 수 없습니다. 대회가 끝난 뒤에 누르세요.')">보관한 비밀번호 모두 지우기 (대회 뒤)</button>
    </form>
  </div>
  <div class="statgrid" id="accStats">
    <div class="stat"><div class="k">접수 팀</div><div class="v"><?= $at['all'] ?></div></div>
    <div class="stat"><div class="k">비밀번호 정함</div><div class="v"><?= $at['pw'] ?></div><div class="s">안 정함 <?= $at['all'] - $at['pw'] ?></div></div>
    <div class="stat"><div class="k">로그인함</div><div class="v"><?= $at['seen'] ?></div><div class="s">한 번이라도 들어온 팀</div></div>
    <div class="stat"><div class="k">한 번도 안 함</div><div class="v"><?= $at['never'] ?></div><div class="s">도전하기 전에 연락할 팀</div></div>
    <div class="stat"><div class="k">지금 들어와 있음</div><div class="v"><?= $at['now'] ?></div><div class="s">최근 5분</div></div>
  </div>
  <div class="btnrow" style="margin:14px 0 10px; flex-wrap:wrap">
    <?php foreach (SFPC_ACC_FILTER as $k => $label): ?>
      <a class="btn sm<?= $af === $k ? ' primary' : '' ?>" href="?tab=accounts<?= $k !== '' ? '&amp;f=' . $k : '' ?>"><?= h($label) ?></a>
    <?php endforeach; ?>
    <a class="btn sm" href="?tab=accounts&amp;export=accounts<?= $af !== '' ? '&amp;f=' . $af : '' ?>" style="margin-left:auto">이 목록 내려받기 (엑셀용 · 연락처 포함)</a>
  </div>
  <?php if (!$accs): ?>
    <div class="empty"><?= $at['all'] ? '해당하는 팀이 없습니다.' : '아직 접수한 팀이 없습니다.' ?></div>
  <?php else: ?>
    <p class="small muted" style="margin:0 0 8px"><?= count($accs) ?>팀 · 로그인 기록은 이 기능을 넣은 뒤부터 남습니다. "한 번도 안 함"은 그 뒤로 들어온 적이 없다는 뜻입니다.</p>
    <div class="scrollx" style="border:0"><table class="list" id="accTable">
      <thead><tr><th>팀 계정</th><th>팀 · 학교</th><th>지도교사</th><th>비밀번호</th><th>첫 로그인</th><th>마지막 로그인</th><th>캐릭터</th><th class="num">공부하기</th></tr></thead>
      <tbody>
      <?php foreach ($accs as $t): ?>
        <tr class="<?= $t['seen'] ? '' : 'sfpc-acc-never' ?>">
          <td class="num"><b><?= h($t['acc']) ?></b></td>
          <td><a href="?tab=teams&amp;q=<?= rawurlencode($t['team_name']) ?>"><?= h($t['team_name']) ?></a><br><span class="small muted"><?= h($t['region'] . ' · ' . $t['school_name']) ?></span></td>
          <td><?= h((string)$t['coach_name']) ?><br><span class="small muted"><?= h((string)$t['coach_phone']) ?></span></td>
          <td><?= $t['has_pw'] ? '<span class="st ok">정함</span> <span class="small muted">' . h(substr((string)$t['account_pw_at'], 5, 11)) . '</span>' : '<span class="sfpc-flag">아직</span>' ?></td>
          <td class="small"><?= $t['seen'] ? h(substr($t['first_at'], 5, 11)) : '<span class="sfpc-flag">한 번도 안 함</span>' ?></td>
          <td class="small"><?= $t['seen'] ? h(substr($t['last_at'], 5, 11)) . ' <span class="muted">(' . $agoTxt($t['last_at']) . ')</span>' . ($t['is_now'] ? ' <span class="sfpc-flag ok">접속 중</span>' : '') : '–' ?></td>
          <td class="small"><?= ($t['avatar'] ?? '') !== '' ? '만듦' : '<span class="muted">–</span>' ?></td>
          <td class="num"><?= (int)$t['solved'] ?><?= ($t['study_done_at'] ?? '') !== '' ? ' <span class="sfpc-flag ok">수료</span>' : '' ?></td>
        </tr>
      <?php endforeach; ?>
      </tbody>
    </table></div>
  <?php endif; ?>

<?php elseif ($tab === 'coaches'):
  /* ── 지도교사 ── */
  $q = sfpc_clean((string)($_GET['q'] ?? ''), 30);
  $where = '1'; $args = [SFPC_CONTEST];
  $onlyUnv = isset($_GET['unverified']);
  $mailOn = sfpc_mail_on();
  if ($onlyUnv) $where = "(c.email = '' OR lower(c.verified_email) <> lower(c.email))";
  if ($q !== '') {
    $like = '%' . strtr($q, ['\\' => '\\\\', '%' => '\\%', '_' => '\\_']) . '%';
    $where .= " AND (c.name LIKE ? ESCAPE '\\' OR u.login_id LIKE ? ESCAPE '\\' OR c.phone LIKE ? ESCAPE '\\')";
    array_push($args, $like, $like, $like);
  }
  $coaches = all("SELECT c.*, u.login_id, u.role,
                    (SELECT COUNT(*) FROM sfpc_teams t WHERE t.coach_user_id = c.user_id AND t.contest = ? AND t.status = 'submitted') AS team_cnt
                  FROM sfpc_coaches c JOIN users u ON u.id = c.user_id
                  WHERE $where ORDER BY c.name, c.user_id", $args);
?>
  <form class="searchbar" method="get">
    <input type="hidden" name="tab" value="coaches">
    <input type="text" name="q" value="<?= h($q) ?>" placeholder="이름 · 아이디 · 연락처">
    <button class="btn" type="submit">찾기</button>
    <?php if ($q !== '' || $onlyUnv): ?><a class="btn" href="?tab=coaches">전체 보기</a><?php endif; ?>
    <?php if (!$onlyUnv): ?><a class="btn" href="?tab=coaches&amp;unverified=1">이메일 미인증만</a><?php endif; ?>
  </form>
  <?php
    $unv = (int)col("SELECT COUNT(*) FROM sfpc_coaches WHERE email = '' OR lower(verified_email) <> lower(email)");
    $mailFail = (int)col("SELECT COUNT(*) FROM sfpc_mail_log WHERE ok = 0 AND created_at > ?", [date('Y-m-d H:i:s', time() - 86400)]);
    $lastFail = $mailFail ? one("SELECT * FROM sfpc_mail_log WHERE ok = 0 ORDER BY id DESC LIMIT 1") : null;
  ?>
  <div class="note <?= $mailOn ? 'info' : 'warn' ?>" id="mailState">
    <?php if ($mailOn): $mc = sfpc_mail_conf(); ?>
      <b>인증 메일 켜짐</b> · 보내는 주소 <?= h($mc['user']) ?> · 최근 24시간 <?= sfpc_mail_sent_today() ?>통 보냄 (한도 <?= (int)$mc['day_max'] ?>통)
      · 미인증 <?= $unv ?>명<?= $mailFail ? ' · <b>실패 ' . $mailFail . '건</b> (마지막: ' . h($lastFail['to_email'] . ' — ' . $lastFail['err']) . ')' : '' ?>
    <?php else: ?>
      <b>인증 메일 꺼짐</b> — 가입할 때 인증번호를 보내지 않습니다. 켜려면 서버 터미널에서 <code>sudo -u www-data php sfpc-cli.php mail</code>
    <?php endif; ?>
  </div>

  <?php if (!$coaches): ?>
    <div class="empty"><?= $q !== '' ? '찾는 지도교사가 없습니다.' : '아직 가입한 지도교사가 없습니다.' ?></div>
  <?php else: ?>
    <p class="small muted" style="margin:0 0 10px"><?= count($coaches) ?>명</p>
    <div class="scrollx" style="border:0"><table class="list">
      <thead><tr><th>이름</th><th>아이디</th><th>연락처</th><th>이메일</th><th>팀</th><th></th></tr></thead>
      <tbody>
      <?php foreach ($coaches as $c): ?>
        <tr>
          <td><b><?= h($c['name']) ?></b><?= $c['role'] === 'admin' ? ' <span class="sfpc-flag">운영진</span>' : '' ?></td>
          <td class="num"><?= h($c['login_id']) ?></td>
          <td><?= h($c['phone']) ?></td>
          <td class="small"><?= h($c['email']) ?><?php if ($c['email'] !== ''): ?><?= sfpc_verified($c)
                ? ' <span class="sfpc-flag ok" title="' . h($c['verified_at']) . '">인증됨</span>' : ' <span class="sfpc-flag">미인증</span>' ?><?php endif; ?></td>
          <td><?php if ((int)$c['team_cnt']): ?><a href="?tab=teams&q=<?= rawurlencode($c['name']) ?>"><?= (int)$c['team_cnt'] ?>팀</a><?php else: ?><span class="muted">없음</span><?php endif; ?></td>
          <td class="right">
            <details class="panel" style="margin:0; text-align:left; min-width:92px">
              <summary style="padding:6px 11px; font-size:13px">관리</summary>
              <div class="panel-b" style="min-width:250px">
                <form method="post">
                  <?= sfpc_csrf_field() ?><input type="hidden" name="act" value="coach_save"><input type="hidden" name="uid" value="<?= (int)$c['user_id'] ?>">
                  <div class="field"><label>이름</label><input type="text" name="name" maxlength="20" value="<?= h($c['name']) ?>"></div>
                  <div class="field"><label>연락처</label><input type="tel" name="phone" value="<?= h($c['phone']) ?>"></div>
                  <div class="field"><label>이메일</label><input type="email" name="email" maxlength="100" value="<?= h($c['email']) ?>"></div>
                  <input type="hidden" name="verified_shown" value="1">
                  <label class="check small" style="display:block; margin:-4px 0 12px"><input type="checkbox" name="verified" value="1"<?= sfpc_verified($c) ? ' checked' : '' ?>>
                    이메일 확인됨 <span class="muted">(전화 등으로 직접 확인했을 때)</span></label>
                  <?php if ($c['role'] !== 'admin'): ?>
                    <div class="field"><label>새 비밀번호 <span class="hint">비밀번호를 잊었을 때만 · 8자 이상</span></label>
                      <input type="text" name="pw" autocomplete="off" placeholder="바꾸지 않으려면 비워 둡니다"></div>
                  <?php endif; ?>
                  <button class="btn sm primary" type="submit">저장</button>
                </form>
                <p class="small muted" style="margin:14px 0 6px">이 선생님에게 보이는 화면</p>
                <div class="btnrow"><a class="btn sm" href="../sfpc_teams.php?coach=<?= (int)$c['user_id'] ?>">내 팀 화면 보기</a></div>
                <p class="small muted" style="margin:14px 0 6px">이 선생님 이름으로 팀 넣기 — 접수 기간이 아니어도 됩니다</p>
                <div class="btnrow">
                  <a class="btn sm" href="../sfpc_team.php?kind=student&coach=<?= (int)$c['user_id'] ?>">학생 팀</a>
                  <a class="btn sm" href="../sfpc_team.php?kind=teacher&coach=<?= (int)$c['user_id'] ?>">교사 · 예비교사 팀</a>
                </div>
              </div>
            </details>
          </td>
        </tr>
      <?php endforeach; ?>
      </tbody>
    </table></div>
  <?php endif; ?>

  <div class="sec">
    <h2>지도교사 계정 만들기</h2>
    <p class="desc">스스로 가입하지 못한 선생님을 대신해 계정을 만듭니다. 만든 뒤 위 목록의 "관리"에서 그 선생님 이름으로 팀을 넣을 수 있습니다.
      아이디와 비밀번호는 본인에게 따로 알려 주세요.</p>
    <form method="post" class="sfpc-form" style="max-width:560px">
      <?= sfpc_csrf_field() ?><input type="hidden" name="act" value="coach_new">
      <div class="row">
        <div class="field"><label for="cn-id">아이디</label><input type="text" id="cn-id" name="id" autocomplete="off" autocapitalize="off"><span class="hint">영문으로 시작하는 4~20자</span></div>
        <div class="field"><label for="cn-pw">비밀번호</label><input type="text" id="cn-pw" name="pw" autocomplete="off"><span class="hint">8자 이상</span></div>
      </div>
      <div class="row">
        <div class="field"><label for="cn-name">이름</label><input type="text" id="cn-name" name="name" maxlength="20"></div>
        <div class="field"><label for="cn-phone">연락처</label><input type="tel" id="cn-phone" name="phone" placeholder="010-1234-5678"></div>
      </div>
      <div class="field"><label for="cn-email">이메일 <span class="hint" style="display:inline">선택</span></label><input type="email" id="cn-email" name="email" maxlength="100"></div>
      <button class="btn primary" type="submit">계정 만들기</button>
    </form>
  </div>

<?php elseif ($tab === 'study'):
  $sset = sfpc_study_set(); $probs = sfpc_study_problems(); $skip = sfpc_study_skip();
  $needIds = array_diff(array_map('intval', array_column($probs, 'id')), $skip);
  $steams = all("SELECT t.* FROM sfpc_teams t WHERE t.contest = ? AND t.status = 'submitted' ORDER BY t.id", [SFPC_CONTEST]);
  $solvedBy = [];
  foreach (all("SELECT s.user_id, COUNT(DISTINCT s.problem_id) n FROM submissions s JOIN set_problems sp ON sp.problem_id = s.problem_id AND sp.set_id = ?
                WHERE s.verdict = 'AC' GROUP BY s.user_id", [$sset['id']]) as $r) $solvedBy[(int)$r['user_id']] = (int)$r['n'];
  $acBy = [];
  foreach (all("SELECT s.problem_id, COUNT(DISTINCT s.user_id) n FROM submissions s JOIN users u ON u.id = s.user_id AND u.source = ?
                WHERE s.verdict = 'AC' GROUP BY s.problem_id", [SFPC_ACCOUNT_SOURCE]) as $r) $acBy[(int)$r['problem_id']] = (int)$r['n'];
  $doneN = count(array_filter($steams, fn($t) => $t['study_done_at'] !== ''));
?>
  <div class="note info">공부하기 문제는 기존 "수업" 묶음 <b><?= h($sset['title']) ?></b> 에 담습니다.
    <a class="btn sm" href="set.php?id=<?= (int)$sset['id'] ?>" style="margin-left:8px">묶음에 문제 넣기 · 순서 바꾸기</a>
    <a class="btn sm" href="problems.php">문제 만들기</a>
    <a class="btn sm" href="../sfpc_study.php" target="_blank" rel="noopener">공부하기 화면 보기</a>
    <br><span class="small">팀 계정이 이 묶음의 문제를 <b>모두</b> 맞히면 자동으로 수료되고, 수료한 중학교 팀은 정식참가자가 됩니다. 공개 여부는 설정 탭의 "공부하기 공개"입니다 (지금 <?= sfpc_setting('sfpc_study_open') === '1' ? '공개' : '준비 중' ?>).</span></div>

  <form method="post" class="sfpc-rowform" style="margin-top:14px; gap:10px; flex-wrap:wrap">
    <?= sfpc_csrf_field() ?><input type="hidden" name="act" value="study_conf">
    <label class="small">문제 <input type="number" name="boss_every" min="1" max="50" value="<?= sfpc_boss_every() ?>" style="width:70px"> 개마다 보스</label>
    <label class="small">연타 한 판 <input type="number" name="mash_sec" min="5" max="60" value="<?= sfpc_mash_sec() ?>" style="width:70px"> 초</label>
    <label class="small">보스 자리 <input type="text" name="boss_at" value="<?= h(sfpc_setting('sfpc_boss_at')) ?>" placeholder="예: 7,12,19,27,35,40" style="width:190px"></label>
    <label class="small">보스별 게임 <input type="text" name="boss_games" value="<?= h(sfpc_setting('sfpc_boss_games')) ?>" placeholder="예: mash,maze,type,rhythm,box,catch" style="width:230px"></label>
    <button class="btn sm">저장</button>
    <span class="small muted" style="flex-basis:100%">지금 보스 <?= sfpc_boss_count() ?>마리 (<?= h(implode(', ', array_map(fn($e, $k) => $e . '번 뒤 ' . SFPC_GAMES[sfpc_boss_game($k + 1)], sfpc_boss_ends(), array_keys(sfpc_boss_ends())))) ?>)
      · "보스 자리"를 적으면 그 번호 문제 뒤에 보스가 서고, 비우면 "몇 개마다"를 씁니다
      · 게임: <?= h(implode(', ', array_map(fn($k, $v) => $k . ' = ' . $v, array_keys(SFPC_GAMES), SFPC_GAMES))) ?>
      · 보스마다 <?= SFPC_BOSS_TRIES ?>번까지 도전, 더 좋은 기록이 남습니다 · 연타는 <?= SFPC_MASH_MIN ?>번 이하면 무효 · 보스를 지나야 다음 월드가 열립니다</span>
  </form>

  <h2 style="font-size:17px; margin:22px 0 10px">문제 <?= count($probs) ?>개 <span class="small muted" style="font-weight:400">· 수료에 필요한 문제 <?= count($needIds) ?>개</span></h2>
  <?php if (!$probs): ?>
    <div class="empty">아직 묶음에 담긴 문제가 없습니다. 문제가 하나도 없으면 아무 팀도 수료되지 않습니다.
      <form method="post" style="margin-top:12px"><?= sfpc_csrf_field() ?><input type="hidden" name="act" value="study_demo">
        <button class="btn" onclick="return confirm('연습용 기초 문제 10개를 만들어 공부하기에 담을까요?')">연습용 문제 10개 넣기</button></form></div>
  <?php else: ?>
  <div class="tablewrap"><table class="list">
    <thead><tr><th>순서</th><th>문제</th><th class="num">맞힌 팀</th><th>수료 조건</th></tr></thead>
    <tbody>
    <?php foreach ($probs as $i => $p): $off = in_array((int)$p['id'], $skip, true); ?>
      <tr>
        <td class="num"><?= $i + 1 ?></td>
        <td><a href="../problem.php?no=<?= (int)$p['prob_no'] ?>&amp;set=<?= (int)$sset['id'] ?>"><?= h($p['title']) ?></a> <span class="small muted">#<?= (int)$p['prob_no'] ?></span></td>
        <td class="num"><?= (int)($acBy[(int)$p['id']] ?? 0) ?></td>
        <td><form method="post" style="display:inline"><?= sfpc_csrf_field() ?><input type="hidden" name="act" value="study_skip"><input type="hidden" name="pid" value="<?= (int)$p['id'] ?>">
          <?= $off ? '<span class="sfpc-flag">조건에서 뺌</span>' : '필요' ?>
          <button class="btn sm" style="margin-left:8px"><?= $off ? '다시 넣기' : '조건에서 빼기' ?></button></form></td>
      </tr>
    <?php endforeach; ?>
    </tbody>
  </table></div>
  <?php endif; ?>

  <h2 style="font-size:17px; margin:26px 0 10px">팀별 진행 <span class="small muted" style="font-weight:400">· 수료 <?= $doneN ?> / <?= count($steams) ?>팀</span></h2>
  <?php if (!$steams): ?><div class="empty">접수한 팀이 없습니다.</div><?php else: ?>
  <div class="tablewrap"><table class="list">
    <thead><tr><th>접수번호</th><th>팀</th><th>구분</th><th class="num">맞힌 문제</th><th>수료</th><th></th></tr></thead>
    <tbody>
    <?php foreach ($steams as $t): $n = (int)($solvedBy[(int)$t['account_user_id']] ?? 0); $done = $t['study_done_at'] !== ''; ?>
      <tr>
        <td><span class="sfpc-no"><?= h(sfpc_team_no($t)) ?></span></td>
        <td><b><?= h($t['team_name']) ?></b> <span class="small muted"><?= h($t['school_name']) ?></span></td>
        <td><?= h(SFPC_CATS[$t['category']]['label'] ?? '') ?> · <?= h(SFPC_TRACK_NAME[$t['track']] ?? '') ?></td>
        <td class="num"><?= (int)$t['account_user_id'] ? $n . ' / ' . count($probs) : '<span class="muted small">계정 없음</span>' ?></td>
        <td><?= $done ? '<span class="badge ok">수료</span> <span class="small muted">' . h(substr($t['study_done_at'], 5, 11)) . '</span>' : '<span class="muted">—</span>' ?></td>
        <td><form method="post" style="display:inline"><?= sfpc_csrf_field() ?><input type="hidden" name="id" value="<?= (int)$t['id'] ?>">
          <?php if ($done): ?><button class="btn sm" name="act" value="study_revoke" onclick="return confirm('이 팀의 수료를 취소할까요?')">수료 취소</button>
          <?php else: ?><button class="btn sm" name="act" value="study_grant" onclick="return confirm('이 팀을 수료 처리할까요?<?= $t['category'] === 'middle' ? '\\n중학교 팀이라 정식참가자로 바뀝니다.' : '' ?>')">수료 처리</button><?php endif; ?></form></td>
      </tr>
    <?php endforeach; ?>
    </tbody>
  </table></div>
  <?php endif; ?>

  <?php $mrows = all("SELECT m.*, t.team_name FROM sfpc_mash m JOIN sfpc_teams t ON t.id = m.team_id WHERE m.contest = ? AND m.round = 1 ORDER BY m.started_at DESC, m.id DESC LIMIT 300", [SFPC_CONTEST]); ?>
  <h2 style="font-size:17px; margin:26px 0 10px">보스 기록 <span class="small muted" style="font-weight:400">· 최근 <?= count($mrows) ?>건 · <a href="../sfpc_rank.php" target="_blank" rel="noopener">순위 보기</a></span></h2>
  <?php if (!$mrows): ?><div class="empty">아직 기록이 없습니다.</div><?php else: ?>
  <div class="tablewrap"><table class="list">
    <thead><tr><th>때</th><th>팀</th><th>보스</th><th class="num">점수</th><th>기록</th><th></th></tr></thead>
    <tbody>
    <?php foreach ($mrows as $m): $gone = $m['removed_at'] !== ''; ?>
      <tr<?= $gone ? ' style="opacity:.55"' : '' ?>>
        <td class="small"><?= h(substr($m['started_at'], 5, 11)) ?></td>
        <td><b><?= h($m['team_name']) ?></b></td>
        <td>보스 <?= (int)$m['boss'] ?> <span class="small muted"><?= h(SFPC_GAMES[sfpc_boss_game((int)$m['boss'])]) ?></span></td>
        <td class="num"><?= (int)$m['skip'] ? '<span class="muted">넘어감 (0점)</span>' : ($m['ended_at'] === '' ? '<span class="muted">아직 (시작만 함)</span>' : (int)$m['score']) ?><?= $gone ? ' <span class="sfpc-flag">지움</span>' : '' ?></td>
        <td class="small"><?= (int)$m['skip'] || $m['ended_at'] === '' ? '' : h(($m['detail'] !== '' ? $m['detail'] : '연타 ' . (int)$m['cnt'] . '회') . ' · 도전 ' . (int)$m['tries'] . '번') ?></td>
        <td><form method="post" style="display:inline"><?= sfpc_csrf_field() ?><input type="hidden" name="mid" value="<?= (int)$m['id'] ?>">
          <?php if (!(int)$m['skip'] && $m['ended_at'] !== ''): ?>
          <button class="btn sm" name="act" value="mash_toggle"><?= $gone ? '되돌리기' : '기록 지우기' ?></button>
          <button class="btn sm" name="act" value="mash_again" onclick="return confirm('이 기록을 없애고 팀이 이 보스에게 다시 도전하게 할까요?\n되돌릴 수 없습니다.')">다시 하게 하기</button>
          <?php endif; ?></form></td>
      </tr>
    <?php endforeach; ?>
    </tbody>
  </table></div>
  <?php endif; ?>

<?php elseif ($tab === 'arena'):
  $rsets = sfpc_ready_sets(); $rounds = sfpc_rounds(); $mainR = sfpc_main_round(); $ct = sfpc_contest_time();
  $fzm = (int)($mainR['freeze_min'] ?? 0); $final = sfpc_setting('sfpc_board_final') === '1';
  $sw = fn(string $k) => sfpc_setting($k) === '1' ? '<b style="color:#0F6E56">공개</b>' : '<b>준비 중</b>';
  $base = (isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off' ? 'https' : 'http') . '://' . ($_SERVER['HTTP_HOST'] ?? 'sfpc.kr');
  $newKey = $_SESSION['sfpc_feed_key_once'] ?? ''; unset($_SESSION['sfpc_feed_key_once']); ?>
  <div class="note info">문제와 채점은 기존 "수업 · 평가" 묶음을 그대로 씁니다. 문제는 <b>잠근 채</b>(문제 모음에 안 보이게) 만들어 묶음에 담아 주세요.
    화면 공개: 준비하기 <?= $sw('sfpc_ready_open') ?> · 도전하기 <?= $sw('sfpc_contest_open') ?> (설정 탭) · 연습 <?= $sw('sfpc_practice_open') ?> (아래 "스코어보드 연동")</div>

  <h2 style="font-size:17px; margin:22px 0 6px">회차 <span class="small muted" style="font-weight:400">· 준비하기 네 번과 도전하기 한 번. 모든 팀이 같은 시각에 시작해 같은 시각에 끝납니다</span></h2>
  <p class="small muted" style="margin:0 0 10px">일시를 넣은 회차만 열립니다. 그 시간 밖에는 문제가 열리지 않고 제출도 받지 않습니다. 종료 전에 들어온 제출은 끝난 뒤에도 끝까지 채점합니다. "회차 ID"는 스코어보드 쪽에 알려 주는 번호입니다 (주소의 contests/ 뒤에 들어가는 숫자).</p>
  <?php foreach ($rounds as $rr): $tt = sfpc_round_time($rr); $np = count(sfpc_set_problems((int)$rr['set_id']));
    [$fw, $fa] = sfpc_feed_scope($rr); $ns = $tt['state'] === 'unset' ? 0 : (int)col("SELECT COUNT(*) FROM submissions s $fw", $fa); ?>
    <form method="post" class="sfpc-rj <?= $tt['state'] === 'open' ? 'running' : '' ?>" style="display:flex; gap:12px; align-items:flex-end; flex-wrap:wrap">
      <?= sfpc_csrf_field() ?><input type="hidden" name="rid" value="<?= (int)$rr['id'] ?>"><input type="hidden" name="set" value="<?= (int)$rr['set_id'] ?>">
      <div style="min-width:150px"><span class="sfpc-flag">회차 ID <?= (int)$rr['id'] ?></span>
        <h3 style="margin:4px 0 2px"><?= h($rr['title']) ?></h3>
        <span class="small muted"><?= ['unset' => '일시 미정', 'before' => '시작 전', 'open' => '진행 중', 'after' => '끝남'][$tt['state']] ?> · 문제 <?= $np ?>개 · 제출 <?= $ns ?>건</span></div>
      <div class="field" style="margin:0"><label class="small">시작</label><input type="datetime-local" name="from" value="<?= h(str_replace(' ', 'T', $rr['from_at'])) ?>"></div>
      <div class="field" style="margin:0"><label class="small">끝</label><input type="datetime-local" name="to" value="<?= h(str_replace(' ', 'T', $rr['to_at'])) ?>"></div>
      <div class="btnrow" style="margin:0"><button class="btn primary sm" name="act" value="round_conf">일시 저장</button>
        <a class="btn sm" href="set.php?id=<?= (int)$rr['set_id'] ?>">문제 넣기</a>
        <?php if (!$np): ?><button class="btn sm" name="act" value="arena_fill">공부하기 문제 담기 (시험용)</button><?php endif; ?>
        <a class="btn sm" href="?tab=arena&amp;export=problems&amp;r=<?= (int)$rr['id'] ?>">문제 목록</a>
        <a class="btn sm" href="../<?= $rr['kind'] === 'main' ? 'sfpc_contest.php' : 'sfpc_ready.php?r=' . (int)$rr['id'] ?>" target="_blank" rel="noopener">화면</a></div>
    </form>
  <?php endforeach; ?>

  <h2 style="font-size:17px; margin:30px 0 6px">스코어보드 연동 <span class="small muted" style="font-weight:400">· 바깥 스코어보드 서버가 제출 · 채점 기록을 받아 갑니다</span></h2>
  <?php if ($newKey !== ''): ?><div class="note ok"><b>새 비밀 글자열 — 지금 한 번만 보입니다. 복사해서 스코어보드 담당자에게 안전하게 전해 주세요.</b><br>
    <code style="font-size:15px; user-select:all; word-break:break-all"><?= h($newKey) ?></code><br><span class="small">서버에는 이 글자열의 지문만 남기므로 다시 볼 수 없습니다. 잃어버리면 새로 만들면 됩니다 (옛 글자열은 그 순간부터 쓸 수 없습니다).</span></div><?php endif; ?>
  <div class="tablewrap"><table class="list"><tbody>
    <tr><th style="width:150px">받아 가는 주소</th><td><code><?= h($base) ?>/sfpc_feed.php/contests/<b>회차 ID</b>/submissions?after=<b>번호</b></code><br><code><?= h($base) ?>/sfpc_feed.php/contests/<b>회차 ID</b>/judgements?after=<b>번호</b></code>
      <br><span class="small muted">after 를 빼면 전체를 내줍니다. 요청 머리말에 <code>Authorization: Bearer (비밀 글자열)</code> 이 있어야 합니다.<?= $base[4] !== 's' ? ' <b>지금 이 서버는 https 가 아닙니다 — 실제 연결은 https 가 붙은 서버에서 해 주세요.</b>' : '' ?></span></td></tr>
    <tr><th>비밀 글자열</th><td><?= sfpc_setting('sfpc_feed_key') !== '' ? '<b>정해져 있음</b>' : '<b style="color:#A32D2D">아직 없음 — 없으면 아무도 받아 갈 수 없습니다</b>' ?>
      <form method="post" style="display:inline; margin-left:10px"><?= sfpc_csrf_field() ?><button class="btn sm" name="act" value="feed_key_new" onclick="return confirm('비밀 글자열을 새로 만들까요?<?= sfpc_setting('sfpc_feed_key') !== '' ? '\n지금 쓰는 글자열은 바로 못 쓰게 됩니다.' : '' ?>')">새로 만들기</button></form></td></tr>
    <tr><th>미리 넣을 목록</th><td><a class="btn sm" href="?tab=arena&amp;export=teams">팀 목록 (JSON)</a> <a class="btn sm" href="?tab=arena&amp;export=teams_csv">팀 목록 (엑셀용 CSV)</a>
      <span class="small muted">팀 ID · 팀명 · 학교 · 참가 구분 · 정식 여부. 제출 기록의 team_id 가 이 목록의 ID 입니다. 문제 목록은 위의 회차마다 있습니다.</span></td></tr>
  </tbody></table></div>
  <form method="post" class="sfpc-form" style="max-width:720px; margin-top:12px">
    <?= sfpc_csrf_field() ?><input type="hidden" name="act" value="feed_conf">
    <div class="field"><label for="burl">바깥 스코어보드 주소 <span class="hint" style="display:inline">있으면 "스코어보드"를 누른 사람을 그리로 보냅니다</span></label>
      <input type="url" id="burl" name="board_url" maxlength="200" placeholder="https://" style="width:100%; max-width:520px" value="<?= h(sfpc_setting('sfpc_board_url')) ?>"></div>
    <label class="small" style="display:block; margin:4px 0"><input type="checkbox" name="practice_open" value="1"<?= sfpc_setting('sfpc_practice_open') === '1' ? ' checked' : '' ?>> <b>연습 공개</b> — 아무 때나 시작하는 연습 판 (준비하기가 끝난 뒤에 켭니다)</label>
    <label class="small" style="display:block; margin:4px 0"><input type="checkbox" name="board_open" value="1"<?= sfpc_setting('sfpc_board_open') === '1' ? ' checked' : '' ?>> 우리가 만든 스코어보드 공개 <span class="muted">(숨겨 둔 예비용 — 바깥 스코어보드를 쓰는 동안은 꺼 둡니다)</span></label>
    <label class="small" style="display:block; margin:4px 0 12px"><input type="checkbox" name="first_solve" value="1"<?= sfpc_setting('sfpc_first_solve') === '1' ? ' checked' : '' ?>> 우리 화면의 퍼솔 알림 <span class="muted">(숨겨 둔 예비용)</span></label>
    <div class="btnrow"><button class="btn primary">저장</button></div>
  </form>

  <h2 style="font-size:17px; margin:30px 0 10px">전체 알림 <span class="small muted" style="font-weight:400">· 지금 화면을 보고 있는 팀에게 바로 띄웁니다</span></h2>
  <form method="post" class="sfpc-rowform" style="gap:8px; flex-wrap:wrap" onsubmit="return confirm('모든 팀 화면에 이 알림을 띄울까요?')">
    <?= sfpc_csrf_field() ?><input type="hidden" name="act" value="live_send">
    <input type="text" name="text" maxlength="160" placeholder="예: C번 문제의 입력 설명을 고쳤습니다. 문제를 다시 읽어 주세요." style="flex:1; min-width:280px">
    <button class="btn primary sm">알림 보내기</button>
  </form>
  <p class="small muted" style="margin:6px 0 0">공부하기 · 준비하기 · 도전하기 · 스코어보드와 그 문제 화면에 <?= SFPC_LIVE_SEC ?>초 안에 뜨고, "확인"을 눌러야 사라집니다. 나중에 들어온 사람도 읽어야 하는 내용은 공지사항에도 올려 주세요.
    <?php $evs = all("SELECT e.*, t.team_name FROM sfpc_events e LEFT JOIN sfpc_teams t ON t.id = e.team_id WHERE e.contest = ? ORDER BY e.id DESC LIMIT 8", [SFPC_CONTEST]); ?>
    <?php if ($evs): ?><br>최근 알림: <?php foreach ($evs as $e): ?><span class="sfpc-flag" style="margin:2px"><?= h(substr($e['created_at'], 11, 5)) ?> <?= $e['kind'] === 'first' ? '첫 정답 · ' . h($e['team_name'] ?? '') : h($e['text']) ?></span><?php endforeach; ?><?php endif; ?></p>

  <h2 style="font-size:17px; margin:34px 0 10px">연습 <span class="small muted" style="font-weight:400">· 팀이 아무 때나 시작하는 연습 판 · 스코어보드에 나가지 않음 · <a href="../sfpc_practice.php" target="_blank" rel="noopener">화면 보기</a></span></h2>
  <p class="small muted" style="margin:0 0 10px">준비하기 네 번이 끝난 뒤에 "연습 공개"를 켜서 열어 둡니다. 준비하기에 썼던 문제를 세트로 담아 두면 됩니다.</p>
  <form method="post" class="sfpc-rowform" style="gap:10px; flex-wrap:wrap">
    <?= sfpc_csrf_field() ?><input type="hidden" name="act" value="ready_conf">
    <label class="small">한 판 <input type="number" name="ready_min" min="10" max="300" value="<?= sfpc_ready_min() ?>" style="width:76px"> 분</label>
    <label class="small">하루 <input type="number" name="ready_per_day" min="1" max="20" value="<?= sfpc_ready_per_day() ?>" style="width:64px"> 판 (자정에 다시 참)</label>
    <button class="btn sm">저장</button>
  </form>
  <div class="tablewrap" style="margin-top:12px"><table class="list">
    <thead><tr><th>문제 세트</th><th class="num">문제</th><th class="num">한 판 수</th><th></th></tr></thead><tbody>
    <?php foreach ($rsets as $sid => $rs): $np = count(sfpc_set_problems($sid)); ?>
      <tr><td><b><?= h($rs['title']) ?></b></td><td class="num"><?= $np ?></td>
        <td class="num"><?= (int)col("SELECT COUNT(*) FROM sfpc_runs WHERE contest = ? AND set_id = ?", [SFPC_CONTEST, $sid]) ?></td>
        <td><a class="btn sm" href="set.php?id=<?= (int)$sid ?>">문제 넣기 · 이름 바꾸기</a>
          <form method="post" style="display:inline"><?= sfpc_csrf_field() ?><input type="hidden" name="set" value="<?= (int)$sid ?>">
            <?php if (!$np): ?><button class="btn sm" name="act" value="arena_fill">공부하기 문제 담기 (시험용)</button><?php endif; ?>
            <?php if (count($rsets) > 1): ?><button class="btn sm" name="act" value="ready_drop" onclick="return confirm('이 세트를 연습에서 뺄까요? 묶음과 기록은 남습니다.')">빼기</button><?php endif; ?></form></td></tr>
    <?php endforeach; ?></tbody></table></div>
  <form method="post" class="sfpc-rowform" style="margin-top:10px; gap:8px"><?= sfpc_csrf_field() ?><input type="hidden" name="act" value="ready_add">
    <input type="text" name="title" maxlength="40" placeholder="새 세트 이름 (예: 2025 기출)" style="max-width:260px"><button class="btn sm">세트 추가</button></form>
  <?php $runs = all("SELECT r.*, t.team_name, t.account_user_id FROM sfpc_runs r JOIN sfpc_teams t ON t.id = r.team_id WHERE r.contest = ? ORDER BY r.id DESC LIMIT 100", [SFPC_CONTEST]); ?>
  <?php if ($runs): ?>
  <details style="margin-top:12px"><summary class="small">최근 판 <?= count($runs) ?>개 보기</summary>
  <div class="tablewrap" style="margin-top:8px"><table class="list"><thead><tr><th>시작</th><th>팀</th><th>세트</th><th class="num">맞힌 문제</th><th class="num">벌점</th><th></th></tr></thead><tbody>
    <?php foreach ($runs as $r): $x = sfpc_icpc_one((int)$r['account_user_id'], (int)$r['set_id'], strtotime($r['started_at']), strtotime(sfpc_run_end($r))); ?>
      <tr><td class="small"><?= h(substr($r['started_at'], 5, 11)) ?><?= $r['ended_at'] !== '' ? ' (포기)' : (strtotime($r['ends_at']) > time() ? ' (진행 중)' : '') ?></td><td><?= h($r['team_name']) ?></td><td><?= h($rsets[(int)$r['set_id']]['title'] ?? '–') ?></td>
        <td class="num"><?= (int)$x['solved'] ?></td><td class="num"><?= (int)$x['penalty'] ?></td>
        <td><form method="post" style="display:inline"><?= sfpc_csrf_field() ?><input type="hidden" name="rid" value="<?= (int)$r['id'] ?>">
          <button class="btn sm" name="act" value="run_drop" onclick="return confirm('이 판을 없앨까요? 오늘 판이면 그 팀의 도전이 하나 돌아옵니다. 되돌릴 수 없습니다.')">판 없애기</button></form></td></tr>
    <?php endforeach; ?></tbody></table></div></details>
  <?php endif; ?>


  <details style="margin-top:34px"><summary><b>우리가 만든 스코어보드</b> <span class="small muted">— 숨겨 둔 예비용. 도전하기의 순위 · 얼리기 · 최종 결과 공개 · <a href="../sfpc_board.php?live=1" target="_blank" rel="noopener">실제 순위 보기</a></span></summary>
  <form method="post" class="sfpc-form" style="max-width:640px; margin-top:12px">
    <?= sfpc_csrf_field() ?><input type="hidden" name="act" value="board_conf">
    <fieldset><legend>스코어보드 얼리기 (프리즈)</legend>
      <div class="sfpc-way" style="flex-direction:column">
        <label><input type="radio" name="freeze" value="off"<?= $fzm ? '' : ' checked' ?>><span><b>얼리지 않음</b></span></label>
        <label><input type="radio" name="freeze" value="on"<?= $fzm ? ' checked' : '' ?>><span><b>끝나기 <input type="number" name="freeze_min" min="1" max="600" value="<?= $fzm ?: 60 ?>" style="width:74px; display:inline-block"> 분 전부터 얼림</b>
          <small>그때부터의 제출은 "?"로만 보입니다. 도전하기가 끝나도 얼어 있다가 "최종 결과 공개"를 누르면 풀립니다.</small></span></label>
      </div></fieldset>
    <div class="btnrow"><button class="btn sm">저장</button></div>
  </form>
  <div class="note<?= $final ? ' ok' : '' ?>" style="margin-top:10px; display:flex; gap:14px; align-items:center; flex-wrap:wrap">
    <span style="flex:1; min-width:240px"><b>지금: <?= $final ? '최종 결과 공개됨' : (sfpc_board_frozen() ? '얼어 있음 (❄ ' . date('H:i', $ct['freeze']) . ' 부터)' : ($ct['freeze'] ? '아직 얼기 전 — ' . date('n월 j일 H:i', $ct['freeze']) . ' 에 업니다' : '얼리지 않음')) ?></b></span>
    <form method="post"><?= sfpc_csrf_field() ?><button class="btn sm" name="act" value="board_final" onclick="return confirm('<?= $final ? '스코어보드를 다시 얼릴까요?' : '최종 결과를 공개할까요?' ?>')"><?= $final ? '다시 얼리기' : '최종 결과 공개' ?></button></form>
  </div></details>

<?php elseif ($tab === 'rejudge'):
  sfpc_rejudge_tick();
  $stages = SFPC_STAGE_NAME;
  $rjSets = []; foreach (all("SELECT id, title FROM sets ORDER BY id") as $x) { $stg = sfpc_set_stage((int)$x['id']); if ($stg !== '') $rjSets[(int)$x['id']] = $stages[$stg] . ' — ' . $x['title']; }
  $selSet = (int)($_GET['set'] ?? sfpc_main_set()); if (!isset($rjSets[$selSet])) $selSet = (int)(array_key_first($rjSets) ?? 0);
  $q = ['pending' => 0, 'judging' => 0]; foreach (all("SELECT state, COUNT(*) n FROM submissions WHERE state IN ('pending','judging') GROUP BY state") as $x) $q[$x['state']] = (int)$x['n'];
  $hbFile = DATA_DIR . '/worker.heartbeat'; $hbAge = is_file($hbFile) ? time() - (int)filemtime($hbFile) : null; $alive = $hbAge !== null && $hbAge < 60;
  $ieN = (int)col("SELECT COUNT(*) FROM submissions WHERE set_id = ? AND (verdict = 'IE' OR state = 'error')", [$selSet]);
  $batches = all("SELECT * FROM sfpc_rejudge WHERE contest = ? ORDER BY id DESC LIMIT 30", [SFPC_CONTEST]); $anyRun = false; ?>
  <div class="note <?= $alive ? 'info' : 'err' ?>">채점기: <b><?= $alive ? '정상' : '멈춤' . ($hbAge !== null ? ' (마지막 신호 ' . intdiv($hbAge, 60) . '분 전)' : ' (신호 없음)') ?></b>
    · 채점을 기다리는 제출 <b><?= $q['pending'] ?></b>건 · 채점 중 <b><?= $q['judging'] ?></b>건
    <?= $alive ? '' : '· 채점기가 멈춰 있으면 재채점을 걸어도 돌지 않습니다. 먼저 서버를 고쳐 주세요.' ?>
    <br><span class="small">채점기가 멈춘 동안 낸 제출은 "기다리는 제출"로 남아 있다가, 채점기가 돌아오면 재채점을 걸지 않아도 차례대로 채점됩니다. 재채점은 <b>이미 판정이 난 제출</b>을 다시 돌릴 때 씁니다 (채점 오류 IE, 테스트케이스를 고친 문제).</span></div>

  <h2 style="font-size:17px; margin:20px 0 10px">새 재채점</h2>
  <form method="get" class="sfpc-rowform" style="gap:8px; margin-bottom:8px"><input type="hidden" name="tab" value="rejudge">
    <label class="small">어느 묶음 <select name="set" onchange="this.form.submit()"><?php foreach ($rjSets as $id => $t): ?><option value="<?= $id ?>"<?= $id === $selSet ? ' selected' : '' ?>><?= h($t) ?></option><?php endforeach; ?></select></label>
    <span class="small muted">이 묶음의 채점 오류(IE) <?= $ieN ?>건</span></form>
  <form method="post" class="sfpc-form" style="max-width:640px" onsubmit="return confirm('재채점을 시작할까요?\n끝날 때까지 순위표는 예전 판정 그대로이고, 끝난 뒤 바뀐 것을 보고 적용하거나 취소할 수 있습니다.')">
    <?= sfpc_csrf_field() ?><input type="hidden" name="act" value="rj_start"><input type="hidden" name="set" value="<?= $selSet ?>">
    <div class="row">
      <div class="field"><label for="rjp">문제</label><select id="rjp" name="problem"><option value="0">모든 문제</option>
        <?php $sp_ = sfpc_set_problems($selSet); $sl_ = sfpc_labels($sp_); foreach ($sp_ as $i => $pp): ?><option value="<?= (int)$pp['id'] ?>"><?= $sl_[$i]['label'] ?> · <?= h($pp['title']) ?></option><?php endforeach; ?></select></div>
      <div class="field"><label for="rjt">팀</label><select id="rjt" name="team_user"><option value="0">모든 팀</option>
        <?php foreach (all("SELECT team_name, account_user_id FROM sfpc_teams WHERE contest = ? AND account_user_id > 0 ORDER BY team_name", [SFPC_CONTEST]) as $tt): ?><option value="<?= (int)$tt['account_user_id'] ?>"><?= h($tt['team_name']) ?></option><?php endforeach; ?></select></div>
    </div>
    <div class="field"><label>어떤 제출을</label>
      <div class="sfpc-way" style="flex-direction:column">
        <?php foreach (SFPC_REJUDGE_SCOPE as $k => $lab): ?><label><input type="radio" name="scope" value="<?= $k ?>"<?= $k === 'all' ? ' checked' : '' ?>><span><b><?= h($lab) ?></b>
          <small><?= ['all' => '테스트케이스나 제한 시간을 고쳤을 때. 정답이 오답으로 바뀔 수도 있습니다.', 'wrong' => '정답은 그대로 두고, 틀렸던 제출만 다시 봅니다.', 'ie' => '서버가 폭주해 채점 오류가 난 제출만. 보통 "끝나는 대로 적용"과 함께 씁니다.'][$k] ?></small></span></label><?php endforeach; ?>
      </div></div>
    <label class="small" style="display:block; margin:6px 0 12px"><input type="checkbox" name="auto" value="1"> <b>끝나는 대로 적용</b> — 바뀐 것을 확인하지 않고 바로 순위표에 넣습니다</label>
    <div class="btnrow"><button class="btn primary">재채점 시작</button></div>
  </form>

  <h2 style="font-size:17px; margin:26px 0 10px">재채점 묶음</h2>
  <?php if (!$batches): ?><div class="empty">아직 재채점한 적이 없습니다.</div><?php endif; ?>
  <?php foreach ($batches as $b): $info = sfpc_rejudge_info((int)$b['id']); $run = $b['status'] === 'running'; $fin = $info['done'] >= $info['total']; if ($run && !$fin) $anyRun = true; ?>
    <div class="sfpc-rj <?= $run ? 'running' : '' ?>">
      <h3>#<?= (int)$b['id'] ?> · <?= h($b['label']) ?>
        <span class="sfpc-flag"><?= $run ? ($fin ? '채점 끝 — 적용을 기다림' : '채점 중 ' . $info['done'] . ' / ' . $info['total']) : ($b['status'] === 'applied' ? '적용됨' : '취소됨') ?></span></h3>
      <p class="small muted" style="margin:0"><?= h(substr($b['created_at'], 5, 11)) ?> · <?= $info['total'] ?>건<?= (int)$b['auto_apply'] ? ' · 끝나는 대로 적용' : '' ?> · 판정이 바뀐 제출 <b><?= $info['changed'] ?></b>건</p>
      <?php if ($b['status'] !== 'canceled' && $info['changes']): ?><div class="sfpc-rj-matrix"><?php foreach ($info['changes'] as $k => $n): [$o, $nw] = explode('>', $k); ?>
        <span class="<?= $o !== $nw ? 'chg' : '' ?>"><?= h(sfpc_verdict_label($o)) ?><?= $o !== $nw ? ' → ' . h(sfpc_verdict_label($nw)) : ' (그대로)' ?> <?= $n ?>건</span><?php endforeach; ?></div><?php endif; ?>
      <?php if ($run && $info['rows']): ?><details><summary class="small">판정이 바뀐 제출 보기</summary><div class="tablewrap" style="margin-top:6px"><table class="list">
        <thead><tr><th>제출</th><th>팀</th><th>문제</th><th>예전</th><th>새</th></tr></thead><tbody>
        <?php foreach ($info['rows'] as $r): ?><tr><td><a href="../results.php?id=<?= (int)$r['id'] ?>">#<?= (int)$r['id'] ?></a> <span class="small muted"><?= h(substr($r['created_at'], 11, 5)) ?></span></td><td><?= h($r['team_name'] ?? '–') ?></td><td><?= h($r['title']) ?></td><td><?= h(sfpc_verdict_label($r['o'])) ?></td><td><b><?= h(sfpc_verdict_label($r['n'])) ?></b></td></tr><?php endforeach; ?>
        </tbody></table></div></details><?php endif; ?>
      <?php if ($run): ?><form method="post" class="btnrow" style="margin-top:8px"><?= sfpc_csrf_field() ?><input type="hidden" name="bid" value="<?= (int)$b['id'] ?>">
        <button class="btn primary sm" name="act" value="rj_apply" <?= $fin ? '' : 'disabled' ?> onclick="return confirm('새 판정을 순위표에 넣을까요?')">적용 — 새 판정을 순위에 반영</button>
        <button class="btn sm" name="act" value="rj_cancel" onclick="return confirm('이 재채점을 취소하고 모든 제출을 예전 판정으로 되돌릴까요?')">취소 — 예전 판정으로 되돌리기</button></form><?php endif; ?>
    </div>
  <?php endforeach; ?>
  <?php if ($anyRun): ?><p class="small muted">채점 중인 묶음이 있어 10초마다 새로 고칩니다.</p><script>setTimeout(function () { if (!document.querySelector('details[open]')) location.reload(); }, 10000);</script><?php endif; ?>

<?php elseif ($tab === 'log'):
  /* ── 변경 기록 ── */
  $only = (string)($_GET['by'] ?? '');
  $w = "l.contest = ?"; $a = [SFPC_CONTEST];
  if ($only === 'admin') $w .= " AND l.by_admin = 1";
  $rows = all("SELECT l.*, t.team_name, t.school_name, t.id AS tid, c.name AS coach_name
               FROM sfpc_log l
               LEFT JOIN sfpc_teams t ON t.id = l.team_id
               LEFT JOIN sfpc_coaches c ON c.user_id = l.coach_user_id
               WHERE $w ORDER BY l.id DESC LIMIT 300", $a);
?>
  <?php /* 붙여넣기 시도 (12/23) — 막힌 붙여넣기 창이 뜬 횟수. 제출하지 않아도 남는다 */
    $ptRows = all("SELECT p.user_id, COUNT(*) n, MAX(p.created_at) last_at, COUNT(DISTINCT p.problem_id) probs, u.login_id, u.name, t.team_name
                   FROM sfpc_paste_try p LEFT JOIN users u ON u.id = p.user_id LEFT JOIN sfpc_teams t ON t.account_user_id = p.user_id AND t.contest = ?
                   GROUP BY p.user_id ORDER BY n DESC, last_at DESC LIMIT 200", [SFPC_CONTEST]); ?>
  <details class="card pad" id="pasteTries" style="margin-bottom:14px"<?= $ptRows ? ' open' : '' ?>>
    <summary><b>붙여넣기 시도</b> <span class="small muted">바깥에서 복사한 글을 붙여넣으려 해서 안내 창이 뜬 횟수 · <?= count($ptRows) ?>계정</span></summary>
    <?php if (!$ptRows): ?><p class="small muted" style="margin:10px 0 0">아직 없습니다.</p><?php else: ?>
    <div class="scrollx" style="border:0; margin-top:10px"><table class="list">
      <thead><tr><th>팀 · 계정</th><th class="num">시도</th><th class="num">문제 수</th><th>마지막</th></tr></thead><tbody>
      <?php foreach ($ptRows as $r): ?>
        <tr><td><?= h($r['team_name'] ?: ($r['name'] ?: '?')) ?> <span class="small muted"><?= h((string)$r['login_id']) ?></span></td>
          <td class="num"><b><?= (int)$r['n'] ?></b></td><td class="num"><?= (int)$r['probs'] ?></td><td class="small"><?= h(substr((string)$r['last_at'], 5, 11)) ?></td></tr>
      <?php endforeach; ?></tbody></table></div>
    <p class="small muted" style="margin:8px 0 0">이 사이트 안에서 복사한 글(자기 코드 · 문제 · 예제)을 붙여넣은 것은 세지 않습니다. 실수로 한두 번 뜬 것일 수 있으니 횟수만으로 판단하지 마세요.</p>
    <?php endif; ?>
  </details>

  <div class="sfpc-subtabs" style="margin-bottom:14px">
    <a class="<?= $only === '' ? 'on' : '' ?>" href="?tab=log">전체</a>
    <a class="<?= $only === 'admin' ? 'on' : '' ?>" href="?tab=log&by=admin">운영진이 바꾼 것만</a>
  </div>
  <?php if (!$rows): ?>
    <div class="empty">아직 기록이 없습니다.</div>
  <?php else: ?>
    <p class="small muted" style="margin:0 0 10px">최근 <?= count($rows) ?>건 · 신청, 수정, 취소, 운영진 조정이 모두 남습니다. 기록은 지워지지 않습니다.</p>
    <div class="scrollx" style="border:0"><table class="list">
      <thead><tr><th>언제</th><th>누가</th><th>무엇을</th><th>대상</th><th>바뀐 내용</th></tr></thead>
      <tbody>
      <?php foreach ($rows as $l): ?>
        <tr>
          <td class="num" style="white-space:nowrap"><?= h(substr((string)$l['created_at'], 0, 16)) ?></td>
          <td style="white-space:nowrap"><?= h($l['actor_name']) ?><?= (int)$l['by_admin'] ? ' <span class="sfpc-flag">운영진</span>' : '' ?></td>
          <td style="white-space:nowrap"><?= h(SFPC_LOG_NAME[$l['action']] ?? $l['action']) ?></td>
          <td class="small"><?php if ($l['tid']): ?><a href="?tab=teams&status=all&q=<?= rawurlencode((string)$l['team_name']) ?>"><?= h((string)$l['team_name']) ?></a>
              <div class="muted"><?= h((string)$l['school_name']) ?></div>
            <?php else: ?>지도교사 <?= h((string)$l['coach_name']) ?><?php endif; ?></td>
          <td class="small"><?= nl2br(h($l['detail'])) ?></td>
        </tr>
      <?php endforeach; ?>
      </tbody>
    </table></div>
  <?php endif; ?>

<?php elseif ($tab === 'schools'):
  /* ── 학교 목록 ── */
  $cnt = all("SELECT region, level, COUNT(*) AS n FROM sfpc_schools GROUP BY region, level");
  $by = []; $total = 0;
  foreach ($cnt as $r) { $by[$r['region']][$r['level']] = (int)$r['n']; $total += (int)$r['n']; }
  $at = sfpc_setting('sfpc_schools_at');
  $hasKey = sfpc_setting('sfpc_neis_key') !== '';
?>
  <p style="margin:0 0 18px">신청 양식의 학교 찾기에 쓰는 목록입니다. 지금 <b><?= number_format($total) ?></b>곳이 들어 있습니다<?= $at !== '' ? ' (' . h(fmt_dt($at)) . ' 갱신)' : '' ?>.
    <?php if (!$total): ?><br><span class="bad-text">목록이 비어 있으면 신청자가 학교 이름을 모두 직접 입력하게 됩니다.</span><?php endif; ?></p>

  <div class="sec" style="margin-top:0">
    <h2>기본 목록</h2>
    <p class="desc">프로그램에 함께 들어 있는 전국 중학교 · 고등학교 목록입니다. 설치하면 자동으로 들어가고, 목록이 꼬였을 때 여기서 다시 넣을 수 있습니다.
      접수된 팀은 그대로입니다. 고등학교 유형(일반고 · 특성화고 등)은 들어 있지 않습니다.<br>
      출처: <?= h(SFPC_SCHOOLS_SOURCE) ?></p>
    <form method="post">
      <?= sfpc_csrf_field() ?><input type="hidden" name="act" value="bundled">
      <button class="btn" type="submit">기본 목록 다시 넣기</button>
    </form>
  </div>

  <div class="sec">
    <h2>나이스에서 받아오기</h2>
    <p class="desc">나이스 교육정보 개방 포털(open.neis.go.kr)의 학교기본정보에서 전국 중학교 · 고등학교를 받아옵니다.
      인증키는 그 포털에 가입한 뒤 "인증키 신청"에서 받습니다. 다시 받으면 바뀐 학교 정보만 고쳐지고, 접수된 팀은 그대로입니다.</p>
    <form method="post" class="searchbar">
      <?= sfpc_csrf_field() ?><input type="hidden" name="act" value="neis">
      <input type="text" name="neis_key" placeholder="<?= $hasKey ? '저장된 인증키를 씁니다 (바꾸려면 입력)' : '나이스 인증키' ?>" style="max-width:360px" autocomplete="off">
      <button class="btn primary" type="submit">받아오기</button>
    </form>
  </div>

  <div class="sec">
    <h2>CSV 파일로 올리기</h2>
    <p class="desc">서버에서 나이스에 연결되지 않을 때 씁니다. 첫 줄에 열 이름이 있어야 합니다 —
      <b>학교명</b>, <b>소재지명</b>(또는 시도 · 시도교육청명), <b>학교종류명</b>(또는 학교급구분: 중학교 · 고등학교), 그리고 있으면 고등학교구분명 · 도로명주소.
      공공데이터포털의 전국초중등학교위치표준데이터 CSV 를 그대로 올려도 됩니다.</p>
    <form method="post" enctype="multipart/form-data" class="searchbar">
      <?= sfpc_csrf_field() ?><input type="hidden" name="act" value="csv">
      <input type="file" name="file" accept=".csv,text/csv" required>
      <button class="btn" type="submit">올리기</button>
    </form>
  </div>

  <?php if ($total): ?>
  <div class="sec">
    <h2>지역별 학교 수</h2>
    <div class="scrollx" style="display:inline-block; margin-top:10px"><table class="sfpc-grid" style="min-width:0">
      <thead><tr><th>지역</th><th>중학교</th><th>고등학교</th></tr></thead>
      <tbody><?php foreach (SFPC_REGIONS as $r): ?>
        <tr><td><?= h($r) ?></td><td><?= number_format($by[$r]['middle'] ?? 0) ?></td><td><?= number_format($by[$r]['high'] ?? 0) ?></td></tr>
      <?php endforeach; ?></tbody>
    </table></div>
  </div>
  <?php endif; ?>

<?php else:
  /* ── 설정 ── */
  $dt = fn(string $k) => str_replace(' ', 'T', substr(sfpc_setting($k), 0, 16));
?>
  <form method="post" class="sfpc-form">
    <?= sfpc_csrf_field() ?><input type="hidden" name="act" value="settings">

    <fieldset>
      <legend>기본 정보</legend>
      <div class="row">
        <div class="field"><label for="st">SFPC 이름</label>
          <input type="text" id="st" name="title" maxlength="40" value="<?= h(sfpc_setting('sfpc_title')) ?>"></div>
        <div class="field" style="max-width:200px"><label for="sh">개최 지역 <span class="hint" style="display:inline">이 지역 학생 팀만 오프라인 선택</span></label>
          <select id="sh" name="host_region"><?php foreach (SFPC_REGIONS as $r): ?>
            <option<?= sfpc_setting('sfpc_host_region') === $r ? ' selected' : '' ?>><?= h($r) ?></option><?php endforeach; ?></select></div>
      </div>
      <div class="row">
        <div class="field"><label for="sf">접수 시작</label>
          <input type="datetime-local" id="sf" name="apply_from" value="<?= h($dt('sfpc_apply_from')) ?>"></div>
        <div class="field"><label for="se">접수 마감</label>
          <input type="datetime-local" id="se" name="apply_to" value="<?= h($dt('sfpc_apply_to')) ?>"></div>
      </div>
      <div class="field" style="max-width:340px"><label for="sd">티셔츠 조사 마감 <span class="hint" style="display:inline">비워 두면 마감 없음</span></label>
        <input type="datetime-local" id="sd" name="shirt_due" value="<?= h($dt('sfpc_shirt_due')) ?>">
        <span class="hint">이 뒤에 오프라인으로 접수하거나 바꾸는 팀에게 "티셔츠를 받지 못할 수 있다"고 안내합니다. 변경 자체는 막지 않습니다.</span></div>
      <div class="field" style="max-width:340px"><label for="so">현장 참가 선택 마감 <span class="hint" style="display:inline">비워 두면 마감 없음</span></label>
        <input type="hidden" name="onsite_due_sent" value="1">
        <input type="datetime-local" id="so" name="onsite_due" value="<?= h($dt('sfpc_onsite_due')) ?>">
        <span class="hint">이 시각부터 <?= h(sfpc_setting('sfpc_host_region')) ?> 학생 팀이 새로 현장 참가를 고르지 못합니다(온라인만). 이미 현장으로 접수한 팀은 그대로이고, 운영자는 팀 수정에서 계속 바꿀 수 있습니다.<?= sfpc_onsite_closed() ? ' <b>지금 마감된 상태입니다.</b>' : '' ?></span></div>
      <div class="field"><label for="sc">문의 이메일</label>
        <input type="text" id="sc" name="contact" maxlength="100" value="<?= h(sfpc_setting('sfpc_contact')) ?>" style="max-width:340px"></div>
    </fieldset>

    <fieldset>
      <legend>화면 공개</legend>
      <label class="chk" style="margin-bottom:10px"><input type="checkbox" name="site" value="1"<?= sfpc_setting('sfpc_site') === '1' ? ' checked' : '' ?>>
        SFPC 전용 사이트로 쓰기 <span class="muted">— 위쪽 메뉴가 접수 · 공부하기 · 준비하기 · 도전하기 · 스코어보드가 되고, 문제 모음 · 채점 결과 · 수업 · 평가는 운영진에게만 보입니다</span></label>
      <input type="hidden" name="menu_on" value="1">
      <label class="chk" style="margin-bottom:10px"><input type="checkbox" name="landing_on" value="1"<?= sfpc_setting('sfpc_landing_on') === '1' ? ' checked' : '' ?>>
        사이트 첫 화면을 SFPC 안내 화면으로 <a href="../sfpc_landing.php" target="_blank" rel="noopener" style="margin-left:6px">미리 보기</a></label>
      <label class="chk" style="margin-bottom:10px"><input type="checkbox" name="account_open" value="1"<?= sfpc_setting('sfpc_account_open') === '1' ? ' checked' : '' ?>>
        팀 계정 나눠 주기 <span class="muted">— 켜면 지도교사의 "내 팀" 화면에 팀 아이디가 보이고, 비밀번호를 정할 수 있습니다</span></label>
      <label class="chk" style="margin-bottom:10px"><input type="checkbox" name="study_open" value="1"<?= sfpc_setting('sfpc_study_open') === '1' ? ' checked' : '' ?>>
        공부하기 공개</label>
      <label class="chk" style="margin-bottom:10px"><input type="checkbox" name="ready_open" value="1"<?= sfpc_setting('sfpc_ready_open') === '1' ? ' checked' : '' ?>>
        준비하기 공개</label>
      <label class="chk" style="margin-bottom:10px"><input type="checkbox" name="contest_open" value="1"<?= sfpc_setting('sfpc_contest_open') === '1' ? ' checked' : '' ?>>
        도전하기 공개</label>
      <label class="chk" style="margin-bottom:10px"><input type="checkbox" name="board_open" value="1"<?= sfpc_setting('sfpc_board_open') === '1' ? ' checked' : '' ?>>
        스코어보드 공개</label>
      <p class="small muted" style="margin:0 0 16px">공개하지 않은 화면은 "준비 중" 안내만 보입니다. 운영진 계정으로는 공개 전에도 들어가 볼 수 있습니다.</p>
    </fieldset>

    <fieldset>
      <legend>붙여넣기</legend>
      <?php foreach (['paste_kichul' => '기출문제', 'paste_study' => '공부하기', 'paste_ready' => '준비하기 (1~4회 모두)', 'paste_contest' => '도전하기'] as $pk => $pn): ?>
      <label class="chk" style="margin-bottom:10px"><input type="checkbox" name="<?= $pk ?>" value="1"<?= sfpc_setting('sfpc_' . $pk) !== '0' ? ' checked' : '' ?>>
        <?= $pn ?> — 붙여넣기 허용</label>
      <?php endforeach; ?>
      <p class="small muted" style="margin:0 0 16px">끄면 그 단계의 문제 화면에서 코딩 창에 붙여넣기와 끌어다 놓기가 막히고, 시도한 횟수가 제출 기록에 남습니다.
        자기가 쓰던 코드와 "이전 제출" 불러오기는 그대로 됩니다. 브라우저 화면에서 막는 것이라 완전한 차단은 아닙니다.</p>
    </fieldset>

    <fieldset>
      <legend>방문자 화면 미리 보기</legend>
      <p class="small muted" style="margin:0 0 12px">접수 시기마다 방문자에게 보이는 모습입니다. 설정을 바꾸지 않고 운영진만 볼 수 있습니다. 새 창으로 열립니다.</p>
      <table class="sfpc-pvlinks">
        <tr><th>첫 화면</th><td>
          <a href="../sfpc_landing.php?as=before" target="_blank" rel="noopener">접수 전</a>
          <a href="../sfpc_landing.php?as=open" target="_blank" rel="noopener">접수 중</a>
          <a href="../sfpc_landing.php?as=closed" target="_blank" rel="noopener">마감 후</a></td></tr>
        <tr><th>접수 안내</th><td>
          <a href="../sfpc.php?as=before" target="_blank" rel="noopener">접수 전</a>
          <a href="../sfpc.php?as=open" target="_blank" rel="noopener">접수 중</a>
          <a href="../sfpc.php?as=closed" target="_blank" rel="noopener">마감 후</a></td></tr>
        <tr><th>준비 중 안내</th><td>
          <a href="../sfpc_study.php?as=guest" target="_blank" rel="noopener">공부하기</a>
          <a href="../sfpc_ready.php?as=guest" target="_blank" rel="noopener">준비하기</a>
          <a href="../sfpc_contest.php?as=guest" target="_blank" rel="noopener">도전하기</a>
          <a href="../sfpc_board.php?as=guest" target="_blank" rel="noopener">스코어보드</a>
          <span class="muted">공개 전에 방문자가 보는 화면</span></td></tr>
      </table>
      <p class="small muted" style="margin:12px 0 16px">지도교사 한 사람의 화면은 <a href="?tab=coaches">지도교사</a> 탭의 "관리 → 내 팀 화면 보기"에서 봅니다.</p>
    </fieldset>

    <fieldset>
      <legend>지역별 접수 현황</legend>
      <label class="chk"><input type="checkbox" name="region_open" value="1"<?= sfpc_region_open() ? ' checked' : '' ?>>
        "지역별 접수 현황" 화면 공개 <span class="muted small">— 시도별 접수 팀 · 인원을 지도와 표로 누구에게나 보여 줍니다 (표에 지역마다 가장 먼저 접수한 학교 이름이 하나씩 나옵니다. 팀명은 나오지 않습니다). 켜면 첫 화면의 "현재 접수" 아래와 접수 화면에 링크가 생깁니다 ·
        <a href="../sfpc_region.php" target="_blank" rel="noopener">화면 보기</a></span></label>
    </fieldset>

    <fieldset>
      <legend>SFPC 안내</legend>
      <label class="chk" style="margin-bottom:10px"><input type="checkbox" name="kichul_open" value="1"<?= sfpc_kichul_open() ? ' checked' : '' ?>>
        <span><b>기출문제 공개</b> — 위쪽 메뉴와 첫 화면 단계 칸에 "기출문제"가 생깁니다. 문제 번호 <?= SFPC_KICHUL_FROM ?>~<?= SFPC_KICHUL_TO ?>(연도 2자리 · 단계 1자리 · 순번)가 대상이고, 목록은 누구나 보며 문제 열람 · 제출은 로그인한 계정이 합니다. 끄면 운영진에게만 보입니다.</span></label>
      <label class="chk" style="margin-bottom:10px"><input type="checkbox" name="kichul_anon" value="1"<?= sfpc_setting('sfpc_kichul_anon') === '1' ? ' checked' : '' ?>>
        <span><b>기출문제를 로그인 없이 풀기</b> — 로그인하지 않은 방문자도 기출 문제에서 실행 · 제출할 수 있습니다. 방문자의 제출은 팀 계정의 제출보다 뒤에 채점하고, 채점 줄에
          <input type="number" name="kichul_anon_cap" min="1" max="500" value="<?= sfpc_anon_cap() ?>" style="width:5em; display:inline-block; padding:2px 6px">건 넘게 쌓여 있으면 "잠시 뒤 다시"로 돌려보냅니다.
          같은 곳(IP)에서는 <?= SFPC_ANON_IP_SEC ?>초에 <?= SFPC_ANON_IP_MAX ?>건까지 받습니다. 방문자의 기록은 <?= SFPC_ANON_KEEP_DAYS ?>일 뒤 지워집니다. 채점이 밀리면 이 칸을 끄면 바로 막힙니다.</span></label>
      <label class="chk" style="margin-bottom:10px"><input type="checkbox" name="dark" value="1"<?= sfpc_setting('sfpc_dark') === '1' ? ' checked' : '' ?>>
        <span><b>어두운 테마</b> — 접수 · 내 팀 · 문제 풀이 등 모든 화면을 첫 화면과 같은 색으로 보여 줍니다. 운영 화면은 밝은 채로 둡니다. 끄면 예전의 밝은 화면으로 돌아갑니다.</span></label>
      <label class="chk" style="margin-bottom:10px"><input type="checkbox" name="power" value="1"<?= sfpc_setting('sfpc_power') === '1' ? ' checked' : '' ?>>
        <span><b>코딩 창 꾸미기 허용</b> — 코딩 창 위에 "꾸미기" 단추가 생깁니다. 학생이 코딩 창 테마(SFPC · 밤 · 종이 · 칠판 · 고대비)를 고르고, 파워 모드(칠 때 효과 · 흔들림, 학생마다 처음에는 꺼져 있음)를 켤 수 있습니다. 끄면 단추가 사라지고 모두 기본 화면으로 봅니다.</span></label>
      <label class="chk" style="margin-bottom:10px"><input type="checkbox" name="about_open" value="1"<?= sfpc_about_open() ? ' checked' : '' ?>>
        "SFPC 안내" 화면 공개 <span class="muted small">— 위쪽 메뉴 맨 앞에 생기고, 접수 화면의 설명(SFPC는 무엇인가요 · 참가 구분 · 참가 방법)은 그 화면으로 옮겨 갑니다</span></label>
      <div class="field"><label for="sa">더 알아 두기 <span class="hint" style="display:inline">SFPC 안내 화면의 "영상과 자료" 아래에 붙는 글 · 마크다운 · 비워 두면 그 항목이 나오지 않습니다 · <a href="../sfpc_about.php" target="_blank">지금 화면 보기</a></span></label>
        <textarea id="sa" name="about" rows="10" style="width:100%" placeholder="예) ## 주관 · 후원&#10;&#10;- 주관: …&#10;- 후원: …&#10;&#10;## 시상&#10;&#10;…"><?= h(sfpc_setting('sfpc_about')) ?></textarea>
        <div class="btnrow" style="margin-top:8px"><button class="btn sm" type="button" data-preview="sa" data-empty="비어 있습니다. SFPC 안내 화면에 이 항목이 나오지 않습니다.">미리 보기</button>
          <span class="small muted">일정 · 참가 구분 · 팀 구성 · 지난 SFPC · 영상은 화면이 알아서 그립니다 (일정은 아래 "일정" 글을 따릅니다). 여기에는 주관 · 후원, 시상 방식처럼 따로 알릴 내용만 적습니다.</span></div>
        <div class="sfpc-preview sfpc-hide" id="pv-sa"><p class="cap">"더 알아 두기"에 이렇게 나옵니다</p><div class="md"></div></div></div>
    </fieldset>

    <fieldset>
      <legend>안내 문구</legend>
      <div class="field"><label for="ss">일정 <span class="hint" style="display:inline">접수 안내 화면과 준비 중 화면에 나옵니다 · 마크다운</span></label>
        <textarea id="ss" name="schedule" rows="5" style="width:100%" placeholder="- 공부하기: 1월 ○일 ~ ○일&#10;- 준비하기: 1월 ○일 10:00&#10;- 도전하기: 1월 ○일 10:00"><?= h(sfpc_setting('sfpc_schedule')) ?></textarea>
        <div class="btnrow" style="margin-top:8px"><button class="btn sm" type="button" data-preview="ss" data-empty="공부하기 · 준비하기 · 도전하기 일정은 곧 알려 드립니다.">미리 보기</button>
          <span class="small muted">저장하기 전에 어떻게 나오는지 봅니다</span></div>
        <div class="sfpc-preview sfpc-hide" id="pv-ss"><p class="cap">접수 안내 화면의 "일정"에 이렇게 나옵니다</p><div class="md"></div></div></div>
      <div class="field"><label for="sp">개인정보 수집 · 이용 안내 <span class="hint" style="display:inline">비워 두면 기본 문구가 나옵니다 · 마크다운</span></label>
        <textarea id="sp" name="privacy" rows="7" style="width:100%"><?= h(sfpc_setting('sfpc_privacy')) ?></textarea>
        <div class="btnrow" style="margin-top:8px"><button class="btn sm" type="button" data-preview="sp" data-empty="">미리 보기</button>
          <span class="small muted">저장하기 전에 어떻게 나오는지 봅니다</span></div>
        <div class="sfpc-preview sfpc-hide" id="pv-sp"><p class="cap">팀 신청 양식의 동의 칸에 이렇게 나옵니다</p><div class="sfpc-consent md" style="margin:0"></div></div></div>
      <div class="field"><label for="sg">인증 메일에 붙는 안내 <span class="hint" style="display:inline">지도교사 가입 인증 메일에서 인증번호 아래에 붙습니다 · 글자 그대로 나갑니다(마크다운 아님) · 비워 두면 붙이지 않습니다</span></label>
        <textarea id="sg" name="mail_guide" rows="12" style="width:100%"><?= h(sfpc_setting('sfpc_mail_guide')) ?></textarea>
        <span class="small muted">인증번호를 다시 요청할 때마다 같이 나갑니다. 공지사항을 고치면 여기도 같이 고쳐 주세요.</span></div>
    </fieldset>

    <fieldset class="sfpc-fs"><legend>문의 · 채팅방</legend>
      <div class="field"><label for="sam">문의 알림 받을 메일 <span class="hint" style="display:inline">새 <b>운영 문의</b>가 들어오면 이 주소들로 알림 메일이 갑니다 · 한 줄에 하나 · 10개까지 · 비워 두면 보내지 않습니다</span></label>
        <textarea id="sam" name="ask_mailto" rows="4" style="width:100%; max-width:520px" placeholder="name@example.com" spellcheck="false"><?= h(sfpc_setting('sfpc_ask_mailto')) ?></textarea>
        <span class="small muted">문제 문의는 메일로 알리지 않습니다(메뉴의 깜빡임만). 문의 한 건에 받는 사람 수만큼 메일이 나가고, 인증 메일과 하루 한도를 같이 씁니다.<?= sfpc_mail_on() ? '' : ' <b>지금은 메일 보내기가 꺼져 있어 알림도 나가지 않습니다.</b>' ?></span></div>
      <div class="field"><label for="scu">지도교사 채팅방 주소 <span class="hint" style="display:inline">카카오톡 오픈 채팅방 · SFPC 안내, 지도교사의 "내 팀" · 문의 화면, 팀 신청 직후에 링크가 나옵니다 · 비워 두면 나오지 않습니다</span></label>
        <input type="url" id="scu" name="chat_url" maxlength="200" placeholder="https://open.kakao.com/o/…" style="width:100%; max-width:520px" value="<?= h(sfpc_setting('sfpc_chat_url')) ?>"></div>
    </fieldset>

    <button class="btn primary" type="submit" style="padding:10px 24px">저장</button>
  </form>
  <script>
  /* 안내 문구 미리 보기 — 서버가 마크다운을 실제 화면과 같은 방식으로 바꿔 돌려준다. 저장은 하지 않는다. */
  document.querySelectorAll('[data-preview]').forEach(function (btn) {
    btn.addEventListener('click', function () {
      var ta = document.getElementById(btn.dataset.preview), box = document.getElementById('pv-' + btn.dataset.preview);
      var out = box.querySelector('.md'), text = ta.value.trim();
      box.classList.remove('sfpc-hide');
      if (text === '') {
        out.textContent = btn.dataset.empty || '비어 있습니다. 저장하면 기본 문구가 나옵니다.';
        return;
      }
      var fd = new FormData();
      fd.append('act', 'preview'); fd.append('text', text);
      fd.append('csrf', document.querySelector('input[name=csrf]').value);
      out.textContent = '불러오는 중…';
      fetch('sfpc.php', { method: 'POST', body: fd, credentials: 'same-origin' })
        .then(function (r) { return r.json(); })
        .then(function (d) { out.innerHTML = d.html; })
        .catch(function () { out.textContent = '미리 보기를 불러오지 못했습니다.'; });
    });
  });
  </script>
  <?php require_once __DIR__ . '/../sfpc_alert.php'; $al = sfpc_alert_conf(); $alSt = sfpc_alert_state();
        $alNow = array_merge(array_map(fn($e) => '채점 서버 "' . ($e['name'] ?? '') . '"', array_filter((array)$alSt['srv'], fn($e) => !empty($e['sent']))), !empty($alSt['watch']['sent']) ? ['지켜보는 주소'] : []); ?>
  <div class="sec" id="alert">
    <h2>서버 알림</h2>
    <p class="desc">켜 둔 채점 서버가 정해 둔 시간 넘게 응답하지 않으면 알리고, 돌아오면 다시 알립니다. 같은 장애는 처음 한 번, 그 뒤 한 시간마다 한 번만 알립니다.
      알림만 보냅니다 — 서버를 다시 켜는 일은 사람이 합니다. 채점 일꾼이 1분마다 살핍니다.
      <?php if ($alNow): ?><br><b style="color:#c0392b">지금 알림이 나가 있는 것: <?= h(implode(', ', $alNow)) ?></b><?php endif; ?></p>
    <form method="post" autocomplete="off">
      <?= sfpc_csrf_field() ?><input type="hidden" name="act" value="alert_save">
      <div class="field"><label for="ald">디스코드 웹후크 주소 <span class="hint" style="display:inline"><?= $al['discord'] !== '' ? '<b>저장되어 있습니다</b> · 바꿀 때만 새 주소를 붙여 넣으세요' : '아직 없습니다' ?></span></label>
        <input type="password" id="ald" name="alert_discord" maxlength="300" autocomplete="new-password" spellcheck="false" placeholder="<?= $al['discord'] !== '' ? '(저장된 주소를 그대로 씁니다)' : 'https://discord.com/api/webhooks/…' ?>" style="width:100%; max-width:520px">
        <span class="small muted">디스코드 채널 설정 → 연동 → 웹후크 → "웹후크 URL 복사". 이 주소를 아는 사람은 누구나 그 방에 글을 올릴 수 있으니 비밀번호처럼 다뤄 주세요. 저장한 뒤에는 화면에 다시 보이지 않습니다.
        <?php if ($al['discord'] !== ''): ?><label style="display:inline; margin-left:8px"><input type="checkbox" name="alert_discord_del" value="1"> 저장된 주소 지우기</label><?php endif; ?></span></div>
      <div class="field"><label for="alm">알림 받을 메일 <span class="hint" style="display:inline">한 줄에 하나 · 5개까지 · 비워 두면 메일로는 보내지 않습니다</span></label>
        <textarea id="alm" name="alert_mailto" rows="2" style="width:100%; max-width:520px" placeholder="name@example.com" spellcheck="false"><?= h(implode("\n", $al['mailto'])) ?></textarea>
        <span class="small muted">인증 메일과 같은 통로 · 같은 하루 한도를 씁니다.<?= sfpc_mail_on() ? '' : ' <b>지금은 메일 보내기가 꺼져 있습니다.</b>' ?></span></div>
      <div class="field"><label for="alw">지켜볼 주소 <span class="hint" style="display:inline">다른 서버가 살아 있는지 이 서버가 1분마다 열어 봅니다 · 비워 두면 하지 않습니다</span></label>
        <input type="url" id="alw" name="alert_watch" maxlength="200" placeholder="https://sfpc.kr/sfpc_health.php" style="width:100%; max-width:520px" value="<?= h($al['watch']) ?>">
        <span class="small muted">서버는 자기가 죽은 것을 스스로 알릴 수 없습니다. 시험 서버에는 본서버 주소를 적어 두세요.</span></div>
      <div class="field"><label for="aln">몇 분 응답이 없으면 알릴까요</label>
        <input type="number" id="aln" name="alert_min" min="1" max="30" value="<?= (int)$al['min'] ?>" style="width:90px"> 분</div>
      <button class="btn primary" type="submit">저장</button>
    </form>
    <form method="post" style="margin-top:10px">
      <?= sfpc_csrf_field() ?><input type="hidden" name="act" value="alert_test">
      <button class="btn" type="submit"<?= sfpc_alert_on($al) ? '' : ' disabled' ?>>시험 알림 보내기</button>
      <span class="small muted">저장된 설정으로 지금 한 건을 보냅니다.</span>
    </form>
  </div>
<?php endif; ?>
</div>
<?php page_foot('../'); ?>
