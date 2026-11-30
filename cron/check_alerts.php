<?php
/**
 * Déneige Go — Entretien (optionnel).
 * Ferme automatiquement les tournées « actives » qui n'ont plus reçu de position
 * depuis 30 minutes (déneigeur qui a oublié d'arrêter le partage).
 *
 * À planifier dans DirectAdmin > Cron Jobs, par exemple toutes les 15 minutes :
 *   php /home/deneige/domains/SOUSDOMAINE.deneigego.ca/public_html/cron/check_alerts.php
 */
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { http_response_code(403); exit('Accès refusé.'); }
require __DIR__ . '/../lib/core.php';

$pdo = db();
$stale = $pdo->exec(
  "UPDATE tours t
   SET t.status='ended', t.ended_at=NOW()
   WHERE t.status='active'
     AND NOT EXISTS (
       SELECT 1 FROM positions p
       WHERE p.tour_id=t.id AND p.recorded_at >= (NOW() - INTERVAL 30 MINUTE)
     )
     AND t.started_at < (NOW() - INTERVAL 30 MINUTE)"
);
echo "Tournées inactives fermées : " . (int)$stale . "\n";
