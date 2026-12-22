<?php

declare(strict_types=1);

namespace App\Application\ListPhotos\ReadModel;

use App\Domain\PhotoKind;
use App\Domain\Position;
use DateTimeImmutable;

/** Which photos: those that meet everything given. */
final readonly class PhotoFilter
{
    /**
     * @param ?DateTimeImmutable $from taken then or later
     * @param ?DateTimeImmutable $to taken before then
     * @param ?Position $near taken at most `$meters` from here
     * @param ?string $person a name Google recognized, or a part of it, in any case
     * @param ?string $text a part of the file's name or the description, in any case
     */
    public function __construct(
        public ?DateTimeImmutable $from = null,
        public ?DateTimeImmutable $to = null,
        public ?Position $near = null,
        public float $meters = 1000.0,
        public ?string $person = null,
        public ?string $text = null,
        public ?PhotoKind $kind = null,
    ) {
    }
}
