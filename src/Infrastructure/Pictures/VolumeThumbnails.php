<?php

declare(strict_types=1);

namespace App\Infrastructure\Pictures;

use App\Domain\Thumbnails;
use League\Flysystem\FilesystemException;
use League\Flysystem\FilesystemOperator;
use RuntimeException;
use ZipArchive;

use function Safe\fclose;
use function Safe\file_get_contents;
use function Safe\file_put_contents;
use function Safe\fopen;
use function Safe\mkdir;
use function Safe\preg_match;
use function Safe\rename;
use function Safe\tempnam;
use function Safe\unlink;

/**
 * The thumbnails as files in a folder of their own (a volume on the hub), and their packs, ZIP files
 * in the hub's files (`photos/thumbnails/…`): the volume is in no backup, the hub's files are kept.
 */
final readonly class VolumeThumbnails implements Thumbnails
{
    private const string PACKS = 'thumbnails';

    public function __construct(private string $folder, private FilesystemOperator $files)
    {
    }

    public function keep(string $webp): string
    {
        $id = self::idOf($webp);
        $file = $this->fileOf($id);
        if (!is_file($file)) {
            if (!is_dir(dirname($file))) {
                mkdir(dirname($file), 0o755, true);
            }
            // written under another name first: a file that is there is whole
            file_put_contents("$file.new", $webp);
            rename("$file.new", $file);
        }

        return $id;
    }

    public function get(string $id): ?string
    {
        return self::isId($id) && is_file($this->fileOf($id)) ? file_get_contents($this->fileOf($id)) : null;
    }

    public function backUp(array $ids, string $pack): void
    {
        $file = tempnam(sys_get_temp_dir(), 'pack');
        try {
            $zip = new ZipArchive();
            if ($zip->open($file, ZipArchive::OVERWRITE) !== true) {
                throw new RuntimeException("The pack $pack could not be written");
            }
            foreach ($ids as $id) {
                $zip->addFromString("$id.webp", $this->get($id) ?? throw new RuntimeException("No thumbnail $id"));
                $zip->setCompressionName("$id.webp", ZipArchive::CM_STORE);
            }
            if (!$zip->close()) {
                throw new RuntimeException("The pack $pack could not be written");
            }
            $stream = fopen($file, 'rb');
            $name = str_ends_with($pack, '.zip') ? $pack : "$pack.zip";
            $this->files->writeStream(self::PACKS . "/$name", $stream);
            // the client may have closed it already
            if (is_resource($stream)) {
                fclose($stream);
            }
        } catch (FilesystemException $exception) {
            throw new RuntimeException("The pack $pack could not be saved to the hub's files", 0, $exception);
        } finally {
            unlink($file);
        }
    }

    public function restore(): int
    {
        $missing = 0;
        try {
            foreach ($this->files->listContents(self::PACKS, true) as $found) {
                if ($found->isFile()) {
                    $missing += $this->unpack($found->path());
                }
            }
        } catch (FilesystemException $exception) {
            throw new RuntimeException("The packs in the hub's files could not be read", 0, $exception);
        }

        return $missing;
    }

    /** @throws FilesystemException */
    private function unpack(string $pack): int
    {
        $file = tempnam(sys_get_temp_dir(), 'pack');
        try {
            file_put_contents($file, $this->files->readStream($pack));
            $zip = new ZipArchive();
            if ($zip->open($file, ZipArchive::RDONLY) !== true) {
                throw new RuntimeException("The pack $pack is damaged");
            }
            $missing = 0;
            for ($index = 0; $index < $zip->numFiles; ++$index) {
                $webp = $zip->getFromIndex($index);
                if ($webp === false) {
                    throw new RuntimeException("The pack $pack is damaged");
                }
                if (!is_file($this->fileOf(self::idOf($webp)))) {
                    $this->keep($webp);
                    ++$missing;
                }
            }
            $zip->close();

            return $missing;
        } finally {
            unlink($file);
        }
    }

    /** @return non-empty-string */
    private static function idOf(string $webp): string
    {
        return substr(hash('sha256', $webp), 0, 32);
    }

    private static function isId(string $id): bool
    {
        return preg_match('/^[0-9a-f]{32}$/', $id) === 1;
    }

    private function fileOf(string $id): string
    {
        return "$this->folder/" . substr($id, 0, 2) . "/$id.webp";
    }
}
