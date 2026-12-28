<?php
/* ═══════════════════════════════════════════════
   sfpc_kichul.php — 기출문제 (12/10)

   지난 SFPC 문제를 연도 → 단계 → 문제 순으로 보여 준다. 목록은 누구나 보고(로그인 필요 없음),
   문제를 열어 제출하는 것은 로그인한 계정이 한다.
   · 대상: 문제 번호 21000~29999 (앞 두 자리 연도 · 셋째 자리 단계 1 공부하기 2 준비하기 3 도전하기).
   · 문제는 잠긴 채 "SFPC 기출문제" 수업 묶음에 담겨 있다 (sfpc_kichul_set). 채점 · 제출 기록은 수업 기능 그대로.
   · 여기서 푼 기록은 공부하기 수료 · 도전하기 순위에 들어가지 않는다.
   공개 전(sfpc_kichul_open 이 꺼져 있을 때)에는 운영진만 본다. 운영 > SFPC > 설정에서 켠다.
   ═══════════════════════════════════════════════ */
declare(strict_types=1);
require __DIR__ . '/guard.php';
require __DIR__ . '/layout.php';
$u = me();
$uHead = $u; $anon = !$u && sfpc_anon_on();   /* 로그인 없이 풀기 (12/28) — 방문자 계정이 이미 있으면 그 기록을 보여 준다 */

page_head(['title' => '기출문제', 'user' => $uHead, 'nav' => 'sfpc_kichul']);
sfpc_css();
if (!sfpc_gate('sfpc_kichul_open', '기출문제', $u)) { page_foot(); exit; }
sfpc_ai_notice('kichul', $u);   /* AI 사용 금지 안내 (12/23) */
if ($anon) { $u = sfpc_anon_me(false); if ((int)$u['id'] === 0) $u = null; }
$canSolve = $uHead || $anon;

$sid    = sfpc_kichul_set(true);          /* 묶음이 없으면 만들고, 새로 올린 문제가 있으면 담는다 */
$groups = sfpc_kichul_groups();
$total  = 0; foreach ($groups as $g) $total += array_sum($g);

$yy = (int)($_GET['y'] ?? 0); if (!isset($groups[$yy])) $yy = (int)(array_key_first($groups) ?? 0);
$st = (int)($_GET['s'] ?? 0); if (!isset($groups[$yy][$st])) $st = (int)(array_key_first($groups[$yy] ?? []) ?? 0);

$rows = $yy ? all("SELECT id, prob_no, title, time_limit, memory_limit FROM problems
                   WHERE prob_no BETWEEN ? AND ? ORDER BY prob_no", [$yy * 1000 + $st * 100, $yy * 1000 + $st * 100 + 99]) : [];
$mine = [];
if ($u) foreach (all("SELECT problem_id, MAX(CASE WHEN verdict = 'AC' THEN 1 ELSE 0 END) ac, COUNT(*) n
                      FROM submissions WHERE user_id = ? AND set_id = ? GROUP BY problem_id", [(int)$u['id'], $sid]) as $r) {
  $mine[(int)$r['problem_id']] = [(int)$r['ac'], (int)$r['n']];
}
$solved = 0; foreach ($rows as $p) if (($mine[(int)$p['id']][0] ?? 0) === 1) $solved++;
$years = array_keys($groups);
?>
<div class="wrap sfpc-kc">
  <div class="phead"><h1>기출문제</h1></div>
  <?php if (!$total): ?>
    <div class="note info">아직 올라온 기출문제가 없습니다.</div>
  <?php else: ?>
  <p class="kc-lead"><?= (2000 + min($years)) ?>년부터 <?= (2000 + max($years)) ?>년까지 SFPC에 나온 문제 <?= number_format($total) ?>개입니다.
    <?= $uHead ? '문제를 눌러 바로 풀어 볼 수 있습니다.' : ($anon ? '로그인하지 않아도 문제를 눌러 바로 풀어 볼 수 있습니다. <a href="login.php">로그인</a>하면 기록이 남습니다.' : '목록은 누구나 볼 수 있고, 문제를 열어 제출하려면 <a href="login.php">로그인</a>해야 합니다.') ?></p>

  <nav class="kc-years" aria-label="연도">
    <?php foreach ($groups as $y => $g): ?>
      <a class="<?= $y === $yy ? 'on' : '' ?>" href="sfpc_kichul.php?y=<?= $y ?>"<?= $y === $yy ? ' aria-current="true"' : '' ?>><?= h(sfpc_kichul_year_name($y)) ?> <span><?= array_sum($g) ?></span></a>
    <?php endforeach; ?>
  </nav>
  <nav class="kc-stages" aria-label="단계">
    <?php foreach ($groups[$yy] as $s => $n): ?>
      <a class="<?= $s === $st ? 'on' : '' ?>" href="sfpc_kichul.php?y=<?= $yy ?>&amp;s=<?= $s ?>"<?= $s === $st ? ' aria-current="true"' : '' ?>><?= h(SFPC_KICHUL_STAGE[$s]) ?> <span><?= $n ?></span></a>
    <?php endforeach; ?>
    <?php if ($u): ?><span class="kc-done">푼 문제 <?= $solved ?> / <?= count($rows) ?></span><?php endif; ?>
  </nav>

  <div class="tablewrap"><table class="list kc-list">
    <thead><tr><th>번호</th><th>제목</th><th>제한</th><?php if ($u): ?><th>내 결과</th><?php endif; ?></tr></thead>
    <tbody>
    <?php foreach ($rows as $p):
      $href = $canSolve ? 'problem.php?no=' . (int)$p['prob_no'] . '&amp;set=' . $sid : 'login.php';
      $m = $mine[(int)$p['id']] ?? null; ?>
      <tr>
        <td class="kc-no"><?= (int)$p['prob_no'] ?></td>
        <td><a href="<?= $href ?>"><?= h($p['title']) ?></a></td>
        <td class="kc-lim"><?= rtrim(rtrim(number_format((float)$p['time_limit'], 1), '0'), '.') ?>초 · <?= (int)round((int)$p['memory_limit'] / 1000) ?>MB</td>
        <?php if ($u): ?><td><?= !$m ? '<span class="kc-none">—</span>' : ($m[0] ? '<span class="v v-AC">풀었음</span>' : '<span class="v v-wait">도전 중</span>') ?></td><?php endif; ?>
      </tr>
    <?php endforeach; ?>
    </tbody>
  </table></div>
  <p class="kc-foot">여기서 푼 기록은 연습용입니다. 공부하기 수료나 도전하기 순위에는 들어가지 않습니다.</p>
  <?php endif; ?>
</div>
<?php page_foot();
