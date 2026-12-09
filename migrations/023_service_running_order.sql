ALTER TABLE services
    ADD COLUMN plan_revision INT UNSIGNED NOT NULL DEFAULT 1 AFTER updated_at;

CREATE TABLE service_items (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    service_id BIGINT UNSIGNED NOT NULL,
    item_type VARCHAR(20) NOT NULL,
    position INT UNSIGNED NOT NULL DEFAULT 0,
    title VARCHAR(200) NOT NULL DEFAULT '',
    notes VARCHAR(2000) NOT NULL DEFAULT '',
    duration_seconds INT UNSIGNED NULL,
    responsible VARCHAR(200) NOT NULL DEFAULT '',
    song_id BIGINT UNSIGNED NULL,
    song_key VARCHAR(4) NOT NULL DEFAULT '',
    PRIMARY KEY (id),
    KEY service_items_order_idx (service_id, position),
    CONSTRAINT service_items_service_fk FOREIGN KEY (service_id) REFERENCES services (id) ON DELETE CASCADE,
    CONSTRAINT service_items_song_fk FOREIGN KEY (song_id) REFERENCES songs (id) ON DELETE SET NULL,
    CONSTRAINT service_items_type_chk CHECK (item_type IN ('song', 'sermon', 'announcement', 'prayer', 'other'))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT INTO service_items (service_id, item_type, position, title, notes, duration_seconds, responsible, song_id, song_key)
SELECT ss.service_id, 'song', ss.position, g.title, '', NULL, '', ss.song_id, ss.song_key
FROM service_songs ss
JOIN songs g ON g.id = ss.song_id
ORDER BY ss.service_id, ss.position, ss.id;
