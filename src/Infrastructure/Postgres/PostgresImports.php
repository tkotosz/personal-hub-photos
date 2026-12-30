<?php

declare(strict_types=1);

namespace App\Infrastructure\Postgres;

use App\Domain\Import;
use App\Domain\ImportReport;
use App\Domain\Imports;
use App\Domain\PhotoKind;
use App\Domain\Picture;
use App\Domain\TakeoutNames;
use App\Domain\TakeoutPart;
use App\Domain\WaitingFile;
use App\Infrastructure\Events\ImportNews;
use App\Infrastructure\Uuid7;
use DateTimeImmutable;
use RuntimeException;
use Tkotosz\CloudEventsOutbox\EventRecorder;

/**
 * The imports in the service's PostgreSQL database (`migrations/`). An import's end
 * and its events (into the outbox table through the same connection) are saved in one transaction.
 */
final readonly class PostgresImports implements Imports
{
    private const string STOPPED = 'the service was stopped each time while reading it';

    /** while an import runs its counts are counted; at its end they are written down */
    private const string SELECT = 'SELECT i.id, i.directory, i.deletes_takeout, i.requested_at, i.finished_at, '
        . 'i.report, (SELECT count(*) FROM import_parts p WHERE p.import_id = i.id) AS parts, '
        . '(SELECT count(*) FROM import_parts p WHERE p.import_id = i.id AND p.read_at IS NOT NULL) AS parts_read, '
        . "(SELECT coalesce(json_object_agg(p.path, p.problem ORDER BY p.path), '{}') FROM import_parts p "
        . 'WHERE p.import_id = i.id AND p.problem IS NOT NULL) AS failed_parts, '
        . 'coalesce(i.new_photos, (SELECT count(*) FROM photos p WHERE p.first_import_id = i.id)) AS new_photos, '
        . 'coalesce(i.photos, (SELECT count(*) FROM photos p WHERE p.last_import_id = i.id)) AS photos, '
        . 'coalesce(i.without_thumbnail, (SELECT count(*) FROM photos p WHERE p.last_import_id = i.id '
        . 'AND p.thumbnail IS NULL)) AS without_thumbnail, '
        . 'coalesce(i.new_originals, (SELECT count(*) FROM originals o WHERE o.first_import_id = i.id '
        . 'AND o.file_id IS NOT NULL)) AS new_originals, '
        . 'coalesce(i.originals, (SELECT count(*) FROM originals o WHERE o.last_import_id = i.id '
        . 'AND o.file_id IS NOT NULL)) AS originals FROM imports i ';

    public function __construct(private Store $store, private EventRecorder $events)
    {
    }

    public function start(string $directory, array $parts, bool $deletesTakeout, DateTimeImmutable $at): Import
    {
        return $this->store->inTransaction(function () use ($directory, $parts, $deletesTakeout, $at): Import {
            // two starts of one directory at the same moment: the second waits, and finds the first's import
            $this->store->rows('SELECT pg_advisory_xact_lock(hashtextextended(?, 0))', [$directory]);
            $last = $this->store->row(
                self::SELECT . 'WHERE i.directory = ? ORDER BY i.requested_at DESC, i.id DESC LIMIT 1',
                [$directory],
            );
            $import = $last === null ? null : self::import(new Row($last));
            if ($import !== null && $import->finishedAt === null) {
                return $import;
            }
            if ($import !== null && $import->failedParts !== []) {
                return $this->goOn($import->id, $deletesTakeout);
            }
            $id = Uuid7::at($at);
            $this->store->rows(
                'INSERT INTO imports (id, directory, deletes_takeout, requested_at) VALUES (?, ?, ?, ?)',
                [$id, $directory, $deletesTakeout ? 'true' : 'false', Store::time($at)],
            );
            foreach ($parts as $part) {
                $this->store->rows(
                    'INSERT INTO import_parts (import_id, path, bytes) VALUES (?, ?, ?)',
                    [$id, $part->path, $part->bytes],
                );
            }

            return $this->get($id);
        });
    }

    public function unfinished(): ?Import
    {
        $row = $this->store->row(
            self::SELECT . 'WHERE i.finished_at IS NULL ORDER BY i.requested_at, i.id LIMIT 1',
        );

        return $row === null ? null : self::import(new Row($row));
    }

    public function nextPart(string $importId): ?TakeoutPart
    {
        $this->store->rows(
            'UPDATE import_parts SET problem = ? '
            . 'WHERE import_id = ? AND read_at IS NULL AND problem IS NULL AND attempts >= ?',
            [self::STOPPED, $importId, self::ATTEMPTS],
        );
        $row = $this->store->row(
            'UPDATE import_parts SET attempts = attempts + 1 WHERE import_id = ? AND path = ('
            . 'SELECT path FROM import_parts WHERE import_id = ? AND read_at IS NULL AND problem IS NULL '
            . 'ORDER BY path COLLATE "C" LIMIT 1) RETURNING path, bytes',
            [$importId, $importId],
        );

        return $row === null ? null : new TakeoutPart(new Row($row)->text('path'), new Row($row)->integer('bytes'));
    }

    public function partRead(string $importId, TakeoutPart $part, DateTimeImmutable $at): void
    {
        $this->store->rows(
            'UPDATE import_parts SET read_at = ?, problem = NULL WHERE import_id = ? AND path = ?',
            [Store::time($at), $importId, $part->path],
        );
    }

    public function partFailed(string $importId, TakeoutPart $part, string $why): void
    {
        $this->store->rows(
            'UPDATE import_parts SET problem = ? WHERE import_id = ? AND path = ?',
            [$why, $importId, $part->path],
        );
    }

    public function describes(string $importId, string $folder, string $metadata, string $title, string $photoId): void
    {
        $this->store->rows(
            'INSERT INTO import_metadata (import_id, folder, name, title, photo_id) VALUES (?, ?, ?, ?, ?) '
            . 'ON CONFLICT (import_id, folder, name) '
            . 'DO UPDATE SET title = excluded.title, photo_id = excluded.photo_id',
            [$importId, $folder, $metadata, $title, $photoId],
        );
    }

    public function photoDescribedBy(string $importId, string $folder, string $metadata): ?string
    {
        return $this->onlyPhoto('folder = ? AND name = ?', [$importId, $folder, $metadata]);
    }

    public function photoDescribedByStart(string $importId, string $folder, string $start): ?string
    {
        return $this->onlyPhoto('folder = ? AND starts_with(name, ?)', [$importId, $folder, $start]);
    }

    public function photoTitled(string $importId, string $title): ?string
    {
        return $this->onlyPhoto('title = ?', [$importId, $title]);
    }

    public function wait(string $importId, WaitingFile $file): void
    {
        $picture = $file->picture;
        $this->store->rows(
            'INSERT INTO import_waiting (import_id, folder, name, metadata, picture, sha256) '
            . 'VALUES (?, ?, ?, ?, ?, ?) ON CONFLICT (import_id, folder, name) '
            . 'DO UPDATE SET picture = excluded.picture, sha256 = excluded.sha256',
            [$importId, $file->folder, $file->name, TakeoutNames::metadataOf($file->name), Store::json([
                'kind' => $picture->kind->value,
                'width' => $picture->width,
                'height' => $picture->height,
                'durationSeconds' => $picture->durationSeconds,
                'camera' => $picture->camera,
                'thumbnail' => $picture->thumbnail,
            ]), $file->sha256],
        );
    }

    public function takeWaitingFor(string $importId, string $folder, string $metadata): ?WaitingFile
    {
        $row = $this->store->row(
            'DELETE FROM import_waiting WHERE import_id = ? AND folder = ? AND metadata = ? '
            . 'RETURNING folder, name, picture, sha256',
            [$importId, $folder, $metadata],
        );

        return $row === null ? null : self::file(new Row($row));
    }

    public function waiting(string $importId): array
    {
        return array_map(
            static fn (array $row): WaitingFile => self::file(new Row($row)),
            $this->store->rows(
                'SELECT folder, name, picture, sha256 FROM import_waiting WHERE import_id = ? '
                . 'ORDER BY folder COLLATE "C", name COLLATE "C"',
                [$importId],
            ),
        );
    }

    public function finish(string $importId, ImportReport $report, DateTimeImmutable $at): Import
    {
        return $this->store->inTransaction(function () use ($importId, $report, $at): Import {
            $counted = $this->get($importId);
            $this->store->rows(
                'UPDATE imports SET finished_at = ?, new_photos = ?, photos = ?, without_thumbnail = ?, '
                . 'new_originals = ?, originals = ?, report = ? WHERE id = ?',
                [
                    Store::time($at),
                    $counted->newPhotos,
                    $counted->photos,
                    $counted->withoutThumbnail,
                    $counted->newOriginals,
                    $counted->originals,
                    Store::json([
                        'editedCopies' => $report->editedCopies,
                        'clips' => $report->clips,
                        'leftOver' => $report->leftOver,
                    ]),
                    $importId,
                ],
            );
            if ($counted->failedParts === []) {
                $this->store->rows('DELETE FROM import_metadata WHERE import_id = ?', [$importId]);
                $this->store->rows('DELETE FROM import_waiting WHERE import_id = ?', [$importId]);
            }
            $import = $this->get($importId);
            $this->events->record('photos.import.finished', $importId, ['id' => $importId]);
            $this->events->record('photos.notification.requested', $importId, ImportNews::of($import, $at));

            return $import;
        });
    }

    public function latest(int $first): array
    {
        return array_map(
            static fn (array $row): Import => self::import(new Row($row)),
            $this->store->rows(self::SELECT . "ORDER BY i.requested_at DESC, i.id DESC LIMIT $first"),
        );
    }

    /** The failed parts to be read again, and the counts counted again. */
    private function goOn(string $id, bool $deletesTakeout): Import
    {
        $this->store->rows(
            'UPDATE imports SET finished_at = NULL, new_photos = NULL, photos = NULL, without_thumbnail = NULL, '
            . 'new_originals = NULL, originals = NULL, report = NULL, deletes_takeout = ? WHERE id = ?',
            [$deletesTakeout ? 'true' : 'false', $id],
        );
        $this->store->rows(
            'UPDATE import_parts SET attempts = 0, problem = NULL WHERE import_id = ? AND problem IS NOT NULL',
            [$id],
        );

        return $this->get($id);
    }

    private function get(string $id): Import
    {
        $row = $this->store->row(self::SELECT . 'WHERE i.id = ?', [$id]);

        return self::import(new Row($row ?? throw new RuntimeException("The import $id went missing")));
    }

    /**
     * @param string $condition on `import_metadata`, beside the import's id
     * @param list<string> $parameters the import's id, then the condition's
     * @return string|null null when there is none, and when there are several
     */
    private function onlyPhoto(string $condition, array $parameters): ?string
    {
        $rows = $this->store->rows(
            "SELECT DISTINCT photo_id FROM import_metadata WHERE import_id = ? AND $condition LIMIT 2",
            $parameters,
        );

        return count($rows) === 1 ? new Row($rows[0])->text('photo_id') : null;
    }

    private static function file(Row $row): WaitingFile
    {
        $picture = Row::fromJson($row->text('picture'));

        return new WaitingFile($row->text('folder'), $row->text('name'), new Picture(
            PhotoKind::from($picture->text('kind')),
            $picture->maybeInteger('width'),
            $picture->maybeInteger('height'),
            $picture->maybeNumber('durationSeconds'),
            $picture->maybeText('camera'),
            $picture->maybeText('thumbnail'),
        ), $row->text('sha256'));
    }

    private static function import(Row $row): Import
    {
        $report = $row->maybeText('report');
        $read = $report === null ? null : Row::fromJson($report);

        return new Import(
            $row->id('id'),
            $row->text('directory'),
            $row->isTrue('deletes_takeout'),
            $row->time('requested_at'),
            $row->integer('parts'),
            $row->integer('parts_read'),
            Row::fromJson($row->text('failed_parts'))->textsByName(),
            $row->integer('new_photos'),
            $row->integer('photos'),
            $row->integer('without_thumbnail'),
            $read === null ? null : new ImportReport(
                $read->integer('editedCopies'),
                $read->integer('clips'),
                $read->texts('leftOver'),
            ),
            $row->maybeTime('finished_at'),
            $row->integer('new_originals'),
            $row->integer('originals'),
        );
    }
}
