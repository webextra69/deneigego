<?php
// Déneige Go — Modifier un client.
require __DIR__ . '/../lib/core.php';
require __DIR__ . '/../lib/geo.php';
require_admin();

$pdo = db();
$id = (int) ($_GET['id'] ?? $_POST['id'] ?? 0);
$st = $pdo->prepare("SELECT * FROM clients WHERE id = ?");
$st->execute([$id]);
$client = $st->fetch();
if (!$client) { redirect('/admin/clients.php'); }

$error = null;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $name = trim($_POST['name'] ?? '');
    $mail = trim($_POST['email'] ?? '');
    $addr = trim($_POST['address'] ?? '');
    $sect = trim($_POST['sector'] ?? '');
    $active = isset($_POST['active']) ? 1 : 0;

    if ($name === '' || !filter_var($mail, FILTER_VALIDATE_EMAIL) || $addr === '') {
        $error = "Nom, courriel valide et adresse sont requis.";
    } else {
        // Re-géolocaliser seulement si l'adresse a changé
        $lat = $client['lat']; $lng = $client['lng']; $geoMsg = '';
        if ($addr !== $client['address'] || $lat === null) {
            $g = geocode($addr);
            if ($g) { $lat = $g['lat']; $lng = $g['lng']; $geoMsg = ' Adresse re-géolocalisée.'; }
            else    { $lat = null; $lng = null; $geoMsg = " Attention : l'adresse n'a pas pu être géolocalisée."; }
        }
        $pdo->prepare(
          "UPDATE clients SET name=?, email=?, address=?, lat=?, lng=?, sector=?, active=? WHERE id=?"
        )->execute([$name, $mail, $addr, $lat, $lng, $sect ?: null, $active, $id]);

        start_session();
        $_SESSION['flash'] = "Client modifié." . $geoMsg;
        $_SESSION['flashErr'] = ($lat === null);
        redirect('/admin/clients.php');
    }
}

$link = SITE_URL . '/track/?c=' . $client['token'];
$PAGE = 'clients'; $TITLE = 'Modifier un client';
require __DIR__ . '/_head.php';
?>
<h1>Modifier un client</h1>
<p class="lead"><a class="link" href="<?= SITE_URL ?>/admin/clients.php">← Retour à la liste des clients</a></p>
<?php if ($error): ?><div class="flash err"><?= e($error) ?></div><?php endif; ?>

<form method="post" class="card" style="max-width:560px">
  <input type="hidden" name="csrf" value="<?= e(csrf_token()) ?>">
  <input type="hidden" name="id" value="<?= (int)$client['id'] ?>">

  <label>Nom</label>
  <input name="name" required style="width:100%" value="<?= e($client['name']) ?>">

  <label>Courriel</label>
  <input name="email" type="email" required style="width:100%" value="<?= e($client['email']) ?>">

  <label>Adresse complète</label>
  <input name="address" required style="width:100%" value="<?= e($client['address']) ?>">
  <div class="muted" style="margin:4px 0 6px">Si tu changes l'adresse, elle sera re-localisée automatiquement sur la carte.</div>

  <label>Secteur (optionnel)</label>
  <input name="sector" style="width:100%" value="<?= e($client['sector']) ?>">

  <label style="display:flex;align-items:center;gap:9px;margin-top:14px">
    <input type="checkbox" name="active" <?= $client['active'] ? 'checked' : '' ?> style="width:auto">
    Client actif (reçoit les alertes)
  </label>

  <div style="margin-top:14px;padding:12px;background:#EEF4FB;border-radius:9px" class="muted">
    <strong>Lien de suivi de ce client :</strong><br>
    <span style="word-break:break-all"><?= e($link) ?></span>
  </div>

  <button class="btn" style="margin-top:18px" type="submit">Enregistrer les modifications</button>
</form>
</div></body></html>
