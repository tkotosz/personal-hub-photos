<?php

declare(strict_types=1);

namespace App\Infrastructure\InMemory;

use App\Domain\SamePhotos;
use DateTimeImmutable;

/** The same photo under two links, joined in memory. The contract tests hold it to what PostgreSQL does. */
final readonly class InMemorySamePhotos implements SamePhotos
{
    public function __construct(
        private InMemoryPhotos $photos,
        private InMemoryOriginals $originals,
        private InMemoryImports $imports,
        private InMemoryLargePictures $largePictures,
        private InMemoryClips $clips,
    ) {
    }

    public function join(string $importId, DateTimeImmutable $at): int
    {
        $joined = 0;
        $new = $this->photos->newWith($importId);
        foreach ($new as $id) {
            $known = array_find(
                $this->originals->photosWithTheFileOf($id),
                fn (string $other): bool => !in_array($other, $new, true)
                    && $this->moment($other) === $this->moment($id),
            );
            if ($known !== null) {
                $this->imports->join($known, $id);
                $this->originals->join($known, $id);
                $this->largePictures->join($known, $id);
                $this->clips->join($known, $id);
                $this->photos->join($known, $id, $importId);
                ++$joined;
            }
        }

        return $joined;
    }

    private function moment(string $photoId): ?int
    {
        return $this->photos->get($photoId)?->takenAt->getTimestamp();
    }
}
