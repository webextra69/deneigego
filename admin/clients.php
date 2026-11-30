<?php
// Déneige Go — Gestion des clients (ajout, import CSV, suppression).
require __DIR__ . '/../lib/core.php';
require __DIR__ . '/../lib/geo.php';
require_admin();

$pdo = db();
$flash = null; $flashErr = false;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $action = $_POST['action'] ?? '';

    if ($action === 'add') {
        $name = trim($_POST['name'] ?? '');
        $mail = trim($_POST['email'] ?? '');
        $addr = trim($_POST['address'] ?? '');
        $sect = trim($_POST['sector'] ?? '');
        if ($name === '' || !filter_var($mail, FILTER_VALIDATE_EMAIL) || $addr === '') {
            $flash = "Nom, courriel valide et adresse sont requis."; $flashErr = true;
        } else {
            $geo = geocode($addr);
            $st = $pdo->prepare(
              "INSERT INTO clients (name,email,address,lat,lng,sector,token)
               VALUES (?,?,?,?,?,?,?)");
            $st->execute([$name,$mail,$addr,$geo['lat']??null,$geo['lng']??null,
                          $sect ?: null, new_token()]);
            $flash = $geo ? "Client ajouté et géolocalisé." :
                     "Client ajouté, mais l'adresse n'a pas pu être géolocalisée (modifie-la ou réessaie).";
            $flashErr = !$geo;
        }
    }
    elseif ($action === 'delete') {
        $pdo->prepare("DELETE FROM clients WHERE id=?")->execute([(int)($_POST['id']??0)]);
        $flash = "Client supprimé.";
    }
    elseif ($action === 'regeo') {
        $id = (int)($_POST['id']??0);
        $c = $pdo->prepare("SELECT address FROM clients WHERE id=?"); $c->execute([$id]);
        $row = $c->fetch();
        if ($row && ($g = geocode($row['address']))) {
            $pdo->prepare("UPDATE clients SET lat=?,lng=? WHERE id=?")->execute([$g['lat'],$g['lng'],$id]);
            $flash = "Adresse géolocalisée.";
        } else { $flash = "Impossible de géolocaliser cette adresse."; $flashErr = true; }
    }
    elseif ($action === 'import' && isset($_FILES['csv'])) {
        @set_time_limit(0); // l'import géocode ~1 adresse/seconde
        $added = 0; $failGeo = 0; $skip = 0;
        if (($h = @fopen($_FILES['csv']['tmp_name'], 'r')) !== false) {
            $first = true;
            while (($r = fgetcsv($h, 0, ',')) !== false) {
                // Détecter et sauter une ligne d'en-tête
                if ($first) { $first = false;
                    if (stripos($r[0]??'', 'nom') !== false || stripos($r[1]??'', 'courriel') !== false
                        || stripos($r[1]??'', 'email') !== false) continue;
                }
                $name = trim($r[0] ?? ''); $mail = trim($r[1] ?? '');
                $addr = trim($r[2] ?? ''); $sect = trim($r[3] ?? '');
                if ($name==='' || !filter_var($mail,FILTER_VALIDATE_EMAIL) || $addr===''){ $skip++; continue; }
                $g = geocode($addr);
                if (!$g) $failGeo++;
                $pdo->prepare("INSERT INTO clients (name,email,address,lat,lng,sector,token)
                               VALUES (?,?,?,?,?,?,?)")
                    ->execute([$name,$mail,$addr,$g['lat']??null,$g['lng']??null,$sect?:null,new_token()]);
                $added++;
                usleep(1100000); // respecter Nominatim : ~1 requête/seconde
            }
            fclose($h);
        }
        $flash = "Import terminé : $added client(s) ajouté(s)."
               . ($failGeo?" $failGeo sans géolocalisation.":"")
               . ($skip?" $skip ligne(s) ignorée(s).":"");
    }
    // PRG : éviter le renvoi de formulaire
    start_session();
    $_SESSION['flash'] = $flash; $_SESSION['flashErr'] = $flashErr;
    redirect('/admin/clients.php');
}

start_session();
if (!empty($_SESSION['flash'])) { $flash=$_SESSION['flash']; $flashErr=$_SESSION['flashErr']??false;
    unset($_SESSION['flash'],$_SESSION['flashErr']); }

$clients = $pdo->query("SELECT * FROM clients ORDER BY sector, name")->fetchAll();

$PAGE='clients'; $TITLE='Clients';
require __DIR__ . '/_head.php';
?>
<h1>Clients</h1>
<p class="lead">Ajoute tes clients un par un ou importe une liste. Les adresses sont géolocalisées automatiquement.</p>
<?php if ($flash): ?><div class="flash <?= $flashErr?'err':'' ?>"><?= e($flash) ?></div><?php endif; ?>

<div class="grid2" style="align-items:start;margin-bottom:20px">
  <div class="card">
    <h3 style="margin:0 0 8px">Ajouter un client</h3>
    <form method="post">
      <input type="hidden" name="csrf" value="<?= e(csrf_token()) ?>">
      <input type="hidden" name="action" value="add">
      <label>Nom</label><input name="name" required style="width:100%">
      <label>Courriel</label><input name="email" type="email" required style="width:100%">
      <label>Adresse complète</label><input name="address" required style="width:100%" placeholder="123 rue Principale, Windsor, QC">
      <label>Secteur (optionnel)</label><input name="sector" style="width:100%" placeholder="Bellevue">
      <button class="btn" style="margin-top:16px" type="submit">Ajouter</button>
    </form>
  </div>
  <div class="card">
    <h3 style="margin:0 0 8px">Importer un fichier CSV</h3>
    <p class="muted">Colonnes attendues, dans l'ordre : <strong>Nom, Courriel, Adresse, Secteur</strong>.
       Une ligne d'en-tête est détectée et ignorée. L'import géolocalise chaque adresse
       (environ 1 par seconde).</p>
    <form method="post" enctype="multipart/form-data">
      <input type="hidden" name="csrf" value="<?= e(csrf_token()) ?>">
      <input type="hidden" name="action" value="import">
      <input type="file" name="csv" accept=".csv" required>
      <button class="btn alt" style="margin-top:14px" type="submit">Importer</button>
    </form>
    <p class="muted" style="margin-top:10px">
      <a class="link" href="<?= SITE_URL ?>/admin/sample_csv.php">Télécharger un modèle CSV</a>
    </p>
  </div>
</div>

<div class="card">
  <h3 style="margin:0 0 12px"><?= count($clients) ?> client(s)</h3>
  <div style="overflow-x:auto">
  <table>
    <tr><th>Nom</th><th>Secteur</th><th>Adresse</th><th>Géo</th><th>Lien de suivi</th><th></th></tr>
    <?php foreach ($clients as $c):
      $link = SITE_URL.'/track/?c='.$c['token']; ?>
    <tr>
      <td><strong><?= e($c['name']) ?></strong><br><span class="muted"><?= e($c['email']) ?></span></td>
      <td><?= e($c['sector'] ?: '—') ?></td>
      <td class="muted"><?= e($c['address']) ?></td>
      <td>
        <?php if ($c['lat']!==null): ?><span class="tag t-done">OK</span>
        <?php else: ?>
          <form method="post" style="display:inline">
            <input type="hidden" name="csrf" value="<?= e(csrf_token()) ?>">
            <input type="hidden" name="action" value="regeo">
            <input type="hidden" name="id" value="<?= $c['id'] ?>">
            <button class="btn small alt" title="Réessayer la géolocalisation">Géo ⟳</button>
          </form>
        <?php endif; ?>
      </td>
      <td><button class="btn small alt" type="button" onclick="cp('<?= e($link) ?>',this)">Copier</button></td>
      <td style="white-space:nowrap">
        <a class="btn small alt" href="<?= SITE_URL ?>/admin/client_edit.php?id=<?= $c['id'] ?>">Modifier</a>
        <form method="post" style="display:inline" onsubmit="return confirm('Supprimer ce client ?')">
          <input type="hidden" name="csrf" value="<?= e(csrf_token()) ?>">
          <input type="hidden" name="action" value="delete">
          <input type="hidden" name="id" value="<?= $c['id'] ?>">
          <button class="btn small danger">Suppr.</button>
        </form>
      </td>
    </tr>
    <?php endforeach; ?>
  </table>
  </div>
</div>
<script>
function cp(txt,btn){navigator.clipboard.writeText(txt).then(()=>{const o=btn.textContent;btn.textContent='Copié ✓';setTimeout(()=>btn.textContent=o,1200);});}
</script>
</div></body></html>
