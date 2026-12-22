<?php

declare(strict_types=1);

namespace App\Domain;

/** What wants the files of a part, one after another: every JSON file first, then the photos and videos. */
interface TakeoutReader
{
    /**
     * @param string $folder the folder in the ZIP file
     * @param string $name the file's name in it
     */
    public function json(string $folder, string $name, string $text): void;

    /**
     * @param string $folder the folder in the ZIP file; empty for a file that is a part of its own
     * @param string $path the file on this machine, there only during this call
     */
    public function media(string $folder, string $name, string $path): void;
}
