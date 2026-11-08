CREATE TABLE planner_teams (
    org_id BIGINT UNSIGNED NOT NULL,
    user_id BIGINT UNSIGNED NOT NULL,
    team_id BIGINT UNSIGNED NOT NULL,
    PRIMARY KEY (org_id, user_id, team_id),
    CONSTRAINT planner_teams_member_fk FOREIGN KEY (org_id, user_id) REFERENCES org_members(org_id, user_id) ON DELETE CASCADE,
    CONSTRAINT planner_teams_team_fk FOREIGN KEY (team_id) REFERENCES teams(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT INTO planner_teams (org_id, user_id, team_id)
SELECT m.org_id, m.user_id, t.id FROM org_members m JOIN teams t ON t.org_id = m.org_id
WHERE m.level = 'scheduler';
