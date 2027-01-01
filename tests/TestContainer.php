<?php

declare(strict_types=1);

namespace App\Tests;

use App\Application\CountPhotos\ReadModel\CountedPhotos;
use App\Application\ListPhotos\ReadModel\ListedPhotos;
use App\Domain\ClipFiles;
use App\Domain\ClipMaker;
use App\Domain\Clips;
use App\Domain\Imports;
use App\Domain\LargePictureFiles;
use App\Domain\LargePictures;
use App\Domain\OriginalFiles;
use App\Domain\Originals;
use App\Domain\Photos;
use App\Domain\Pictures;
use App\Domain\SamePhotos;
use App\Domain\Takeouts;
use App\Domain\Thumbnails;
use App\Infrastructure\InMemory\InMemoryClipFiles;
use App\Infrastructure\InMemory\InMemoryClips;
use App\Infrastructure\InMemory\InMemoryImports;
use App\Infrastructure\InMemory\InMemoryLargePictureFiles;
use App\Infrastructure\InMemory\InMemoryLargePictures;
use App\Infrastructure\InMemory\InMemoryOriginalFiles;
use App\Infrastructure\InMemory\InMemoryOriginals;
use App\Infrastructure\InMemory\InMemoryPhotos;
use App\Infrastructure\InMemory\InMemorySamePhotos;
use App\Infrastructure\InMemory\InMemoryTakeouts;
use App\Infrastructure\InMemory\InMemoryThumbnails;
use App\Infrastructure\InMemory\NamedClips;
use App\Infrastructure\InMemory\NamedPictures;
use App\Tests\Support\MovedClock;
use PDO;
use Psr\Clock\ClockInterface;
use Psr\Log\LoggerInterface;
use Psr\Log\NullLogger;
use Tkotosz\Container\Container;
use Turnout\Kernel;
use Turnout\Trace\Traces;

/**
 * The application's own container (config/services.php, as the kernel boots it) with stores in memory
 * in place of PostgreSQL, the hub's files and the tools that read pictures, and an SQLite database in
 * memory with the service's tables for what reads the database directly (health, metrics): what the
 * application tests (Behat calls `create()` for each scenario, behat.php), the port tests and the
 * end-to-end tests run on. No broker: nothing here sends events.
 */
final class TestContainer
{
    private function __construct()
    {
    }

    /** @param array<string, string|object|null> $services more to put in place (a port test's stand-ins) */
    public static function create(array $services = []): Container
    {
        return self::kernel($services)->container();
    }

    /** @param array<string, string|object|null> $services */
    public static function kernel(array $services = []): Kernel
    {
        $photos = new InMemoryPhotos();
        $originals = new InMemoryOriginals();
        $originalFiles = new InMemoryOriginalFiles();
        $imports = new InMemoryImports($photos, $originals);
        $largePictures = new InMemoryLargePictures($originals, $imports);
        $largePictureFiles = new InMemoryLargePictureFiles();
        $clips = new InMemoryClips($photos, $originals, $imports);
        $clipFiles = new InMemoryClipFiles();
        $clipMaker = new NamedClips();
        $takeouts = new InMemoryTakeouts();
        $pictures = new NamedPictures();
        $thumbnails = new InMemoryThumbnails();
        $clock = new MovedClock();

        return Kernel::boot(dirname(__DIR__), [
            InMemoryPhotos::class => $photos,
            Photos::class => $photos,
            ListedPhotos::class => $photos,
            CountedPhotos::class => $photos,
            InMemoryImports::class => $imports,
            Imports::class => $imports,
            InMemoryOriginals::class => $originals,
            Originals::class => $originals,
            InMemoryOriginalFiles::class => $originalFiles,
            OriginalFiles::class => $originalFiles,
            InMemoryLargePictures::class => $largePictures,
            LargePictures::class => $largePictures,
            SamePhotos::class => new InMemorySamePhotos($photos, $originals, $imports, $largePictures, $clips),
            InMemoryLargePictureFiles::class => $largePictureFiles,
            LargePictureFiles::class => $largePictureFiles,
            InMemoryClips::class => $clips,
            Clips::class => $clips,
            InMemoryClipFiles::class => $clipFiles,
            ClipFiles::class => $clipFiles,
            NamedClips::class => $clipMaker,
            ClipMaker::class => $clipMaker,
            InMemoryTakeouts::class => $takeouts,
            Takeouts::class => $takeouts,
            InMemoryThumbnails::class => $thumbnails,
            Thumbnails::class => $thumbnails,
            NamedPictures::class => $pictures,
            Pictures::class => $pictures,
            MovedClock::class => $clock,
            ClockInterface::class => $clock,
            PDO::class => self::database(),
            // what the service logs, kept out of the tests' output
            LoggerInterface::class => new NullLogger(),
            // no runs kept: a test's failures are its own output
            Traces::class => null,
            ...$services,
        ]);
    }

    /** SQLite in memory with the tables the health and metrics endpoints read. */
    public static function database(): PDO
    {
        $pdo = new PDO('sqlite::memory:', options: [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
        $pdo->exec('CREATE TABLE photos (id TEXT PRIMARY KEY)');
        $pdo->exec('CREATE TABLE import_parts (path TEXT, read_at TEXT, problem TEXT)');
        $pdo->exec('CREATE TABLE outbox (id TEXT PRIMARY KEY)');

        return $pdo;
    }
}
