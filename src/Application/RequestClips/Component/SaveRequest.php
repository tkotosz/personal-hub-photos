<?php

declare(strict_types=1);

namespace App\Application\RequestClips\Component;

use App\Application\RequestClips\Data\RequestedVideos;
use App\Domain\Clips;
use App\Domain\Photo;
use Psr\Clock\ClockInterface;

/** Keeps of which videos a clip is wanted. The store can be down: that throws. */
final readonly class SaveRequest
{
    public function __construct(private Clips $clips, private ClockInterface $clock)
    {
    }

    public function __invoke(RequestedVideos $requested): RequestedVideos
    {
        $videos = array_filter(
            $requested->photos,
            static fn (Photo $photo): bool => $photo->picture->isForAClip(),
        );
        $this->clips->want(
            array_map(static fn (Photo $video): string => $video->id, array_values($videos)),
            $this->clock->now(),
        );

        return $requested;
    }
}
