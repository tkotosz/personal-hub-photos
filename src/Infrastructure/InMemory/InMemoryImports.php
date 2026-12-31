<?php

declare(strict_types=1);

namespace App\Infrastructure\InMemory;

use App\Domain\Import;
use App\Domain\ImportReport;
use App\Domain\Imports;
use App\Domain\TakeoutNames;
use App\Domain\TakeoutPart;
use App\Domain\WaitingFile;
use App\Infrastructure\Uuid7;
use DateTimeImmutable;
use RuntimeException;

/** The imports in memory: the application tests' store. The contract tests hold it to what PostgreSQL does. */
final class InMemoryImports implements Imports
{
    /** @var array<non-empty-string, Import> by id, in the order they were started */
    private array $imports = [];

    /** @var array<string, array<string, array{part: TakeoutPart, attempts: int, isRead: bool, problem: ?string}>> */
    private array $parts = [];

    /** @var array<string, array<string, array{folder: string, name: string, title: string, photo: string}>> */
    private array $metadata = [];

    /** @var array<string, array<string, WaitingFile>> */
    private array $waiting = [];

    public function __construct(
        private readonly InMemoryPhotos $photos,
        private readonly InMemoryOriginals $originals,
    ) {
    }

    public function start(string $directory, array $parts, bool $deletesTakeout, DateTimeImmutable $at): Import
    {
        $last = array_find(
            array_reverse($this->imports),
            static fn (Import $import): bool => $import->directory === $directory,
        );
        if ($last !== null && $last->finishedAt === null) {
            return $this->counted($last->id);
        }
        $isGoingOn = $last !== null && $last->failedParts !== [];
        $id = $isGoingOn ? $last->id : Uuid7::at($at);
        if ($isGoingOn) {
            foreach ($this->parts[$id] as $path => $part) {
                if ($part['problem'] !== null) {
                    $this->parts[$id][$path] = ['attempts' => 0, 'problem' => null] + $part;
                }
            }
        } else {
            $this->parts[$id] = [];
            foreach ($parts as $part) {
                $this->parts[$id][$part->path] = [
                    'part' => $part, 'attempts' => 0, 'isRead' => false, 'problem' => null,
                ];
            }
            ksort($this->parts[$id], SORT_STRING);
        }
        $this->imports[$id] = new Import(
            $id,
            $directory,
            $deletesTakeout,
            $isGoingOn ? $last->requestedAt : $at,
            count($this->parts[$id]),
        );

        return $this->counted($id);
    }

    public function unfinished(): ?Import
    {
        $import = array_find($this->imports, static fn (Import $import): bool => $import->finishedAt === null);

        return $import === null ? null : $this->counted($import->id);
    }

    public function nextPart(string $importId): ?TakeoutPart
    {
        foreach ($this->parts[$importId] ?? [] as $path => $part) {
            if ($part['isRead'] || $part['problem'] !== null) {
                continue;
            }
            if ($part['attempts'] >= self::ATTEMPTS) {
                $this->parts[$importId][$path]['problem'] = 'the service was stopped each time while reading it';
                continue;
            }
            ++$this->parts[$importId][$path]['attempts'];

            return $part['part'];
        }

        return null;
    }

    public function partRead(string $importId, TakeoutPart $part, DateTimeImmutable $at): void
    {
        if (isset($this->parts[$importId][$part->path])) {
            $this->parts[$importId][$part->path]['isRead'] = true;
            $this->parts[$importId][$part->path]['problem'] = null;
        }
    }

    public function partFailed(string $importId, TakeoutPart $part, string $why): void
    {
        if (isset($this->parts[$importId][$part->path])) {
            $this->parts[$importId][$part->path]['problem'] = $why;
        }
    }

    public function describes(string $importId, string $folder, string $metadata, string $title, string $photoId): void
    {
        $this->metadata[$importId]["$folder/$metadata"] = [
            'folder' => $folder, 'name' => $metadata, 'title' => $title, 'photo' => $photoId,
        ];
    }

    /** What described the new photo describes the known one. */
    public function join(string $knownId, string $newId): void
    {
        foreach ($this->metadata as $importId => $files) {
            foreach ($files as $key => $file) {
                if ($file['photo'] === $newId) {
                    $this->metadata[$importId][$key] = ['photo' => $knownId] + $file;
                }
            }
        }
    }

    public function photoDescribedBy(string $importId, string $folder, string $metadata): ?string
    {
        return $this->metadata[$importId]["$folder/$metadata"]['photo'] ?? null;
    }

    public function photoDescribedByStart(string $importId, string $folder, string $start): ?string
    {
        return self::only(array_filter(
            $this->metadata[$importId] ?? [],
            static fn (array $file): bool => $file['folder'] === $folder && str_starts_with($file['name'], $start),
        ));
    }

    public function photoTitled(string $importId, string $title): ?string
    {
        return self::only(array_filter(
            $this->metadata[$importId] ?? [],
            static fn (array $file): bool => $file['title'] === $title,
        ));
    }

    public function wait(string $importId, WaitingFile $file): void
    {
        $this->waiting[$importId]["$file->folder/$file->name"] = $file;
    }

    public function takeWaitingFor(string $importId, string $folder, string $metadata): ?WaitingFile
    {
        foreach ($this->waiting[$importId] ?? [] as $key => $file) {
            if ($file->folder === $folder && TakeoutNames::metadataOf($file->name) === $metadata) {
                unset($this->waiting[$importId][$key]);

                return $file;
            }
        }

        return null;
    }

    public function waiting(string $importId): array
    {
        $files = array_values($this->waiting[$importId] ?? []);
        usort($files, static fn (WaitingFile $a, WaitingFile $b): int => [$a->folder, $a->name]
            <=> [$b->folder, $b->name]);

        return $files;
    }

    public function finish(string $importId, ImportReport $report, DateTimeImmutable $at): Import
    {
        $import = $this->counted($importId);
        $finished = new Import(
            $import->id,
            $import->directory,
            $import->deletesTakeout,
            $import->requestedAt,
            $import->parts,
            $import->partsRead,
            $import->failedParts,
            $import->newPhotos,
            $import->photos,
            $import->withoutThumbnail,
            $report,
            $at,
            $import->newOriginals,
            $import->originals,
        );
        $this->imports[$finished->id] = $finished;
        if ($import->failedParts === []) {
            unset($this->metadata[$importId], $this->waiting[$importId]);
        }

        return $finished;
    }

    public function latest(int $first): array
    {
        return array_map(
            fn (Import $import): Import => $this->counted($import->id),
            array_slice(array_values(array_reverse($this->imports)), 0, $first),
        );
    }

    /** The import with its counts as they are now; a finished one as it was at its end. */
    private function counted(string $id): Import
    {
        $import = $this->imports[$id] ?? throw new RuntimeException("The import $id went missing");
        if ($import->finishedAt !== null) {
            return $import;
        }
        $failed = [];
        $read = 0;
        foreach ($this->parts[$id] as $path => $part) {
            $read += (int) $part['isRead'];
            if ($part['problem'] !== null) {
                $failed[$path] = $part['problem'];
            }
        }
        $counts = $this->photos->countsOf($id);
        $originals = $this->originals->countsOf($id);

        return new Import(
            $import->id,
            $import->directory,
            $import->deletesTakeout,
            $import->requestedAt,
            $import->parts,
            $read,
            $failed,
            $counts['new'],
            $counts['all'],
            $counts['withoutThumbnail'],
            newOriginals: $originals['new'],
            originals: $originals['all'],
        );
    }

    /** @param array<array{folder: string, name: string, title: string, photo: string}> $files */
    private static function only(array $files): ?string
    {
        $photos = array_values(array_unique(array_column($files, 'photo')));

        return count($photos) === 1 ? $photos[0] : null;
    }
}
