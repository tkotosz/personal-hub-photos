<?php

declare(strict_types=1);

namespace App\Application\RequestClips\Component;

use App\Application\RequestClips\Data\RequestedVideos;
use App\Application\RequestClips\Data\VideosToPlay;
use App\Domain\Clips;
use App\Domain\NoSuchPhoto;
use App\Domain\Photos;
use App\Domain\TooManyPhotos;

/** What was asked for, all of it known. The store can be down: that throws. */
final readonly class FindVideos
{
    public function __construct(private Photos $photos)
    {
    }

    public function __invoke(VideosToPlay $command): RequestedVideos|TooManyPhotos|NoSuchPhoto
    {
        $ids = array_values(array_unique($command->ids));
        if (count($ids) > Clips::MOST) {
            return new TooManyPhotos(count($ids), Clips::MOST);
        }
        $photos = [];
        foreach ($ids as $id) {
            $photo = $this->photos->get($id);
            if ($photo === null) {
                return new NoSuchPhoto($id);
            }
            $photos[] = $photo;
        }

        return new RequestedVideos($photos);
    }
}
