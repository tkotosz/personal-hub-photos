<?php

declare(strict_types=1);

namespace App\Application\ContinueImport\Component;

use App\Domain\Original;
use App\Domain\OriginalFiles;
use App\Domain\OriginalPlace;
use App\Domain\Originals;
use App\Domain\PhotoFile;
use App\Domain\Photos;
use App\Domain\RefusedFile;
use App\Domain\StoredFile;

/**
 * The files of an import kept in the hub's files, as they came. A file kept before is not stored
 * again. One whose photo is not known yet waits in a folder of its own, and is moved once it is. The
 * place of a file is kept before it is stored there, so what was broken off goes on where it was.
 */
final class KeepOriginals
{
    /** @var array<string, bool> what is under way, by the file's checksum: whether it is being stored (or moved) */
    private array $underWay = [];

    /** @var list<RefusedFile> */
    private array $refused = [];

    public function __construct(
        private readonly string $importId,
        private readonly Originals $originals,
        private readonly OriginalFiles $files,
        private readonly Photos $photos,
    ) {
        $files->clear();
    }

    /** Stores a file on this machine that is not stored yet. Its photo can be a guess: it says only where to. */
    public function store(string $sha256, int $bytes, string $name, string $file, ?PhotoFile $of): void
    {
        $place = ($of === null ? null : $this->placeOf($of, $name)) ?? OriginalPlace::waiting($name);
        $original = $this->placed($sha256, $bytes, $place);
        if ($original->path === null && !isset($this->underWay[$sha256])) {
            $this->underWay[$sha256] = true;
            $this->files->store($sha256, $file, $original->place->path);
        }
        $this->move($original);
        $this->keepWhatEnded($this->files->ended());
    }

    /** A file that was given to `store()`, now or in an earlier part, belongs to this photo. */
    public function belongs(string $sha256, string $name, PhotoFile $to): void
    {
        $known = $this->originals->get($sha256);
        if ($known !== null) {
            $this->move($this->placed($sha256, $known->bytes, $this->placeOf($to, $name) ?? $known->place));
            $this->originals->belongs($sha256, $to, $this->importId);
            $this->keepWhatEnded($this->files->ended());
        }
    }

    /** A file that was given to `store()` belongs to no photo of the import. */
    public function belongsToNone(string $sha256, string $name, string $directory): void
    {
        $known = $this->originals->get($sha256);
        if ($known !== null) {
            $this->move($this->placed($sha256, $known->bytes, OriginalPlace::unmatched($directory, $name)));
            $this->keepWhatEnded($this->files->ended());
        }
    }

    /**
     * Waits until every file is stored and moved.
     *
     * @return list<RefusedFile> the files that could not be stored
     */
    public function finish(): array
    {
        do {
            $ended = $this->files->finish();
            // a file whose photo was found while it was on its way is moved after it: that is waited for too
            $this->keepWhatEnded($ended);
        } while ($ended !== []);

        return $this->refused;
    }

    private function placeOf(PhotoFile $of, string $name): ?OriginalPlace
    {
        $photo = $this->photos->get($of->photoId);

        return $photo === null ? null : OriginalPlace::ofPhoto($photo->takenAt, $name);
    }

    /** The original with its place: the one it had, unless the wanted one is better. */
    private function placed(string $sha256, int $bytes, OriginalPlace $wanted): Original
    {
        $known = $this->originals->get($sha256);
        $place = $known === null || $wanted->isBetterThan($known->place)
            ? $this->free($wanted, $sha256)
            : $known->place;
        $this->originals->keep($sha256, $bytes, $place, $this->importId);

        return new Original($sha256, $bytes, $place, $known?->path, $known?->fileId);
    }

    private function free(OriginalPlace $wanted, string $sha256): OriginalPlace
    {
        $place = $wanted;
        for ($number = 2; $this->originals->isTaken($place->path, $sha256); ++$number) {
            $place = $wanted->numbered($number);
        }

        return $place;
    }

    private function move(Original $original): void
    {
        $isInPlace = $original->path === null || $original->path === $original->place->path;
        if (!$isInPlace && !isset($this->underWay[$original->sha256])) {
            $this->underWay[$original->sha256] = false;
            $this->files->move($original->sha256, $original->path, $original->place->path);
        }
    }

    /** @param list<StoredFile|RefusedFile> $ended */
    private function keepWhatEnded(array $ended): void
    {
        foreach ($ended as $file) {
            if ($file instanceof RefusedFile) {
                // one that could not be moved is kept where it was; it stays under way, so nothing tries again
                if ($this->underWay[$file->sha256] ?? false) {
                    $this->refused[] = $file;
                }
                continue;
            }
            unset($this->underWay[$file->sha256]);
            $this->originals->stored($file->sha256, $file->path, $file->fileId);
            $stored = $this->originals->get($file->sha256);
            if ($stored !== null) {
                $this->move($stored);
            }
        }
    }
}
