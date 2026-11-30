<?php
/**
 * Déneige Go — Installation d'un nouveau client.
 * 1) Crée les tables à partir de schema.sql (si elles n'existent pas).
 * 2) Crée le premier compte administrateur.
 * Ne fonctionne QUE s'il n'existe encore aucun administrateur. Supprime ce fichier après l'installation.
 */
declare(strict_types=1);
require __DIR__ . '/lib/core.php';
start_session();

$pdo = db();
$message = null; $erreur = null;

function tables_existent(PDO $pdo): bool {
    return (bool) $pdo->query("SHOW TABLES LIKE 'admins'")->fetchColumn();
}
function nb_admins(PDO $pdo): int {
    return tables_existent($pdo) ? (int) $pdo->query("SELECT COUNT(*) FROM admins")->fetchColumn() : 0;
}

$dejaInstalle = nb_admins($pdo) > 0;

if (!$dejaInstalle && $_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $user = trim($_POST['username'] ?? '');
    $mdp  = (string) ($_POST['password'] ?? '');
    $conf = (string) ($_POST['confirmation'] ?? '');
    if (!preg_match('/^[A-Za-z0-9._-]{3,60}$/', $user)) {
        $erreur = "Nom d'utilisateur : 3 à 60 caractères, lettres, chiffres, point, tiret.";
    } elseif (strlen($mdp) < 10) {
        $erreur = "Le mot de passe doit avoir au moins 10 caractères.";
    } elseif ($mdp !== $conf) {
        $erreur = "Les deux mots de passe ne sont pas identiques.";
    } else {
        try {
            if (!tables_existent($pdo)) {
                $sql = file_get_contents(__DIR__ . '/schema.sql');
                $sql = preg_replace('/^\s*--.*$/m', '', $sql);
                foreach (preg_split('/;\s*(\r?\n|$)/', $sql) as $requete) {
                    if (trim($requete) !== '') $pdo->exec($requete);
                }
            }
            if (nb_admins($pdo) === 0) {
                $pdo->prepare("INSERT INTO admins (username, password_hash) VALUES (?, ?)")
                    ->execute([$user, password_hash($mdp, PASSWORD_DEFAULT)]);
            }
            $dejaInstalle = true;
            $message = "Installation terminée! Supprime maintenant le fichier installer.php, puis connecte-toi.";
        } catch (Throwable $e) {
            $erreur = "Erreur pendant l'installation : " . $e->getMessage();
        }
    }
}
?><!doctype html>
<html lang="fr"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<title>Installation — Déneige Go</title>
<style>
 body{font-family:system-ui,Arial,sans-serif;background:#0C1626;color:#E9F1FB;margin:0;min-height:100vh;display:flex;align-items:center;justify-content:center;padding:16px}
 .box{background:#12223A;border:1px solid #24384f;border-radius:16px;padding:30px;width:100%;max-width:420px}
 h1{margin:0 0 6px;font-size:22px} p{color:#A6B8CF}
 label{display:block;font-size:13px;font-weight:600;margin:12px 0 5px;color:#A6B8CF}
 input{width:100%;box-sizing:border-box;padding:11px;border-radius:9px;border:1px solid #2F4661;background:#0C1626;color:#fff;font-size:15px}
 button{margin-top:18px;width:100%;padding:12px;border:0;border-radius:9px;background:#FF7A3D;color:#1a0f06;font-weight:700;font-size:15px;cursor:pointer}
 .ok{background:#123024;border:1px solid #54c07c;padding:12px;border-radius:9px;color:#E9F1FB}
 .err{background:#3a1616;border:1px solid #e06060;padding:12px;border-radius:9px;color:#E9F1FB;margin-bottom:10px}
 a{color:#6fb6e4}
</style></head><body><div class="box">
<h1>Installation de Déneige Go</h1>
<?php if ($message): ?>
  <p class="ok"><?= e($message) ?></p>
  <p><a href="<?= SITE_URL ?>/admin/login.php">Aller à la connexion</a></p>
<?php elseif ($dejaInstalle): ?>
  <p class="err">Déneige Go est déjà installé ici. Pour ta sécurité, cette page ne fait plus rien.<br><b>Supprime le fichier installer.php.</b></p>
  <p><a href="<?= SITE_URL ?>/admin/login.php">Aller à la connexion</a></p>
<?php else: ?>
  <p>Crée le compte administrateur de ce client. Les tables de la base de données seront créées automatiquement.</p>
  <?php if ($erreur): ?><p class="err"><?= e($erreur) ?></p><?php endif; ?>
  <form method="post" autocomplete="off">
    <input type="hidden" name="csrf" value="<?= e(csrf_token()) ?>">
    <label>Nom d'utilisateur</label><input name="username" required value="<?= e($_POST['username'] ?? '') ?>">
    <label>Mot de passe (10 caractères minimum)</label><input type="password" name="password" required minlength="10">
    <label>Répète le mot de passe</label><input type="password" name="confirmation" required minlength="10">
    <button type="submit">Installer</button>
  </form>
<?php endif; ?>
</div></body></html>
