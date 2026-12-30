<?php

declare(strict_types=1);

namespace App\Infrastructure\InMemory;

use App\Domain\OriginalFiles;
use App\Domain\RefusedFile;
use App\Domain\StoredFile;
use RuntimeException;

/**
 * The originals' files in memory, for the application tests: nothing is done before `finish()`, as when
 * the hub's files are slow. A file with `too large` in its name is refused.
 */
final class InMemoryOriginalFiles implements OriginalFiles
{
    /** @var array<string, array{sha256: string, id: string}> by path */
    private array $files = [];

    /** @var list<array{sha256: string, from: ?string, to: string}> what is under way; stored when `from` is null */
    private array $underWay = [];

    /** how many files were sent here to be stored */
    public int $sent = 0;

    public bool $isDown = false;

    public function clear(): void
    {
        $this->underWay = [];
    }

    public function store(string $sha256, string $file, string $path): void
    {
        ++$this->sent;
        $this->underWay[] = ['sha256' => $sha256, 'from' => null, 'to' => $path];
    }

    public function move(string $sha256, string $from, string $to): void
    {
        $this->underWay[] = ['sha256' => $sha256, 'from' => $from, 'to' => $to];
    }

    public function ended(): array
    {
        return [];
    }

    public function finish(): array
    {
        if ($this->isDown) {
            throw new RuntimeException('The files are out of reach');
        }
        $ended = array_map($this->end(...), $this->underWay);
        $this->underWay = [];

        return $ended;
    }

    /** @return array<string, string> the checksum of each file, by path */
    public function all(): array
    {
        $files = array_map(static fn (array $file): string => $file['sha256'], $this->files);
        ksort($files);

        return $files;
    }

    /** @param array{sha256: string, from: ?string, to: string} $asked */
    private function end(array $asked): StoredFile|RefusedFile
    {
        ['sha256' => $sha256, 'from' => $from, 'to' => $to] = $asked;
        if (str_contains($to, 'too large')) {
            return new RefusedFile($sha256, $to, 'it is too large');
        }
        if (isset($this->files[$to])) {
            return new RefusedFile($sha256, $to, 'another file is there');
        }
        $id = $from === null
            ? sprintf('01b00000-0000-7000-8000-%012d', $this->sent)
            : $this->files[$from]['id'] ?? throw new RuntimeException("There is no $from to move");
        if ($from !== null) {
            unset($this->files[$from]);
        }
        $this->files[$to] = ['sha256' => $sha256, 'id' => $id];

        return new StoredFile($sha256, $to, $id);
    }
}
