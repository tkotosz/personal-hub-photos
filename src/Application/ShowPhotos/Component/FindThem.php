<?php

declare(strict_types=1);

namespace App\Application\ShowPhotos\Component;

use App\Application\ShowPhotos\Data\PhotosByIdQuery;
use App\Application\ShowPhotos\Data\PhotosInOrder;
use App\Domain\Photo;
use App\Domain\Photos;
use App\Domain\TooManyPhotos;

/** All of them read at once. The store can be down: that throws. */
final readonly class FindThem
{
    public function __construct(private Photos $photos)
    {
    }

    public function __invoke(PhotosByIdQuery $query): PhotosInOrder|TooManyPhotos
    {
        if (count($query->ids) > Photos::MOST) {
            return new TooManyPhotos(count($query->ids), Photos::MOST);
        }
        $photos = $this->photos->of($query->ids);

        return new PhotosInOrder(array_map(static fn (string $id): ?Photo => $photos[$id] ?? null, $query->ids));
    }
}
