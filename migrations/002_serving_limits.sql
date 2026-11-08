CREATE TABLE person_serving_limits (
    person_id BIGINT UNSIGNED NOT NULL,
    monthly_limit INT UNSIGNED NOT NULL,
    PRIMARY KEY (person_id),
    CONSTRAINT serving_limits_person_fk FOREIGN KEY (person_id) REFERENCES people (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE person_team_serving_limits (
    person_id BIGINT UNSIGNED NOT NULL,
    team_id BIGINT UNSIGNED NOT NULL,
    monthly_limit INT UNSIGNED NOT NULL,
    PRIMARY KEY (person_id, team_id),
    CONSTRAINT team_serving_limits_person_fk FOREIGN KEY (person_id) REFERENCES people (id) ON DELETE CASCADE,
    CONSTRAINT team_serving_limits_team_fk FOREIGN KEY (team_id) REFERENCES teams (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
