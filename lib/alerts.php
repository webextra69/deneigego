<?php
/**
 * Déneige Go — Moteur d'alerte.
 * Appelé à chaque position reçue du camion. Décide quels clients prévenir.
 */
declare(strict_types=1);

require_once __DIR__ . '/geo.php';
require_once __DIR__ . '/mail.php';

/**
 * Évalue tous les clients par rapport à la position actuelle d'un camion et
 * envoie les courriels nécessaires (une seule fois par client par tournée).
 *
 * @return array  Résumé : ['approach'=>n, 'done'=>n]
 */
function run_alerts(int $tourId, int $driverId, float $lat, float $lng, ?array &$proches = null): array {
    $pdo = db();
    $threshold = (float) setting('alert_threshold_min', '10');
    $maxKm     = (float) setting('max_alert_km', '8');
    $servedM   = (float) setting('served_radius_m', '80');
    $dwellS    = max(0, (int) setting('served_dwell_s', '60'));   // temps minimum près de la cour

    $sent = ['approach' => 0, 'done' => 0, 'done_ids' => []];
    $proches = [];
    assurer_tables();

    // Courriels « déneigé » en attente : partent quand le camion a quitté la cour
    envoyer_confirmations($tourId, $lat, $lng, $servedM);
    $annulees = cours_annulees($tourId);

    // Clients actifs et géocodés
    $clients = $pdo->query(
        "SELECT * FROM clients WHERE active = 1 AND lat IS NOT NULL AND lng IS NOT NULL"
    )->fetchAll();

    // Notifications déjà envoyées pendant les runs en cours (tous les camions),
    // pour qu'un client ne reçoive jamais deux fois le même avis quand plusieurs camions roulent.
    $done = notifs_runs_en_cours($tourId);

    // Historique récent de ce camion (chargé seulement si on en a besoin)
    $historique = null;

    foreach ($clients as $c) {
        $cid   = (int) $c['id'];

        // Secteur confié à un autre camion : ce camion-ci ne s'en occupe pas
        $camion = camion_du_secteur($c['sector'] ?? null);
        if ($camion !== null && $camion !== $driverId) continue;

        // Déjà déneigé pendant les runs en cours
        if (!empty($done[$cid]['done'])) continue;
        $distK = haversine_km($lat, $lng, (float) $c['lat'], (float) $c['lng']);
        $distM = $distK * 1000;

        // Cours à proximité : proposées au chauffeur pour le bouton « Fait »
        if ($distM <= max(250, $servedM * 2)) {
            $proches[] = ['id' => $cid, 'name' => $c['name'], 'address' => $c['address'], 'm' => (int) round($distM)];
        }

        // --- Camion près de la cour ---
        // Elle est « faite » seulement si le camion y reste assez longtemps.
        // Un camion qui passe devant (ex. en montant le rang pour la faire au retour) ne compte pas.
        if ($distM <= $servedM) {
            // Cour remise à « pas faite » par le chauffeur : plus de marquage automatique pendant cette run
            if (!empty($annulees[$cid])) continue;
            if ($dwellS > 0) {
                if ($historique === null) $historique = historique_tour($tourId, $dwellS);
                if (secondes_pres($historique, (float) $c['lat'], (float) $c['lng'], $servedM) < $dwellS) {
                    continue; // camion tout près : pas d'avis d'approche, et pas encore « fait »
                }
            }
            if (marquer_fait($tourId, $driverId, $c)) {
                $done[$cid]['done'] = true;
                $sent['done']++;
                $sent['done_ids'][] = $cid;
            }
            continue;
        }

        // --- Alerte d'approche « ~10 min » ---
        if (empty($done[$cid]['approach']) && $distK <= $maxKm) {
            $eta = eta_minutes($distK);
            if ($eta <= $threshold) {
                $etaR = (int) max(1, round($eta));
                if (insert_notif($tourId, $cid, $driverId, 'approach', $etaR)) {
                    $trackUrl = SITE_URL . '/track/?c=' . urlencode($c['token']);
                    send_mail($c['email'], $c['name'],
                        'Le déneigeur arrive dans ~' . $etaR . ' min',
                        mail_approach($c, $etaR, $trackUrl));
                    $done[$cid]['approach'] = true;
                    $sent['approach']++;
                }
            }
        }
    }
    usort($proches, fn($a, $b) => $a['m'] <=> $b['m']);
    $proches = array_slice($proches, 0, 6);
    return $sent;
}

/** Avis déjà envoyés pour cette tournée et pour toutes les runs en cours. */
function notifs_runs_en_cours(int $tourId): array {
    $done = [];
    $st = db()->prepare("SELECT n.client_id, n.type FROM notifications n JOIN tours t ON t.id = n.tour_id
                         WHERE n.tour_id = ? OR t.status = 'active'");
    $st->execute([$tourId]);
    foreach ($st as $r) { $done[$r['client_id']][$r['type']] = true; }
    return $done;
}

/**
 * Marque une cour « déneigée » (une seule fois).
 * Le courriel au client part seulement quand le camion quitte la cour (ou à la fin de la run) :
 * si le chauffeur remet la cour à « pas faite » avant de partir, le client ne reçoit rien.
 */
function marquer_fait(int $tourId, int $driverId, array $c): bool {
    assurer_tables();
    if (!insert_notif($tourId, (int) $c['id'], $driverId, 'done', null)) return false;
    db()->prepare("DELETE FROM cours_annulees WHERE tour_id = ? AND client_id = ?")->execute([$tourId, (int) $c['id']]);
    if (setting('send_done_email', '1') === '1') {
        db()->prepare("INSERT IGNORE INTO courriels_en_attente (tour_id, client_id) VALUES (?, ?)")
            ->execute([$tourId, (int) $c['id']]);
    }
    return true;
}

/** Remet une cour à « pas faite ». Retourne 'annule', 'deja_envoye' (le client avait reçu le courriel) ou 'introuvable'. */
function annuler_fait(int $tourId, int $driverId, int $clientId): string {
    assurer_tables();
    $pdo = db();
    $st = $pdo->prepare("DELETE FROM notifications WHERE tour_id = ? AND driver_id = ? AND client_id = ? AND type = 'done'");
    $st->execute([$tourId, $driverId, $clientId]);
    if ($st->rowCount() === 0) return 'introuvable';
    $st = $pdo->prepare("DELETE FROM courriels_en_attente WHERE tour_id = ? AND client_id = ?");
    $st->execute([$tourId, $clientId]);
    $enAttente = $st->rowCount() > 0;
    $pdo->prepare("INSERT IGNORE INTO cours_annulees (tour_id, client_id) VALUES (?, ?)")->execute([$tourId, $clientId]);
    return ($enAttente || setting('send_done_email', '1') !== '1') ? 'annule' : 'deja_envoye';
}

/** Cours remises à « pas faite » pendant cette run. */
function cours_annulees(int $tourId): array {
    $st = db()->prepare("SELECT client_id FROM cours_annulees WHERE tour_id = ?");
    $st->execute([$tourId]);
    return array_fill_keys(array_map('intval', $st->fetchAll(PDO::FETCH_COLUMN)), true);
}

/** Cours faites pendant cette run, les plus récentes d'abord (pour le bouton « Pas faite »). */
function cours_faites(int $tourId, int $limite = 3): array {
    assurer_tables();
    $st = db()->prepare("SELECT c.id, c.name, c.address, (a.client_id IS NOT NULL) AS attente
                         FROM notifications n JOIN clients c ON c.id = n.client_id
                         LEFT JOIN courriels_en_attente a ON a.tour_id = n.tour_id AND a.client_id = n.client_id
                         WHERE n.tour_id = ? AND n.type = 'done' ORDER BY n.id DESC LIMIT " . (int) $limite);
    $st->execute([$tourId]);
    return array_map(fn($r) => ['id' => (int) $r['id'], 'name' => $r['name'], 'address' => $r['address'],
                                'attente' => (bool) $r['attente']], $st->fetchAll());
}

/**
 * Envoie les confirmations « déneigé » en attente.
 *  - Avec une position : seulement celles dont le camion s'est éloigné de la cour.
 *  - Sans position ($lat null) : toutes celles de la run (fin de run).
 * Les runs déjà fermées (oubliées) envoient aussi les leurs.
 */
function envoyer_confirmations(int $tourId, ?float $lat = null, ?float $lng = null, float $rayonM = 80): void {
    assurer_tables();
    $st = db()->prepare("SELECT a.tour_id, c.* FROM courriels_en_attente a
                         JOIN clients c ON c.id = a.client_id
                         JOIN tours t ON t.id = a.tour_id
                         WHERE a.tour_id = ? OR t.status = 'ended'");
    $st->execute([$tourId]);
    $del = db()->prepare("DELETE FROM courriels_en_attente WHERE tour_id = ? AND client_id = ?");
    foreach ($st->fetchAll() as $c) {
        $memeRun = (int) $c['tour_id'] === $tourId;
        if ($memeRun && $lat !== null && $c['lat'] !== null
            && haversine_km($lat, $lng, (float) $c['lat'], (float) $c['lng']) * 1000 <= $rayonM * 1.5) {
            continue; // camion encore dans la cour
        }
        $del->execute([(int) $c['tour_id'], (int) $c['id']]);
        if ($del->rowCount() > 0) {
            send_mail($c['email'], $c['name'], 'Votre secteur est déneigé', mail_done($c));
        }
    }
}

/** Crée les petites tables de suivi si elles n'existent pas encore (aucune manipulation dans phpMyAdmin). */
function assurer_tables(): void {
    static $fait = false;
    if ($fait) return;
    $fait = true;
    $pdo = db();
    $pdo->exec("CREATE TABLE IF NOT EXISTS courriels_en_attente (
                  tour_id INT NOT NULL, client_id INT NOT NULL,
                  cree_le DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
                  PRIMARY KEY (tour_id, client_id)
                ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    $pdo->exec("CREATE TABLE IF NOT EXISTS cours_annulees (
                  tour_id INT NOT NULL, client_id INT NOT NULL,
                  PRIMARY KEY (tour_id, client_id)
                ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
}

/** Dernières positions de la tournée, de la plus récente à la plus ancienne. */
function historique_tour(int $tourId, int $dwellS): array {
    $st = db()->prepare("SELECT lat, lng, UNIX_TIMESTAMP(recorded_at) AS ts FROM positions
                         WHERE tour_id = ? ORDER BY id DESC LIMIT 300");
    $st->execute([$tourId]);
    return $st->fetchAll();
}

/**
 * Depuis combien de secondes le camion est-il resté près de ce point, sans interruption?
 * Petite marge sur le rayon pour absorber l'imprécision du GPS quand le camion recule ou tourne dans la cour.
 * Un trou de plus de 3 minutes entre deux positions coupe le calcul (on ne sait pas où était le camion).
 */
function secondes_pres(array $hist, float $lat, float $lng, float $rayonM): int {
    if (!$hist) return 0;
    $marge = $rayonM * 1.5;
    $fin = (int) $hist[0]['ts'];
    $debut = $fin; $precedent = $fin;
    foreach ($hist as $p) {
        $ts = (int) $p['ts'];
        if ($precedent - $ts > 180) break;
        if (haversine_km($lat, $lng, (float) $p['lat'], (float) $p['lng']) * 1000 > $marge) break;
        $debut = $ts; $precedent = $ts;
    }
    return $fin - $debut;
}

/** Insère une notification en évitant les doublons (clé unique en base). */
function insert_notif(int $tourId, int $clientId, int $driverId, string $type, ?int $eta): bool {
    try {
        $st = db()->prepare(
            "INSERT INTO notifications (tour_id, client_id, driver_id, type, eta_min)
             VALUES (?, ?, ?, ?, ?)"
        );
        $st->execute([$tourId, $clientId, $driverId, $type, $eta]);
        return true;
    } catch (PDOException $ex) {
        // Doublon (déjà notifié) : la clé unique bloque, on ignore.
        return false;
    }
}
