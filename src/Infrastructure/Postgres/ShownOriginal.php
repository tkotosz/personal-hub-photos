<?php

declare(strict_types=1);

namespace App\Infrastructure\Postgres;

/** The stored original Google Photos shows of a photo, for a query's FROM: as `PostgresOriginals::shownFileOf()` tells it. */
final readonly class ShownOriginal
{
    /** joins `shown` to the table named `w`, by its `photo_id` */
    public const string JOIN = 'CROSS JOIN LATERAL (SELECT o.sha256, o.file_id, o.path, o.bytes '
        . 'FROM photo_originals po JOIN originals o ON o.sha256 = po.sha256 '
        . "WHERE po.photo_id = w.photo_id AND po.role <> 'clip' AND o.file_id IS NOT NULL "
        . "ORDER BY po.last_import_id DESC, (po.role = 'edited') DESC, o.sha256 LIMIT 1) shown ";
}
