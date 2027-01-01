<?php

declare(strict_types=1);

namespace App\Tests\Contract;

use App\Application\CountPhotos\ReadModel\CountedPhotos;
use App\Application\CountPhotos\ReadModel\MonthCount;
use App\Application\ListPhotos\ReadModel\ListedPhotos;
use App\Application\ListPhotos\ReadModel\PhotoFilter;
use App\Domain\Photo;
use App\Domain\PhotoKind;
use App\Domain\Photos;
use App\Domain\Picture;
use App\Domain\Position;
use App\Infrastructure\InMemory\InMemoryPhotos;
use App\Infrastructure\Postgres\PostgresPhotos;
use App\Infrastructure\Postgres\Store;
use App\Tests\Support\GoogleJson;
use App\Tests\Support\PostgresSchema;
use Closure;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Safe\DateTimeImmutable;

/**
 * A contract test: the same cases for the in-memory photos the application tests use and the
 * PostgreSQL ones the service runs on (when `TEST_DATABASE_URL` is set; `make test` sets it).
 */
final class PhotosTest extends TestCase
{
    private const string IMPORT = '01b00000-0000-7000-8000-000000000001';

    private static ?PostgresSchema $schema = null;

    /** @return iterable<string, array{Closure(): (Photos&ListedPhotos&CountedPhotos)}> */
    public static function adapters(): iterable
    {
        yield 'in memory' => [static fn (): InMemoryPhotos => new InMemoryPhotos()];
        yield 'PostgreSQL' => [static function (): PostgresPhotos {
            self::$schema = PostgresSchema::create();

            return new PostgresPhotos(new Store(self::$schema->pdo));
        }];
    }

    protected function tearDown(): void
    {
        self::$schema?->drop();
        self::$schema = null;
    }

    /** @param Closure(): (Photos&ListedPhotos&CountedPhotos) $adapter */
    #[DataProvider('adapters')]
    public function testAPhotoIsKeptWhole(Closure $adapter): void
    {
        $photos = $adapter();
        $id = $photos->keep(GoogleJson::metadata(
            'a',
            'tó "1".jpg',
            '1969-12-31 23:59:58',
            Position::from(-12.3456789, 170.5),
            ['Ada Example', 'Bő Sample'],
            "Two\nlines",
        ), self::IMPORT, new DateTimeImmutable('2026-12-22T12:00:00Z'));
        $picture = new Picture(PhotoKind::Photo, 4000, 3000, null, 'Example One', str_repeat('a', 32));
        $photos->keepPicture($id, $picture);

        $photo = $photos->get($id);
        self::assertNotNull($photo);
        self::assertSame('https://photos.google.com/photo/a', $photo->link->asString());
        self::assertSame('tó "1".jpg', $photo->fileName);
        self::assertSame('1969-12-31T23:59:58+00:00', $photo->takenAt->format('c'));
        self::assertSame([-12.3456789, 170.5], [$photo->position?->latitude, $photo->position?->longitude]);
        self::assertSame(['Ada Example', 'Bő Sample'], $photo->people);
        self::assertSame("Two\nlines", $photo->description);
        self::assertEquals($picture, $photo->picture);
    }

    /** @param Closure(): (Photos&ListedPhotos&CountedPhotos) $adapter */
    #[DataProvider('adapters')]
    public function testTheSameLinkIsTheSamePhotoAndItsPictureStays(Closure $adapter): void
    {
        $photos = $adapter();
        $at = new DateTimeImmutable('2026-12-22T12:00:00Z');
        $id = $photos->keep(GoogleJson::metadata('a', 'show.mp4'), self::IMPORT, $at);
        self::assertEquals(new Picture(PhotoKind::Video), $photos->get($id)?->picture);
        $picture = new Picture(PhotoKind::Video, 1920, 1080, 12.5, null, 'b');
        $photos->keepPicture($id, $picture);

        $again = $photos->keep(GoogleJson::metadata('a', 'show.mp4', description: 'New'), self::IMPORT, $at);

        self::assertSame($id, $again);
        self::assertSame('New', $photos->get($id)?->description);
        self::assertEquals($picture, $photos->get($id)->picture);
        self::assertSame(1, $photos->page(new PhotoFilter(), 10, null)->totalCount);
    }

    /** @param Closure(): (Photos&ListedPhotos&CountedPhotos) $adapter */
    #[DataProvider('adapters')]
    public function testNothingIsFoundUnderAnUnknownId(Closure $adapter): void
    {
        $photos = $adapter();

        self::assertNull($photos->get('01b00000-0000-7000-8000-000000000009'));
        self::assertNull($photos->get('no id'));
        self::assertSame([], $photos->of(['01b00000-0000-7000-8000-000000000009', 'no id']));
        self::assertSame([], $photos->of([]));
    }

    /** @param Closure(): (Photos&ListedPhotos&CountedPhotos) $adapter */
    #[DataProvider('adapters')]
    public function testManyAreReadAtOnce(Closure $adapter): void
    {
        $photos = $adapter();
        $at = new DateTimeImmutable('2026-12-22T12:00:00Z');
        $beach = $photos->keep(GoogleJson::metadata('a', 'beach.jpg'), self::IMPORT, $at);
        $photos->keep(GoogleJson::metadata('b', 'lake.jpg'), self::IMPORT, $at);
        $pier = $photos->keep(GoogleJson::metadata('c', 'pier.jpg'), self::IMPORT, $at);

        $found = $photos->of([$pier, 'no id', $beach, $pier]);

        self::assertCount(2, $found);
        self::assertEquals($photos->get($beach), $found[$beach] ?? null);
        self::assertEquals($photos->get($pier), $found[$pier] ?? null);
    }

    /** @param Closure(): (Photos&ListedPhotos&CountedPhotos) $adapter */
    #[DataProvider('adapters')]
    public function testPagesGoOnWithinOneMoment(Closure $adapter): void
    {
        $photos = $adapter();
        foreach (['a', 'b', 'c', 'd', 'e'] as $link) {
            $photos->keep(GoogleJson::metadata($link, "$link.jpg"), self::IMPORT, new DateTimeImmutable('now'));
        }

        $found = [];
        $after = null;
        do {
            $page = $photos->page(new PhotoFilter(), 2, $after);
            $found = [...$found, ...array_map(static fn (Photo $photo): string => $photo->fileName, $page->photos)];
            $after = $page->photos === [] ? null : $page->photos[count($page->photos) - 1]->id;
        } while ($page->hasNextPage);

        sort($found);
        self::assertSame(['a.jpg', 'b.jpg', 'c.jpg', 'd.jpg', 'e.jpg'], $found);
    }

    /**
     * @param Closure(): (Photos&ListedPhotos&CountedPhotos) $adapter
     * @param list<string> $expected
     */
    #[DataProvider('filters')]
    public function testAFilterFindsThePhotosThatMeetAllOfIt(
        Closure $adapter,
        PhotoFilter $filter,
        array $expected,
    ): void {
        $photos = $adapter();
        $at = new DateTimeImmutable('2026-12-22T12:00:00Z');
        foreach (
            [
                GoogleJson::metadata('1', 'beach.jpg', '2026-07-10 10:00', Position::from(10.0, 20.0), ['Ada Example']),
                GoogleJson::metadata('2', 'pier.jpg', '2026-07-10 11:00', Position::from(10.005, 20.0)),
                GoogleJson::metadata('3', 'show.mp4', '2026-08-01 20:00', null, ['Bo Sample'], '100% live'),
                GoogleJson::metadata('4', 'lake_1.jpg', '2026-06-30 23:59', Position::from(-30.0, 179.9999)),
                GoogleJson::metadata('5', 'pole.jpg', '2026-06-01 00:00', Position::from(89.9999, 10.0)),
            ] as $metadata
        ) {
            $photos->keep($metadata, self::IMPORT, $at);
        }

        $page = $photos->page($filter, 10, null);

        self::assertSame($expected, array_map(static fn (Photo $photo): string => $photo->fileName, $page->photos));
        self::assertSame(count($expected), $page->totalCount);
        self::assertSame(
            count($expected),
            array_sum(array_map(static fn (MonthCount $month): int => $month->count, $photos->byMonth($filter))),
        );
    }

    /** @return iterable<string, array{Closure(): (Photos&ListedPhotos&CountedPhotos), PhotoFilter, list<string>}> */
    public static function filters(): iterable
    {
        $july = new PhotoFilter(new DateTimeImmutable('2026-07-01Z'), new DateTimeImmutable('2026-08-01Z'));
        $cases = [
            'times' => [$july, ['pier.jpg', 'beach.jpg']],
            'the end is not in it' => [
                new PhotoFilter(to: new DateTimeImmutable('2026-06-30T23:59:00Z')),
                ['pole.jpg'],
            ],
            'near' => [new PhotoFilter(near: Position::from(10.0, 20.0), meters: 550.0), ['beach.jpg']],
            'less near' => [
                new PhotoFilter(near: Position::from(10.0, 20.0), meters: 560.0),
                ['pier.jpg', 'beach.jpg'],
            ],
            'across the date line' => [
                new PhotoFilter(near: Position::from(-30.0, -179.9999), meters: 100.0),
                ['lake_1.jpg'],
            ],
            'across the pole' => [
                new PhotoFilter(near: Position::from(89.9999, -170.0), meters: 100.0),
                ['pole.jpg'],
            ],
            'person' => [new PhotoFilter(person: 'EXAMPLE'), ['beach.jpg']],
            'text of the name' => [new PhotoFilter(text: 'E_1'), ['lake_1.jpg']],
            'text of the description' => [new PhotoFilter(text: '100% L'), ['show.mp4']],
            'kind' => [new PhotoFilter(kind: PhotoKind::Video), ['show.mp4']],
            'all of it' => [
                new PhotoFilter(near: Position::from(10.0, 20.0), person: 'ada', text: 'pier'),
                [],
            ],
        ];
        foreach (self::adapters() as $name => [$adapter]) {
            foreach ($cases as $case => [$filter, $expected]) {
                yield "$name: $case" => [$adapter, $filter, $expected];
            }
        }
    }
}
