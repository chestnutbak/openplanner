UPDATE songs SET song_number = source_song_id WHERE source_song_id IS NOT NULL AND song_number IS NULL;
