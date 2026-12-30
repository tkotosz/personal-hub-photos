<?php

declare(strict_types=1);

namespace App\Infrastructure\InMemory;

use App\Domain\NoSuchDirectory;
use App\Domain\TakeoutFile;
use App\Domain\TakeoutNames;
use App\Domain\TakeoutPart;
use App\Domain\TakeoutReader;
use App\Domain\Takeouts;
use App\Domain\UnreadablePart;
use RuntimeException;

/**
 * Takeouts in memory, for the application tests: each file is its text (a media file without one: its
 * name), and a media file's path is only its name.
 */
final class InMemoryTakeouts implements Takeouts
{
    /** @var array<string, array<string, list<array{string, string, string}>>> directory → part → folder, name, text */
    private array $directories = [];

    /** @var array<string, true> the damaged parts */
    private array $damaged = [];

    public bool $isDown = false;

    /** Puts a file into a part; into no folder when the part is that file. */
    public function put(string $directory, string $part, string $folder, string $name, string $text = ''): void
    {
        $this->directories[$directory][$part][] = [$folder, $name, $text];
    }

    public function damage(string $directory, string $part): void
    {
        $this->directories[$directory][$part] ??= [];
        $this->damaged["$directory/$part"] = true;
    }

    public function repair(string $directory, string $part): void
    {
        unset($this->damaged["$directory/$part"]);
    }

    public function has(string $directory): bool
    {
        return isset($this->directories[$directory]);
    }

    public function parts(string $directory): array|NoSuchDirectory
    {
        $names = array_keys($this->directories[$directory] ?? []);
        sort($names, SORT_STRING);
        $parts = array_map(static fn (string $name): TakeoutPart => new TakeoutPart("$directory/$name", 1), $names);

        return $parts === [] ? new NoSuchDirectory($directory) : $parts;
    }

    public function read(TakeoutPart $part, TakeoutReader $reader): ?UnreadablePart
    {
        if ($this->isDown) {
            throw new RuntimeException('The files are out of reach');
        }
        if (isset($this->damaged[$part->path])) {
            return new UnreadablePart('it is no ZIP file, or a damaged one');
        }
        $files = $this->directories[substr($part->path, 0, -strlen("/{$part->name()}"))][$part->name()] ?? null;
        if ($files === null) {
            return new UnreadablePart('it is gone');
        }
        foreach ($files as [$folder, $name, $text]) {
            if (TakeoutNames::isJson($name)) {
                $reader->json($folder, $name, $text);
            }
        }
        foreach ($files as [$folder, $name, $text]) {
            if (!TakeoutNames::isJson($name)) {
                $content = $text === '' ? $name : $text;
                $reader->media(new TakeoutFile($folder, $name, $name, hash('sha256', $content), strlen($content)));
            }
        }

        return null;
    }

    public function delete(string $directory): void
    {
        unset($this->directories[$directory]);
    }
}
