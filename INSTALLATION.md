# 🚜 Déneige Go — Prototype (Phase 1)

Système de suivi de déneigement en PHP : carte en direct + alerte courriel « ~10 min avant ».
Conçu pour tourner sur ton serveur **DirectAdmin** (PHP 8 + MySQL/MariaDB), sans aucun coût
récurrent.

---

## Ce que fait ce prototype

- **Déneigeur** : ouvre un lien sur son cellulaire, appuie sur « Démarrer ma tournée ».
  Sa position se partage automatiquement (GPS du navigateur, aucune app à installer).
- **Client** : reçoit un courriel automatique quand le camion est à ~10 minutes de son secteur,
  avec un lien vers une carte en direct. Reçoit une confirmation « secteur déneigé » après le passage.
- **Toi (admin)** : tableau de bord avec la carte des camions en direct, l'état des secteurs,
  la gestion des clients (ajout + import CSV) et des camions.

---

## Installation sur DirectAdmin (≈ 15 minutes)

### 1. Créer la base de données
Dans DirectAdmin → **MySQL Management** → *Create new Database* :
- note le **nom de la base**, l'**utilisateur** et le **mot de passe**.

### 2. Créer un sous-domaine en HTTPS
Le partage GPS du navigateur **exige le HTTPS**.
- DirectAdmin → **Domain Setup** ou **Subdomain Management** : crée par ex. `nomclient.deneigego.ca`.
- DirectAdmin → **SSL Certificates** : active un certificat **Let's Encrypt** (gratuit) et coche
  « Force SSL/HTTPS redirect ».

### 3. Téléverser les fichiers
- Mets tout le contenu de l'appli (les fichiers, pas le dossier lui-même) dans le
  dossier racine du sous-domaine, en général
  `domains/nomclient.deneigego.ca/public_html/` (via le **File Manager** de DirectAdmin ou en FTP).
- Le lien `https://nomclient.deneigego.ca/` doit donc afficher directement l'application.

### 4. Configurer
- Copie `config.sample.php` en **`config.php`**.
- Ouvre `config.php` et remplis : la base de données, `SITE_URL` (l'adresse HTTPS exacte),
  les courriels d'envoi, et ton courriel de contact pour le géocodage.

### 5. Lancer l'installation
- Va sur `https://nomclient.deneigego.ca/installer.php`.
- Choisis ton **nom d'utilisateur et mot de passe admin** + le nom du premier camion.
- ⚠️ **Supprime ensuite le fichier `installer.php`** de ton serveur.

### 6. C'est prêt !
- **Admin** : `https://nomclient.deneigego.ca/admin/login.php`
- Ajoute tes clients (onglet **Clients**) — un par un ou par import CSV.
- Copie le **lien du camion** (onglet **Camions**) et envoie-le au déneigeur.

---

## (Optionnel) Tâche planifiée
Pour fermer automatiquement une tournée oubliée (déneigeur qui n'a pas appuyé sur « Arrêter ») :
DirectAdmin → **Cron Jobs**, toutes les 15 minutes :

```
php /home/deneige/domains/nomclient.deneigego.ca/public_html/cron/check_alerts.php
```
(Le chemin exact du sous-domaine est affiché dans DirectAdmin → **File Manager**. Remplace `USER`
par ton nom de compte.)

---

## Réglages (onglet Réglages)
- **Seuil d'alerte** : 10 min par défaut.
- **Vitesse moyenne du camion** : 18 km/h (baisse-la si les alertes arrivent trop tôt).
- **Facteur route**, **rayon « déneigé »**, **distance max d'alerte** : ajustables selon le terrain.

## Livraison des courriels
Par défaut, l'envoi utilise la fonction `mail()` de ton serveur. Pour un maximum de fiabilité
(éviter les indésirables), assure-toi que ton domaine a des enregistrements **SPF, DKIM et DMARC**
bien configurés (DirectAdmin → **DNS Management**). Si besoin, on pourra brancher un envoi SMTP
authentifié (PHPMailer) sans toucher au reste de l'application.

---

## Structure du code
```
config.sample.php     Modèle de configuration (à copier en config.php)
schema.sql            Tables MySQL
installer.php           Assistant d'installation (à supprimer après usage)
index.php             Redirige vers l'admin
lib/                  Noyau : base de données, géo/ETA, courriel, moteur d'alerte
driver/               Page du déneigeur (partage GPS)
track/                Carte publique de suivi pour le client
admin/                Connexion, tableau de bord, clients, camions, réglages
api/                  Points d'entrée : positions et alertes
cron/                 Entretien optionnel
```

## Notes techniques
- **PHP 8.0+**, **MySQL/MariaDB**, PDO.
- Cartes : **Leaflet + OpenStreetMap** (gratuit).
- Géocodage des adresses : **Nominatim** (OpenStreetMap, gratuit ; ~1 requête/seconde).
- Aucune dépendance à installer, aucun Composer : on téléverse et ça marche.

---
*Prototype Phase 1. Prochaines étapes possibles : notifications par SMS, gestion multi-entreprises,
branchement d'un traceur GPS physique.*
