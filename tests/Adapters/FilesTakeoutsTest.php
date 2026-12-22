<?php

declare(strict_types=1);

namespace App\Tests\Adapters;

use App\Domain\NoSuchDirectory;
use App\Domain\TakeoutPart;
use App\Domain\TakeoutReader;
use App\Domain\UnreadablePart;
use App\Infrastructure\Takeout\FilesTakeouts;
use App\Tests\Support\Folder;
use League\Flysystem\Filesystem;
use League\Flysystem\InMemory\InMemoryFilesystemAdapter;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use RuntimeException;
use ZipArchive;

use function Safe\file_get_contents;
use function Safe\unlink;

/** The Takeouts read from the hub's files: real ZIP files, in a file system in memory. */
final class FilesTakeoutsTest extends TestCase
{
    private Folder $folder;
    private Filesystem $files;
    private FilesTakeouts $takeouts;

    protected function setUp(): void
    {
        $this->folder = new Folder();
        $this->files = new Filesystem(new InMemoryFilesystemAdapter());
        $this->takeouts = new FilesTakeouts($this->files, "{$this->folder->path}/work");
    }

    protected function tearDown(): void
    {
        $this->folder->delete();
    }

    public function testThePartsAreTheFilesOfTheDirectoryByName(): void
    {
        $this->files->write('imports/spring/2.zip', '22');
        $this->files->write('imports/spring/1.zip', '1');
        $this->files->write('imports/spring/deeper/3.zip', '3');
        $this->files->write('imports/summer/4.zip', '4');

        self::assertEquals(
            [new TakeoutPart('photos/imports/spring/1.zip', 1), new TakeoutPart('photos/imports/spring/2.zip', 2)],
            $this->takeouts->parts('photos/imports/spring'),
        );
    }

    #[DataProvider('noDirectories')]
    public function testAnyOtherDirectoryIsNone(string $directory): void
    {
        $this->files->write('imports/spring/1.zip', '1');
        $this->files->write('thumbnails/1.zip', '1');

        self::assertEquals(new NoSuchDirectory($directory), $this->takeouts->parts($directory));
    }

    /** @return iterable<array{string}> */
    public static function noDirectories(): iterable
    {
        yield ['photos/imports/winter'];
        yield ['photos/imports'];
        yield ['photos/imports/'];
        yield ['photos/thumbnails'];
        yield ['photos/imports/../thumbnails'];
        yield ['mail/imports/spring'];
        yield [''];
    }

    public function testAZipFileGivesItsJsonFirstAndNothingStaysHere(): void
    {
        $part = $this->part('1.zip', $this->zip([
            'Takeout/archive_browser.html' => '<html>',
            'Takeout/Photos/2026/beach.jpg' => 'the beach',
            'Takeout/Photos/2026/beach.jpg.supplemental-metadata.json' => '{"a": 1}',
            'Takeout/Photos/2026/ő/tó.JPG' => 'the lake',
        ]));
        $reader = self::reader();

        self::assertNull($this->takeouts->read($part, $reader));

        self::assertSame([
            ['Takeout/Photos/2026', 'beach.jpg.supplemental-metadata.json', '{"a": 1}'],
            ['Takeout/Photos/2026', 'beach.jpg', 'jpg: the beach'],
            ['Takeout/Photos/2026/ő', 'tó.JPG', 'jpg: the lake'],
        ], $reader->read);
        self::assertSame([], $this->folder->files());
    }

    public function testAPartThatIsAVideoIsGivenAsItIs(): void
    {
        $reader = self::reader();

        self::assertNull($this->takeouts->read($this->part('show-002.mp4', 'the show'), $reader));

        self::assertSame([['', 'show-002.mp4', 'mp4: the show']], $reader->read);
        self::assertSame([], $this->folder->files());
    }

    public function testADamagedPartAndOneThatIsGoneAreUnreadable(): void
    {
        $gone = new TakeoutPart('photos/imports/spring/9.zip', 1);
        // stored, not compressed: a changed byte is found by its checksum only
        $zip = str_replace('the beach', 'the bench', $this->zip(['a/beach.jpg' => 'the beach']));
        $json = str_replace('"a": 1', '"a": 2', $this->zip(['a/beach.jpg.json' => '{"a": 1}']));

        self::assertEquals(new UnreadablePart('it is gone'), $this->takeouts->read($gone, self::reader()));
        self::assertEquals(
            new UnreadablePart('it is no ZIP file, or a damaged one'),
            $this->takeouts->read($this->part('1.zip', 'no zip'), self::reader()),
        );
        self::assertEquals(
            new UnreadablePart('a/beach.jpg in it is damaged'),
            $this->takeouts->read($this->part('2.zip', $zip), self::reader()),
        );
        self::assertEquals(
            new UnreadablePart('a/beach.jpg.json in it is damaged'),
            $this->takeouts->read($this->part('3.zip', $json), self::reader()),
        );
    }

    public function testAPartOfWhichNotAllArrivedThrows(): void
    {
        $this->part('1.zip', 'half');

        $this->expectException(RuntimeException::class);
        $this->takeouts->read(new TakeoutPart('photos/imports/spring/1.zip', 8), self::reader());
    }

    public function testADirectoryIsDeletedWithItsParts(): void
    {
        $this->part('1.zip', '1');
        $this->files->write('thumbnails/1.zip', '1');

        $this->takeouts->delete('photos/imports/spring');
        $this->takeouts->delete('photos/thumbnails');

        self::assertFalse($this->files->fileExists('imports/spring/1.zip'));
        self::assertTrue($this->files->fileExists('thumbnails/1.zip'));
    }

    private function part(string $name, string $bytes): TakeoutPart
    {
        $this->files->write("imports/spring/$name", $bytes);

        return new TakeoutPart("photos/imports/spring/$name", strlen($bytes));
    }

    /** @param array<string, string> $files */
    private function zip(array $files): string
    {
        $path = "{$this->folder->path}/made.zip";
        $zip = new ZipArchive();
        self::assertTrue($zip->open($path, ZipArchive::CREATE | ZipArchive::OVERWRITE));
        foreach ($files as $name => $bytes) {
            $zip->addFromString($name, $bytes);
            $zip->setCompressionName($name, ZipArchive::CM_STORE);
        }
        $zip->close();
        $bytes = file_get_contents($path);
        unlink($path);

        return $bytes;
    }

    private static function reader(): KeepingReader
    {
        return new KeepingReader();
    }
}
