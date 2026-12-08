CREATE TABLE release_update_state (
    id TINYINT UNSIGNED NOT NULL,
    checked_at DATETIME NULL,
    available_tag VARCHAR(80) NOT NULL DEFAULT '',
    last_error VARCHAR(80) NOT NULL DEFAULT '',
    PRIMARY KEY (id)
) ENGINE=InnoDB;

INSERT INTO release_update_state (id) VALUES (1);

CREATE TABLE release_update_notices (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    user_id BIGINT UNSIGNED NOT NULL,
    tag VARCHAR(80) NOT NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    pushed_at DATETIME NULL,
    attempted_at DATETIME NULL,
    seen_at DATETIME NULL,
    PRIMARY KEY (id),
    UNIQUE KEY release_notice_user_tag (user_id, tag),
    CONSTRAINT release_notice_user_fk FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE CASCADE
) ENGINE=InnoDB;
