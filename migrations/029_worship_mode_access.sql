ALTER TABLE teams ADD COLUMN worship_mode_access TINYINT UNSIGNED NOT NULL DEFAULT 0;
UPDATE teams SET worship_mode_access = 1 WHERE LOWER(TRIM(name)) IN ('worship', 'production');
