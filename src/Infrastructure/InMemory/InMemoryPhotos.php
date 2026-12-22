<?php

declare(strict_types=1);

namespace App\Infrastructure\InMemory;

use App\Application\CountPhotos\ReadModel\CountedPhotos;
use App\Application\CountPhotos\ReadModel\MonthCount;
use App\Application\ListPhotos\ReadModel\ListedPhotos;
use App\Application\ListPhotos\ReadModel\PhotoFilter;
use App\Application\ListPhotos\ReadModel\PhotoPage;
use App\Domain\GoogleMetadata;
use App\Domain\Photo;
use App\Domain\PhotoKind;
use App\Domain\Photos;
use App\Domain\Picture;
use App\Infrastructure\Uuid7;
use DateTimeImmutable;
use DateTimeZone;

/** The photos in memory: the application tests' store. The contract tests hold it to what PostgreSQL does. */
final class InMemoryPhotos implements Photos, ListedPhotos, CountedPhotos
{
    /** @var array<string, Photo> by id */
    private array $photos = [];

    /** @var array<string, array{first: string, last: string}> the imports that brought each, by its id */
    private array $imports = [];

    public function keep(GoogleMetadata $metadata, string $importId, DateTimeImmutable $at): string
    {
        $known = array_find(
            $this->photos,
            static fn (Photo $photo): bool => $photo->link->equals($metadata->link),
        );
        $id = $known->id ?? Uuid7::at($at);
        $this->photos[$id] = new Photo(
            $id,
            $metadata->link,
            $metadata->fileName,
            $metadata->takenAt,
            $metadata->position,
            $metadata->description,
            $metadata->people,
            $known->picture ?? new Picture(PhotoKind::ofFile($metadata->fileName)),
        );
        $this->imports[$id] = ['first' => $this->imports[$id]['first'] ?? $importId, 'last' => $importId];

        return $id;
    }

    public function keepPicture(string $id, Picture $picture): void
    {
        $photo = $this->photos[$id] ?? null;
        if ($photo !== null) {
            $this->photos[$id] = new Photo(
                $photo->id,
                $photo->link,
                $photo->fileName,
                $photo->takenAt,
                $photo->position,
                $photo->description,
                $photo->people,
                $picture,
            );
        }
    }

    public function get(string $id): ?Photo
    {
        return $this->photos[$id] ?? null;
    }

    public function page(PhotoFilter $filter, int $first, ?string $afterId): PhotoPage
    {
        $photos = $this->matching($filter);
        $after = $afterId === null ? null : $this->get($afterId);
        $rest = $after === null ? $photos : array_values(array_filter(
            $photos,
            static fn (Photo $photo): bool => self::latestFirst($photo, $after) > 0,
        ));

        return new PhotoPage(array_slice($rest, 0, $first), count($rest) > $first, count($photos));
    }

    public function byMonth(PhotoFilter $filter): array
    {
        $months = [];
        foreach ($this->matching($filter) as $photo) {
            $month = $photo->takenAt->setTimezone(new DateTimeZone('UTC'))->format('Y-m');
            $months[$month] = ($months[$month] ?? 0) + 1;
        }

        return array_map(
            static fn (string $month, int $count): MonthCount => new MonthCount($month, $count),
            array_keys($months),
            array_values($months),
        );
    }

    /** @return array{new: int, all: int, withoutThumbnail: int} the photos an import brought */
    public function countsOf(string $importId): array
    {
        $counts = ['new' => 0, 'all' => 0, 'withoutThumbnail' => 0];
        foreach ($this->imports as $id => ['first' => $first, 'last' => $last]) {
            $counts['new'] += (int) ($first === $importId);
            $counts['all'] += (int) ($last === $importId);
            $counts['withoutThumbnail'] += (int) (
                $last === $importId && $this->get($id)?->picture->thumbnail === null
            );
        }

        return $counts;
    }

    /** @return list<Photo> the latest taken first */
    private function matching(PhotoFilter $filter): array
    {
        $photos = array_values(array_filter(
            $this->photos,
            static fn (Photo $photo): bool => ($filter->from === null || $photo->takenAt >= $filter->from)
                && ($filter->to === null || $photo->takenAt < $filter->to)
                && ($filter->kind === null || $photo->picture->kind === $filter->kind)
                && ($filter->text === null
                    || self::contains("$photo->fileName $photo->description", $filter->text))
                && ($filter->person === null || array_any(
                    $photo->people,
                    static fn (string $name): bool => self::contains($name, $filter->person),
                ))
                && ($filter->near === null || (
                    $photo->position !== null && $photo->position->metersTo($filter->near) <= $filter->meters
                )),
        ));
        usort($photos, self::latestFirst(...));

        return $photos;
    }

    private static function latestFirst(Photo $a, Photo $b): int
    {
        return [$b->takenAt, $b->id] <=> [$a->takenAt, $a->id];
    }

    private static function contains(string $text, string $part): bool
    {
        return mb_stripos($text, $part) !== false;
    }
}
