<?php

declare(strict_types=1);

namespace App\Infrastructure\Postgres;

use App\Domain\SamePhotos;
use DateTimeImmutable;

/** The same photo under two links, joined in the service's PostgreSQL database. */
final readonly class PostgresSamePhotos implements SamePhotos
{
    /** when a photo came into Google Photos, in seconds; null when its metadata does not say */
    private const string ADDED = "CASE WHEN %1\$s.metadata->'creationTime'->>'timestamp' ~ '^-?[0-9]{1,11}$' "
        . "THEN (%1\$s.metadata->'creationTime'->>'timestamp')::bigint END";

    public function __construct(private Store $store)
    {
    }

    public function join(string $importId, DateTimeImmutable $at): int
    {
        return $this->store->inTransaction(function () use ($importId, $at): int {
            $same = $this->store->rows(
                'SELECT DISTINCT ON (n.id) n.id AS new, k.id AS known FROM photos n '
                . "JOIN photo_originals nf ON nf.photo_id = n.id AND nf.role = 'own' "
                . "JOIN photo_originals kf ON kf.sha256 = nf.sha256 AND kf.role = 'own' "
                . 'JOIN photos k ON k.id = kf.photo_id AND k.taken_at = n.taken_at '
                . 'AND k.first_import_id <> n.first_import_id '
                . 'WHERE n.first_import_id = ? ORDER BY n.id, k.id',
                [$importId],
            );
            foreach ($same as $row) {
                $this->joinTo(new Row($row)->id('known'), new Row($row)->id('new'), $importId, $at);
            }

            return count($same);
        });
    }

    private function joinTo(string $known, string $new, string $importId, DateTimeImmutable $at): void
    {
        // a part that failed can be read later: its files are found through these
        $this->store->rows('UPDATE import_metadata SET photo_id = ? WHERE photo_id = ?', [$known, $new]);
        $this->store->rows(
            'INSERT INTO photo_originals (photo_id, sha256, role, last_import_id) '
            . 'SELECT ?, sha256, role, last_import_id FROM photo_originals WHERE photo_id = ? '
            . 'ON CONFLICT (photo_id, sha256) '
            . 'DO UPDATE SET role = excluded.role, last_import_id = excluded.last_import_id',
            [$known, $new],
        );
        $this->store->rows(
            'UPDATE photos k SET last_import_id = ?, updated_at = ? WHERE k.id = ?',
            [$importId, Store::time($at), $known],
        );
        $this->store->rows(
            'UPDATE photos k SET kind = n.kind, width = n.width, height = n.height, '
            . 'duration_seconds = n.duration_seconds, camera = n.camera, thumbnail = n.thumbnail '
            . 'FROM photos n WHERE k.id = ? AND n.id = ? AND n.thumbnail IS NOT NULL',
            [$known, $new],
        );
        $cameFirst = $this->store->row(
            'UPDATE photos k SET file_name = n.file_name, latitude = n.latitude, longitude = n.longitude, '
            . 'description = n.description, people = n.people, metadata = n.metadata '
            . 'FROM photos n WHERE k.id = ? AND n.id = ? AND '
            . sprintf(self::ADDED, 'n') . ' < ' . sprintf(self::ADDED, 'k') . ' RETURNING n.link',
            [$known, $new],
        );
        $this->store->rows('DELETE FROM photos WHERE id = ?', [$new]);
        if ($cameFirst !== null) {
            $this->store->rows('UPDATE photos SET link = ? WHERE id = ?', [new Row($cameFirst)->text('link'), $known]);
        }
    }
}
