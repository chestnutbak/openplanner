CREATE TABLE position_pair_groups (
    team_id BIGINT UNSIGNED NOT NULL,
    first_a BIGINT UNSIGNED NOT NULL,
    first_b BIGINT UNSIGNED NOT NULL,
    second_a BIGINT UNSIGNED NOT NULL,
    second_b BIGINT UNSIGNED NOT NULL,
    PRIMARY KEY (team_id),
    CONSTRAINT pair_groups_team_fk FOREIGN KEY (team_id) REFERENCES teams (id) ON DELETE CASCADE,
    CONSTRAINT pair_groups_first_a_fk FOREIGN KEY (first_a) REFERENCES positions (id) ON DELETE CASCADE,
    CONSTRAINT pair_groups_first_b_fk FOREIGN KEY (first_b) REFERENCES positions (id) ON DELETE CASCADE,
    CONSTRAINT pair_groups_second_a_fk FOREIGN KEY (second_a) REFERENCES positions (id) ON DELETE CASCADE,
    CONSTRAINT pair_groups_second_b_fk FOREIGN KEY (second_b) REFERENCES positions (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
