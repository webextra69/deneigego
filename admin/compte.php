<?php
// Déneige Go — Mon compte : changer son mot de passe.
require __DIR__ . '/../lib/core.php';
require_admin();

$pdo = db();
$st = $pdo->prepare("SELECT * FROM admins WHERE id = ?");
$st->execute([(int) $_SESSION['admin_id']]);
$moi = $st->fetch();
if (!$moi) { redirect('/admin/logout.php'); }

$flash = null; $erreur = null;
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $actuel  = (string) ($_POST['actuel'] ?? '');
    $nouveau = (string) ($_POST['nouveau'] ?? '');
    $confirm = (string) ($_POST['confirmation'] ?? '');
    if (!password_verify($actuel, $moi['password_hash'])) {
        $erreur = "Le mot de passe actuel n'est pas le bon.";
    } elseif (strlen($nouveau) < 10) {
        $erreur = "Le nouveau mot de passe doit avoir au moins 10 caractères.";
    } elseif ($nouveau !== $confirm) {
        $erreur = "Les deux nouveaux mots de passe ne sont pas identiques.";
    } elseif (password_verify($nouveau, $moi['password_hash'])) {
        $erreur = "Choisis un mot de passe différent de l'actuel.";
    } else {
        $pdo->prepare("UPDATE admins SET password_hash = ? WHERE id = ?")
            ->execute([password_hash($nouveau, PASSWORD_DEFAULT), $moi['id']]);
        session_regenerate_id(true);
        $flash = "Ton mot de passe est changé. Utilise-le à ta prochaine connexion.";
    }
}

$PAGE = 'compte'; $TITLE = 'Mon compte';
require __DIR__ . '/_head.php';
?>
<h1>Mon compte</h1>
<p class="lead">Connectée en tant que <strong><?= e($moi['username']) ?></strong>.</p>

<?php if ($flash): ?><div class="flash"><?= e($flash) ?></div><?php endif; ?>
<?php if ($erreur): ?><div class="flash err"><?= e($erreur) ?></div><?php endif; ?>

<div class="card" style="max-width:480px">
  <h3 style="margin-top:0">Changer mon mot de passe</h3>
  <form method="post" autocomplete="off">
    <input type="hidden" name="csrf" value="<?= e(csrf_token()) ?>">
    <label>Mot de passe actuel</label>
    <input type="password" name="actuel" required autocomplete="current-password">
    <label style="margin-top:12px">Nouveau mot de passe (10 caractères minimum)</label>
    <input type="password" name="nouveau" required minlength="10" autocomplete="new-password">
    <label style="margin-top:12px">Répète le nouveau mot de passe</label>
    <input type="password" name="confirmation" required minlength="10" autocomplete="new-password">
    <button class="btn" type="submit" style="margin-top:16px">Enregistrer</button>
  </form>
  <p class="muted" style="margin-top:14px">Astuce : une phrase de quelques mots est facile à retenir et difficile à deviner, par exemple « Gratte-bleue-du-rang-6 ».</p>
</div>
</div></body></html>
