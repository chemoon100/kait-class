<?php
/* ═══════════════════════════════════════════════
   sfpc_health.php — [SFPC] 바깥에서 "이 서버가 살아 있는가"를 묻는 주소 (12/27)

   다른 서버의 채점 일꾼이 1분마다 연다 (sfpc_alert.php 의 "지켜볼 주소").
     ok       사이트가 답하고 채점 일꾼도 돌고 있다
     worker   사이트는 답하지만 채점 일꾼의 신호가 2분 넘게 끊겼다 (HTTP 503)
   로그인 · 세션 · DB 를 쓰지 않는다. 이 두 낱말 말고는 아무것도 알려 주지 않는다.
   ═══════════════════════════════════════════════ */
declare(strict_types=1);
header('Content-Type: text/plain; charset=utf-8');
header('Cache-Control: no-store');
$cfgFile = __DIR__ . '/config.php';
$CFG = is_file($cfgFile) ? (require $cfgFile) : [];
$db = (string)((is_array($CFG) ? ($CFG['db_path'] ?? '') : '') ?: dirname(__DIR__) . '/kait-class-data/kait-class.db');
$hb = dirname($db) . '/worker.heartbeat';
clearstatcache();
if (!is_file($hb) || time() - (int)filemtime($hb) > 120) { http_response_code(503); echo "worker\n"; exit; }
echo "ok\n";
