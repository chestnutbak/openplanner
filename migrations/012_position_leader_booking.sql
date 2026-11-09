ALTER TABLE positions
    ADD COLUMN allow_team_lead TINYINT UNSIGNED NOT NULL DEFAULT 0;

UPDATE positions p
JOIN teams t ON t.id = p.team_id
SET p.allow_team_lead = 1
WHERE t.allow_leader_double_booking = 1
  AND p.disallow_team_lead = 0
  AND p.id <> COALESCE(t.leader_position_id, 0);
