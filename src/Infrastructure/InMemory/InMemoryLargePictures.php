<?php

declare(strict_types=1);

namespace App\Infrastructure\InMemory;

use App\Domain\LargePictures;
use App\Domain\WantedPicture;
use DateTimeImmutable;

/** The large pictures in memory: the application tests' store. The contract tests hold it to what PostgreSQL does. */
final class InMemoryLargePictures implements LargePictures
{
    /**
     * @var array<string, array{
     *     begunAt: ?DateTimeImmutable, sha256: ?string, fileId: ?string, problem: ?string,
     * }> by the photo's id, in the order they were asked for
     */
    private array $pictures = [];

    public function __construct(
        private readonly InMemoryOriginals $originals,
        private readonly InMemoryImports $imports,
    ) {
    }

    public function want(array $photoIds, DateTimeImmutable $at): void
    {
        foreach ($photoIds as $photoId) {
            if (($this->pictures[$photoId]['problem'] ?? null) !== null) {
                unset($this->pictures[$photoId]);
            }
            $this->pictures[$photoId] ??= ['begunAt' => null, 'sha256' => null, 'fileId' => null, 'problem' => null];
        }
    }

    public function next(DateTimeImmutable $at): ?WantedPicture
    {
        $isImporting = $this->imports->unfinished() !== null;
        $again = $at->modify('-' . self::WAIT . ' minutes');
        foreach ($this->pictures as $photoId => $picture) {
            $shown = $this->originals->shownFileOf($photoId);
            if (
                $shown?->fileId === null || $shown->path === null || $shown->sha256 === $picture['sha256']
                || ($picture['sha256'] !== null && $isImporting)
                || ($picture['begunAt'] !== null && $picture['begunAt'] > $again)
            ) {
                continue;
            }
            $this->pictures[$photoId]['begunAt'] = $at;

            return new WantedPicture($photoId, $shown->sha256, $shown->fileId, basename($shown->path));
        }

        return null;
    }

    public function join(string $knownId, string $newId): void
    {
        if (isset($this->pictures[$newId])) {
            $this->pictures[$knownId] ??= $this->pictures[$newId];
            unset($this->pictures[$newId]);
        }
    }

    public function made(WantedPicture $wanted, string $fileId): void
    {
        $this->pictures[$wanted->photoId] = [
            'begunAt' => null, 'sha256' => $wanted->sha256, 'fileId' => $fileId, 'problem' => null,
        ];
    }

    public function failed(WantedPicture $wanted, string $why): void
    {
        $this->pictures[$wanted->photoId] = [
            'begunAt' => null, 'sha256' => $wanted->sha256, 'fileId' => null, 'problem' => $why,
        ];
    }

    public function filesOf(array $photoIds): array
    {
        return array_filter(array_map(
            static fn (array $picture): ?string => $picture['fileId'],
            array_intersect_key($this->pictures, array_flip($photoIds)),
        ), is_string(...));
    }
}
