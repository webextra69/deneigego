# 🚜 Déneige Go

**Système de suivi de déneigement en temps réel** pour les entreprises de déneigement : carte en direct des camions et alerte automatique aux clients environ 10 minutes avant le passage.

Conçu, développé et déployé seule, avec l'aide d'agents IA (Claude Code). Une instance par client, sur son propre sous-domaine.

## Le problème

Les clients d'un déneigeur ne savent jamais quand le camion va passer. Ils appellent, ils attendent, ils déplacent leur voiture au mauvais moment. Déneige Go les prévient au bon moment, sans application à installer.

## Comment ça marche

- **Le déneigeur** ouvre un lien secret sur son cellulaire et appuie sur « Démarrer ma tournée ». Sa position est partagée par le GPS du navigateur.
- **Le moteur d'alerte** calcule à chaque position reçue le temps d'arrivée estimé vers chaque client (distance Haversine, facteur routier, vitesse moyenne) et envoie un courriel **une seule fois par client et par tournée** quand le camion approche.
- **Le client** reçoit un lien vers une carte en direct, puis une confirmation « secteur déneigé » après le passage. Il peut se désabonner en un clic.
- **L'administrateur** voit les camions en direct sur un tableau de bord, gère les clients (ajout ou import CSV avec géocodage automatique), les camions, les réglages et les rapports (impression et export).

## Points techniques intéressants

- **Simulateur de tournée** : un camion virtuel parcourt les adresses des clients en utilisant exactement les mêmes API que l'écran du chauffeur. On peut tester les alertes, la carte et les rapports sans sortir dans la neige.
- **Calcul d'ETA** maison : Haversine, facteur routier et seuils ajustables depuis l'interface.
- **Géocodage** des adresses avec Nominatim (OpenStreetMap), en respectant la limite de requêtes.
- **Tâches planifiées** : fermeture automatique des tournées oubliées et **sauvegarde quotidienne** de la base (fichier `.sql.gz` hors du dossier public, rotation sur 30 jours).
- **Sécurité** : configuration hors du dossier web (une par sous-domaine), dossiers `lib/` et `cron/` protégés par `.htaccess`, liens de chauffeur à jeton secret, mots de passe hachés, requêtes préparées PDO.
- **Coût récurrent nul** : PHP + MySQL sur hébergement mutualisé, cartes Leaflet + OpenStreetMap.

## Technologies

PHP 8, MySQL / MariaDB (PDO), JavaScript (API de géolocalisation du navigateur), Leaflet, OpenStreetMap / Nominatim, cron, DirectAdmin.

## Structure

```
lib/      Noyau : base de données, géo et ETA, courriel, moteur d'alerte, rapports
driver/   Page du déneigeur (partage GPS)
track/    Carte publique de suivi pour le client + désabonnement
admin/    Tableau de bord, clients, camions, réglages, rapports, simulateur
api/      Points d'entrée : début et fin de tournée, positions, marquage « déneigé »
cron/     Alertes et sauvegardes planifiées
```

## Installation

Voir [INSTALLATION.md](INSTALLATION.md). En bref : copier `config.sample.php` vers `config.php` (hors du dossier web), importer `schema.sql`, lancer `installer.php`, puis le supprimer.

## Prochaines étapes

Notifications par SMS, gestion multi-entreprises, branchement d'un traceur GPS physique.

## Auteure

**Maryse Lauzon** — développeuse web, plus de 1000 sites réalisés · WebExtra
