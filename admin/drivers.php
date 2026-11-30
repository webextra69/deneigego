<?php
// Déneige Go — Gestion des camions (déneigeurs).
require __DIR__ . '/../lib/core.php';
require __DIR__ . '/../lib/geo.php';
require_admin();
$pdo = db();
$flash = null;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $action = $_POST['action'] ?? '';
    if ($action === 'add') {
        $name = trim($_POST['name'] ?? '');
        $color = trim($_POST['color'] ?? '#1F6FBE');
        if ($name !== '') {
            $pdo->prepare("INSERT INTO drivers (name,color,token) VALUES (?,?,?)")
                ->execute([$name,$color,new_token()]);
            $flash = "Camion ajouté.";
        }
    } elseif ($action === 'delete') {
        $pdo->prepare("DELETE FROM drivers WHERE id=?")->execute([(int)($_POST['id']??0)]);
        $pdo->prepare("DELETE FROM settings WHERE k = ?")->execute(['garage_' . (int)($_POST['id']??0)]);
        // Ses secteurs redeviennent « n'importe quel camion »
        $pdo->prepare("DELETE FROM settings WHERE k LIKE 'sec\_%' AND v = ?")->execute([(string)(int)($_POST['id']??0)]);
        $flash = "Camion supprimé.";
    } elseif ($action === 'garage') {
        $id  = (int) ($_POST['id'] ?? 0);
        $adr = trim($_POST['garage'] ?? '');
        if ($adr === '') {
            $pdo->prepare("DELETE FROM settings WHERE k = ?")->execute(['garage_' . $id]);
            $flash = "Garage retiré.";
        } elseif ($g = geocode($adr)) {
            $val = substr($g['lat'] . '|' . $g['lng'] . '|' . str_replace('|', ' ', $adr), 0, 255);
            $pdo->prepare("INSERT INTO settings (k, v) VALUES (?, ?) ON DUPLICATE KEY UPDATE v = VALUES(v)")
                ->execute(['garage_' . $id, $val]);
            $flash = "Garage enregistré et placé sur la carte.";
        } else {
            $flash = "Impossible de trouver cette adresse sur la carte. Essaie avec la ville et « QC ».";
        }
    } elseif ($action === 'secteurs') {
        $up  = $pdo->prepare("INSERT INTO settings (k, v) VALUES (?, ?) ON DUPLICATE KEY UPDATE v = VALUES(v)");
        $del = $pdo->prepare("DELETE FROM settings WHERE k = ?");
        foreach ((array) ($_POST['sec'] ?? []) as $cle => $idCamion) {
            if (!preg_match('/^sec_[a-f0-9]{32}$/', $cle)) continue;
            if ((int) $idCamion > 0) $up->execute([$cle, (string) (int) $idCamion]);
            else $del->execute([$cle]);
        }
        $flash = "Secteurs enregistrés.";
    } elseif ($action === 'newtoken') {
        $pdo->prepare("UPDATE drivers SET token=? WHERE id=?")
            ->execute([new_token(),(int)($_POST['id']??0)]);
        $flash = "Nouveau lien généré (l'ancien ne fonctionne plus).";
    }
    start_session(); $_SESSION['flash']=$flash; redirect('/admin/drivers.php');
}
start_session();
if (!empty($_SESSION['flash'])){ $flash=$_SESSION['flash']; unset($_SESSION['flash']); }

$drivers = $pdo->query("SELECT * FROM drivers ORDER BY id")->fetchAll();
$secteurs = $pdo->query("SELECT sector, COUNT(*) AS n FROM clients
                         WHERE sector IS NOT NULL AND sector <> '' AND active = 1
                         GROUP BY sector ORDER BY sector")->fetchAll();
$PAGE='drivers'; $TITLE='Camions';
require __DIR__ . '/_head.php';
?>
<h1>Camions</h1>
<p class="lead">Chaque camion a un lien secret à ouvrir sur le cellulaire du déneigeur pour partager sa position.</p>
<?php if ($flash): ?><div class="flash"><?= e($flash) ?></div><?php endif; ?>

<div class="card" style="margin-bottom:18px;max-width:520px">
  <h3 style="margin:0 0 8px">Ajouter un camion</h3>
  <form method="post">
    <input type="hidden" name="csrf" value="<?= e(csrf_token()) ?>">
    <input type="hidden" name="action" value="add">
    <div style="display:flex;gap:10px;align-items:end;flex-wrap:wrap">
      <div><label>Nom</label><input name="name" required placeholder="Camion 2 · Martin"></div>
      <div><label>Couleur</label><input name="color" type="color" value="#1F6FBE" style="width:60px;height:42px;padding:2px"></div>
      <button class="btn" type="submit">Ajouter</button>
    </div>
  </form>
</div>

<div class="card">
  <table>
    <tr><th>Camion</th><th>Garage (point de départ)</th><th>Lien du déneigeur</th><th></th></tr>
    <?php foreach ($drivers as $d): $link = SITE_URL.'/driver/?t='.$d['token']; ?>
    <tr>
      <td><span style="display:inline-block;width:12px;height:12px;border-radius:50%;background:<?= e($d['color']) ?>;margin-right:6px"></span><strong><?= e($d['name']) ?></strong></td>
      <td style="min-width:260px">
        <?php $gar = garage_camion((int) $d['id']); ?>
        <form method="post" style="display:flex;gap:6px">
          <input type="hidden" name="csrf" value="<?= e(csrf_token()) ?>">
          <input type="hidden" name="action" value="garage"><input type="hidden" name="id" value="<?= $d['id'] ?>">
          <input name="garage" value="<?= e($gar['adresse'] ?? '') ?>" placeholder="12 rue du Garage, Windsor, QC" style="flex:1;min-width:0">
          <button class="btn small alt" type="submit">OK</button>
        </form>
        <?php if ($gar): ?><span class="tag t-done" style="margin-top:4px;display:inline-block">Sur la carte</span><?php endif; ?>
      </td>
      <td class="muted" style="max-width:300px;word-break:break-all"><?= e($link) ?></td>
      <td style="white-space:nowrap">
        <button class="btn small alt" type="button" onclick="cp('<?= e($link) ?>',this)">Copier</button>
        <form method="post" style="display:inline" onsubmit="return confirm('Générer un nouveau lien ? L\'ancien cessera de fonctionner.')">
          <input type="hidden" name="csrf" value="<?= e(csrf_token()) ?>">
          <input type="hidden" name="action" value="newtoken"><input type="hidden" name="id" value="<?= $d['id'] ?>">
          <button class="btn small alt">Nouveau lien</button>
        </form>
        <form method="post" style="display:inline" onsubmit="return confirm('Supprimer ce camion ?')">
          <input type="hidden" name="csrf" value="<?= e(csrf_token()) ?>">
          <input type="hidden" name="action" value="delete"><input type="hidden" name="id" value="<?= $d['id'] ?>">
          <button class="btn small danger">Suppr.</button>
        </form>
      </td>
    </tr>
    <?php endforeach; ?>
  </table>
</div>
<script>
function cp(txt,btn){navigator.clipboard.writeText(txt).then(()=>{const o=btn.textContent;btn.textContent='Copié ✓';setTimeout(()=>btn.textContent=o,1200);});}
</script>

<div class="card" style="margin-top:18px">
  <h3 style="margin:0 0 6px">Qui fait quel secteur?</h3>
  <p class="muted" style="margin:0 0 12px">Confie chaque secteur à un camion. Seul ce camion enverra les avis et marquera les adresses « déneigées » dans ce secteur.
     Un secteur laissé à « N'importe quel camion » sera fait par le premier camion qui passe.</p>
  <?php if (!$secteurs): ?>
    <p class="muted">Aucun secteur pour l'instant. Ajoute un secteur à tes clients (colonne Secteur) pour pouvoir les confier à un camion.</p>
  <?php else: ?>
  <form method="post">
    <input type="hidden" name="csrf" value="<?= e(csrf_token()) ?>">
    <input type="hidden" name="action" value="secteurs">
    <table>
      <tr><th>Secteur</th><th>Clients</th><th>Camion</th></tr>
      <?php foreach ($secteurs as $sec): $cle = secteur_cle($sec['sector']); $choix = camion_du_secteur($sec['sector']); ?>
      <tr>
        <td><strong><?= e($sec['sector']) ?></strong></td>
        <td class="muted"><?= (int) $sec['n'] ?></td>
        <td>
          <select name="sec[<?= $cle ?>]" style="padding:8px;border:1px solid var(--line);border-radius:8px">
            <option value="0">N'importe quel camion</option>
            <?php foreach ($drivers as $d): ?>
              <option value="<?= (int) $d['id'] ?>" <?= $choix === (int) $d['id'] ? 'selected' : '' ?>><?= e($d['name']) ?></option>
            <?php endforeach; ?>
          </select>
        </td>
      </tr>
      <?php endforeach; ?>
    </table>
    <button class="btn" style="margin-top:14px" type="submit">Enregistrer</button>
  </form>
  <?php endif; ?>
</div>
</div></body></html>
