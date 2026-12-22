-- The owner's photos and videos in Google Photos: what Google says about each, what its file says,
-- and the id of its thumbnail (the pictures are files in var/thumbnails). `link` is what a photo is
-- known by. `metadata` is Google's JSON file as it came.
CREATE TABLE photos (
    id uuid PRIMARY KEY,
    link TEXT NOT NULL UNIQUE,
    file_name TEXT NOT NULL,
    kind VARCHAR(10) NOT NULL,
    taken_at TIMESTAMPTZ NOT NULL,
    latitude DOUBLE PRECISION,
    longitude DOUBLE PRECISION,
    description TEXT,
    people JSONB NOT NULL DEFAULT '[]',
    width INTEGER,
    height INTEGER,
    duration_seconds DOUBLE PRECISION,
    camera TEXT,
    thumbnail VARCHAR(64),
    metadata JSON NOT NULL,
    first_import_id uuid NOT NULL,
    last_import_id uuid NOT NULL,
    created_at TIMESTAMPTZ NOT NULL,
    updated_at TIMESTAMPTZ NOT NULL
);

CREATE INDEX photos_taken ON photos (taken_at, id);
CREATE INDEX photos_position ON photos (latitude, longitude) WHERE latitude IS NOT NULL;
CREATE INDEX photos_first_import ON photos (first_import_id);
CREATE INDEX photos_last_import ON photos (last_import_id);

-- An import of one Takeout. The counts and the report are written when it ends.
CREATE TABLE imports (
    id uuid PRIMARY KEY,
    directory TEXT NOT NULL,
    deletes_takeout BOOLEAN NOT NULL,
    requested_at TIMESTAMPTZ NOT NULL,
    finished_at TIMESTAMPTZ,
    new_photos INTEGER,
    photos INTEGER,
    without_thumbnail INTEGER,
    report JSONB
);

-- One import of a directory at a time.
CREATE UNIQUE INDEX imports_unfinished ON imports (directory) WHERE finished_at IS NULL;

-- A part is read (`read_at`), failed (`problem`), or still to read (neither).
CREATE TABLE import_parts (
    import_id uuid NOT NULL REFERENCES imports (id) ON DELETE CASCADE,
    path TEXT NOT NULL,
    bytes BIGINT NOT NULL,
    attempts SMALLINT NOT NULL DEFAULT 0,
    read_at TIMESTAMPTZ,
    problem TEXT,
    PRIMARY KEY (import_id, path)
);

-- Known only while an import runs: which metadata file describes which photo ...
CREATE TABLE import_metadata (
    import_id uuid NOT NULL REFERENCES imports (id) ON DELETE CASCADE,
    folder TEXT NOT NULL,
    name TEXT NOT NULL,
    title TEXT NOT NULL,
    photo_id uuid NOT NULL REFERENCES photos (id) ON DELETE CASCADE,
    PRIMARY KEY (import_id, folder, name)
);

CREATE INDEX import_metadata_title ON import_metadata (import_id, title);

-- ... and the files whose metadata file (`metadata`) was not found yet.
CREATE TABLE import_waiting (
    import_id uuid NOT NULL REFERENCES imports (id) ON DELETE CASCADE,
    folder TEXT NOT NULL,
    name TEXT NOT NULL,
    metadata TEXT NOT NULL,
    picture JSONB NOT NULL,
    PRIMARY KEY (import_id, folder, name)
);

CREATE INDEX import_waiting_metadata ON import_waiting (import_id, folder, metadata);

CREATE TABLE outbox (
    id VARCHAR(36) PRIMARY KEY,
    type VARCHAR(255) NOT NULL,
    event TEXT NOT NULL,
    recorded_at VARCHAR(32) NOT NULL
);
