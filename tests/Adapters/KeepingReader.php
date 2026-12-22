<?php

declare(strict_types=1);

namespace App\Tests\Adapters;

use App\Domain\TakeoutReader;

use function Safe\file_get_contents;

/** A reader that keeps what it was given: folder, name, and the text (of a media file with its ending first). */
final class KeepingReader implements TakeoutReader
{
    /** @var list<array{string, string, string}> */
    public array $read = [];

    public function json(string $folder, string $name, string $text): void
    {
        $this->read[] = [$folder, $name, $text];
    }

    public function media(string $folder, string $name, string $path): void
    {
        $this->read[] = [$folder, $name, pathinfo($path, PATHINFO_EXTENSION) . ': ' . file_get_contents($path)];
    }
}
