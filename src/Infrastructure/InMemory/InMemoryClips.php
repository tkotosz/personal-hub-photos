<?php

declare(strict_types=1);

namespace App\Infrastructure\InMemory;

use App\Domain\Clip;
use App\Domain\Clips;
use App\Domain\ClipState;
use App\Domain\WantedClip;
use DateTimeImmutable;

/** The clips in memory: the application tests' store. The contract tests hold it to what PostgreSQL does. */
final class InMemoryClips implements Clips
{
    private const array ASKED_FOR = [
        'againAt' => null, 'failures' => 0, 'sha256' => null, 'fileId' => null, 'problem' => null,
    ];

    /**
     * @var array<string, array{
     *     againAt: ?DateTimeImmutable, failures: int, sha256: ?string, fileId: ?string, problem: ?string,
     * }> by the video's id, in the order they were asked for
     */
    private array $clips = [];

    public function __construct(
        private readonly InMemoryPhotos $photos,
        private readonly InMemoryOriginals $originals,
        private readonly InMemoryImports $imports,
    ) {
    }

    public function want(array $photoIds, DateTimeImmutable $at): void
    {
        foreach ($photoIds as $photoId) {
            if (($this->clips[$photoId]['problem'] ?? null) !== null) {
                unset($this->clips[$photoId]);
            }
            $this->clips[$photoId] ??= self::ASKED_FOR;
        }
    }

    public function next(DateTimeImmutable $at): ?WantedClip
    {
        $isImporting = $this->imports->unfinished() !== null;
        $clips = $this->clips;
        uasort($clips, static fn (array $a, array $b): int => $a['againAt'] <=> $b['againAt']);
        foreach ($clips as $photoId => $clip) {
            $shown = $this->originals->shownFileOf($photoId);
            if (
                $shown?->fileId === null || $shown->path === null || $shown->sha256 === $clip['sha256']
                || $this->photos->get($photoId)?->picture->isForAClip() !== true
                || ($clip['sha256'] !== null && $isImporting)
                || ($clip['againAt'] !== null && $clip['againAt'] > $at)
            ) {
                continue;
            }
            $this->clips[$photoId]['againAt'] = $at->modify('+' . self::WAIT . ' minutes');

            return new WantedClip(
                $photoId,
                $shown->sha256,
                $shown->fileId,
                basename($shown->path),
                $shown->bytes,
            );
        }

        return null;
    }

    public function join(string $knownId, string $newId): void
    {
        if (isset($this->clips[$newId])) {
            $this->clips[$knownId] ??= $this->clips[$newId];
            unset($this->clips[$newId]);
        }
    }

    public function made(WantedClip $wanted, string $fileId): void
    {
        $this->clips[$wanted->photoId] = [
            ...self::ASKED_FOR, 'sha256' => $wanted->sha256, 'fileId' => $fileId,
        ];
    }

    public function failed(WantedClip $wanted, string $why): void
    {
        $clip = $this->clips[$wanted->photoId] ?? self::ASKED_FOR;
        ++$clip['failures'];
        $this->clips[$wanted->photoId] = $clip['failures'] < self::TRIES
            ? $clip
            : [...self::ASKED_FOR, 'sha256' => $wanted->sha256, 'problem' => $why];
    }

    public function hadNoRoom(WantedClip $wanted, DateTimeImmutable $at): void
    {
        $this->clips[$wanted->photoId] = [
            ...$this->clips[$wanted->photoId] ?? self::ASKED_FOR,
            'againAt' => $at->modify('+' . self::WAIT_FOR_ROOM . ' minutes'),
        ];
    }

    public function of(string $photoId): Clip
    {
        $clip = $this->clips[$photoId] ?? null;

        return new Clip(match (true) {
            $clip === null => ClipState::None,
            $clip['fileId'] !== null => ClipState::Ready,
            $clip['problem'] !== null => ClipState::Failed,
            default => ClipState::Waiting,
        }, $clip['fileId'] ?? null);
    }
}
