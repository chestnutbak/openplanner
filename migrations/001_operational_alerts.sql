CREATE TABLE operational_alerts (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    source VARCHAR(80) NOT NULL,
    code VARCHAR(80) NOT NULL,
    reference_id BIGINT UNSIGNED NULL,
    occurrences INT UNSIGNED NOT NULL DEFAULT 1,
    first_seen TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    last_seen TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    acknowledged_at TIMESTAMP NULL DEFAULT NULL,
    UNIQUE KEY alert_kind (source, code),
    KEY alert_recent (last_seen)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
