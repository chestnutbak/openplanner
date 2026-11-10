CREATE TABLE app_sessions (
    id CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    data MEDIUMBLOB NOT NULL,
    expires_at BIGINT UNSIGNED NOT NULL,
    PRIMARY KEY (id),
    KEY app_sessions_expiry_idx (expires_at)
) ENGINE=InnoDB;
