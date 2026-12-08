<?php
/* ═══════════════════════════════════════════════
   sfpc_alarm.php — [SFPC] 운영진 화면의 "깜빡이" 상태 (JSON)

   운영진이 어느 화면에 있든 급한 일 두 가지를 놓치지 않게 한다.
     srv  채점 서버 · 채점 일꾼에 문제가 있으면 그 까닭 (없으면 빈 글자) → "서버 모니터링" · "운영" 이 빨갛게 깜빡인다
     qna  답을 기다리는 문의 수 → "문의함" · "문의" 가 빨갛게 깜빡인다
   layout.php 가 30초마다 묻는다. 운영진에게만 답한다.
   ═══════════════════════════════════════════════ */
require __DIR__ . '/guard.php';
require_once __DIR__ . '/sfpc_lib.php';
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');
$u = me();
if (!$u || !sfpc_site()) { http_response_code(403); echo '{}'; exit; }
if (!is_admin($u)) { echo json_encode(['ans' => sfpc_qna_badge($u)]); exit; }
echo json_encode(['srv' => sfpc_server_trouble(), 'qna' => sfpc_qna_badge($u)], JSON_UNESCAPED_UNICODE);
