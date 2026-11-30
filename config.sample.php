<?php
/**
 * Déneige Go — Configuration
 * -------------------------------------------------------------
 * 1. Copie ce fichier sous le nom  config.php
 * 2. Remplis tes informations de base de données (les 3 premières lignes)
 * 3. NE mets JAMAIS config.php dans un dépôt public
 *
 * Un fichier config.php par sous-domaine (ex. cote.deneigego.ca).
 */

// ---- Base de données (créée dans DirectAdmin > MySQL Management) ----
const DB_HOST = 'localhost';
const DB_NAME = 'deneige_nomclient';   // nom exact de ta base (à remplir)
const DB_USER = 'deneige_nomclient';        // utilisateur MySQL (à remplir)
const DB_PASS = 'MOT_DE_PASSE_ICI';       // mot de passe MySQL (à remplir)

// ---- Adresse publique du site (sans / à la fin) ----
// Doit être en HTTPS pour que le GPS du navigateur fonctionne.
const SITE_URL = 'https://nomclient.deneigego.ca';

// ---- Courriel ----
// Par défaut on utilise la fonction mail() du serveur (simple, aucune config).
// Sur ton serveur DirectAdmin, avec SPF/DKIM en place, c'est fiable.
// Crée ces adresses dans DirectAdmin > E-mail Accounts (ou ajuste-les).
const MAIL_FROM      = 'noreply@deneigego.ca';
const MAIL_FROM_NAME = 'Déneige Go';
const MAIL_REPLY_TO  = 'web@webextra.ca';

// ---- Géocodage (Nominatim / OpenStreetMap) ----
// Nominatim demande un courriel de contact valide dans les requêtes.
const NOMINATIM_EMAIL = 'web@webextra.ca';
// Pays par défaut ajouté aux adresses pour améliorer le géocodage
const GEO_COUNTRY = 'Canada';

// ---- Fuseau horaire ----
date_default_timezone_set('America/Toronto');
