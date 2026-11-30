<?php
// Déneige Go — Page publique de suivi pour le client (lien reçu par courriel).
require __DIR__ . '/../lib/core.php';

$token = $_GET['c'] ?? '';
$st = db()->prepare("SELECT name, lat, lng FROM clients WHERE token = ? AND active = 1");
$st->execute([$token]);
$client = $st->fetch();
if (!$client) { http_response_code(404); exit('Lien de suivi invalide.'); }

$company = (string) setting('company_name', 'Déneige Go');
$accent  = (string) setting('brand_color', '#134E86');
$logo    = (string) setting('logo_url', '');
?><!doctype html>
<html lang="fr"><head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width,initial-scale=1">
<title>Suivi du déneigeur</title>
<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/leaflet/1.9.4/leaflet.min.css">
<style>
 *{box-sizing:border-box}
 body{margin:0;font-family:system-ui,-apple-system,Arial,sans-serif;background:#EEF4FB;color:#15212F}
 header{background:#134E86;color:#fff;padding:14px 18px;display:flex;align-items:center;gap:10px}
 header .t{font-weight:700}
 .banner{padding:14px 18px;display:flex;align-items:center;gap:12px;background:#fff;border-bottom:1px solid #D3DFEC}
 .banner .eta{font-size:30px;font-weight:800;line-height:1}
 .banner .lbl{font-size:13px;color:#4C5D71}
 .pill{margin-left:auto;font-size:12px;font-weight:700;padding:6px 12px;border-radius:999px}
 .p-wait{background:#E6EEF8;color:#4C5D71}.p-near{background:#FBE7D6;color:#DD6A24}.p-done{background:#D9F0E4;color:#2A8F60}
 #map{height:70vh;width:100%}
 footer{padding:12px 18px;font-size:12px;color:#7C8CA0;text-align:center}
 .live{display:inline-flex;align-items:center;gap:6px;font-size:12px;margin-left:auto}
 .rec{width:8px;height:8px;border-radius:50%;background:#3FB380;animation:b 1.5s infinite}
 @keyframes b{50%{opacity:.25}}
</style></head><body>
<header style="background:<?= e($accent) ?>">
  <?php if ($logo !== ''): ?>
    <img src="<?= e($logo) ?>" alt="<?= e($company) ?>" style="max-height:30px;max-width:150px">
  <?php else: ?>
    <span>🚜</span><span class="t"><?= e($company) ?></span>
  <?php endif; ?>
  <span class="live"><span class="rec"></span>en direct</span>
</header>
<div class="banner">
  <div>
    <div class="eta" id="eta">—</div>
    <div class="lbl" id="etaLbl">En attente du prochain passage</div>
  </div>
  <span class="pill p-wait" id="pill">En attente</span>
</div>
<div id="map"></div>
<footer id="foot">Bonjour <?= e($client['name']) ?> — cette carte se met à jour automatiquement.</footer>

<script src="https://cdnjs.cloudflare.com/ajax/libs/leaflet/1.9.4/leaflet.min.js"></script>
<script>
const TOKEN = <?= json_encode($token) ?>;
const BASE  = <?= json_encode(SITE_URL) ?>;
const HOME  = <?= json_encode($client['lat'] !== null ? [ (float)$client['lat'], (float)$client['lng'] ] : null) ?>;

const map = L.map('map', {zoomControl:true});
<?= map_tile_layer_js('map') ?>

let homeMarker = null;
if (HOME){
  homeMarker = L.marker(HOME, {icon: divIcon('#DD6A24','🏠')}).addTo(map).bindPopup('Chez vous');
  map.setView(HOME, 14);
} else {
  map.setView([45.57, -71.99], 12); // Windsor QC par défaut
}

function divIcon(color, glyph){
  return L.divIcon({
    className:'', iconSize:[34,34], iconAnchor:[17,17],
    html:`<div style="width:34px;height:34px;border-radius:50%;background:${color};
      display:flex;align-items:center;justify-content:center;color:#fff;font-size:17px;
      box-shadow:0 2px 8px rgba(0,0,0,.35);border:2px solid #fff">${glyph}</div>`
  });
}

let truckMarkers = [];
function clearTrucks(){ truckMarkers.forEach(m=>map.removeLayer(m)); truckMarkers=[]; }

async function refresh(){
  try{
    const r = await fetch(BASE + '/api/positions.php?c=' + encodeURIComponent(TOKEN));
    const d = await r.json();
    if (!d.ok) return;

    clearTrucks();
    d.trucks.forEach(t=>{
      const m = L.marker([t.lat,t.lng], {icon: divIcon(t.color||'#1F6FBE','🚜')})
        .addTo(map).bindPopup(t.name + (t.eta_min?` · ~${t.eta_min} min`:''));
      truckMarkers.push(m);
    });

    const eta = document.getElementById('eta');
    const lbl = document.getElementById('etaLbl');
    const pill = document.getElementById('pill');

    if (d.status === 'served'){
      eta.textContent='✅'; lbl.textContent='Votre secteur a été déneigé';
      pill.className='pill p-done'; pill.textContent='Déneigé';
    } else if (d.trucks.length === 0){
      eta.textContent='—'; lbl.textContent='Votre déneigeur n\'est pas encore en route';
      pill.className='pill p-wait'; pill.textContent='En attente';
    } else if (d.best_eta !== null){
      eta.textContent='~'+d.best_eta+' min'; lbl.textContent='Avant l\'arrivée près de chez vous';
      const near = d.best_eta <= 10;
      pill.className='pill ' + (near?'p-near':'p-wait');
      pill.textContent = near ? 'Arrive bientôt' : 'En route';
    }

    // Cadrer la carte sur la maison + les camions
    const pts = [];
    if (HOME) pts.push(HOME);
    d.trucks.forEach(t=>pts.push([t.lat,t.lng]));
    if (pts.length > 1) map.fitBounds(L.latLngBounds(pts).pad(0.3));
  }catch(e){}
}
refresh();
setInterval(refresh, 10000);
</script>
</body></html>