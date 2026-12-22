<?php

declare(strict_types=1);

namespace App\Application\ShowPhoto\Data;

/** The query: the photo with this id. */
final readonly class PhotoQuery
{
    public function __construct(public string $id)
    {
    }
}
