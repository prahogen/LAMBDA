-- LAMBDA – databázové schéma (MySQL 8, InnoDB, utf8mb4)
-- Import: phpMyAdmin → Import → vyberte tento soubor.
-- Používá IF NOT EXISTS, takže opakovaný import neodstraní existující data.

SET NAMES utf8mb4;

-- Lokality (unikátní souřadnice brání duplicitám z geocodingu).
CREATE TABLE IF NOT EXISTS locations (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT,
    name VARCHAR(120) NOT NULL,
    country VARCHAR(120) DEFAULT NULL,
    country_code CHAR(2) DEFAULT NULL,
    admin1 VARCHAR(120) DEFAULT NULL,
    latitude DECIMAL(9,6) NOT NULL,
    longitude DECIMAL(9,6) NOT NULL,
    timezone VARCHAR(64) DEFAULT NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_locations_coords (latitude, longitude),
    KEY idx_locations_name (name)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Oblíbené lokality – anonymní cookie token, žádné uživatelské účty.
CREATE TABLE IF NOT EXISTS favorites (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT,
    location_id INT UNSIGNED NOT NULL,
    user_token CHAR(64) NOT NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_favorites_location_token (location_id, user_token),
    KEY idx_favorites_token (user_token),
    CONSTRAINT fk_favorites_location FOREIGN KEY (location_id)
        REFERENCES locations (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Běhy předpovědí – surová odpověď API se ukládá pro pozdější porovnání.
CREATE TABLE IF NOT EXISTS forecast_runs (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT,
    location_id INT UNSIGNED NOT NULL,
    source ENUM('open-meteo','met-no') NOT NULL,
    fetched_at DATETIME NOT NULL,
    raw LONGTEXT,
    PRIMARY KEY (id),
    KEY idx_runs_location_fetched (location_id, fetched_at),
    CONSTRAINT fk_runs_location FOREIGN KEY (location_id)
        REFERENCES locations (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Jednotlivé časové body předpovědi.
-- location_id je záměrně denormalizovaný kvůli rychlému indexu (location_id, target_time).
CREATE TABLE IF NOT EXISTS forecast_points (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT,
    run_id INT UNSIGNED NOT NULL,
    location_id INT UNSIGNED NOT NULL,
    target_time DATETIME NOT NULL,
    temperature DECIMAL(5,2) DEFAULT NULL,
    apparent_temperature DECIMAL(5,2) DEFAULT NULL,
    precipitation DECIMAL(6,2) DEFAULT NULL,
    precipitation_probability TINYINT UNSIGNED DEFAULT NULL,
    wind_speed DECIMAL(6,2) DEFAULT NULL,
    wind_direction SMALLINT UNSIGNED DEFAULT NULL,
    weather_code SMALLINT UNSIGNED DEFAULT NULL,
    PRIMARY KEY (id),
    UNIQUE KEY uq_points_run_time (run_id, target_time),
    KEY idx_points_run (run_id),
    KEY idx_points_location_time (location_id, target_time),
    CONSTRAINT fk_points_run FOREIGN KEY (run_id)
        REFERENCES forecast_runs (id) ON DELETE CASCADE,
    CONSTRAINT fk_points_location FOREIGN KEY (location_id)
        REFERENCES locations (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Pozorování skutečného počasí pro historii a porovnání s předpovědí.
CREATE TABLE IF NOT EXISTS observations (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT,
    location_id INT UNSIGNED NOT NULL,
    measured_at DATETIME NOT NULL,
    temperature DECIMAL(5,2) DEFAULT NULL,
    precipitation DECIMAL(6,2) DEFAULT NULL,
    wind_speed DECIMAL(6,2) DEFAULT NULL,
    source VARCHAR(32) NOT NULL DEFAULT 'open-meteo',
    PRIMARY KEY (id),
    KEY idx_observations_location_time (location_id, measured_at),
    CONSTRAINT fk_observations_location FOREIGN KEY (location_id)
        REFERENCES locations (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Meteorologické výstrahy z externích feedů, deduplikace podle hash.
CREATE TABLE IF NOT EXISTS alerts (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT,
    source VARCHAR(32) NOT NULL,
    external_id VARCHAR(191) NOT NULL,
    area VARCHAR(191) DEFAULT NULL,
    severity VARCHAR(32) DEFAULT NULL,
    title VARCHAR(255) DEFAULT NULL,
    description TEXT,
    valid_from DATETIME DEFAULT NULL,
    valid_to DATETIME DEFAULT NULL,
    url VARCHAR(512) DEFAULT NULL,
    hash CHAR(64) NOT NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_alerts_hash (hash),
    UNIQUE KEY uq_alerts_source_external (source, external_id),
    KEY idx_alerts_validity (valid_from, valid_to)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Serverová cache API odpovědí (10 min pro předpověď, 24 h pro geocoding).
CREATE TABLE IF NOT EXISTS api_cache (
    cache_key VARCHAR(191) NOT NULL,
    payload LONGTEXT NOT NULL,
    expires_at DATETIME NOT NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (cache_key),
    KEY idx_cache_expires (expires_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
