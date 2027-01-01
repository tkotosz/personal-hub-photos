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
        $row = $this->store->row(
            'UPDATE large_pictures SET begun_at = ? FROM ('
            . 'SELECT w.photo_id, shown.sha256, shown.file_id, shown.path FROM large_pictures w '
            . ShownOriginal::JOIN
            . 'WHERE (w.begun_at IS NULL OR w.begun_at <= ?) AND (w.sha256 IS NULL OR (w.sha256 <> shown.sha256 '
            . 'AND NOT EXISTS (SELECT 1 FROM imports WHERE finished_at IS NULL))) '
            . 'ORDER BY w.asked_at, w.photo_id LIMIT 1) wanted '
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

    public function filesOf(array $photoIds): array
    {
        $files = [];
        $rows = $this->store->rows(
            'SELECT photo_id, file_id FROM large_pictures '
            . 'WHERE photo_id = ANY (CAST(? AS uuid[])) AND file_id IS NOT NULL',
            [Store::uuids($photoIds)],
        );
        foreach ($rows as $row) {
            $row = new Row($row);
            $files[$row->text('photo_id')] = $row->text('file_id');
        }

        return $files;
    }

    private function end(WantedPicture $wanted, ?string $fileId, ?string $problem): void
    {
        $this->store->rows(
            'UPDATE large_pictures SET sha256 = ?, file_id = ?, problem = ?, begun_at = NULL WHERE photo_id = ?',
            [$wanted->sha256, $fileId, $problem, $wanted->photoId],
        );
    }
}
