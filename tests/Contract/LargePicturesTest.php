<?php

declare(strict_types=1);

namespace App\Tests\Contract;

use App\Domain\ImportReport;
use App\Domain\Imports;
use App\Domain\LargePictures;
use App\Domain\OriginalPlace;
use App\Domain\OriginalRole;
use App\Domain\Originals;
use App\Domain\PhotoFile;
use App\Domain\Photos;
use App\Domain\TakeoutPart;
use App\Domain\WantedPicture;
use App\Infrastructure\InMemory\InMemoryImports;
use App\Infrastructure\InMemory\InMemoryLargePictures;
use App\Infrastructure\InMemory\InMemoryOriginals;
use App\Infrastructure\InMemory\InMemoryPhotos;
use App\Infrastructure\Postgres\PostgresImports;
use App\Infrastructure\Postgres\PostgresLargePictures;
use App\Infrastructure\Postgres\PostgresOriginals;
use App\Infrastructure\Postgres\PostgresPhotos;
use App\Infrastructure\Postgres\Store;
use App\Tests\Support\GoogleJson;
use App\Tests\Support\PostgresSchema;
use Closure;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Safe\DateTimeImmutable;
use Tkotosz\CloudEventsOutbox\EventRecorder;
use Tkotosz\CloudEventsOutbox\Pdo\PdoOutbox;

/** A contract test: the same cases for the large pictures in memory and in PostgreSQL (see PhotosTest). */
final class LargePicturesTest extends TestCase
{
    private const string FIRST = '01b00000-0000-7000-8000-000000000001';
    private const string SECOND = '01b00000-0000-7000-8000-000000000002';
    private const string PICTURE = '01b00000-0000-7000-8000-0000000000aa';

    private static ?PostgresSchema $schema = null;

    /** @return iterable<string, array{Closure(): array{LargePictures, Originals, Photos, Imports}}> */
    public static function adapters(): iterable
    {
        yield 'in memory' => [static function (): array {
            $photos = new InMemoryPhotos();
            $originals = new InMemoryOriginals();
            $imports = new InMemoryImports($photos, $originals);

            return [new InMemoryLargePictures($originals, $imports), $originals, $photos, $imports];
        }];
        yield 'PostgreSQL' => [static function (): array {
            self::$schema = PostgresSchema::create();
            $store = new Store(self::$schema->pdo);
            $events = new EventRecorder(new PdoOutbox(self::$schema->pdo), 'photos');

            return [
                new PostgresLargePictures($store),
                new PostgresOriginals($store),
                new PostgresPhotos($store),
                new PostgresImports($store, $events),
            ];
        }];
    }

    protected function tearDown(): void
    {
        self::$schema?->drop();
        self::$schema = null;
    }

    /** @param Closure(): array{LargePictures, Originals, Photos, Imports} $adapter */
    #[DataProvider('adapters')]
    public function testTheOneAskedForFirstIsGivenOutOnceItsFileIsStored(Closure $adapter): void
    {
        [$pictures, $originals, $photos] = $adapter();
        [$beach, $lake] = [self::photo($photos, 'beach'), self::photo($photos, 'lake')];
        $pictures->want([$lake], self::at('10:00'));
        $pictures->want([$beach], self::at('10:01'));
        self::assertNull($pictures->next(self::at('10:02')), 'neither has a file');

        $originals->keep(hash('sha256', 'not stored'), 1, OriginalPlace::at('a/lake.jpg'), self::FIRST);
        $originals->belongs(hash('sha256', 'not stored'), new PhotoFile($lake, OriginalRole::Own), self::FIRST);
        $ofBeach = self::original($originals, $beach, 'beach.jpg', 1);
        self::assertEquals($ofBeach, $pictures->next(self::at('10:02')));

        $originals->stored(hash('sha256', 'not stored'), 'a/lake.jpg', self::fileId(2));
        self::assertEquals(
            new WantedPicture($lake, hash('sha256', 'not stored'), self::fileId(2), 'lake.jpg'),
            $pictures->next(self::at('10:02')),
        );
        self::assertNull($pictures->next(self::at('10:11')), 'both are begun');
        self::assertEquals($lake, $pictures->next(self::at('10:12'))?->photoId, 'broken off: given out again');
    }

    /** @param Closure(): array{LargePictures, Originals, Photos, Imports} $adapter */
    #[DataProvider('adapters')]
    public function testAPictureIsKeptAndAskedForAgainStaysAsItIs(Closure $adapter): void
    {
        [$pictures, $originals, $photos] = $adapter();
        $photo = self::photo($photos, 'beach');
        $wanted = self::original($originals, $photo, 'beach.jpg', 1);
        self::assertSame([], $pictures->filesOf([$photo]));
        self::assertSame([], $pictures->filesOf(['no id']));
        self::assertSame([], $pictures->filesOf([]));

        $pictures->want([$photo], self::at('10:00'));
        self::assertSame([], $pictures->filesOf([$photo]));
        $pictures->next(self::at('10:00'));
        $pictures->made($wanted, self::PICTURE);
        $pictures->want([$photo], self::at('11:00'));

        self::assertSame([$photo => self::PICTURE], $pictures->filesOf([$photo]));
        self::assertNull($pictures->next(self::at('12:00')));
    }

    /** @param Closure(): array{LargePictures, Originals, Photos, Imports} $adapter */
    #[DataProvider('adapters')]
    public function testOneThatFailedIsTriedAgainOnlyWhenItIsAskedForAgain(Closure $adapter): void
    {
        [$pictures, $originals, $photos] = $adapter();
        $photo = self::photo($photos, 'beach');
        $wanted = self::original($originals, $photo, 'beach.jpg', 1);
        $pictures->want([$photo], self::at('10:00'));
        $pictures->next(self::at('10:00'));
        $pictures->failed($wanted, 'its file could not be read');
        self::assertSame([], $pictures->filesOf([$photo]));
        self::assertNull($pictures->next(self::at('12:00')));

        $pictures->want([$photo], self::at('12:00'));

        self::assertEquals($wanted, $pictures->next(self::at('12:00')));
    }

    /** @param Closure(): array{LargePictures, Originals, Photos, Imports} $adapter */
    #[DataProvider('adapters')]
    public function testAnotherOriginalHasThePictureMadeAgainWhenNoImportRuns(Closure $adapter): void
    {
        [$pictures, $originals, $photos, $imports] = $adapter();
        $photo = self::photo($photos, 'beach');
        $own = self::original($originals, $photo, 'beach.jpg', 1);
        self::original($originals, $photo, 'beach.mp4', 3, OriginalRole::Clip);
        $pictures->want([$photo], self::at('10:00'));
        $pictures->next(self::at('10:00'));
        $pictures->made($own, self::PICTURE);

        $part = new TakeoutPart('photos/imports/a/1.zip', 1);
        $import = $imports->start('photos/imports/a', [$part], false, self::at('11:00'));
        $edited = self::original($originals, $photo, 'beach-edited.jpg', 2, OriginalRole::Edited, self::SECOND);
        self::assertNull($pictures->next(self::at('11:00')), 'the import can bring another still');
        $imports->finish($import->id, new ImportReport(0, 0, []), self::at('11:30'));

        self::assertEquals($edited, $pictures->next(self::at('11:30')));
        self::assertSame([$photo => self::PICTURE], $pictures->filesOf([$photo]), 'the old one stays until then');
    }

    /** @param Closure(): array{LargePictures, Originals, Photos, Imports} $adapter */
    #[DataProvider('adapters')]
    public function testThePicturesOfManyAreReadAtOnce(Closure $adapter): void
    {
        [$pictures, $originals, $photos] = $adapter();
        [$beach, $lake, $pier] = array_map(
            static fn (string $name): string => self::photo($photos, $name),
            ['beach', 'lake', 'pier'],
        );
        $pictures->want([$beach, $lake, $pier], self::at('10:00'));
        $pictures->made(self::original($originals, $beach, 'beach.jpg', 1), self::fileId(3));
        $pictures->made(self::original($originals, $pier, 'pier.jpg', 2), self::PICTURE);

        $files = $pictures->filesOf([$pier, 'no id', $lake, $beach]);

        ksort($files);
        $expected = [$beach => self::fileId(3), $pier => self::PICTURE];
        ksort($expected);
        self::assertSame($expected, $files);
        self::assertSame([$pier => self::PICTURE], $pictures->filesOf([$pier]));
    }

    private static function photo(Photos $photos, string $name): string
    {
        return $photos->keep(GoogleJson::metadata($name, "$name.jpg"), self::FIRST, self::at('09:00'));
    }

    /** A stored original of a photo, as the picture to make of it. */
    private static function original(
        Originals $originals,
        string $photo,
        string $name,
        int $number,
        OriginalRole $role = OriginalRole::Own,
        string $import = self::FIRST,
    ): WantedPicture {
        $sha256 = hash('sha256', $name);
        $originals->keep($sha256, 1, OriginalPlace::at("a/$name"), $import);
        $originals->stored($sha256, "a/$name", self::fileId($number));
        $originals->belongs($sha256, new PhotoFile($photo, $role), $import);

        return new WantedPicture($photo, $sha256, self::fileId($number), $name);
    }

    private static function fileId(int $number): string
    {
        return "01b00000-0000-7000-8000-00000000000$number";
    }

    private static function at(string $time): DateTimeImmutable
    {
        return new DateTimeImmutable("2026-12-22T$time:00Z");
    }
}
