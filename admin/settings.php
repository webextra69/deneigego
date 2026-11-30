<?php
// Déneige Go — Réglages : image de marque + moteur d'alerte.
require __DIR__ . '/../lib/core.php';
require __DIR__ . '/../lib/mail.php';
require_admin();
$pdo = db();
$flash = null; $flashErr = false;

// Réglages de marque (texte / couleur / url)
$brandFields = [
  'company_name'    => ['Nom de l\'entreprise', 'Affiché dans les courriels et sur la carte des clients.'],
  'company_address' => ['Adresse postale', 'Obligatoire dans les courriels selon la loi anti-pourriel (CASL). Ex. : 12 rue Principale, Windsor, QC.'],
  'company_phone'   => ['Téléphone (optionnel)', 'Ajouté au bas des courriels.'],
  'brand_color'     => ['Couleur de marque', 'Couleur de l\'en-tête des courriels.'],
  'logo_url'        => ['Logo (adresse URL, optionnel)', 'Lien vers une image du logo (ex. https://tonentreprise.ca/logo.png). Laisse vide pour afficher le nom.'],
];

// Réglages du moteur d'alerte (numériques)
$alertFields = [
  'alert_threshold_min' => ['Seuil d\'alerte (minutes)', 'Envoyer le courriel quand le camion est à ce nombre de minutes du client.'],
  'avg_speed_kmh'       => ['Vitesse moyenne du camion (km/h)', 'Sert à estimer le temps d\'arrivée. Un camion qui déneige avance lentement (15–20 km/h).'],
  'road_factor'         => ['Facteur route', 'Les rues ne sont pas en ligne droite. 1.35 = +35 % sur la distance à vol d\'oiseau.'],
  'served_radius_m'     => ['Rayon « déneigé » (mètres)', 'Distance de la cour sous laquelle le camion est considéré « sur place ».'],
  'served_dwell_s'      => ['Temps minimum sur place (secondes)', 'La cour est marquée « déneigée » seulement si le camion reste ce temps dans le rayon. Un camion qui passe devant sans s\'arrêter ne la marque pas. 0 = marquer dès le passage.'],
  'max_alert_km'        => ['Distance max d\'alerte (km)', 'Ne pas alerter un client plus loin que ça (évite les faux positifs).'],
];

if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'test_email') {
    csrf_check();
    $to = trim($_POST['test_email'] ?? '');
    if (!filter_var($to, FILTER_VALIDATE_EMAIL)) {
        $msg = "Entre une adresse courriel valide pour le test."; $err = true;
    } else {
        $sample = ['name' => 'Client Test', 'email' => $to, 'token' => 'apercu'];
        $html = mail_approach($sample, 8, SITE_URL . '/track/?c=apercu');
        $ok = send_mail($to, 'Client Test', 'Aperçu — Le déneigeur arrive dans ~8 min', $html);
        $msg = $ok ? "Courriel de test envoyé à $to. Vérifie ta boîte (et les indésirables)."
                   : "Le serveur n'a pas pu envoyer le courriel. Vérifie la configuration courriel de ton hébergement.";
        $err = !$ok;
    }
    start_session(); $_SESSION['flash']=$msg; $_SESSION['flashErr']=$err;
    redirect('/admin/settings.php');
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    // upsert : fonctionne même si la clé n'existe pas encore en base
    $up = $pdo->prepare("INSERT INTO settings (k, v) VALUES (?, ?)
                         ON DUPLICATE KEY UPDATE v = VALUES(v)");
    foreach (array_keys($brandFields) as $k) {
        if (isset($_POST[$k])) $up->execute([$k, trim((string)$_POST[$k])]);
    }
    foreach (array_keys($alertFields) as $k) {
        $v = str_replace(',', '.', trim((string)($_POST[$k] ?? '')));
        if ($v !== '' && is_numeric($v) && (float) $v >= 0) $up->execute([$k, $v]);
    }
    if (isset($_POST['maptiler_key'])) {
        $up->execute(['maptiler_key', preg_replace('/[^A-Za-z0-9_-]/', '', (string)$_POST['maptiler_key'])]);
    }
    $up->execute(['send_done_email', isset($_POST['send_done_email']) ? '1' : '0']);
    start_session(); $_SESSION['flash']='Réglages enregistrés.'; redirect('/admin/settings.php');
}
start_session();
if (!empty($_SESSION['flash'])){ $flash=$_SESSION['flash']; $flashErr=$_SESSION['flashErr']??false;
    unset($_SESSION['flash'],$_SESSION['flashErr']); }

// valeurs par défaut du moteur d'alerte (si la clé n'existe pas encore en base)
$alertDefaults = ['alert_threshold_min' => '10', 'avg_speed_kmh' => '18', 'road_factor' => '1.35',
                  'served_radius_m' => '80', 'served_dwell_s' => '60', 'max_alert_km' => '8'];

// valeurs par défaut de marque
$defaults = [
  'company_name' => 'Déneige Go', 'company_address' => '', 'company_phone' => '',
  'brand_color' => '#134E86', 'logo_url' => '',
];

$PAGE='settings'; $TITLE='Réglages';
require __DIR__ . '/_head.php';
?>
<h1>Réglages</h1>
<p class="lead">Personnalise l'apparence pour ton client, puis ajuste le déclenchement des alertes.</p>
<?php if ($flash): ?><div class="flash <?= $flashErr?'err':'' ?>"><?= e($flash) ?></div><?php endif; ?>

<form method="post">
  <input type="hidden" name="csrf" value="<?= e(csrf_token()) ?>">

  <div class="card" style="max-width:620px;margin-bottom:18px">
    <h3 style="margin:0 0 4px">🎨 Image de marque</h3>
    <p class="muted" style="margin:0 0 8px">Ce que tes clients voient : le nom, le logo et les couleurs de l'entreprise de déneigement.</p>
    <?php foreach ($brandFields as $k => $meta):
      $val = (string) setting($k, $defaults[$k] ?? ''); ?>
      <label><?= e($meta[0]) ?></label>
      <?php if ($k === 'brand_color'): ?>
        <input name="<?= $k ?>" type="color" value="<?= e($val ?: '#134E86') ?>" style="width:64px;height:42px;padding:2px">
      <?php else: ?>
        <input name="<?= $k ?>" value="<?= e($val) ?>" style="width:100%">
      <?php endif; ?>
      <div class="muted" style="margin:4px 0 10px"><?= e($meta[1]) ?></div>
    <?php endforeach; ?>
  </div>

  <div class="card" style="max-width:620px">
    <h3 style="margin:0 0 4px">⚙️ Déclenchement des alertes</h3>
    <p class="muted" style="margin:0 0 8px">Ajuste selon ton terrain.</p>
    <?php foreach ($alertFields as $k => $meta): ?>
      <label><?= e($meta[0]) ?></label>
      <input name="<?= $k ?>" value="<?= e((string)setting($k, $alertDefaults[$k] ?? '')) ?>" style="width:160px" inputmode="decimal">
      <div class="muted" style="margin:4px 0 10px"><?= e($meta[1]) ?></div>
    <?php endforeach; ?>
    <label style="display:flex;align-items:center;gap:9px;margin-top:8px">
      <input type="checkbox" name="send_done_email" <?= setting('send_done_email')==='1'?'checked':'' ?> style="width:auto">
      Envoyer aussi un courriel « secteur déneigé » après le passage
    </label>
  </div>

  <div class="card" style="max-width:620px;margin-top:18px">
    <h3 style="margin:0 0 4px">🗺️ Carte</h3>
    <p class="muted" style="margin:0 0 8px">Fond de carte affiché dans le tableau de bord, le simulateur et la page de suivi des clients.</p>
    <label>Clé MapTiler</label>
    <input name="maptiler_key" value="<?= e((string)setting('maptiler_key', '')) ?>" style="width:100%" autocomplete="off" spellcheck="false" placeholder="Colle ta clé ici (maptiler.com → API keys)">
    <div class="muted" style="margin:4px 0 10px">Laisse vide pour utiliser OpenStreetMap (tests seulement). Dans ton compte MapTiler, limite la clé à ton domaine.</div>
  </div>

  <button class="btn" style="margin-top:18px" type="submit">Enregistrer</button>
</form>

<div class="card" style="max-width:620px;margin-top:18px">
  <h3 style="margin:0 0 4px">✉️ Aperçu du courriel</h3>
  <p class="muted" style="margin:0 0 10px">Envoie-toi un exemple du courriel d'alerte pour voir le rendu (marque, couleurs, désabonnement). Enregistre d'abord tes réglages ci-dessus.</p>
  <form method="post">
    <input type="hidden" name="csrf" value="<?= e(csrf_token()) ?>">
    <input type="hidden" name="action" value="test_email">
    <div style="display:flex;gap:10px;align-items:end;flex-wrap:wrap">
      <div><label>Envoyer un test à</label>
        <input name="test_email" type="email" required placeholder="toi@courriel.com" style="width:240px"></div>
      <button class="btn alt" type="submit">Envoyer un courriel de test</button>
    </div>
  </form>
</div>
</div></body></html>