-- Déneige Go — schéma de base de données MySQL / MariaDB
-- Encodage UTF-8 complet (emoji, accents)
SET NAMES utf8mb4;

CREATE TABLE IF NOT EXISTS admins (
  id            INT AUTO_INCREMENT PRIMARY KEY,
  username      VARCHAR(60)  NOT NULL UNIQUE,
  password_hash VARCHAR(255) NOT NULL,
  created_at    DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Un "driver" = un camion / déneigeur avec un jeton secret pour sa page
CREATE TABLE IF NOT EXISTS drivers (
  id         INT AUTO_INCREMENT PRIMARY KEY,
  name       VARCHAR(80)  NOT NULL,
  token      VARCHAR(64)  NOT NULL UNIQUE,
  color      VARCHAR(9)   NOT NULL DEFAULT '#1F6FBE',
  active     TINYINT(1)   NOT NULL DEFAULT 1,
  created_at DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS clients (
  id         INT AUTO_INCREMENT PRIMARY KEY,
  name       VARCHAR(120) NOT NULL,
  email      VARCHAR(160) NOT NULL,
  address    VARCHAR(255) NOT NULL,
  lat        DECIMAL(10,7) NULL,
  lng        DECIMAL(10,7) NULL,
  sector     VARCHAR(80)  NULL,
  token      VARCHAR(64)  NOT NULL UNIQUE,
  active     TINYINT(1)   NOT NULL DEFAULT 1,
  created_at DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  INDEX idx_sector (sector),
  INDEX idx_active (active)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Une "tournée" = une sortie de déneigement (une tempête)
CREATE TABLE IF NOT EXISTS tours (
  id         INT AUTO_INCREMENT PRIMARY KEY,
  driver_id  INT NOT NULL,
  status     ENUM('active','ended') NOT NULL DEFAULT 'active',
  started_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  ended_at   DATETIME NULL,
  INDEX idx_driver_status (driver_id, status),
  CONSTRAINT fk_tour_driver FOREIGN KEY (driver_id) REFERENCES drivers(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Positions GPS reçues du camion
CREATE TABLE IF NOT EXISTS positions (
  id          BIGINT AUTO_INCREMENT PRIMARY KEY,
  driver_id   INT NOT NULL,
  tour_id     INT NOT NULL,
  lat         DECIMAL(10,7) NOT NULL,
  lng         DECIMAL(10,7) NOT NULL,
  accuracy    FLOAT NULL,
  recorded_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  INDEX idx_driver_time (driver_id, recorded_at),
  INDEX idx_tour (tour_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Notifications envoyées (une par client par tournée pour chaque type)
CREATE TABLE IF NOT EXISTS notifications (
  id         BIGINT AUTO_INCREMENT PRIMARY KEY,
  tour_id    INT NOT NULL,
  client_id  INT NOT NULL,
  driver_id  INT NOT NULL,
  type       ENUM('approach','done') NOT NULL,
  eta_min    INT NULL,
  sent_at    DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  UNIQUE KEY uniq_notif (tour_id, client_id, type),
  INDEX idx_client (client_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Courriels « déneigé » qui attendent que le camion quitte la cour
CREATE TABLE IF NOT EXISTS courriels_en_attente (
  tour_id INT NOT NULL, client_id INT NOT NULL,
  cree_le DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (tour_id, client_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Cours remises à « pas faite » par le chauffeur pendant une run
CREATE TABLE IF NOT EXISTS cours_annulees (
  tour_id INT NOT NULL, client_id INT NOT NULL,
  PRIMARY KEY (tour_id, client_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Réglages modifiables (clé/valeur)
CREATE TABLE IF NOT EXISTS settings (
  k VARCHAR(60) PRIMARY KEY,
  v VARCHAR(255) NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

INSERT INTO settings (k, v) VALUES
  ('alert_threshold_min', '10'),
  ('avg_speed_kmh',       '18'),
  ('road_factor',         '1.35'),
  ('served_radius_m',     '80'),
  ('served_dwell_s',      '60'),
  ('max_alert_km',        '8'),
  ('send_done_email',     '1')
ON DUPLICATE KEY UPDATE v = v;
