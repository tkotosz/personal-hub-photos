<?php

declare(strict_types=1);

namespace App\Tests\Support;

use FilesystemIterator;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use SplFileInfo;

use function Safe\mkdir;
use function Safe\rmdir;
use function Safe\unlink;

/** A folder of a test's own on this machine, deleted after it. */
final readonly class Folder
{
    public string $path;

    public function __construct()
    {
        $this->path = sys_get_temp_dir() . '/photos-test-' . bin2hex(random_bytes(6));
        mkdir($this->path);
    }

    public function delete(): void
    {
        foreach ($this->all(RecursiveIteratorIterator::CHILD_FIRST) as $file) {
            $file->isDir() ? rmdir($file->getPathname()) : unlink($file->getPathname());
        }
        rmdir($this->path);
    }

    /** @return list<string> the files in it, as paths in it */
    public function files(): array
    {
        $files = [];
        foreach ($this->all(RecursiveIteratorIterator::LEAVES_ONLY) as $file) {
            if ($file->isFile()) {
                $files[] = substr($file->getPathname(), strlen($this->path) + 1);
            }
        }
        sort($files);

        return $files;
    }

    /**
     * @param RecursiveIteratorIterator::LEAVES_ONLY|RecursiveIteratorIterator::CHILD_FIRST $mode
     * @return iterable<SplFileInfo>
     */
    private function all(int $mode): iterable
    {
        foreach (
            new RecursiveIteratorIterator(
                new RecursiveDirectoryIterator($this->path, FilesystemIterator::SKIP_DOTS),
                $mode,
            ) as $file
        ) {
            if ($file instanceof SplFileInfo) {
                yield $file;
            }
        }
    }
}
