<?php

declare(strict_types=1);

namespace App\Infrastructure\Postgres;

use App\Domain\LargePictures;
use App\Domain\WantedPicture;
use DateTimeImmutable;

/** The large pictures in the service's PostgreSQL database (`migrations/003-large-pictures.sql`). */
final readonly class PostgresLargePictures implements LargePictures
{
    public function __construct(private Store $store)
    {
    }

    public function want(array $photoIds, DateTimeImmutable $at): void
    {
        $this->store->inTransaction(function () use ($photoIds, $at): void {
            foreach ($photoIds as $photoId) {
                $this->store->rows(
                    'INSERT INTO large_pictures AS l (photo_id, asked_at) VALUES (?, ?) ON CONFLICT (photo_id) '
                    . 'DO UPDATE SET asked_at = excluded.asked_at, sha256 = NULL, problem = NULL '
                    . 'WHERE l.problem IS NOT NULL',
                    [$photoId, Store::time($at)],
                );
            }
        });
    }

    public function next(DateTimeImmutable $at): ?WantedPicture
    {
        // which original is shown is told as in PostgresOriginals::shownOf(), among those that are stored
        $row = $this->store->row(
            'UPDATE large_pictures SET begun_at = ? FROM ('
            . 'SELECT l.photo_id, shown.sha256, shown.file_id, shown.path FROM large_pictures l CROSS JOIN LATERAL ('
            . 'SELECT o.sha256, o.file_id, o.path '
            . 'FROM photo_originals po JOIN originals o ON o.sha256 = po.sha256 '
            . "WHERE po.photo_id = l.photo_id AND po.role <> 'clip' AND o.file_id IS NOT NULL "
            . "ORDER BY po.last_import_id DESC, (po.role = 'edited') DESC, o.sha256 LIMIT 1) shown "
            . 'WHERE (l.begun_at IS NULL OR l.begun_at <= ?) AND (l.sha256 IS NULL OR (l.sha256 <> shown.sha256 '
            . 'AND NOT EXISTS (SELECT 1 FROM imports WHERE finished_at IS NULL))) '
            . 'ORDER BY l.asked_at, l.photo_id LIMIT 1) wanted '
            . 'WHERE large_pictures.photo_id = wanted.photo_id '
            . 'RETURNING wanted.photo_id, wanted.sha256, wanted.file_id, wanted.path',
            [Store::time($at), Store::time($at->modify('-' . self::WAIT . ' minutes'))],
        );
        if ($row === null) {
            return null;
        }
        $row = new Row($row);

        return new WantedPicture(
            $row->text('photo_id'),
            $row->text('sha256'),
            $row->text('file_id'),
            basename($row->text('path')),
        );
    }

    public function made(WantedPicture $wanted, string $fileId): void
    {
        $this->end($wanted, $fileId, null);
    }

    public function failed(WantedPicture $wanted, string $why): void
    {
        $this->end($wanted, null, $why);
    }

    public function fileOf(string $photoId): ?string
    {
        if (!Store::isUuid($photoId)) {
            return null;
        }
        $row = $this->store->row('SELECT file_id FROM large_pictures WHERE photo_id = ?', [$photoId]);

        return $row === null ? null : new Row($row)->maybeText('file_id');
    }

    private function end(WantedPicture $wanted, ?string $fileId, ?string $problem): void
    {
        $this->store->rows(
            'UPDATE large_pictures SET sha256 = ?, file_id = ?, problem = ?, begun_at = NULL WHERE photo_id = ?',
            [$wanted->sha256, $fileId, $problem, $wanted->photoId],
        );
    }
}
