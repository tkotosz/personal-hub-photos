<?php

declare(strict_types=1);

namespace App\Domain;

use Tkotosz\NoThrow\NoThrow;

/**
 * What a photo's or video's own file says: its size as shown (turned upright), how long a video is,
 * the camera, and the id of the thumbnail made from it. What could not be read is null.
 */
final readonly class Picture
{
    #[NoThrow]
    public function __construct(
        public PhotoKind $kind,
        public ?int $width = null,
        public ?int $height = null,
        public ?float $durationSeconds = null,
        public ?string $camera = null,
        public ?string $thumbnail = null,
    ) {
    }

    #[NoThrow]
    public function withThumbnail(string $id): self
    {
        return new self($this->kind, $this->width, $this->height, $this->durationSeconds, $this->camera, $id);
    }

    /** Whether it is a video that can have a clip: one not known to be too long. */
    #[NoThrow]
    public function isForAClip(): bool
    {
        return $this->kind === PhotoKind::Video && ($this->durationSeconds ?? 0.0) <= Clips::LONGEST;
    }
}
