<?php
/* ═══════════════════════════════════════════════
   sfpc_alert.php — [SFPC] 서버 알림 (12/27)

   12/26 저녁 채점 서버가 멈췄는데 예비 서버가 채점을 받아 주어 하루 동안 아무도 몰랐다.
   멈춘 것을 사람에게 알린다. 살리는 것은 사람이 한다(자동으로 재시작하지 않는다).

     ① 채점 서버   채점 일꾼(judge-worker)이 1분마다 본다. 켜 둔 채점 서버가 N분 넘게 응답이 없으면 알리고, 돌아오면 다시 알린다.
     ② 다른 서버   "지켜볼 주소"를 적어 두면 채점 일꾼이 1분마다 그 주소를 열어 본다. N번 잇달아 실패하면 알린다.
                   본서버는 자기가 죽은 것을 스스로 알릴 수 없으므로 시험 서버가 sfpc.kr/sfpc_health.php 를 지켜보게 한다.

   알림은 디스코드 웹후크와 메일로 나간다. 둘은 따로 움직인다(하나가 실패해도 다른 하나는 간다).
   같은 장애는 처음 한 번, 그 뒤 한 시간마다 한 번, 돌아왔을 때 한 번만 알린다.

   웹후크 주소는 그것만 알면 누구나 그 방에 글을 올릴 수 있는 값이다. DB 가 아니라 DATA_DIR/sfpc-alert.json(주인만 읽기)에 둔다
   — 백업 파일에 들어가지 않고, 백업을 다른 서버에 풀어도 알림이 나가지 않는다. 화면에는 다시 보여 주지 않는다.
   ═══════════════════════════════════════════════ */
declare(strict_types=1);
if (!defined('DATA_DIR')) { http_response_code(404); exit; }   /* 직접 열 수 없다 */

const SFPC_ALERT_FILE   = DATA_DIR . '/sfpc-alert.json';
const SFPC_ALERT_STATE  = DATA_DIR . '/sfpc-alert-state.json';
const SFPC_ALERT_REMIND = 3600;    /* 계속 죽어 있으면 이 간격(초)으로 다시 알린다 */
const SFPC_ALERT_DISCORD_RE = '#^https://(?:discord\.com|discordapp\.com|canary\.discord\.com|ptb\.discord\.com)/api/webhooks/\d{5,25}/[A-Za-z0-9_-]{20,120}$#';

function sfpc_alert_conf(): array {
  $d = ['discord' => '', 'mailto' => [], 'watch' => '', 'min' => 2, 'label' => ''];
  $j = is_file(SFPC_ALERT_FILE) ? json_decode((string)@file_get_contents(SFPC_ALERT_FILE), true) : null;
  if (!is_array($j)) return $d;
  $c = array_intersect_key($j, $d) + $d;
  $c['discord'] = (string)$c['discord']; $c['watch'] = (string)$c['watch']; $c['label'] = (string)$c['label'];
  $c['mailto'] = array_values(array_filter(array_map('strval', (array)$c['mailto'])));
  $c['min'] = max(1, min(30, (int)$c['min']));
  return $c;
}
function sfpc_alert_save(array $c): bool {
  $tmp = SFPC_ALERT_FILE . '.tmp';
  if (@file_put_contents($tmp, json_encode($c, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)) === false) return false;
  @chmod($tmp, 0600);
  return @rename($tmp, SFPC_ALERT_FILE);
}
function sfpc_alert_on(?array $c = null): bool { $c ??= sfpc_alert_conf(); return $c['discord'] !== '' || $c['mailto']; }

function sfpc_alert_state(): array {
  $j = is_file(SFPC_ALERT_STATE) ? json_decode((string)@file_get_contents(SFPC_ALERT_STATE), true) : null;
  return is_array($j) ? $j + ['srv' => [], 'all' => null, 'watch' => null] : ['srv' => [], 'all' => null, 'watch' => null];
}
function sfpc_alert_state_save(array $s): void {
  @file_put_contents(SFPC_ALERT_STATE . '.tmp', json_encode($s, JSON_UNESCAPED_UNICODE));
  @rename(SFPC_ALERT_STATE . '.tmp', SFPC_ALERT_STATE);
}

/* 디스코드 방에 한 줄. 돌려주는 값: '' 이면 보냈다, 아니면 까닭 */
function sfpc_alert_post(string $url, string $text): string {
  if (!function_exists('curl_init')) return 'curl 이 없습니다';
  $ch = curl_init($url);
  curl_setopt_array($ch, [
    CURLOPT_RETURNTRANSFER => true, CURLOPT_POST => true, CURLOPT_CONNECTTIMEOUT => 4, CURLOPT_TIMEOUT => 7,
    CURLOPT_HTTPHEADER => ['Content-Type: application/json'],
    CURLOPT_POSTFIELDS => json_encode(['content' => mb_substr($text, 0, 1800), 'allowed_mentions' => ['parse' => []]], JSON_UNESCAPED_UNICODE),
  ]);
  $body = curl_exec($ch); $err = curl_error($ch); $http = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
  curl_close($ch);
  if ($body === false) return preg_replace('#https?://\S+#', '(주소)', $err) ?: '연결하지 못했습니다';     /* 오류 글에 주소가 섞여 나오지 않게 */
  return $http >= 200 && $http < 300 ? '' : 'HTTP ' . $http;
}
/* 알림 한 건을 켜 둔 통로 모두로 보낸다. 돌려주는 값: ['discord' => ''|'off'|까닭, 'mail' => ''|'off'|까닭] */
function sfpc_alert_send(string $text, ?array $c = null): array {
  $c ??= sfpc_alert_conf();
  $head = $c['label'] !== '' ? '[' . $c['label'] . '] ' : '';
  $out = ['discord' => 'off', 'mail' => 'off'];
  if ($c['discord'] !== '') { try { $out['discord'] = sfpc_alert_post($c['discord'], $head . $text); } catch (Throwable $e) { $out['discord'] = '보내지 못했습니다'; } }
  if ($c['mailto']) {
    try {
      if (!function_exists('sfpc_mail_send')) require_once __DIR__ . '/sfpc_lib.php';
      $errs = [];
      $subj = '[SFPC 서버 알림] ' . $head . preg_replace('/\s+/u', ' ', mb_substr(strtok($text, "\n") ?: $text, 0, 60));
      $body = $head . str_replace("\n", "\r\n", $text) . "\r\n\r\n" . date('Y-m-d H:i:s') . "\r\n이 메일은 운영 > SFPC > 설정의 \"서버 알림\"에 적힌 주소로 나갑니다.\r\n";
      foreach ($c['mailto'] as $to) { $e = sfpc_mail_send($to, $subj, $body, 'alert'); if ($e !== '') $errs[$e] = 1; }
      $out['mail'] = $errs ? (isset($errs['off']) ? '메일 보내기가 꺼져 있습니다' : implode(', ', array_keys($errs))) : '';
    } catch (Throwable $e) { $out['mail'] = '보내지 못했습니다'; }
  }
  return $out;
}

function sfpc_alert_dur(int $sec): string {
  if ($sec < 90) return $sec . '초';
  if ($sec < 5400) return (int)round($sec / 60) . '분';
  $h = intdiv($sec, 3600); $m = intdiv($sec % 3600, 60);
  return $h . '시간' . ($m ? ' ' . $m . '분' : '');
}

/* ① 채점 서버. $servers: [['key','name','on','reserve','alive','down_since','err'], …] — 채점 일꾼이 아는 그대로.
   $send 는 시험에서 바꿔 끼운다. 보낸 글 목록을 돌려준다. */
function sfpc_alert_judge(array $servers, array &$st, array $c, int $now, callable $send): array {
  $sent = []; $lim = $c['min'] * 60;
  $on = array_values(array_filter($servers, fn($s) => !empty($s['on'])));
  $alive = array_filter($on, fn($s) => !empty($s['alive']));
  $mainAlive = array_filter($alive, fn($s) => empty($s['reserve']));
  $how = !$alive ? '살아 있는 채점 서버가 없습니다.' : ($mainAlive ? '다른 채점 서버가 채점하고 있습니다.' : '예비 서버가 채점하고 있습니다.');
  $keys = [];
  foreach ($on as $s) {
    $k = (string)$s['key']; $keys[$k] = 1;
    if (empty($s['alive'])) {
      $e = $st['srv'][$k] ?? ['since' => (int)($s['down_since'] ?? 0) ?: $now, 'sent' => 0, 'last' => 0];
      $e['name'] = (string)$s['name'];
      $why = trim((string)($s['err'] ?? '')); $why = $why !== '' ? "\n마지막 오류: " . mb_substr($why, 0, 150) : '';
      if (!$e['sent'] && $now - $e['since'] >= $lim) {
        $sent[] = $t = '🔴 채점 서버 "' . $e['name'] . '" 응답 없음 — ' . sfpc_alert_dur($now - $e['since']) . '째. ' . $how . $why;
        $send($t); $e['sent'] = $e['last'] = $now;
      } elseif ($e['sent'] && $now - $e['last'] >= SFPC_ALERT_REMIND) {
        $sent[] = $t = '🔴 채점 서버 "' . $e['name'] . '" 아직 응답 없음 — ' . sfpc_alert_dur($now - $e['since']) . '째. ' . $how;
        $send($t); $e['last'] = $now;
      }
      $st['srv'][$k] = $e;
    } elseif (isset($st['srv'][$k])) {
      $e = $st['srv'][$k];
      if (!empty($e['sent'])) { $sent[] = $t = '🟢 채점 서버 "' . (string)$s['name'] . '" 복구됨 — ' . sfpc_alert_dur($now - (int)$e['since']) . ' 동안 멈춰 있었습니다.'; $send($t); }
      unset($st['srv'][$k]);
    }
  }
  foreach (array_keys($st['srv']) as $k) if (!isset($keys[$k])) unset($st['srv'][$k]);     /* 지웠거나 꺼 둔 서버는 잊는다 */
  /* 하나도 안 살아 있다 — 채점이 멈춘 것이라 따로 한 번 더, 더 눈에 띄게 */
  if ($on && !$alive) {
    $a = $st['all'] ?: ['since' => $now, 'sent' => 0, 'last' => 0];
    if ((!$a['sent'] && $now - $a['since'] >= $lim) || ($a['sent'] && $now - $a['last'] >= SFPC_ALERT_REMIND)) {
      $sent[] = $t = '🚨 채점이 멈췄습니다 — 켜 둔 채점 서버 ' . count($on) . '대가 모두 응답하지 않습니다 (' . sfpc_alert_dur($now - $a['since']) . '째). 제출은 대기열에 쌓이고 있습니다.';
      $send($t); $a['sent'] = $a['sent'] ?: $now; $a['last'] = $now;
    }
    $st['all'] = $a;
  } elseif ($st['all']) {
    if (!empty($st['all']['sent'])) { $sent[] = $t = '🟢 채점이 다시 돌아갑니다 — ' . sfpc_alert_dur($now - (int)$st['all']['since']) . ' 동안 멈춰 있었습니다.'; $send($t); }
    $st['all'] = null;
  }
  return $sent;
}

/* ② 지켜볼 주소를 한 번 열어 본다. 돌려주는 값: '' 이면 멀쩡하다, 아니면 까닭.
   sfpc_health.php 는 채점 일꾼이 멈췄으면 503 과 함께 "worker" 라고 답한다. 옛 코드의 서버(404)도 "살아는 있다"로 본다. */
function sfpc_alert_probe(string $url): string {
  if (!function_exists('curl_init')) return '';
  $ch = curl_init($url);
  curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_CONNECTTIMEOUT => 5, CURLOPT_TIMEOUT => 8, CURLOPT_FOLLOWLOCATION => false,
                          CURLOPT_USERAGENT => 'sfpc-alert', CURLOPT_PROTOCOLS => CURLPROTO_HTTP | CURLPROTO_HTTPS]);
  $body = curl_exec($ch); $errno = curl_errno($ch); $http = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
  curl_close($ch);
  if ($body === false || $http === 0) return $errno === 28 ? '응답이 없습니다(시간 초과)' : '연결하지 못했습니다';
  if (str_starts_with(ltrim((string)$body), 'worker')) return '사이트는 열리지만 채점 일꾼이 멈춰 있습니다';
  return $http >= 500 ? '오류로 답합니다 (HTTP ' . $http . ')' : '';
}
function sfpc_alert_watch(string $why, array &$st, array $c, int $now, callable $send): array {
  $sent = []; $host = (string)(parse_url($c['watch'], PHP_URL_HOST) ?: $c['watch']);
  $w = $st['watch'] ?: ['fails' => 0, 'since' => 0, 'sent' => 0, 'last' => 0];
  if ($why !== '') {
    $w['fails']++; if (!$w['since']) $w['since'] = $now;
    if (!$w['sent'] && $w['fails'] >= $c['min']) {
      $sent[] = $t = '🔴 ' . $host . ' — ' . $why . ' (' . sfpc_alert_dur(max(60, $now - $w['since'])) . '째)'; $send($t); $w['sent'] = $w['last'] = $now;
    } elseif ($w['sent'] && $now - $w['last'] >= SFPC_ALERT_REMIND) {
      $sent[] = $t = '🔴 ' . $host . ' — 아직 ' . $why . ' (' . sfpc_alert_dur($now - $w['since']) . '째)'; $send($t); $w['last'] = $now;
    }
    $st['watch'] = $w;
  } else {
    if (!empty($w['sent'])) { $sent[] = $t = '🟢 ' . $host . ' 복구됨 — ' . sfpc_alert_dur($now - (int)$w['since']) . ' 동안 문제가 있었습니다.'; $send($t); }
    $st['watch'] = null;
  }
  return $sent;
}

/* 채점 일꾼이 돌 때마다 부른다. 1분에 한 번만 일한다. 알림이 꺼져 있으면 아무것도 하지 않는다. */
function sfpc_alert_loop(): void {
  static $last = 0;
  if (time() - $last < 60) return;
  $last = time();
  try {
    $c = sfpc_alert_conf();
    if (!sfpc_alert_on($c)) return;
    $st = sfpc_alert_state(); $before = json_encode($st);
    $send = function (string $t) use ($c) { $r = sfpc_alert_send($t, $c); if (function_exists('wlog')) wlog('서버 알림: ' . strtok($t, "\n") . ' → 디스코드 ' . ($r['discord'] === '' ? '보냄' : ($r['discord'] === 'off' ? '꺼짐' : $r['discord'])) . ' · 메일 ' . ($r['mail'] === '' ? '보냄' : ($r['mail'] === 'off' ? '꺼짐' : $r['mail']))); };
    $servers = [];
    foreach (pool_servers() as $key => $srv) { $s = pool_state($key); $servers[] = ['key' => $key, 'name' => $srv['name'], 'on' => $srv['on'], 'reserve' => $srv['reserve'], 'alive' => $s['alive'], 'down_since' => $s['down_since'], 'err' => $s['err']]; }
    sfpc_alert_judge($servers, $st, $c, time(), $send);
    if ($c['watch'] !== '') sfpc_alert_watch(sfpc_alert_probe($c['watch']), $st, $c, time(), $send); else $st['watch'] = null;
    if (json_encode($st) !== $before) sfpc_alert_state_save($st);
  } catch (Throwable $e) { if (function_exists('wlog')) wlog('서버 알림 실패: ' . $e->getMessage()); }
}
