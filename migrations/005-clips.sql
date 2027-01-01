-- The videos a clip was asked for: a copy every browser plays. As in `large_pictures`, `sha256` is the original it was
-- last made of (or could not be made of: `problem`), and `file_id` the clip's id in the hub's files. `again_at` is until
-- when it waits after it was begun, null before that and once it is made or given up; `failures` is how often it went wrong.
CREATE TABLE clips (
    photo_id uuid PRIMARY KEY REFERENCES photos (id) ON DELETE CASCADE,
    asked_at TIMESTAMPTZ NOT NULL,
    again_at TIMESTAMPTZ,
    failures SMALLINT NOT NULL DEFAULT 0,
    sha256 CHAR(64),
    file_id uuid,
    problem TEXT
);
