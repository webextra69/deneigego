<?php
// Déneige Go — Rapports : preuve de passage + historique des tournées.
require __DIR__ . '/../lib/core.php';
require __DIR__ . '/../lib/reports.php';
require_admin();

[$from, $to] = report_range();
$sum      = report_summary($from, $to);
$tours    = report_tours($from, $to);
$passages = report_passages($from, $to);
$qs = 'from=' . urlencode($from) . '&to=' . urlencode($to);

function fdt(?string $s): string {
    if (!$s) return '—';
    $t = strtotime($s);
    return date('Y-m-d H:i', $t);
}

$PAGE='rapports'; $TITLE='Rapports';
require __DIR__ . '/_head.php';
?>
<h1>Rapports</h1>
<p class="lead">Preuve de passage horodatée et historique des tournées.</p>

<form method="get" class="card" style="margin-bottom:16px;display:flex;gap:14px;align-items:end;flex-wrap:wrap">
  <div><label>Du</label><input type="date" name="from" value="<?= e($from) ?>"></div>
  <div><label>Au</label><input type="date" name="to" value="<?= e($to) ?>"></div>
  <button class="btn" type="submit">Afficher</button>
  <div style="margin-left:auto;display:flex;gap:8px">
    <a class="btn alt" href="<?= SITE_URL ?>/admin/rapport_export.php?<?= $qs ?>">⬇ Export Excel (CSV)</a>
    <a class="btn alt" href="<?= SITE_URL ?>/admin/rapport_print.php?<?= $qs ?>" target="_blank">🖨 Version imprimable (PDF)</a>
  </div>
</form>

<div class="kpis">
  <div class="kpi"><div class="k">Tournées</div><div class="v"><?= $sum['tours'] ?></div></div>
  <div class="kpi"><div class="k">Clients prévenus</div><div class="v"><?= $sum['notifies'] ?></div></div>
  <div class="kpi"><div class="k">Passages confirmés</div><div class="v"><?= $sum['done'] ?></div></div>
  <div class="kpi"><div class="k">Période</div><div class="v" style="font-size:15px"><?= e($from) ?><br><?= e($to) ?></div></div>
</div>

<div class="card" style="margin-bottom:16px">
  <h3 style="margin:0 0 12px">🚜 Preuve de passage (adresses déneigées)</h3>
  <?php if (!$passages): ?>
    <p class="muted">Aucun passage confirmé dans cette période.</p>
  <?php else: ?>
  <div style="overflow-x:auto">
  <table>
    <tr><th>Date et heure</th><th>Client</th><th>Adresse</th><th>Secteur</th><th>Camion</th></tr>
    <?php foreach ($passages as $p): ?>
    <tr>
      <td style="font-variant-numeric:tabular-nums;white-space:nowrap"><?= e(fdt($p['sent_at'])) ?></td>
      <td><strong><?= e($p['name']) ?></strong></td>
      <td class="muted"><?= e($p['address']) ?></td>
      <td><?= e($p['sector'] ?: '—') ?></td>
      <td><?= e($p['driver']) ?></td>
    </tr>
    <?php endforeach; ?>
  </table>
  </div>
  <?php endif; ?>
</div>

<div class="card">
  <h3 style="margin:0 0 12px">📋 Historique des tournées</h3>
  <?php if (!$tours): ?>
    <p class="muted">Aucune tournée dans cette période.</p>
  <?php else: ?>
  <div style="overflow-x:auto">
  <table>
    <tr><th>Début</th><th>Fin</th><th>Durée</th><th>Camion</th><th>Prévenus</th><th>Déneigés</th></tr>
    <?php foreach ($tours as $t): ?>
    <tr>
      <td style="white-space:nowrap"><?= e(fdt($t['started_at'])) ?></td>
      <td style="white-space:nowrap"><?= e(fdt($t['ended_at'])) ?></td>
      <td><?= $t['duree'] !== null ? (int)$t['duree'].' min' : '—' ?></td>
      <td><?= e($t['driver']) ?></td>
      <td><?= (int)$t['notifies'] ?></td>
      <td><?= (int)$t['done'] ?></td>
    </tr>
    <?php endforeach; ?>
  </table>
  </div>
  <?php endif; ?>
</div>
</div></body></html>