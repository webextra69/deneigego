<?php
// Déneige Go — Page du déneigeur (à ouvrir sur le cellulaire).
require __DIR__ . '/../lib/core.php';

$token = $_GET['t'] ?? '';
$st = db()->prepare("SELECT * FROM drivers WHERE token = ? AND active = 1");
$st->execute([$token]);
$driver = $st->fetch();
if (!$driver) { http_response_code(404); exit('Lien de camion invalide.'); }
?><!doctype html>
<html lang="fr"><head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width,initial-scale=1,maximum-scale=1,user-scalable=no">
<meta name="theme-color" content="#0C1626">
<title>Ma run — Déneige Go</title>
<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/leaflet/1.9.4/leaflet.min.css">
<style>
 :root{--go:#2A8F60;--stop:#DD6A24;--ice:#1F6FBE}
 *{box-sizing:border-box}
 body{margin:0;font-family:system-ui,-apple-system,Arial,sans-serif;background:#0C1626;color:#E9F1FB;
   min-height:100vh;display:flex;flex-direction:column}
 header{padding:20px;text-align:center;border-bottom:1px solid #24384f}
 header .car{font-size:22px;font-weight:700}
 header .lbl{font-size:12px;letter-spacing:.1em;text-transform:uppercase;color:#7389A4;margin-top:4px}
 main{flex:1;display:flex;flex-direction:column;justify-content:flex-start;padding:16px;gap:16px;max-width:460px;margin:auto;width:100%}
 .bigbtn{border:0;border-radius:20px;padding:34px;font-size:22px;font-weight:700;color:#fff;cursor:pointer;
   display:flex;flex-direction:column;align-items:center;gap:10px;box-shadow:0 8px 30px rgba(0,0,0,.4)}
 .bigbtn .ico{font-size:40px}
 .start{background:var(--go)} .stop{background:var(--stop)}
 .card{background:#12223A;border:1px solid #24384f;border-radius:16px;padding:18px}
 .row{display:flex;justify-content:space-between;align-items:center;padding:8px 0}
 .row .k{color:#A6B8CF;font-size:14px}.row .v{font-weight:700}
 .dot{display:inline-block;width:10px;height:10px;border-radius:50%;margin-right:7px;vertical-align:middle}
 .on{background:#3FB380;animation:b 1.5s infinite}.off{background:#7389A4}
 @keyframes b{50%{opacity:.3}}
 .msg{font-size:13px;color:#7389A4;text-align:center;line-height:1.5}
 .hide{display:none}
 .proche{display:flex;justify-content:space-between;align-items:center;gap:12px;padding:10px 0;border-top:1px solid #24384f}
 .proche:first-of-type{border-top:0}
 .proche .adr{font-weight:600;line-height:1.3}.proche .sous{font-size:12px;color:#7389A4}
 .fait{border:0;border-radius:12px;padding:14px 18px;font-size:16px;font-weight:700;background:#24384f;color:#fff;min-width:96px}
 .fait.conf{background:var(--go)} .fait.ok{background:transparent;color:#3FB380}
 .annul{border:1px solid #3a5272;border-radius:12px;padding:12px 14px;font-size:15px;font-weight:700;background:transparent;color:#E9F1FB;min-width:110px}
 .annul.conf{background:var(--stop);border-color:var(--stop)}
 .mapcard{padding:0;overflow:hidden;position:relative}
 #carte{height:46vh;min-height:260px;background:#1a2a40}
 #recentre{position:absolute;right:10px;bottom:26px;z-index:500;border:0;border-radius:12px;padding:12px 14px;
   font-size:15px;font-weight:700;background:#12223A;color:#fff;box-shadow:0 2px 10px rgba(0,0,0,.4)}
 .legende{position:absolute;left:10px;top:10px;z-index:500;background:rgba(12,22,38,.85);border-radius:10px;
   padding:6px 10px;font-size:12px;line-height:1.7}
 .pt{display:inline-block;width:10px;height:10px;border-radius:50%;margin-right:5px;vertical-align:middle;border:2px solid #fff}
 .compte{display:flex;gap:10px}
 .compte div{flex:1;text-align:center;background:#0C1626;border-radius:12px;padding:10px}
 .compte b{display:block;font-size:26px}
 .compte span{font-size:12px;color:#A6B8CF;text-transform:uppercase;letter-spacing:.06em}
 .prochaine{margin-top:14px;display:flex;justify-content:space-between;align-items:center;gap:12px}
 .prochaine .k{font-size:12px;color:#7389A4;text-transform:uppercase;letter-spacing:.06em}
 .prochaine .adr{font-weight:700;font-size:17px;line-height:1.3}
 .iti{border-radius:12px;padding:12px 14px;font-size:15px;font-weight:700;background:var(--ice);color:#fff;text-decoration:none;white-space:nowrap}
 .leaflet-popup-content{font-family:system-ui,-apple-system,Arial,sans-serif;font-size:14px}
</style></head><body>
<header>
  <div class="car"><?= e($driver['name']) ?></div>
  <div class="lbl">Déneige Go · partage de position</div>
</header>
<main>
  <div class="card mapcard">
    <div id="carte"></div>
    <div class="legende"><span class="pt" style="background:#e8641c"></span>À faire<br><span class="pt" style="background:#2A8F60"></span>Faite</div>
    <button id="recentre" type="button">◎ Me suivre</button>
  </div>

  <div class="card" id="resume">
    <div class="compte">
      <div><b id="nb-afaire">—</b><span>À faire</span></div>
      <div><b id="nb-faites">—</b><span>Faites</span></div>
    </div>
    <div class="prochaine hide" id="prochaine">
      <div><div class="k">Prochaine cour la plus proche</div>
        <div class="adr" id="proch-adr"></div><div class="msg" style="text-align:left" id="proch-sous"></div></div>
      <a class="iti" id="proch-iti" target="_blank" rel="noopener">Itinéraire</a>
    </div>
  </div>

  <button id="start" class="bigbtn start">
    <span class="ico">🚜</span><span>Démarrer la run</span>
  </button>
  <button id="stop" class="bigbtn stop hide">
    <span class="ico">■</span><span>Arrêter la run</span>
  </button>

  <div class="card" id="status">
    <div class="row"><span class="k">Partage GPS</span>
      <span class="v"><span id="dot" class="dot off"></span><span id="state">Arrêté</span></span></div>
    <div class="row"><span class="k">Dernière position</span><span class="v" id="last">—</span></div>
    <div class="row"><span class="k">Positions envoyées</span><span class="v" id="count">0</span></div>
    <div class="row"><span class="k">Clients prévenus</span><span class="v" id="alerts">0</span></div>
    <div class="row"><span class="k">Cours déneigées</span><span class="v" id="faites">0</span></div>
  </div>

  <div class="card hide" id="proches-card">
    <div style="font-weight:700;margin-bottom:4px">Cours à proximité</div>
    <div class="msg" style="text-align:left;margin-bottom:6px">Une cour se marque toute seule quand tu restes dessus. Sinon, appuie sur « Fait ».</div>
    <div id="proches"></div>
  </div>

  <div class="card hide" id="faites-card">
    <div style="font-weight:700;margin-bottom:4px">Dernières cours faites</div>
    <div class="msg" style="text-align:left;margin-bottom:6px">Une cour marquée par erreur? Appuie sur « Pas faite ». Le client reçoit son courriel seulement quand tu quittes la cour.</div>
    <div id="faites-liste"></div>
  </div>

  <p class="msg" id="hint">Appuie sur « Démarrer la run » en montant dans le camion.
     Garde cet écran ouvert pendant que tu roules.</p>
</main>

<script src="https://cdnjs.cloudflare.com/ajax/libs/leaflet/1.9.4/leaflet.min.js"></script>
<script>
const TOKEN = <?= json_encode($token) ?>;
const BASE  = <?= json_encode(SITE_URL) ?>;
const $ = id => document.getElementById(id);
let tourId = localStorage.getItem('sn_tour_' + TOKEN) || null;
let watchId = null, count = 0, alerts = 0, faites = 0, wakeLock = null;
const marquees = new Set();

function ui(active){
  $('start').classList.toggle('hide', active);
  $('stop').classList.toggle('hide', !active);
  $('dot').className = 'dot ' + (active ? 'on' : 'off');
  $('state').textContent = active ? 'Actif' : 'Arrêté';
  $('hint').textContent = active
    ? 'Partage en cours. Garde cet écran allumé et le téléphone branché : c\'est ce qui permet de marquer les cours toutes seules.'
    : 'Appuie sur « Démarrer la run » en montant dans le camion.';
}

async function requestWake(){
  try { if ('wakeLock' in navigator) wakeLock = await navigator.wakeLock.request('screen'); } catch(e){}
}
document.addEventListener('visibilitychange', () => {
  if (wakeLock !== null && document.visibilityState === 'visible' && watchId) requestWake();
});

async function startTour(){
  if (!('geolocation' in navigator)) { alert('Ce téléphone ne permet pas la géolocalisation.'); return; }
  try {
    const r = await fetch(BASE + '/api/tour_start.php', {
      method:'POST', headers:{'Content-Type':'application/json'},
      body: JSON.stringify({t: TOKEN})
    });
    const d = await r.json();
    if (!d.ok) { alert(d.error || 'Erreur au démarrage.'); return; }
    tourId = d.tour_id;
    localStorage.setItem('sn_tour_' + TOKEN, tourId);
    count = 0; alerts = 0; faites = 0; marquees.clear();
    $('count').textContent = 0; $('alerts').textContent = 0; $('faites').textContent = 0;
    beginWatch(); requestWake(); ui(true); suivre = true; chargerRun();
  } catch(e){ alert('Connexion impossible.'); }
}

function beginWatch(){
  watchId = navigator.geolocation.watchPosition(sendPos, geoErr, {
    enableHighAccuracy:true, maximumAge:5000, timeout:20000
  });
}

let lastSent = 0;
async function sendPos(pos){
  majPosition(pos);
  const now = Date.now();
  if (now - lastSent < 12000) return;   // au plus une fois / 12 s
  lastSent = now;
  const {latitude, longitude, accuracy} = pos.coords;
  try {
    const r = await fetch(BASE + '/api/ping.php', {
      method:'POST', headers:{'Content-Type':'application/json'},
      body: JSON.stringify({t:TOKEN, tour_id:tourId, lat:latitude, lng:longitude, acc:accuracy})
    });
    const d = await r.json();
    if (d.ok){
      count++; $('count').textContent = count;
      $('last').textContent = new Date().toLocaleTimeString('fr-CA',{hour:'2-digit',minute:'2-digit'});
      if (d.sent){ alerts += (d.sent.approach||0); $('alerts').textContent = alerts;
        (d.sent.done_ids||[]).forEach(id => { if (!marquees.has(id)) { marquees.add(id); faites++; } });
        $('faites').textContent = faites;
        if ((d.sent.done_ids||[]).length) chargerRun(); }
      afficherProches(d.proches || []);
      afficherFaites(d.faites || []);
    } else if (d.error === 'tour_inactive'){ stopTour(); }
  } catch(e){ /* réseau instable : on réessaiera au prochain point */ }
}
// ---- Bouton « Fait » : marquer une cour à la main ----
function esc(t){ const d = document.createElement('div'); d.textContent = t == null ? '' : String(t); return d.innerHTML; }
function afficherProches(liste){
  if (tourId && document.querySelector('#proches .fait.conf, #proches .fait:disabled')) return; // appui en cours : ne pas redessiner
  liste = liste.filter(c => !marquees.has(c.id));
  $('proches-card').classList.toggle('hide', !liste.length);
  $('proches').innerHTML = liste.map(c =>
    '<div class="proche"><div><div class="adr">' + esc(c.address) + '</div><div class="sous">' + esc(c.name) + ' · ' + c.m + ' m</div></div>' +
    '<button class="fait" data-id="' + c.id + '">Fait</button></div>').join('');
}
$('proches').addEventListener('click', async e => {
  const b = e.target.closest('.fait'); if (!b || b.disabled) return;
  if (!b.classList.contains('conf')) {            // 1er appui : demander une confirmation
    b.classList.add('conf'); b.textContent = 'Confirmer';
    setTimeout(() => { if (b.isConnected && b.classList.contains('conf')) { b.classList.remove('conf'); b.textContent = 'Fait'; } }, 4000);
    return;
  }
  b.disabled = true; b.textContent = '…';
  try {
    const r = await fetch(BASE + '/api/mark_done.php', {
      method:'POST', headers:{'Content-Type':'application/json'},
      body: JSON.stringify({t:TOKEN, tour_id:tourId, client_id:+b.dataset.id})
    });
    const d = await r.json();
    if (d.ok) {
      const id = +b.dataset.id;
      if (!marquees.has(id)) { marquees.add(id); if (!d.deja) { faites++; $('faites').textContent = faites; } }
      b.classList.remove('conf'); b.classList.add('ok'); b.textContent = '✓ Fait';
      afficherFaites(d.faites || []);
      chargerRun();
    } else { b.disabled = false; b.classList.remove('conf'); b.textContent = 'Fait'; }
  } catch(err){ b.disabled = false; b.classList.remove('conf'); b.textContent = 'Fait'; }
});

// ---- Bouton « Pas faite » : remettre une cour marquée par erreur ----
function afficherFaites(liste){
  if (tourId && document.querySelector('#faites-liste .annul.conf, #faites-liste .annul:disabled')) return;
  $('faites-card').classList.toggle('hide', !liste.length);
  $('faites-liste').innerHTML = liste.map(c =>
    '<div class="proche"><div><div class="adr">' + esc(c.address) + '</div><div class="sous">' + esc(c.name) + ' · ' +
    (c.attente ? 'courriel au départ de la cour' : 'courriel envoyé') + '</div></div>' +
    '<button class="annul" data-id="' + c.id + '">Pas faite</button></div>').join('');
}
$('faites-liste').addEventListener('click', async e => {
  const b = e.target.closest('.annul'); if (!b || b.disabled) return;
  if (!b.classList.contains('conf')) {
    b.classList.add('conf'); b.textContent = 'Confirmer';
    setTimeout(() => { if (b.isConnected && b.classList.contains('conf')) { b.classList.remove('conf'); b.textContent = 'Pas faite'; } }, 4000);
    return;
  }
  b.disabled = true; b.textContent = '…';
  try {
    const r = await fetch(BASE + '/api/undo_done.php', {
      method:'POST', headers:{'Content-Type':'application/json'},
      body: JSON.stringify({t:TOKEN, tour_id:tourId, client_id:+b.dataset.id})
    });
    const d = await r.json();
    b.disabled = false; b.classList.remove('conf');
    if (d.ok) {
      const id = +b.dataset.id;
      if (marquees.delete(id)) { faites = Math.max(0, faites - 1); $('faites').textContent = faites; }
      const fb = document.querySelector('#proches .fait[data-id="' + id + '"]');   // la cour redevient « à faire »
      if (fb) { fb.disabled = false; fb.classList.remove('ok', 'conf'); fb.textContent = 'Fait'; }
      afficherFaites(d.faites || []);
      chargerRun();
      $('hint').textContent = d.deja_envoye
        ? 'Cour remise à « pas faite ». Attention : le client avait déjà reçu le courriel « déneigé ».'
        : 'Cour remise à « pas faite ». Le client n\'a reçu aucun courriel.';
    } else { b.textContent = 'Pas faite'; }
  } catch(err){ b.disabled = false; b.classList.remove('conf'); b.textContent = 'Pas faite'; }
});

function geoErr(err){
  if (err.code === 1) alert('Autorise la localisation pour partager ta position.');
}

async function stopTour(){
  if (watchId){ navigator.geolocation.clearWatch(watchId); watchId = null; }
  if (wakeLock){ try{ await wakeLock.release(); }catch(e){} wakeLock = null; }
  try {
    if (tourId) await fetch(BASE + '/api/tour_end.php', {
      method:'POST', headers:{'Content-Type':'application/json'},
      body: JSON.stringify({t:TOKEN, tour_id:tourId})
    });
  } catch(e){}
  localStorage.removeItem('sn_tour_' + TOKEN);
  tourId = null; ui(false); afficherProches([]); afficherFaites([]);
  if (meMarker){ map.removeLayer(meMarker); meMarker = null; } maPos = null;
  chargerRun();
}

$('start').onclick = startTour;
$('stop').onclick  = stopTour;

// ---- Carte de la run ----
const map = L.map('carte', {zoomControl:false, attributionControl:true}).setView([45.57, -71.99], 12);
<?= map_tile_layer_js('map') ?>
const coursLayer = L.layerGroup().addTo(map);
let meMarker = null, maPos = null, suivre = true, coursData = [], cadree = false;

map.on('dragstart', () => { suivre = false; });
$('recentre').onclick = () => {
  suivre = true;
  if (maPos) map.setView(maPos, Math.max(map.getZoom(), 16));
  else cadrer();
};

function cadrer(){
  const pts = coursData.map(c => [c.lat, c.lng]);
  if (maPos) pts.push(maPos);
  if (pts.length > 1) map.fitBounds(L.latLngBounds(pts).pad(0.15));
  else if (pts.length === 1) map.setView(pts[0], 15);
}

function majPosition(pos){
  maPos = [pos.coords.latitude, pos.coords.longitude];
  if (!meMarker){
    meMarker = L.marker(maPos, {zIndexOffset:1000, icon: L.divIcon({className:'', iconSize:[38,38], iconAnchor:[19,19],
      html:'<div style="width:38px;height:38px;border-radius:50%;background:#1F6FBE;border:3px solid #fff;display:flex;align-items:center;justify-content:center;font-size:19px;box-shadow:0 2px 10px rgba(0,0,0,.5)">🚜</div>'})}).addTo(map);
  } else meMarker.setLatLng(maPos);
  if (suivre) map.setView(maPos, Math.max(map.getZoom(), 16), {animate:true});
  majProchaine();
}

function distM(a, b){
  const R = 6371000, r = Math.PI/180, dLat = (b[0]-a[0])*r, dLng = (b[1]-a[1])*r;
  const h = Math.sin(dLat/2)**2 + Math.cos(a[0]*r)*Math.cos(b[0]*r)*Math.sin(dLng/2)**2;
  return 2*R*Math.asin(Math.sqrt(h));
}

function majProchaine(){
  const restantes = coursData.filter(c => !c.fait);
  if (!maPos || !restantes.length){ $('prochaine').classList.add('hide'); return; }
  let best = null, bd = Infinity;
  restantes.forEach(c => { const d = distM(maPos, [c.lat, c.lng]); if (d < bd){ bd = d; best = c; } });
  $('proch-adr').textContent = best.address;
  $('proch-sous').textContent = best.name + ' · ' + (bd < 1000 ? Math.round(bd) + ' m' : (bd/1000).toFixed(1) + ' km');
  $('proch-iti').href = 'https://www.google.com/maps/dir/?api=1&destination=' + best.lat + ',' + best.lng;
  $('prochaine').classList.remove('hide');
}

function dessinerCours(){
  coursLayer.clearLayers();
  coursData.forEach(c => {
    L.circleMarker([c.lat, c.lng], {
      radius: 10, weight: 3, color: '#fff', fillOpacity: 1,
      fillColor: c.fait ? '#2A8F60' : '#e8641c'
    }).bindPopup('<b>' + esc(c.address) + '</b><br>' + esc(c.name) + (c.sector ? ' · ' + esc(c.sector) : '') +
      '<br>' + (c.fait ? '✅ Faite' : '⏳ À faire')).addTo(coursLayer);
  });
}

async function chargerRun(){
  try {
    const r = await fetch(BASE + '/api/ma_run.php', {
      method:'POST', headers:{'Content-Type':'application/json'},
      body: JSON.stringify({t:TOKEN, tour_id:tourId})
    });
    const d = await r.json();
    if (!d.ok) return;
    coursData = d.cours || [];
    $('nb-afaire').textContent = d.a_faire;
    $('nb-faites').textContent = d.faites;
    dessinerCours(); majProchaine();
    if (!cadree && !(suivre && maPos)){ cadrer(); cadree = true; }
  } catch(e){ /* réseau instable : on réessaiera */ }
}
chargerRun();
setInterval(() => { if (tourId) chargerRun(); }, 30000);

// Reprise si l'écran a été rafraîchi pendant une tournée active
if (tourId){ beginWatch(); requestWake(); ui(true); } else { ui(false); }
</script>
</body></html>
