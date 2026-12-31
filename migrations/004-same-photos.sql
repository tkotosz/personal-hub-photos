-- The other links of a photo: an album is exported with links of its own (`SamePhotos`). `photos.link` is the one that
-- came into Google Photos first.
CREATE TABLE photo_links (
    link TEXT PRIMARY KEY,
    photo_id uuid NOT NULL REFERENCES photos (id) ON DELETE CASCADE
);

CREATE INDEX photo_links_photo ON photo_links (photo_id);

-- When it came into Google Photos; null when Google does not say. PostgreSQL reads no JSON with the byte 0 in it.
ALTER TABLE photos ADD COLUMN added_at TIMESTAMPTZ;
UPDATE photos SET added_at = CASE
    WHEN strpos(metadata::text, '\u0000') > 0 THEN NULL
    WHEN metadata -> 'creationTime' ->> 'timestamp' ~ '^-?[0-9]{1,11}$'
        THEN to_timestamp((metadata -> 'creationTime' ->> 'timestamp')::bigint)
END;
