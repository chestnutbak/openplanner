CREATE TABLE service_templates (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    org_id BIGINT UNSIGNED NOT NULL,
    name VARCHAR(200) NOT NULL,
    notes VARCHAR(2000) NOT NULL DEFAULT '',
    owner_id BIGINT UNSIGNED NULL,
    created_at DATETIME NOT NULL,
    updated_at DATETIME NOT NULL,
    PRIMARY KEY (id),
    KEY service_templates_org_idx (org_id, name),
    CONSTRAINT service_templates_org_fk FOREIGN KEY (org_id) REFERENCES organizations (id) ON DELETE CASCADE,
    CONSTRAINT service_templates_owner_fk FOREIGN KEY (owner_id) REFERENCES users (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE service_template_items (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    template_id BIGINT UNSIGNED NOT NULL,
    item_type VARCHAR(20) NOT NULL,
    position INT UNSIGNED NOT NULL DEFAULT 0,
    title VARCHAR(200) NOT NULL DEFAULT '',
    notes VARCHAR(2000) NOT NULL DEFAULT '',
    duration_seconds INT UNSIGNED NULL,
    responsible VARCHAR(200) NOT NULL DEFAULT '',
    song_id BIGINT UNSIGNED NULL,
    song_key VARCHAR(4) NOT NULL DEFAULT '',
    PRIMARY KEY (id),
    KEY service_template_items_order_idx (template_id, position),
    CONSTRAINT service_template_items_template_fk FOREIGN KEY (template_id) REFERENCES service_templates (id) ON DELETE CASCADE,
    CONSTRAINT service_template_items_song_fk FOREIGN KEY (song_id) REFERENCES songs (id) ON DELETE SET NULL,
    CONSTRAINT service_template_items_type_chk CHECK (item_type IN ('song', 'sermon', 'announcement', 'prayer', 'other'))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
