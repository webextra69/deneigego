<?php
// Déneige Go — Tableau de bord admin.
require __DIR__ . '/../lib/core.php';
require_admin();
fermer_runs_oubliees();

$pdo = db();
$nbClients = (int) $pdo->query("SELECT COUNT(*) FROM clients WHERE active=1")->fetchColumn();
$nbTours   = (int) $pdo->query("SELECT COUNT(*) FROM tours WHERE status='active'")->fetchColumn();
$nbApproach= (int) $pdo->query("SELECT COUNT(*) FROM notifications WHERE type='approach' AND DATE(sent_at)=CURDATE()")->fetchColumn();
$nbDone    = (int) $pdo->query("SELECT COUNT(*) FROM notifications WHERE type='done' AND DATE(sent_at)=CURDATE()")->fetchColumn();

// Clients géocodés + statut du jour
$clients = $pdo->query(
  "SELECT c.id, c.name, c.lat, c.lng, c.sector,
     (SELECT type FROM notifications n JOIN tours t ON t.id=n.tour_id
        WHERE n.client_id=c.id AND t.status='active'
        ORDER BY FIELD(n.type,'done','approach') LIMIT 1) AS st
   FROM clients c WHERE c.active=1 AND c.lat IS NOT NULL"
)->fetchAll();

// Résumé par secteur
$sectors = [];
foreach ($clients as $c) {
    $s = $c['sector'] ?: '(Sans secteur)';
    $sectors[$s] ??= ['total'=>0,'served'=>0,'notified'=>0];
    $sectors[$s]['total']++;
    if ($c['st']==='done') $sectors[$s]['served']++;
    elseif ($c['st']==='approach') $sectors[$s]['notified']++;
}
ksort($sectors);

$PAGE='dashboard'; $TITLE='Tableau de bord'; $USE_MAP=true;
require __DIR__ . '/_head.php';
?>
<h1>Tableau de bord</h1>
<p class="lead">Suivi en direct des camions et de l'avancement de la tournée.</p>

<div class="kpis">
  <div class="kpi"><div class="k">Clients actifs</div><div class="v"><?= $nbClients ?></div></div>
  <div class="kpi"><div class="k">Camions en tournée</div><div class="v"><?= $nbTours ?></div></div>
  <div class="kpi"><div class="k">Prévenus aujourd'hui</div><div class="v"><?= $nbApproach ?></div></div>
  <div class="kpi"><div class="k">Déneigés aujourd'hui</div><div class="v"><?= $nbDone ?></div></div>
</div>

<div style="display:grid;grid-template-columns:1.6fr 1fr;gap:16px" class="dashgrid">
  <div class="card" style="padding:0;overflow:hidden">
    <div id="map" style="height:460px"></div>
  </div>
  <div class="card">
    <h3 style="margin:0 0 12px">Secteurs</h3>
    <?php if (!$sectors): ?>
      <p class="muted">Aucun client géocodé. Ajoute des clients dans l'onglet « Clients ».</p>
    <?php else: foreach ($sectors as $name => $s): ?>
      <div style="display:flex;align-items:center;gap:10px;padding:9px 0;border-bottom:1px solid #EEF3FA">
        <div>
          <div style="font-weight:600"><?= e($name) ?></div>
          <div class="muted"><?= $s['total'] ?> client<?= $s['total']>1?'s':'' ?></div>
        </div>
        <div style="margin-left:auto">
          <?php if ($s['served']===$s['total']): ?><span class="tag t-done">Déneigé</span>
          <?php elseif ($s['notified']>0 || $s['served']>0): ?><span class="tag t-near">En cours</span>
          <?php else: ?><span class="tag t-wait">À faire</span><?php endif; ?>
        </div>
      </div>
    <?php endforeach; endif; ?>
  </div>
</div>

<style>@media(max-width:820px){.dashgrid{grid-template-columns:1fr!important}}</style>

<script src="https://cdnjs.cloudflare.com/ajax/libs/leaflet/1.9.4/leaflet.min.js"></script>
<script>
const BASE = <?= json_encode(SITE_URL) ?>;
const CLIENTS = <?= json_encode(array_map(fn($c)=>[
  'name'=>$c['name'],'lat'=>(float)$c['lat'],'lng'=>(float)$c['lng'],'st'=>$c['st']
], $clients), JSON_UNESCAPED_UNICODE) ?>;

const map = L.map('map');
<?= map_tile_layer_js('map') ?>

const colorFor = st => st==='done' ? '#2A8F60' : (st==='approach' ? '#DD6A24' : '#8CA0B8');
const pts = [];
CLIENTS.forEach(c=>{
  L.circleMarker([c.lat,c.lng],{radius:7,color:'#fff',weight:2,fillColor:colorFor(c.st),fillOpacity:1})
    .addTo(map).bindPopup(c.name);
  pts.push([c.lat,c.lng]);
});
if (pts.length) map.fitBounds(L.latLngBounds(pts).pad(0.25)); else map.setView([45.57,-71.99],12);

function truckIcon(color){
  return L.divIcon({className:'',iconSize:[30,30],iconAnchor:[15,15],
    html:`<div style="width:30px;height:30px;border-radius:50%;background:${color};display:flex;
      align-items:center;justify-content:center;color:#fff;border:2px solid #fff;
      box-shadow:0 2px 8px rgba(0,0,0,.4)">🚜</div>`});
}
let trucks=[];
async function refreshTrucks(){
  try{
    const r = await fetch(BASE+'/api/positions.php');
    const d = await r.json();
    if(!d.ok) return;
    trucks.forEach(m=>map.removeLayer(m)); trucks=[];
    d.trucks.forEach(t=>{
      trucks.push(L.marker([t.lat,t.lng],{icon:truckIcon(t.color||'#1F6FBE')})
        .addTo(map).bindPopup('<b>'+t.name+'</b><br>'+new Date(t.at.replace(' ','T')).toLocaleTimeString('fr-CA')));
    });
  }catch(e){}
}
refreshTrucks();
setInterval(refreshTrucks, 8000);
</script>
</div></body></html>
