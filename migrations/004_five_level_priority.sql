UPDATE positions SET priority = priority + 1;
ALTER TABLE positions ALTER COLUMN priority SET DEFAULT 2;
