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

    /** The file is on this machine only during this call. */
    public function media(TakeoutFile $file): void;
}
