<?php

declare(strict_types=1);

namespace App\Infrastructure\Takeout;

use App\Domain\NoSuchDirectory;
use App\Domain\TakeoutFile;
use App\Domain\TakeoutNames;
use App\Domain\TakeoutPart;
use App\Domain\TakeoutReader;
use App\Domain\Takeouts;
use App\Domain\UnreadablePart;
use League\Flysystem\FilesystemException;
use League\Flysystem\FilesystemOperator;
use RuntimeException;
use Safe\Exceptions\FilesystemException as LocalFileException;
use ZipArchive;

use function Safe\fclose;
use function Safe\filesize;
use function Safe\fopen;
use function Safe\fread;
use function Safe\fwrite;
use function Safe\glob;
use function Safe\hash_file;
use function Safe\mkdir;
use function Safe\stream_copy_to_stream;
use function Safe\unlink;

/**
 * The Takeouts in the service's own folder of the hub's files (`photos/imports/<name>/`), read through
 * Flysystem (rooted at the `photos` folder). A part is some gigabytes: it is copied to a folder on
 * this machine's disk, its files are taken out one by one, and nothing stays there.
 */
final readonly class FilesTakeouts implements Takeouts
{
    public const string FOLDER = 'photos';

    /** the largest metadata file read; a real one has about a kilobyte */
    private const int MAX_JSON = 5 * 1024 * 1024;

    private const int CHUNK = 1024 * 1024;

    /** what a Takeout holds beside photos: its own web page */
    private const array NO_MEDIA = ['html', 'htm', 'txt', 'csv'];

    /** @param string $work a folder of its own: everything in it is deleted before and after a part */
    public function __construct(private FilesystemOperator $files, private string $work)
    {
    }

    public function parts(string $directory): array|NoSuchDirectory
    {
        $inFolder = self::inFolder($directory);
        if ($inFolder === null) {
            return new NoSuchDirectory($directory);
        }
        $parts = [];
        try {
            foreach ($this->files->listContents($inFolder)->sortByPath() as $found) {
                if ($found->isFile()) {
                    $parts[] = new TakeoutPart(
                        self::FOLDER . '/' . $found->path(),
                        $this->files->fileSize($found->path()),
                    );
                }
            }
        } catch (FilesystemException $exception) {
            throw new RuntimeException("The directory $directory could not be read", 0, $exception);
        }

        return $parts === [] ? new NoSuchDirectory($directory) : $parts;
    }

    public function read(TakeoutPart $part, TakeoutReader $reader): ?UnreadablePart
    {
        $inFolder = self::inFolder($part->path);
        if ($inFolder === null) {
            return new UnreadablePart('it is not in the folder of the imports');
        }
        $this->clear();
        try {
            if (!$this->files->fileExists($inFolder)) {
                return new UnreadablePart('it is gone');
            }
            $file = $this->fetch($inFolder, $part);
            if (!$part->isZip()) {
                $reader->media(new TakeoutFile('', $part->name(), $file, hash_file('sha256', $file), $part->bytes));

                return null;
            }

            return $this->unpack($file, $reader);
        } catch (FilesystemException $exception) {
            throw new RuntimeException("The part $part->path could not be fetched", 0, $exception);
        } finally {
            $this->clear();
        }
    }

    public function delete(string $directory): void
    {
        $inFolder = self::inFolder($directory);
        if ($inFolder === null) {
            return;
        }
        try {
            $this->files->deleteDirectory($inFolder);
        } catch (FilesystemException $exception) {
            throw new RuntimeException("The directory $directory could not be deleted", 0, $exception);
        }
    }

    /** @throws FilesystemException */
    private function fetch(string $path, TakeoutPart $part): string
    {
        $file = "$this->work/part" . self::ending($part->name());
        $from = $this->files->readStream($path);
        try {
            $to = fopen($file, 'wb');
            stream_copy_to_stream($from, $to);
            fclose($to);
        } finally {
            if (is_resource($from)) {
                fclose($from);
            }
        }
        // a connection that broke is no damaged part: this throws, so the part is tried again
        if (filesize($file) !== $part->bytes) {
            throw new RuntimeException("Only a part of $part->path arrived");
        }

        return $file;
    }

    private function unpack(string $file, TakeoutReader $reader): ?UnreadablePart
    {
        $zip = new ZipArchive();
        if ($zip->open($file, ZipArchive::RDONLY) !== true) {
            return new UnreadablePart('it is no ZIP file, or a damaged one');
        }
        try {
            $media = [];
            for ($index = 0; $index < $zip->numFiles; ++$index) {
                $path = $zip->getNameIndex($index);
                if ($path === false || str_ends_with($path, '/')) {
                    continue;
                }
                $path = mb_scrub($path);
                $slash = strrpos($path, '/');
                $folder = $slash === false ? '' : substr($path, 0, $slash);
                $name = $slash === false ? $path : substr($path, $slash + 1);
                if (!TakeoutNames::isJson($name)) {
                    $media[$index] = [$folder, $name];
                    continue;
                }
                $stat = $zip->statIndex($index);
                if ($stat !== false && $stat['size'] > self::MAX_JSON) {
                    continue;
                }
                $text = @$zip->getFromIndex($index);
                if ($stat === false || $text === false || crc32($text) !== $stat['crc']) {
                    return self::damaged($path);
                }
                $reader->json($folder, $name, $text);
            }
            foreach ($media as $index => [$folder, $name]) {
                if (in_array(ltrim(self::ending($name), '.'), self::NO_MEDIA, true)) {
                    continue;
                }
                $taken = "$this->work/file" . self::ending($name);
                $sha256 = $this->take($zip, $index, $taken);
                if ($sha256 === null) {
                    return self::damaged("$folder/$name");
                }
                $reader->media(new TakeoutFile($folder, $name, $taken, $sha256, filesize($taken)));
                $this->clear('file*');
            }

            return null;
        } finally {
            $zip->close();
        }
    }

    /**
     * One file of the ZIP file written to the disk: its SHA-256, or null when it is not whole. PHP only
     * warns of a wrong checksum, so it is counted here.
     */
    private function take(ZipArchive $zip, int $index, string $file): ?string
    {
        $stat = $zip->statIndex($index);
        $from = $zip->getStreamIndex($index);
        if ($stat === false || $from === false) {
            return null;
        }
        $checksum = hash_init('crc32b');
        $sha256 = hash_init('sha256');
        $to = fopen($file, 'wb');
        try {
            while (!feof($from)) {
                $bytes = @fread($from, self::CHUNK);
                hash_update($checksum, $bytes);
                hash_update($sha256, $bytes);
                fwrite($to, $bytes);
            }
        } catch (LocalFileException) {
            return null;
        } finally {
            fclose($to);
            fclose($from);
        }

        return hexdec(hash_final($checksum)) === $stat['crc'] ? hash_final($sha256) : null;
    }

    private function clear(string $which = '*'): void
    {
        if (!is_dir($this->work)) {
            mkdir($this->work, 0o755, true);
        }
        foreach (glob("$this->work/$which") as $file) {
            unlink($file);
        }
    }

    private static function damaged(string $path): UnreadablePart
    {
        return new UnreadablePart("$path in it is damaged");
    }

    /** The ending with its dot, in lower case; only letters and digits, so it can stand in a file's name. */
    private static function ending(string $name): string
    {
        $dot = strrpos($name, '.');
        $ending = $dot === false ? '' : strtolower(substr($name, $dot + 1));

        return $ending !== '' && ctype_alnum($ending) ? ".$ending" : '';
    }

    /** `photos/imports/x` → `imports/x`; null for a path outside the imports. */
    private static function inFolder(string $path): ?string
    {
        $start = self::FOLDER . '/imports/';
        if (!str_starts_with($path, $start)) {
            return null;
        }
        foreach (explode('/', substr($path, strlen($start))) as $segment) {
            if ($segment === '' || $segment === '.' || $segment === '..') {
                return null;
            }
        }

        return substr($path, strlen(self::FOLDER) + 1);
    }
}
