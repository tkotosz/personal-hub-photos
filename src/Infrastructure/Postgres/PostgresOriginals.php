<?php

declare(strict_types=1);

namespace App\Infrastructure\Postgres;

use App\Domain\Original;
use App\Domain\OriginalPlace;
use App\Domain\OriginalRole;
use App\Domain\Originals;
use App\Domain\PhotoFile;

/** The originals in the service's PostgreSQL database (`migrations/002-originals.sql`). */
final readonly class PostgresOriginals implements Originals
{
    public function __construct(private Store $store)
    {
    }

    public function get(string $sha256): ?Original
    {
        $row = $this->store->row(
            'SELECT sha256, bytes, place, path, file_id FROM originals WHERE sha256 = ?',
            [$sha256],
        );

        return $row === null ? null : self::original(new Row($row));
    }

    public function isTaken(string $path, string $sha256): bool
    {
        return $this->store->row(
            'SELECT 1 AS taken FROM originals WHERE (place = ? OR path = ?) AND sha256 <> ? LIMIT 1',
            [$path, $path, $sha256],
        ) !== null;
    }

    public function keep(string $sha256, int $bytes, OriginalPlace $place, string $importId): void
    {
        $this->store->rows(
            'INSERT INTO originals (sha256, bytes, place, first_import_id, last_import_id) VALUES (?, ?, ?, ?, ?) '
            . 'ON CONFLICT (sha256) DO UPDATE SET place = excluded.place, last_import_id = excluded.last_import_id',
            [$sha256, $bytes, $place->path, $importId, $importId],
        );
    }

    public function stored(string $sha256, string $path, string $fileId): void
    {
        $this->store->rows(
            'UPDATE originals SET path = ?, file_id = ? WHERE sha256 = ?',
            [$path, $fileId, $sha256],
        );
    }

    public function belongs(string $sha256, PhotoFile $to, string $importId): void
    {
        $this->store->rows(
            'INSERT INTO photo_originals (photo_id, sha256, role, last_import_id) VALUES (?, ?, ?, ?) '
            . 'ON CONFLICT (photo_id, sha256) '
            . 'DO UPDATE SET role = excluded.role, last_import_id = excluded.last_import_id',
            [$to->photoId, $sha256, $to->role->value, $importId],
        );
    }

    public function shownOf(string $photoId): ?OriginalRole
    {
        $row = $this->store->row(
            'SELECT role FROM photo_originals WHERE photo_id = ? AND role <> ? '
            . 'ORDER BY last_import_id DESC, (role = ?) DESC LIMIT 1',
            [$photoId, OriginalRole::Clip->value, OriginalRole::Edited->value],
        );

        return $row === null ? null : OriginalRole::from(new Row($row)->text('role'));
    }

    public function shownFileOf(string $photoId): ?Original
    {
        if (!Store::isUuid($photoId)) {
            return null;
        }
        $row = $this->store->row(
            'SELECT o.sha256, o.bytes, o.place, o.path, o.file_id '
            . 'FROM photo_originals po JOIN originals o ON o.sha256 = po.sha256 '
            . 'WHERE po.photo_id = ? AND po.role <> ? AND o.file_id IS NOT NULL '
            . 'ORDER BY po.last_import_id DESC, (po.role = ?) DESC, o.sha256 LIMIT 1',
            [$photoId, OriginalRole::Clip->value, OriginalRole::Edited->value],
        );

        return $row === null ? null : self::original(new Row($row));
    }

    private static function original(Row $row): Original
    {
        return new Original(
            $row->text('sha256'),
            $row->integer('bytes'),
            OriginalPlace::at($row->text('place')),
            $row->maybeText('path'),
            $row->maybeText('file_id'),
        );
    }
}
