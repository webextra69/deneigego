<?php
// Déneige Go — Connexion admin.
require __DIR__ . '/../lib/core.php';
start_session();

if (!empty($_SESSION['admin_id'])) redirect('/admin/dashboard.php');

$error = null;
if (isset($_GET['expire'])) $error = "Tu as été déconnectée après 4 heures sans activité. Reconnecte-toi.";
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $u = trim($_POST['username'] ?? '');
    $p = (string) ($_POST['password'] ?? '');
    if (connexion_bloquee()) {
        $error = "Trop d'essais. Pour ta sécurité, la connexion est bloquée pendant " . TENTATIVES_MINUTES . " minutes.";
    } else {
        $st = db()->prepare("SELECT * FROM admins WHERE username = ?");
        $st->execute([$u]);
        $admin = $st->fetch();
        if ($admin && password_verify($p, $admin['password_hash'])) {
            effacer_echecs_connexion();
            session_regenerate_id(true);
            $_SESSION['admin_id'] = $admin['id'];
            redirect('/admin/dashboard.php');
        }
        noter_echec_connexion($u);
        sleep(1);   // ralentit les robots qui essaient des mots de passe
        $error = connexion_bloquee()
            ? "Trop d'essais. Pour ta sécurité, la connexion est bloquée pendant " . TENTATIVES_MINUTES . " minutes."
            : "Identifiants invalides.";
    }
}
?><!doctype html>
<html lang="fr"><head><meta charset="utf-8">
<meta name="viewport" content="width=device-width,initial-scale=1"><title>Connexion — Déneige Go</title>
<style>
 body{font-family:system-ui,Arial,sans-serif;background:#0C1626;color:#E9F1FB;margin:0;min-height:100vh;display:flex;align-items:center;justify-content:center;padding:16px}
 .box{background:#12223A;border:1px solid #24384f;border-radius:16px;padding:30px;width:100%;max-width:360px}
 h1{margin:0 0 20px;font-size:22px}
 label{display:block;font-size:13px;font-weight:600;margin:12px 0 5px;color:#A6B8CF}
 input{width:100%;padding:12px;border:1px solid #24384f;border-radius:9px;background:#0F1E33;color:#E9F1FB;font-size:15px;box-sizing:border-box}
 button{margin-top:20px;width:100%;background:#1F6FBE;color:#fff;border:0;padding:13px;border-radius:10px;font-size:16px;font-weight:600;cursor:pointer}
 .err{background:#3A2415;color:#F0873E;padding:11px;border-radius:9px;margin-bottom:12px;font-size:14px}
</style></head><body>
<form class="box" method="post">
  <h1><img src="https://deneigego.ca/logos/deneige-go-mark.svg" alt="" width="30" height="30" style="vertical-align:-5px;margin-right:6px">Déneige Go</h1>
  <?php if ($error): ?><div class="err"><?= e($error) ?></div><?php endif; ?>
  <input type="hidden" name="csrf" value="<?= e(csrf_token()) ?>">
  <label>Nom d'utilisateur</label>
  <input name="username" autofocus required>
  <label>Mot de passe</label>
  <input name="password" type="password" required>
  <button type="submit">Se connecter</button>
</form>
</body></html>
