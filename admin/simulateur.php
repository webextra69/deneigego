<?php
// Déneige Go — Simulateur de run : un camion virtuel parcourt les adresses des clients.
// Utilise exactement les mêmes API que l'écran du chauffeur (tour_start, ping, tour_end),
// donc les avis, les confirmations, la carte du client et les rapports réagissent comme en vrai.
require __DIR__ . '/../lib/core.php';
require_admin();

$pdo = db();
$drivers = $pdo->query("SELECT id, name, token, color FROM drivers WHERE active=1 ORDER BY id")->fetchAll();
$clients = $pdo->query("SELECT id, name, lat, lng, sector FROM clients WHERE active=1 AND lat IS NOT NULL AND lng IS NOT NULL")->fetchAll();
foreach ($clients as &$c) { $c['camion'] = camion_du_secteur($c['sector']); } unset($c);

$PAGE = 'simulateur'; $TITLE = 'Simulation'; $USE_MAP = true;
require __DIR__ . '/_head.php';
?>
<h1>Simulation d'une run</h1>
<p class="lead">Un camion virtuel fait la tournée de tes clients. Parfait pour tester ou faire une démo sans sortir du bureau.</p>

<?php if (!$drivers): ?>
  <div class="flash err">Crée d'abord un camion dans l'onglet <a class="link" href="<?= SITE_URL ?>/admin/drivers.php">Camions</a>.</div>
<?php elseif (!$clients): ?>
  <div class="flash err">Aucun client géolocalisé. Ajoute ou importe des clients dans l'onglet <a class="link" href="<?= SITE_URL ?>/admin/clients.php">Clients</a>.</div>
<?php else: ?>

<div class="flash err" style="margin-bottom:16px">
  <b>Attention :</b> les courriels partent pour vrai, aux adresses de tes clients
  (<?= count($clients) ?> clients actifs = jusqu'à <?= count($clients) * 2 ?> courriels).
  Utilise des clients de démo avec ton propre courriel.
</div>

<style>.simgrid{display:grid;grid-template-columns:320px 1fr;gap:16px}@media(max-width:820px){.simgrid{grid-template-columns:1fr}#map{height:420px!important}}</style>
<div class="simgrid">
  <div class="card">
    <label style="display:block;font-weight:600;margin-bottom:6px">Camions qui partent en run</label>
    <?php foreach ($drivers as $d): ?>
      <label style="display:flex;align-items:center;gap:8px;margin:6px 0;font-weight:500">
        <input type="checkbox" class="camion-choix" value="<?= (int) $d['id'] ?>" checked style="width:auto">
        <span style="width:12px;height:12px;border-radius:50%;background:<?= e($d['color']) ?>"></span><?= e($d['name']) ?>
      </label>
    <?php endforeach; ?>
    <p class="muted" style="margin:6px 0 0">Chaque camion fait les secteurs qui lui sont confiés (onglet Camions).
      Les clients sans camion sont répartis selon leur position.</p>

    <label style="display:block;font-weight:600;margin:14px 0 6px">Vitesse de la simulation</label>
    <select id="vitesse" style="width:100%;padding:10px;border:1px solid var(--line);border-radius:9px">
      <option value="3">Lente (× 3) : pour expliquer</option>
      <option value="6" selected>Normale (× 6) : pour une démo</option>
      <option value="12">Rapide (× 12) : pour tester</option>
    </select>

    <p class="muted" style="margin:14px 0">Chaque camion part de son garage (à régler dans l'onglet Camions).
      Les camions sans garage partent du point <b id="depart-txt">à environ 3 km des clients</b> : clique sur une route de la carte pour le déplacer.</p>

    <button class="btn" id="go" style="width:100%">▶ Lancer la simulation</button>
    <button class="btn danger" id="stop" style="width:100%;margin-top:8px;display:none">■ Arrêter</button>

    <div class="kpis" style="display:grid;grid-template-columns:1fr 1fr;gap:8px;margin-top:16px">
      <div class="kpi"><div class="k">Avis envoyés</div><div style="font-size:26px;font-weight:800" id="n-app">0</div></div>
      <div class="kpi"><div class="k">Déneigés</div><div style="font-size:26px;font-weight:800" id="n-done">0</div></div>
    </div>
    <p class="muted" style="margin-top:12px">Astuce pour une démo : ouvre le <a class="link" href="<?= SITE_URL ?>/admin/dashboard.php" target="_blank">tableau de bord</a>
      ou le lien de suivi d'un client dans un autre onglet (ou sur ton cell) pendant que la simulation roule.</p>
    <div id="journal" style="margin-top:12px;max-height:220px;overflow:auto;font-size:13px;border-top:1px solid var(--line);padding-top:8px"></div>
  </div>

  <div class="card" style="padding:0;overflow:hidden">
    <div id="map" style="height:560px"></div>
  </div>
</div>

<script src="https://cdnjs.cloudflare.com/ajax/libs/leaflet/1.9.4/leaflet.min.js"></script>
<script>
const BASE = <?= json_encode(SITE_URL) ?>;
const CAMIONS = <?= json_encode(array_map(function ($d) { $g = garage_camion((int)$d['id']);
  return ['id' => (int)$d['id'], 'nom' => $d['name'], 'token' => $d['token'], 'couleur' => $d['color'],
          'garage' => $g ? ['lat' => $g['lat'], 'lng' => $g['lng']] : null]; }, $drivers), JSON_UNESCAPED_UNICODE) ?>;
const CLIENTS = <?= json_encode(array_map(fn($c) => ['name' => $c['name'], 'lat' => (float)$c['lat'], 'lng' => (float)$c['lng'], 'camion' => $c['camion']], $clients), JSON_UNESCAPED_UNICODE) ?>;
const VITESSE_RUN = 18 / 3.6;   // 18 km/h en m/s (vitesse de base d'une run)
const ATTENTE_COUR = <?= max(0, (int) setting('served_dwell_s', '60')) ?>;   // secondes sur place pour qu'une cour soit « faite »
const CLIENT_IDS = <?= json_encode(array_map(fn($c) => (int) $c['id'], $clients)) ?>;
const OSRM = 'https://router.project-osrm.org';

// ---------- Carte ----------
const map = L.map('map');
<?= map_tile_layer_js('map') ?>
const marqueurs = CLIENTS.map(c => L.circleMarker([c.lat, c.lng], {radius: 7, color: '#4C5D71', fillColor: '#fff', fillOpacity: 1, weight: 3})
  .bindTooltip(c.name).addTo(map));
const bornes = L.latLngBounds(CLIENTS.map(c => [c.lat, c.lng]));
const centre = bornes.getCenter();
let depart = L.latLng(centre.lat - 0.020, centre.lng - 0.022);
const mDepart = L.marker(depart).addTo(map).bindTooltip('Départ des camions sans garage');
const garages = CAMIONS.filter(c => c.garage);
garages.forEach(c => { const g = L.latLng(c.garage.lat, c.garage.lng); bornes.extend(g);
  L.marker(g, {icon: L.divIcon({className: '', iconSize: [26, 26], iconAnchor: [13, 13],
    html: '<div style="width:26px;height:26px;border-radius:7px;background:' + c.couleur + ';border:3px solid #fff;box-shadow:0 1px 4px rgba(0,0,0,.4);display:flex;align-items:center;justify-content:center;color:#fff;font:700 13px system-ui">G</div>'})})
    .bindTooltip('Garage · ' + c.nom).addTo(map); });
if (garages.length === CAMIONS.length) mDepart.setOpacity(.35);
map.fitBounds(bornes.extend(depart), {padding: [30, 30]});
const departDe = camion => camion.garage ? L.latLng(camion.garage.lat, camion.garage.lng) : depart;
map.on('click', e => { if (enCours) return; depart = e.latlng; mDepart.setLatLng(depart);
  document.getElementById('depart-txt').textContent = 'choisi sur la carte'; });

// ---------- Outils ----------
const dist = (a, b) => map.distance(a, b);
const pause = ms => new Promise(r => setTimeout(r, ms));
function journal(txt) { const d = document.getElementById('journal'); const p = document.createElement('div');
  p.textContent = new Date().toLocaleTimeString('fr-CA', {hour: '2-digit', minute: '2-digit', second: '2-digit'}) + ' · ' + txt; d.prepend(p); }
async function api(fichier, corps) {
  const r = await fetch(BASE + '/api/' + fichier, {method: 'POST', headers: {'Content-Type': 'application/json'}, body: JSON.stringify(corps)});
  return r.json();
}

// ---------- Répartition des clients entre les camions ----------
function repartir(camions) {
  const groupes = new Map(camions.map(c => [c.id, []]));
  const libres = [];
  CLIENTS.forEach(c => { if (c.camion && groupes.has(c.camion)) groupes.get(c.camion).push(c);
                         else if (!c.camion) libres.push(c); });   // secteur d'un camion non choisi : pas fait
  if (libres.length) {
    // Point de référence de chaque camion : ses clients, sinon des clients libres bien espacés
    const refs = camions.map(cm => { const g = groupes.get(cm.id);
      if (g.length) return L.latLng(g.reduce((s, c) => s + c.lat, 0) / g.length, g.reduce((s, c) => s + c.lng, 0) / g.length);
      return cm.garage ? L.latLng(cm.garage.lat, cm.garage.lng) : null; });
    refs.forEach((r, i) => { if (!r) {
      let meilleur = libres[0], ecart = -1;
      libres.forEach(c => { const p = L.latLng(c.lat, c.lng);
        const d = Math.min(...refs.filter(Boolean).map(x => dist(x, p)), Infinity);
        if (d > ecart) { ecart = d; meilleur = c; } });
      refs[i] = L.latLng(meilleur.lat, meilleur.lng);
    }});
    libres.forEach(c => { const p = L.latLng(c.lat, c.lng); let k = 0, best = Infinity;
      refs.forEach((r, i) => { const d = dist(r, p); if (d < best) { best = d; k = i; } });
      groupes.get(camions[k].id).push(c); });
  }
  return groupes;
}

// ---------- Trajet sur les vraies routes (OSRM, gratuit, basé sur OpenStreetMap) ----------
function trajetDirect(clients, dep) {
  const reste = clients.slice(); const pts = [dep]; let pos = dep;
  while (reste.length) { let k = 0, best = Infinity;
    reste.forEach((c, j) => { const d = dist(pos, L.latLng(c.lat, c.lng)); if (d < best) { best = d; k = j; } });
    const c = reste.splice(k, 1)[0]; pos = L.latLng(c.lat, c.lng); pts.push(pos); }
  return {chemin: pts, arrets: pts.slice(1)};
}
async function trajetRoutes(clients, dep) {
  const pts = [dep, ...clients.map(c => L.latLng(c.lat, c.lng))];
  const enc = a => a.map(p => p.lng.toFixed(6) + ',' + p.lat.toFixed(6)).join(';');
  let ordre = pts;
  if (pts.length > 2) {
    const t = await (await fetch(OSRM + '/trip/v1/driving/' + enc(pts) + '?source=first&roundtrip=true&overview=false')).json();
    if (t.code !== 'Ok') throw new Error(t.code);
    ordre = pts.map((p, i) => ({p, rang: t.waypoints[i].waypoint_index})).sort((a, b) => a.rang - b.rang).map(o => o.p);
    await pause(1100);   // le service gratuit demande max 1 requête par seconde
  }
  const r = await (await fetch(OSRM + '/route/v1/driving/' + enc(ordre) + '?overview=full&geometries=geojson')).json();
  if (r.code !== 'Ok') throw new Error(r.code);
  return {chemin: r.routes[0].geometry.coordinates.map(c => L.latLng(c[1], c[0])),
          arrets: r.waypoints.slice(1).map(w => L.latLng(w.location[1], w.location[0]))};
}
function echantillons(chemin, arrets, pas) {
  const out = [chemin[0]]; let reste = pas;
  const estArret = p => arrets.some(a => dist(a, p) < 3);
  for (let i = 1; i < chemin.length; i++) {
    let a = chemin[i - 1]; const b = chemin[i]; let d = dist(a, b);
    while (d >= reste) { const f = reste / d; a = L.latLng(a.lat + (b.lat - a.lat) * f, a.lng + (b.lng - a.lng) * f);
      out.push(a); d = dist(a, b); reste = pas; }
    reste -= d;
    if (estArret(b)) { out.push(b); reste = pas; }
  }
  out.push(chemin[chemin.length - 1]);
  return out;
}

// ---------- Simulation ----------
let enCours = false, runs = [], nApp = 0, nDone = 0;
const calques = L.layerGroup().addTo(map);

function compteurs() { document.getElementById('n-app').textContent = nApp; document.getElementById('n-done').textContent = nDone; }

async function ping(run, p) {
  const d = await api('ping.php', {t: run.camion.token, tour_id: run.tourId, lat: p.lat, lng: p.lng, acc: 5, sim_ts: run.horloge});
  if (d && d.ok && d.sent) {
    if (d.sent.approach) { nApp += d.sent.approach; journal(run.camion.nom + ' : ' + d.sent.approach + ' avis « le camion arrive »'); }
    if (d.sent.done) { nDone += d.sent.done; journal(run.camion.nom + ' : ' + d.sent.done + ' adresse(s) déneigée(s)'); }
    compteurs();
  } else if (d && d.error) { journal(run.camion.nom + ' : erreur ' + d.error); }
  // Une cour se remplit de couleur seulement quand le serveur la confirme « faite »
  ((d && d.sent && d.sent.done_ids) || []).forEach(id => { const i = CLIENT_IDS.indexOf(id);
    if (i >= 0) marqueurs[i].setStyle({color: run.camion.couleur, fillColor: run.camion.couleur}); });
}

async function rouler(run) {
  const tic = 2000 * run.facteur;   // temps simulé entre deux positions (ms)
  for (const pos of run.positions) {
    if (!enCours) break;
    run.marqueur.setLatLng(pos); run.trace.addLatLng(pos);
    run.horloge += tic;
    await ping(run, pos);
    await pause(2000);
    // Arrêt à une cour : le camion reste sur place le temps de la déneiger
    if (ATTENTE_COUR > 0 && run.arrets.some(a => dist(a, pos) < 3)) {
      const n = Math.ceil(ATTENTE_COUR * 1000 / tic);
      for (let k = 0; k < n && enCours; k++) { run.horloge += tic; await ping(run, pos); await pause(2000); }
    }
  }
  if (enCours) journal(run.camion.nom + ' : run terminée');
}

async function lancer() {
  const choisis = [...document.querySelectorAll('.camion-choix:checked')].map(x => CAMIONS.find(c => c.id === +x.value));
  if (!choisis.length) { journal('Choisis au moins un camion'); return; }
  const facteur = +document.getElementById('vitesse').value;
  enCours = true; nApp = nDone = 0; compteurs(); runs = []; calques.clearLayers();
  document.getElementById('go').style.display = 'none'; document.getElementById('stop').style.display = 'block';
  marqueurs.forEach(m => m.setStyle({color: '#4C5D71', fillColor: '#fff'}));

  const groupes = repartir(choisis);
  for (const camion of choisis) {
    const clients = groupes.get(camion.id);
    if (!clients.length) { journal(camion.nom + ' : aucun client à faire'); continue; }
    CLIENTS.forEach((c, i) => { if (clients.includes(c)) marqueurs[i].setStyle({color: camion.couleur}); });
    journal(camion.nom + ' : calcul de l\'itinéraire (' + clients.length + ' clients)…');
    let t;
    const dep = departDe(camion);
    try { t = await trajetRoutes(clients, dep); await pause(1100); }
    catch (e) { t = trajetDirect(clients, dep); journal(camion.nom + ' : service de routes indisponible, trajet en ligne droite'); }
    const km = t.chemin.reduce((s, p, i, a) => i ? s + dist(a[i - 1], p) : 0, 0) / 1000;
    const d = await api('tour_start.php', {t: camion.token});
    if (!d.ok) { journal(camion.nom + ' : impossible de démarrer (' + (d.error || 'erreur') + ')'); continue; }
    L.polyline(t.chemin, {color: camion.couleur, weight: 3, opacity: .45, dashArray: '4 8'}).addTo(calques);
    runs.push({camion, tourId: d.tour_id, facteur, horloge: Date.now(), arrets: t.arrets,
      positions: echantillons(t.chemin, t.arrets, VITESSE_RUN * facteur * 2),
      marqueur: L.circleMarker(dep, {radius: 10, color: '#fff', weight: 3, fillColor: camion.couleur, fillOpacity: 1}).bindTooltip(camion.nom).addTo(calques),
      trace: L.polyline([dep], {color: camion.couleur, weight: 5}).addTo(calques)});
    journal(camion.nom + ' : run démarrée, ' + km.toFixed(1) + ' km');
    if (!enCours) break;
  }
  await Promise.all(runs.map(rouler));
  await arreter(enCours ? 'Toutes les runs sont terminées' : 'Simulation arrêtée');
}

async function arreter(msg) {
  if (!runs.length && !enCours) return;
  enCours = false;
  const aFermer = runs; runs = [];
  await Promise.all(aFermer.map(r => api('tour_end.php', {t: r.camion.token, tour_id: r.tourId})));
  if (aFermer.length) journal(msg || 'Simulation arrêtée');
  document.getElementById('go').style.display = 'block'; document.getElementById('stop').style.display = 'none';
}

document.getElementById('go').addEventListener('click', lancer);
document.getElementById('stop').addEventListener('click', () => arreter());
window.addEventListener('beforeunload', () => runs.forEach(r =>
  navigator.sendBeacon(BASE + '/api/tour_end.php', JSON.stringify({t: r.camion.token, tour_id: r.tourId}))));
</script>
<?php endif; ?>
</div></body></html>
