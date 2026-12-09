ALTER TABLE service_items
    ADD COLUMN bpm SMALLINT UNSIGNED NULL AFTER duration_seconds,
    ADD COLUMN beats_per_bar TINYINT UNSIGNED NULL AFTER bpm;

ALTER TABLE service_template_items
    ADD COLUMN bpm SMALLINT UNSIGNED NULL AFTER duration_seconds,
    ADD COLUMN beats_per_bar TINYINT UNSIGNED NULL AFTER bpm;
