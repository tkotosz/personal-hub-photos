-- The photo and video files kept in the hub's files (photos/originals), each known by its content.
-- `place` is where it belongs, reserved before it is stored; `path` is where it is and `file_id` its id
-- there (both null until it is stored).
CREATE TABLE originals (
    sha256 CHAR(64) PRIMARY KEY,
    bytes BIGINT NOT NULL,
    place TEXT NOT NULL UNIQUE,
    path TEXT UNIQUE,
    file_id uuid,
    first_import_id uuid NOT NULL,
    last_import_id uuid NOT NULL
);

CREATE INDEX originals_first_import ON originals (first_import_id);
CREATE INDEX originals_last_import ON originals (last_import_id);

-- Whose files they are: a photo's own, its edited copy, its clip; `last_import_id` is the latest import that said so.
CREATE TABLE photo_originals (
    photo_id uuid NOT NULL REFERENCES photos (id) ON DELETE CASCADE,
    sha256 CHAR(64) NOT NULL REFERENCES originals (sha256) ON DELETE CASCADE,
    role VARCHAR(10) NOT NULL,
    last_import_id uuid NOT NULL,
    PRIMARY KEY (photo_id, sha256)
);

CREATE INDEX photo_originals_sha256 ON photo_originals (sha256);

-- Written when an import ends, as its other counts.
ALTER TABLE imports ADD COLUMN new_originals INTEGER, ADD COLUMN originals INTEGER;

-- Rows are here only while an import runs, and those of one that failed can't be matched to an original.
DELETE FROM import_waiting;
ALTER TABLE import_waiting ADD COLUMN sha256 CHAR(64) NOT NULL;
