<?php

declare(strict_types=1);

namespace App\Infrastructure\Postgres;

use App\Domain\Clip;
use App\Domain\Clips;
use App\Domain\ClipState;
use App\Domain\WantedClip;
use DateTimeImmutable;

/** The clips in the service's PostgreSQL database (`migrations/005-clips.sql`). */
final readonly class PostgresClips implements Clips
{
    public function __construct(private Store $store)
    {
    }

    public function want(array $photoIds, DateTimeImmutable $at): void
    {
        $this->store->inTransaction(function () use ($photoIds, $at): void {
            foreach ($photoIds as $photoId) {
                $this->store->rows(
                    'INSERT INTO clips AS c (photo_id, asked_at) VALUES (?, ?) ON CONFLICT (photo_id) '
                    . 'DO UPDATE SET asked_at = excluded.asked_at, sha256 = NULL, problem = NULL '
                    . 'WHERE c.problem IS NOT NULL',
                    [$photoId, Store::time($at)],
                );
            }
        });
    }

    public function next(DateTimeImmutable $at): ?WantedClip
    {
        // a clip can take longer than WAIT: this lock, kept until the connection ends, says who makes them
        $lock = $this->store->row("SELECT pg_try_advisory_lock(hashtext('photos clips')) AS is_ours");
        if (!new Row($lock ?? [])->isTrue('is_ours')) {
            return null;
        }
        $row = $this->store->row(
            'UPDATE clips SET again_at = ? FROM ('
            . 'SELECT w.photo_id, shown.sha256, shown.file_id, shown.path, shown.bytes FROM clips w '
            . "JOIN photos p ON p.id = w.photo_id AND p.kind = 'video' AND coalesce(p.duration_seconds, 0) <= ? "
            . ShownOriginal::JOIN
            . 'WHERE (w.again_at IS NULL OR w.again_at <= ?) AND (w.sha256 IS NULL OR (w.sha256 <> shown.sha256 '
            . 'AND NOT EXISTS (SELECT 1 FROM imports WHERE finished_at IS NULL))) '
            . 'ORDER BY w.again_at NULLS FIRST, w.asked_at, w.photo_id LIMIT 1) wanted '
            . 'WHERE clips.photo_id = wanted.photo_id '
            . 'RETURNING wanted.photo_id, wanted.sha256, wanted.file_id, wanted.path, wanted.bytes',
            [Store::time($at->modify('+' . self::WAIT . ' minutes')), self::LONGEST, Store::time($at)],
        );
        if ($row === null) {
            return null;
        }
        $row = new Row($row);

        return new WantedClip(
            $row->text('photo_id'),
            $row->text('sha256'),
            $row->text('file_id'),
            basename($row->text('path')),
            $row->integer('bytes'),
        );
    }

    public function made(WantedClip $wanted, string $fileId): void
    {
        $this->end($wanted, $fileId, null);
    }

    public function failed(WantedClip $wanted, string $why): void
    {
        $row = $this->store->row(
            'UPDATE clips SET failures = failures + 1 WHERE photo_id = ? RETURNING failures',
            [$wanted->photoId],
        );
        if ($row !== null && new Row($row)->integer('failures') >= self::TRIES) {
            $this->end($wanted, null, $why);
        }
    }

    public function hadNoRoom(WantedClip $wanted, DateTimeImmutable $at): void
    {
        $this->store->rows(
            'UPDATE clips SET again_at = ? WHERE photo_id = ?',
            [Store::time($at->modify('+' . self::WAIT_FOR_ROOM . ' minutes')), $wanted->photoId],
        );
    }

    public function of(array $photoIds): array
    {
        $clips = [];
        $rows = $this->store->rows(
            'SELECT photo_id, file_id, problem FROM clips WHERE photo_id = ANY (CAST(? AS uuid[]))',
            [Store::uuids($photoIds)],
        );
        foreach ($rows as $row) {
            $clip = new Row($row);
            $fileId = $clip->maybeText('file_id');
            $clips[$clip->text('photo_id')] = new Clip(match (true) {
                $fileId !== null => ClipState::Ready,
                $clip->maybeText('problem') !== null => ClipState::Failed,
                default => ClipState::Waiting,
            }, $fileId);
        }

        return $clips;
    }

    private function end(WantedClip $wanted, ?string $fileId, ?string $problem): void
    {
        $this->store->rows(
            'UPDATE clips SET sha256 = ?, file_id = ?, problem = ?, again_at = NULL, failures = 0 WHERE photo_id = ?',
            [$wanted->sha256, $fileId, $problem, $wanted->photoId],
        );
    }
}
