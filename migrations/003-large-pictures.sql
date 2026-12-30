-- The photos a large picture was asked for. `sha256` is the original it was last made of (or could not be
-- made of: `problem`), null until then; another original shown of the photo has it made again. `file_id` is the
-- picture's id in the hub's files; `begun_at` is set while one is being made, and stays when that was broken off.
CREATE TABLE large_pictures (
    photo_id uuid PRIMARY KEY REFERENCES photos (id) ON DELETE CASCADE,
    asked_at TIMESTAMPTZ NOT NULL,
    begun_at TIMESTAMPTZ,
    sha256 CHAR(64),
    file_id uuid,
    problem TEXT
);
