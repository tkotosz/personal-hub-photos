# photos

A [personal-hub](https://github.com/tkotosz/personal-hub) service: the owner's photos and videos in
Google Photos. For each one it knows when and where it was taken, who is on it, its size and camera,
the link that opens it in Google Photos, and a small thumbnail, and it keeps its file as it came in the
hub's files. It makes a large picture of those it is asked for, and of a video a clip that plays in every browser.

It is built with the [Turnout](https://turnout.readthedocs.io/) framework and meets the platform's
service contract (personal-hub `docs/architecture.md`, section 7).

- **Admin GraphQL** at `/graphql/admin`: a Federation v2 subgraph (`schema/admin.graphql`): photos by
  time, place, person, text and kind, or up to 200 by their ids; how many each month has; the imports; starting
  an import; asking for large pictures and for clips.
- **The thumbnails** at `/thumbnails/<id>.webp` (`Photo.thumbnailPath`), the one thing the owner's browser gets from
  here itself. There is no login code: whatever gives it a route from outside has to ask for the login first.
- **Tools** at `/mcp-tools/admin.graphql`: `photos_find`, `photos_get`, `photos_imports`,
  `photos_import`.
- **Events** as CloudEvents: `photos.import.finished` and `photos.notification.requested` at the end
  of an import. There is no event for each photo, and the service consumes none.
- `GET /health`, `GET /metrics` (Prometheus text, `photos_…`).
- **Logs** as JSON lines, **traces** through OpenTelemetry, **failed runs** kept to replay (below).

## Importing a Takeout

Google gives an app no way to read all of a person's photos. What it offers is
[Google Takeout](https://takeout.google.com/): an export of Google Photos as ZIP files.

1. Put the export's files into a directory of the hub's files: `photos/imports/<name>/`.
2. Ask for the import: the tool `photos_import`, or the mutation `importPhotos`.
3. The importer reads one part after another: it copies the part to its own disk, keeps what Google
   says about each photo, stores each file in the hub's files, makes its thumbnail, and deletes the copy.
4. At the end the owner gets a notification with the counts. `photoImports` has the report.

What to know about it:

- A photo is known by its link. Importing the same photo again updates it, and never doubles it.
- An album is exported with links of its own. So a new photo whose file and moment are those of a photo known before
  is that photo: it keeps its id, and has the link that came into Google Photos first (`src/Domain/SamePhotos.php`).
  The other link is kept in the table `photo_links`, and leads to the same photo from then on.
- A photo deleted in Google Photos stays known here: an export does not say what was deleted.
- An export names files in its own way, and that is the only thing that says which belong together
  (`src/Domain/TakeoutNames.php`): the metadata file of each photo, edited copies, the clips of
  motion photos, and videos that are a part of their own.
- An edited copy is what Google Photos shows, so its thumbnail is the one kept.
- Everything Google says about a photo is kept as it came (`photos.metadata`), as the export is
  deleted some day.
- An importer that is stopped reads the part it was in again. A part that stopped it five times, that
  is damaged or that is gone counts as failed, and the import goes on. Asking for the same directory
  again reads the failed parts again.
- With `deletesTakeout` the directory is deleted at the end, but only when every part was read, the
  hub's files took every file in it, and there was a photo in it.
- A part with a file the hub's files refuse (one over their size limit) counts as failed, with the reason;
  its other files are kept.

**The originals** are the photo and video files as they came, in the hub's files:

| Where | What |
|---|---|
| `photos/originals/<year>/<month>/` | The files of the photos taken then (UTC): each photo's own, its edited copy, its clip |
| `photos/originals/waiting/` | While an import runs: files whose photo is not known yet |
| `photos/originals/unmatched/<import>/` | Files that belong to no photo |

A file is known by its content (SHA-256), so one that is in an album too, or in a later export, is
stored once. Two files of one name in a month: the second is `beach (2).jpg`. The table `originals` has
each file's id in the hub's files, which stays when it is moved, and `photo_originals` whose it is.
Four files are sent at a time. Google Drive takes more than a second for each, so a first import of tens
of thousands of files takes hours; a later one stores only what is new. The thumbnail of a known photo
is not made again.

`Photo.original` is the file Google Photos shows of a photo: the edited copy when the latest import had one, or else
its own. It is the whole file, with where it was taken, so it is for the owner; what others see is made of the large picture.

**The thumbnails** are WebP files in `var/thumbnails`, at most 400 pixels, about 10 to 30 KB each. One's id is made
from its content, so what is at its address never changes and browsers keep it for a year: a photo that shows another
picture after an import has another address. `Photo.thumbnail` is the picture itself in Base64, for what needs it. After
each part they are also packed into one ZIP file in the hub's files (`photos/thumbnails/…`). On a
new disk `vendor/bin/turnout thumbnails:restore` brings them back.

## Large pictures

The mutation `makeLargePictures` asks for the large pictures of up to 50 photos; `Photo.large` is the file once
it is made, a few seconds a photo. It is a WebP file of at most 1600 pixels in `photos/large/<photo's id>.webp` of
the hub's files, made of what Google Photos shows (the edited copy, or else the photo's own file), of a video a
moment of it. Nothing of the file's own data is in it: not where it was taken, not the camera.

- The importer makes them, between two parts of an import.
- A photo whose file no import brought yet stays wanted, and gets its picture after the import that does.
- A photo that shows another file after an import (it was edited, or the edit was taken back) gets a new picture,
  in place of the old one, with the same id.
- A photo no picture can be made of is logged with the reason, and tried again only when it is asked for again.
- One that was broken off, or whose files were out of reach, is tried again ten minutes later.

## Clips

The mutation `makeClips` asks for the clips of up to 50 videos. A clip is a copy of a video that every browser plays:
`photos/clips/<photo's id>.mp4` in the hub's files. `Photo.clip` is the file once it is made, `Photo.clipState` how far it is.

- **What it is:** MP4 with H.264 (8 bit) and AAC, its longer side at most 1920 pixels and never larger than the video, at most
  30 pictures a second, upright, HDR turned into ordinary colors, its start at the front of the file. Nothing of the
  video's own data is in it: not where or when it was taken, not the camera.
- **A process of its own makes them,** `clips:run`, one after the other, with ffmpeg on two threads and the lowest priority. So
  they hold up no import and no large picture. A second such process is given nothing while the first one runs.
- **How long it takes:** a video of 30 seconds in 1080p took 50 to 100 seconds on two cores, HDR with 60 pictures a second about
  the same. In 4K it was up to four times as long as the video.
- A video longer than 15 minutes gets none (`TOO_LONG`), nor does a photo. Asking for one is no error.
- One that fails is tried again five minutes later, and after the third time it is `FAILED`, until it is asked for again. The
  log says why each time. A clip the hub's files don't take (the owner's Drive is full) is such a failure: the work was done. A
  process that was stopped and files out of reach before it began are none: that clip is made from its start later,
  after those not tried yet.
- As with the large pictures, a video without its file waits for the import that brings it, and one that shows another
  file after an import gets a new clip.
- On the disk it needs twice the video's size and 2 GB that stay free. With less it does not begin: the log says so as a
  warning, the other clips go on, and it is looked at again an hour later, as often as it takes. Until then it is `WAITING`.
- Its sound is that of the first track ffmpeg can read, as some phones add one in a format of their own; without any it is silent.

## Working on it

```sh
make test      # Behat and PHPUnit, with a PostgreSQL of their own
make lint      # PHPStan (level max, the layers) and PHPCS
```

They need only Docker. To run a checkout on a local personal-hub: `make dev service=photos` there;
its `make contract-verify` checks the service with the others.

This repository is public: tests and examples use invented people, places and dates, and pictures
made by the tests.

## The image

`tkotosz/personal-hub-photos:X.Y.Z`, published by the release `vX.Y.Z`. HTTP on port 8080:
`/graphql/admin`, `/thumbnails/<id>.webp`, `/mcp-tools/admin.graphql`, `/health`, `/metrics`. Only
`/thumbnails/` is for a route from outside, for GET and behind a login.

| Setting | What it is |
|---|---|
| `DATABASE_URL` | PostgreSQL, `postgresql://user:password@host:5432/database` |
| `MESSAGE_BROKER_URL` | RabbitMQ with the events exchange, `amqp://user:password@host:5672/%2f` (the worker) |
| `FILES_URL` | The hub's files service, `http://files:8080` |
| `SERVICE_TOKEN` | The service's token there; its own folder is `photos/` |
| `LOG_LEVEL` | The lowest level written: `debug`, `info` (default), `notice`, `warning`, `error` |
| `OTEL_*` | OpenTelemetry's own settings; off without `OTEL_PHP_AUTOLOAD_ENABLED=true` |

| Command | When |
|---|---|
| (the image's own) | The HTTP server |
| `vendor/bin/turnout db:migrate` | Once before each new version starts |
| `vendor/bin/turnout worker:run` | Always running: sends the events |
| `vendor/bin/turnout imports:run` | Always running, once: reads the Takeouts and makes the large pictures asked for |
| `vendor/bin/turnout clips:run` | Always running, once: makes the clips asked for. It may use two cores and needs up to 1.5 GB of memory |
| `vendor/bin/turnout thumbnails:restore` | By hand, after the thumbnails' volume was lost |

| It writes to | What is there |
|---|---|
| `/app/var/thumbnails` | The thumbnails: the importer writes them, the HTTP server reads them. A volume. |
| `/app/var/work` | The part being read, up to the size of the largest part (the size the export was asked for in), the files on their way, the original a large picture is made of, and a video with its clip. The importer and `clips:run` can share it. On a disk, not in memory. |
| `/app/var/traces` | The failed runs (below). A volume. |
| `/tmp` | Small temporary files |

## Failed runs

A run where a step threw (a request, a command, a use case run from a resolver) is kept as a file in `var/traces/`, on the volume `photos-traces` (it lasts across versions). Only the failed runs,
without values (requests and data may be personal): what ran, on which rail, how long, and what
threw where. At most 200 a pipeline, the oldest removed first. The tests keep none.

The log line of a step that threw names its run (`runId` beside `traceId`);
so does its span in the monitoring (`turnout.run_id`). The run's file is
`var/traces/<pipeline>/<runId>.json`, its pipeline's document in `var/traces/_pipelines/`.

To replay one, copy the pipeline's folder and `_pipelines/` from where it runs (personal-hub's
`bin/run-fetch photos <run id>` does, and prints the folder), then, here, on the host:

```sh
vendor/bin/turnout view --traces <that folder>   # on boards, in the browser
vendor/bin/turnout run <run id> --traces <that folder>   # as text
```

In a running container: `vendor/bin/turnout runs --failed`.

## Layout and tests

See `AGENTS.md`. `src/Domain/`, `src/Application/<UseCase>/`, `src/Infrastructure/` (PostgreSQL, the
hub's files, vips and ffmpeg, in memory), and the ways in: `src/Presentation/Http/` and
`src/Presentation/Cli/`. Tests: `features/` (Behat), `tests/Unit/`, `tests/Ports/`,
`tests/Contract/` (in memory and PostgreSQL), `tests/Adapters/` (real ZIP files and pictures),
`tests/EndToEnd/`; the layers and the conventions in `tests/Architecture/`.

## Dependency updates on GitHub

After the first push to `main`, let CI run. Check the job names in `.github/ci-ruleset.json`
against the results. From the new repository, run `bash .github/setup-dependabot.sh` with
`jq` and the GitHub CLI signed in as a repository administrator. This creates the default
branch ruleset if needed and verifies required checks, Dependabot alerts, automatic security
updates and auto-merge. If existing rules are missing checks, update them and run it again.

Dependabot checks Composer daily and GitHub Actions monthly. Security fixes are grouped
separately. The daily Composer audit can flag advisories before GitHub offers a fix.
Dependabot pull requests merge when required checks pass. A failed CI run mentions the
repository owner on the pull request.
