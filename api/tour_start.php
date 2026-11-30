<?php
// Déneige Go — Démarre une tournée pour un camion.
require __DIR__ . '/../lib/core.php';
fermer_runs_oubliees();

$in = json_decode(file_get_contents('php://input'), true) ?: [];
$token = $in['t'] ?? '';

$st = db()->prepare("SELECT * FROM drivers WHERE token = ? AND active = 1");
$st->execute([$token]);
$driver = $st->fetch();
if (!$driver) json_out(['ok' => false, 'error' => 'invalid_token'], 403);

// Fermer les tournées déjà actives de ce camion
db()->prepare("UPDATE tours SET status='ended', ended_at=NOW()
               WHERE driver_id=? AND status='active'")
    ->execute([$driver['id']]);

// Nouvelle tournée
db()->prepare("INSERT INTO tours (driver_id, status) VALUES (?, 'active')")
    ->execute([$driver['id']]);
$tourId = (int) db()->lastInsertId();

json_out(['ok' => true, 'tour_id' => $tourId]);
