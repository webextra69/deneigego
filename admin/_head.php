<?php
/**
 * Déneige Go — En-tête commun des pages admin.
 * $PAGE = clé de la page active (dashboard|clients|drivers|settings)
 * $TITLE = titre affiché
 */
$PAGE  = $PAGE  ?? '';
$TITLE = $TITLE ?? 'Déneige Go';
$nav = [
  'dashboard' => ['Tableau de bord', '/admin/dashboard.php'],
  'clients'   => ['Clients',         '/admin/clients.php'],
  'drivers'   => ['Camions',         '/admin/drivers.php'],
  'rapports'  => ['Rapports',        '/admin/rapports.php'],
  'simulateur'=> ['Simulation',      '/admin/simulateur.php'],
  'settings'  => ['Réglages',        '/admin/settings.php'],
];
?><!doctype html>
<html lang="fr"><head>
<meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<title><?= e($TITLE) ?> — Déneige Go</title>
<?php if (!empty($USE_MAP)): ?>
<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/leaflet/1.9.4/leaflet.min.css">
<?php endif; ?>
<style>
 :root{--ice:#134E86;--ice2:#1F6FBE;--go:#2A8F60;--alert:#DD6A24;--line:#D3DFEC;--ink:#15212F;--soft:#4C5D71}
 *{box-sizing:border-box}
 body{margin:0;font-family:system-ui,-apple-system,Arial,sans-serif;background:#EEF4FB;color:var(--ink)}
 .top{background:#fff;border-bottom:1px solid var(--line);display:flex;align-items:center;gap:8px;padding:0 18px;height:58px;position:sticky;top:0;z-index:500}
 .brand{font-weight:800;font-size:18px;margin-right:16px}
 .top a{color:var(--soft);text-decoration:none;padding:8px 14px;border-radius:9px;font-weight:600;font-size:14px}
 .top a.on,.top a:hover{background:#EEF4FB;color:var(--ice)}
 .top .sp{flex:1}
 .top .out{color:var(--alert)}
 .wrap{max-width:1180px;margin:0 auto;padding:22px 18px}
 h1{font-size:22px;margin:0 0 4px}.lead{color:var(--soft);margin:0 0 20px}
 .card{background:#fff;border:1px solid var(--line);border-radius:14px;padding:18px}
 .kpis{display:grid;grid-template-columns:repeat(4,1fr);gap:12px;margin-bottom:18px}
 .kpi{background:#fff;border:1px solid var(--line);border-radius:12px;padding:14px 16px}
 .kpi .k{font-size:12px;letter-spacing:.05em;text-transform:uppercase;color:#7C8CA0}
 .kpi .v{font-size:26px;font-weight:800;margin-top:3px}
 table{width:100%;border-collapse:collapse}
 th,td{text-align:left;padding:10px 12px;border-bottom:1px solid #EEF3FA;font-size:14px}
 th{font-size:12px;text-transform:uppercase;letter-spacing:.04em;color:#7C8CA0}
 .btn{display:inline-block;background:var(--ice);color:#fff;border:0;text-decoration:none;padding:10px 16px;border-radius:9px;font-weight:600;font-size:14px;cursor:pointer}
 .btn.alt{background:#fff;color:var(--ice);border:1px solid var(--line)}
 .btn.danger{background:#fff;color:var(--alert);border:1px solid #F3D3C1}
 .btn.small{padding:6px 11px;font-size:13px}
 input,select{padding:10px;border:1px solid var(--line);border-radius:9px;font-size:14px;font-family:inherit}
 label{display:block;font-weight:600;font-size:13px;margin:10px 0 4px}
 .grid2{display:grid;grid-template-columns:1fr 1fr;gap:12px}
 .flash{background:#D9F0E4;color:#2A8F60;padding:11px 14px;border-radius:9px;margin-bottom:14px}
 .flash.err{background:#FBE7D6;color:#DD6A24}
 .tag{display:inline-block;font-size:12px;font-weight:700;padding:3px 10px;border-radius:999px}
 .t-wait{background:#E6EEF8;color:#4C5D71}.t-near{background:#FBE7D6;color:#DD6A24}.t-done{background:#D9F0E4;color:#2A8F60}
 .muted{color:#7C8CA0;font-size:13px}
 a.link{color:var(--ice2)}
 @media(max-width:720px){.kpis{grid-template-columns:1fr 1fr}.grid2{grid-template-columns:1fr}}
</style></head><body>
<div class="top">
  <span class="brand"><img src="https://deneigego.ca/logos/deneige-go-mark.svg" alt="" width="24" height="24" style="vertical-align:-5px;margin-right:6px">Déneige Go</span>
  <?php foreach ($nav as $k => $item): ?>
    <a href="<?= SITE_URL . $item[1] ?>" class="<?= $k === $PAGE ? 'on' : '' ?>"><?= $item[0] ?></a>
  <?php endforeach; ?>
  <span class="sp"></span>
  <a class="out" href="<?= SITE_URL ?>/admin/compte.php" style="color:inherit;margin-right:14px">Mon compte</a>
  <a class="out" href="<?= SITE_URL ?>/admin/logout.php">Déconnexion</a>
</div>
<div class="wrap">