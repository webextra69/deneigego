<?php
// Déneige Go — Version imprimable (PDF) de la preuve de passage.
// S'imprime avec l'image de marque; « Imprimer » → Enregistrer en PDF.
require __DIR__ . '/../lib/core.php';
require __DIR__ . '/../lib/reports.php';
require_admin();

[$from, $to] = report_range();
$sum      = report_summary($from, $to);
$passages = report_passages($from, $to);

$company = (string) setting('company_name', 'Déneige Go');
$address = (string) setting('company_address', '');
$phone   = (string) setting('company_phone', '');
$accent  = (string) setting('brand_color', '#134E86');
$logo    = (string) setting('logo_url', '');

function pdt(?string $s): string { return $s ? date('Y-m-d H:i', strtotime($s)) : '—'; }
?><!doctype html>
<html lang="fr"><head>
<meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<title>Preuve de passage — <?= e($company) ?></title>
<style>
 body{font-family:Arial,Helvetica,sans-serif;color:#15212F;margin:0;padding:28px;font-size:13px}
 .head{display:flex;align-items:center;gap:16px;border-bottom:3px solid <?= e($accent) ?>;padding-bottom:14px;margin-bottom:18px}
 .head .co{font-size:20px;font-weight:bold;color:<?= e($accent) ?>}
 .head .meta{margin-left:auto;text-align:right;color:#4C5D71;font-size:12px}
 h1{font-size:17px;margin:0 0 4px}
 .sub{color:#4C5D71;margin:0 0 16px}
 .cards{display:flex;gap:12px;margin-bottom:18px;flex-wrap:wrap}
 .c{border:1px solid #D3DFEC;border-radius:8px;padding:10px 16px}
 .c .k{font-size:11px;text-transform:uppercase;color:#7C8CA0;letter-spacing:.04em}
 .c .v{font-size:22px;font-weight:bold}
 table{width:100%;border-collapse:collapse;margin-top:6px}
 th,td{text-align:left;padding:7px 9px;border-bottom:1px solid #E4ECF5;font-size:12px}
 th{background:#F4F8FD;text-transform:uppercase;font-size:10px;letter-spacing:.04em;color:#4C5D71}
 .toolbar{margin-bottom:16px}
 .btn{background:<?= e($accent) ?>;color:#fff;border:0;padding:10px 18px;border-radius:8px;font-size:14px;cursor:pointer;text-decoration:none}
 .foot{margin-top:22px;color:#7C8CA0;font-size:11px;border-top:1px solid #E4ECF5;padding-top:10px}
 @media print{.toolbar{display:none}body{padding:0}}
</style></head><body>
<div class="toolbar">
  <button class="btn" onclick="window.print()">🖨 Imprimer / Enregistrer en PDF</button>
</div>

<div class="head">
  <?php if ($logo !== ''): ?><img src="<?= e($logo) ?>" alt="" style="max-height:46px;max-width:180px">
  <?php else: ?><div class="co"><?= e($company) ?></div><?php endif; ?>
  <div class="meta">
    <?php if ($logo !== ''): ?><strong><?= e($company) ?></strong><br><?php endif; ?>
    <?= e($address) ?><?php if ($phone): ?><br><?= e($phone) ?><?php endif; ?>
  </div>
</div>

<h1>Preuve de passage — Déneigement</h1>
<p class="sub">Période du <?= e($from) ?> au <?= e($to) ?> · Généré le <?= date('Y-m-d H:i') ?></p>

<div class="cards">
  <div class="c"><div class="k">Tournées</div><div class="v"><?= $sum['tours'] ?></div></div>
  <div class="c"><div class="k">Clients prévenus</div><div class="v"><?= $sum['notifies'] ?></div></div>
  <div class="c"><div class="k">Passages confirmés</div><div class="v"><?= $sum['done'] ?></div></div>
</div>

<table>
  <tr><th>Date et heure</th><th>Client</th><th>Adresse</th><th>Secteur</th><th>Camion</th></tr>
  <?php if (!$passages): ?>
    <tr><td colspan="5" style="color:#7C8CA0">Aucun passage confirmé dans cette période.</td></tr>
  <?php else: foreach ($passages as $p): ?>
    <tr>
      <td style="white-space:nowrap"><?= e(pdt($p['sent_at'])) ?></td>
      <td><?= e($p['name']) ?></td>
      <td><?= e($p['address']) ?></td>
      <td><?= e($p['sector'] ?: '—') ?></td>
      <td><?= e($p['driver']) ?></td>
    </tr>
  <?php endforeach; endif; ?>
</table>

<div class="foot">
  Document généré automatiquement par le système de suivi de déneigement de <?= e($company) ?>.
  Les heures indiquées correspondent au moment où chaque secteur a été confirmé déneigé.
</div>
</body></html>