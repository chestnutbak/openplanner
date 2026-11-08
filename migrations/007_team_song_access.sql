ALTER TABLE teams ADD COLUMN song_access TINYINT UNSIGNED NOT NULL DEFAULT 0;
UPDATE teams SET song_access = 1 WHERE LOWER(TRIM(name)) IN ('worship', 'production');
