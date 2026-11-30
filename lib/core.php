<?php
/**
 * Déneige Go — Noyau : connexion PDO, session, réglages, sécurité.
 * Inclure ce fichier au début de chaque page.
 */
declare(strict_types=1);

// Configuration : cherchée d'abord HORS du dossier public (aucune mise à jour ne peut l'effacer),
//   /home/COMPTE/config-deneigego/SOUS-DOMAINE.php   ex. /home/deneige/config-deneigego/demo.deneigego.ca.php
// sinon dans public_html/config.php.
$sousDomaine = basename(dirname(__DIR__, 2));
$cfg = null;
foreach ([dirname(__DIR__, 4) . '/config-deneigego/' . $sousDomaine . '.php', __DIR__ . '/../config.php'] as $chemin) {
    if (is_file($chemin)) { $cfg = $chemin; break; }
}
if ($cfg === null) {
    http_response_code(500);
    exit('Configuration introuvable. Mets le fichier dans config-deneigego/' . htmlspecialchars($sousDomaine) . '.php (à la racine de ton compte) ou dans public_html/config.php.');
}
require $cfg;

// ---- Connexion base de données (PDO) ----
function db(): PDO {
    static $pdo = null;
    if ($pdo === null) {
        $dsn = 'mysql:host=' . DB_HOST . ';dbname=' . DB_NAME . ';charset=utf8mb4';
        $pdo = new PDO($dsn, DB_USER, DB_PASS, [
            PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES   => false,
        ]);
    }
    return $pdo;
}

// ---- Réglages (table settings) avec cache mémoire ----
function setting(string $key, $default = null) {
    static $cache = null;
    if ($cache === null) {
        $cache = [];
        foreach (db()->query('SELECT k, v FROM settings') as $row) {
            $cache[$row['k']] = $row['v'];
        }
    }
    return $cache[$key] ?? $default;
}

// ---- Fond de carte (tuiles) ----
// Avec une clé MapTiler (Admin > Réglages) : tuiles MapTiler (usage commercial permis sur forfait payant).
// Sans clé : serveurs OpenStreetMap (dépannage/tests seulement, peut être bloqué).
function map_tile_layer_js(string $mapVar = 'map'): string {
    $key = preg_replace('/[^A-Za-z0-9_-]/', '', (string) setting('maptiler_key', ''));
    if ($key !== '') {
        $url  = 'https://api.maptiler.com/maps/streets-v2/256/{z}/{x}/{y}.png?key=' . $key;
        $opts = ['maxZoom' => 19, 'attribution' => '© MapTiler © OpenStreetMap',
                 'crossOrigin' => true];
    } else {
        $url  = 'https://tile.openstreetmap.org/{z}/{x}/{y}.png';
        $opts = ['maxZoom' => 19, 'attribution' => '© OpenStreetMap',
                 'referrerPolicy' => 'strict-origin-when-cross-origin'];
    }
    return 'L.tileLayer(' . json_encode($url, JSON_UNESCAPED_SLASHES) . ', '
         . json_encode($opts, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) . ').addTo(' . $mapVar . ');';
}

// ---- Secteurs et camions ----
// Chaque secteur peut être confié à un camion (réglé dans Admin > Camions).
// Un secteur sans camion peut être fait par n'importe quel camion.
function secteur_cle(string $secteur): string {
    return 'sec_' . md5(strtolower(trim($secteur)));
}
function camion_du_secteur(?string $secteur): ?int {
    if ($secteur === null || trim($secteur) === '') return null;
    $v = setting(secteur_cle($secteur));
    return $v ? (int) $v : null;
}

// Garage (point de départ) d'un camion : ['lat'=>, 'lng'=>, 'adresse'=>] ou null
function garage_camion(int $idCamion): ?array {
    $v = setting('garage_' . $idCamion);
    if (!$v) return null;
    $p = explode('|', $v, 3);
    if (count($p) < 2) return null;
    return ['lat' => (float) $p[0], 'lng' => (float) $p[1], 'adresse' => $p[2] ?? ''];
}

// Ferme les runs oubliées : un chauffeur qui n'a pas appuyé sur « Arrêter la run ».
// Une run sans aucune position depuis 4 heures est considérée comme terminée,
// pour qu'elle ne bloque pas les avis ni n'affiche « déneigé » à la tempête suivante.
function fermer_runs_oubliees(): void {
    static $fait = false;
    if ($fait) return;
    $fait = true;
    // Entretien : ne doit JAMAIS faire planter une page. En cas de problème, on le note et on continue.
    try {
        $ids = db()->query("SELECT t.id FROM tours t
                            WHERE t.status = 'active'
                              AND t.started_at < (NOW() - INTERVAL 4 HOUR)
                              AND NOT EXISTS (SELECT 1 FROM positions p
                                              WHERE p.tour_id = t.id
                                                AND p.recorded_at >= (NOW() - INTERVAL 4 HOUR))")
                   ->fetchAll(PDO::FETCH_COLUMN);
        if ($ids) {
            $in = implode(',', array_map('intval', $ids));
            db()->exec("UPDATE tours SET status = 'ended', ended_at = NOW() WHERE id IN ($in)");
        }
    } catch (Throwable $e) {
        error_log('Déneige Go — fermer_runs_oubliees : ' . $e->getMessage());
    }
}

// ---- Protection de la connexion ----
// Après 5 essais ratés en 15 minutes depuis la même adresse IP, la connexion est bloquée 15 minutes.
const TENTATIVES_MAX = 5;
const TENTATIVES_MINUTES = 15;

function tentatives_pret(): void {
    static $ok = false;
    if ($ok) return;
    db()->exec("CREATE TABLE IF NOT EXISTS login_attempts (
        id BIGINT AUTO_INCREMENT PRIMARY KEY,
        ip VARCHAR(45) NOT NULL,
        username VARCHAR(60) NOT NULL DEFAULT '',
        tried_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
        INDEX idx_ip_time (ip, tried_at)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    $ok = true;
}
function ip_client(): string {
    return substr((string) ($_SERVER['REMOTE_ADDR'] ?? 'inconnue'), 0, 45);
}
function connexion_bloquee(): bool {
    tentatives_pret();
    $st = db()->prepare("SELECT COUNT(*) FROM login_attempts
                         WHERE ip = ? AND tried_at >= (NOW() - INTERVAL " . TENTATIVES_MINUTES . " MINUTE)");
    $st->execute([ip_client()]);
    return (int) $st->fetchColumn() >= TENTATIVES_MAX;
}
function noter_echec_connexion(string $username): void {
    tentatives_pret();
    db()->prepare("INSERT INTO login_attempts (ip, username) VALUES (?, ?)")
        ->execute([ip_client(), substr($username, 0, 60)]);
    // Ménage : on ne garde pas les vieilles tentatives
    db()->exec("DELETE FROM login_attempts WHERE tried_at < (NOW() - INTERVAL 1 DAY)");
}
function effacer_echecs_connexion(): void {
    tentatives_pret();
    db()->prepare("DELETE FROM login_attempts WHERE ip = ?")->execute([ip_client()]);
}

// ---- Session ----
function start_session(): void {
    if (session_status() === PHP_SESSION_NONE) {
        session_set_cookie_params([
            'httponly' => true,
            'samesite' => 'Lax',
            'secure'   => (($_SERVER['HTTPS'] ?? '') === 'on'),
        ]);
        session_start();
    }
}

// ---- Authentification admin ----
// Déconnexion automatique après 4 heures sans activité (ordi resté ouvert au bureau)
const INACTIVITE_MAX = 4 * 3600;

function require_admin(): void {
    start_session();
    if (!empty($_SESSION['admin_id']) && isset($_SESSION['vu']) && time() - (int) $_SESSION['vu'] > INACTIVITE_MAX) {
        $_SESSION = [];
        session_regenerate_id(true);
        header('Location: ' . SITE_URL . '/admin/login.php?expire=1');
        exit;
    }
    if (empty($_SESSION['admin_id'])) {
        header('Location: ' . SITE_URL . '/admin/login.php');
        exit;
    }
    $_SESSION['vu'] = time();
}
function current_admin(): ?array {
    start_session();
    if (empty($_SESSION['admin_id'])) return null;
    $st = db()->prepare('SELECT id, username FROM admins WHERE id = ?');
    $st->execute([$_SESSION['admin_id']]);
    return $st->fetch() ?: null;
}

// ---- CSRF ----
function csrf_token(): string {
    start_session();
    if (empty($_SESSION['csrf'])) {
        $_SESSION['csrf'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf'];
}
function csrf_check(): void {
    start_session();
    $sent = $_POST['csrf'] ?? '';
    if (!hash_equals($_SESSION['csrf'] ?? '', $sent)) {
        http_response_code(419);
        exit('Jeton de sécurité invalide. Rafraîchis la page et réessaie.');
    }
}

// ---- Utilitaires ----
function e(?string $s): string {
    return htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8');
}
function new_token(): string {
    return bin2hex(random_bytes(16)); // 32 caractères
}
function json_out($data, int $code = 200): void {
    http_response_code($code);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode($data, JSON_UNESCAPED_UNICODE);
    exit;
}
function redirect(string $path): void {
    header('Location: ' . SITE_URL . $path);
    exit;
}
