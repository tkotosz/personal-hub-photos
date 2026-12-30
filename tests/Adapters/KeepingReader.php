<?php

declare(strict_types=1);

namespace App\Tests\Adapters;

use App\Domain\TakeoutFile;
use App\Domain\TakeoutReader;
use PHPUnit\Framework\Assert;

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

    public function media(TakeoutFile $file): void
    {
        $bytes = file_get_contents($file->path);
        Assert::assertSame([hash('sha256', $bytes), strlen($bytes)], [$file->sha256, $file->bytes]);
        $this->read[] = [$file->folder, $file->name, pathinfo($file->path, PATHINFO_EXTENSION) . ": $bytes"];
    }
}
