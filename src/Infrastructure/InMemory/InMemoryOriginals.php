<?php

declare(strict_types=1);

namespace App\Infrastructure\InMemory;

use App\Domain\Original;
use App\Domain\OriginalPlace;
use App\Domain\OriginalRole;
use App\Domain\Originals;
use App\Domain\PhotoFile;

/** The originals in memory: the application tests' store. The contract tests hold it to what PostgreSQL does. */
final class InMemoryOriginals implements Originals
{
    /** @var array<string, Original> by checksum */
    private array $originals = [];

    /** @var array<string, array{first: string, last: string}> the imports that held each, by its checksum */
    private array $imports = [];

    /** @var array<string, array<string, array{role: OriginalRole, import: string}>> photo → checksum */
    private array $photos = [];

    public function get(string $sha256): ?Original
    {
        return $this->originals[$sha256] ?? null;
    }

    public function isTaken(string $path, string $sha256): bool
    {
        return array_any(
            $this->originals,
            static fn (Original $original): bool => $original->sha256 !== $sha256
                && in_array($path, [$original->place->path, $original->path], true),
        );
    }

    public function keep(string $sha256, int $bytes, OriginalPlace $place, string $importId): void
    {
        $known = $this->get($sha256);
        $this->originals[$sha256] = new Original($sha256, $bytes, $place, $known?->path, $known?->fileId);
        $this->imports[$sha256] = ['first' => $this->imports[$sha256]['first'] ?? $importId, 'last' => $importId];
    }

    public function stored(string $sha256, string $path, string $fileId): void
    {
        $known = $this->get($sha256);
        if ($known !== null) {
            $this->originals[$sha256] = new Original($sha256, $known->bytes, $known->place, $path, $fileId);
        }
    }

    public function belongs(string $sha256, PhotoFile $to, string $importId): void
    {
        $this->photos[$to->photoId][$sha256] = ['role' => $to->role, 'import' => $importId];
    }

    /** @return list<string> the other photos whose own file is this photo's own file, by id */
    public function photosWithTheFileOf(string $photoId): array
    {
        $own = $this->ownFilesOf($photoId);
        $photos = array_filter(
            array_map(strval(...), array_keys($this->photos)),
            fn (string $other): bool => $other !== $photoId && array_intersect($own, $this->ownFilesOf($other)) !== [],
        );
        sort($photos);

        return $photos;
    }

    public function join(string $knownId, string $newId): void
    {
        $this->photos[$knownId] = [...$this->photos[$knownId] ?? [], ...$this->photos[$newId] ?? []];
        unset($this->photos[$newId]);
    }

    public function shownOf(string $photoId): ?OriginalRole
    {
        return array_first($this->shownFirst($photoId))['role'] ?? null;
    }

    /** The file that `shownOf()` tells of, among those that are stored: what a large picture is made of. */
    public function shownFileOf(string $photoId): ?Original
    {
        $stored = array_filter(
            array_map($this->get(...), array_map(strval(...), array_keys($this->shownFirst($photoId)))),
            static fn (?Original $original): bool => $original?->fileId !== null,
        );

        return array_first($stored);
    }

    /** @return array{new: int, all: int} the stored files an import held */
    public function countsOf(string $importId): array
    {
        $counts = ['new' => 0, 'all' => 0];
        foreach ($this->imports as $sha256 => ['first' => $first, 'last' => $last]) {
            $isStored = $this->get($sha256)?->fileId !== null;
            $counts['new'] += (int) ($isStored && $first === $importId);
            $counts['all'] += (int) ($isStored && $last === $importId);
        }

        return $counts;
    }

    /** @return list<string> their checksums */
    private function ownFilesOf(string $photoId): array
    {
        $own = array_filter(
            $this->photos[$photoId] ?? [],
            static fn (array $file): bool => $file['role'] === OriginalRole::Own,
        );

        return array_map(strval(...), array_keys($own));
    }

    /** @return array<string, array{role: OriginalRole, import: string}> by checksum, the one shown first */
    private function shownFirst(string $photoId): array
    {
        $files = array_filter(
            $this->photos[$photoId] ?? [],
            static fn (array $file): bool => $file['role'] !== OriginalRole::Clip,
        );
        ksort($files, SORT_STRING);
        uasort($files, static fn (array $a, array $b): int => [$b['import'], $b['role'] === OriginalRole::Edited]
            <=> [$a['import'], $a['role'] === OriginalRole::Edited]);

        return $files;
    }
}
