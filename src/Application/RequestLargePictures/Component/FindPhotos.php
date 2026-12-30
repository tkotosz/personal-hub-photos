<?php

declare(strict_types=1);

namespace App\Application\RequestLargePictures\Component;

use App\Application\RequestLargePictures\Data\PhotosToEnlarge;
use App\Application\RequestLargePictures\Data\RequestedPhotos;
use App\Domain\LargePictures;
use App\Domain\NoSuchPhoto;
use App\Domain\Photos;
use App\Domain\TooManyPhotos;

/** The photos asked for, all of them known. The store can be down: that throws. */
final readonly class FindPhotos
{
    public function __construct(private Photos $photos)
    {
    }

    public function __invoke(PhotosToEnlarge $command): RequestedPhotos|TooManyPhotos|NoSuchPhoto
    {
        $ids = array_values(array_unique($command->ids));
        if (count($ids) > LargePictures::MOST) {
            return new TooManyPhotos(count($ids), LargePictures::MOST);
        }
        $photos = [];
        foreach ($ids as $id) {
            $photo = $this->photos->get($id);
            if ($photo === null) {
                return new NoSuchPhoto($id);
            }
            $photos[] = $photo;
        }

        return new RequestedPhotos($photos);
    }
}
