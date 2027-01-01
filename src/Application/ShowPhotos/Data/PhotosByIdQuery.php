<?php

declare(strict_types=1);

namespace App\Application\ShowPhotos\Data;

/** The query: the photos with these ids. */
final readonly class PhotosByIdQuery
{
    /** @param list<string> $ids */
    public function __construct(public array $ids)
    {
    }
}
