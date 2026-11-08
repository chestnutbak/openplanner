ALTER TABLE teams
    ADD COLUMN leader_position_id BIGINT UNSIGNED NULL,
    ADD COLUMN allow_leader_double_booking TINYINT UNSIGNED NOT NULL DEFAULT 0,
    ADD CONSTRAINT teams_leader_position_fk FOREIGN KEY (leader_position_id) REFERENCES positions(id) ON DELETE SET NULL;
