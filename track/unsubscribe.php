<?php
// Déneige Go — Désabonnement du client (conformité anti-pourriel / CASL).
require __DIR__ . '/../lib/core.php';

$token = $_GET['c'] ?? '';
$st = db()->prepare("SELECT id, name FROM clients WHERE token = ?");
$st->execute([$token]);
$client = $st->fetch();

$ok = false;
if ($client) {
    db()->prepare("UPDATE clients SET active = 0 WHERE id = ?")->execute([$client['id']]);
    $ok = true;
}

$company = e((string) setting('company_name', 'Service de déneigement'));
$accent  = e((string) setting('brand_color', '#134E86'));
?><!doctype html>
<html lang="fr"><head>
<meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<title>Désabonnement</title>
<style>
 body{font-family:system-ui,Arial,sans-serif;background:#EEF4FB;color:#15212F;margin:0;
   min-height:100vh;display:flex;align-items:center;justify-content:center;padding:16px}
 .box{background:#fff;border:1px solid #D3DFEC;border-radius:14px;padding:30px;max-width:440px;text-align:center}
 .ic{font-size:40px}
 h1{font-size:20px;margin:12px 0 8px}
 p{color:#4C5D71;line-height:1.6}
 .bar{height:6px;border-radius:6px;background:<?= $accent ?>;margin:-30px -30px 20px;border-radius:14px 14px 0 0}
</style></head><body>
<div class="box">
  <div class="bar"></div>
  <?php if ($ok): ?>
    <div class="ic">✅</div>
    <h1>Vous êtes désabonné(e)</h1>
    <p>Vous ne recevrez plus les avis de déneigement de <strong><?= $company ?></strong>.</p>
    <p style="font-size:13px">Vous avez changé d'idée? Contactez <?= $company ?> pour réactiver les avis.</p>
  <?php else: ?>
    <div class="ic">⚠️</div>
    <h1>Lien invalide</h1>
    <p>Ce lien de désabonnement n'est pas valide. Contactez <?= $company ?> si besoin.</p>
  <?php endif; ?>
</div>
</body></html>