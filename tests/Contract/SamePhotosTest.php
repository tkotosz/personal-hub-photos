<?php

declare(strict_types=1);

namespace App\Tests\Contract;

use App\Application\ListPhotos\ReadModel\ListedPhotos;
use App\Application\ListPhotos\ReadModel\PhotoFilter;
use App\Domain\Clip;
use App\Domain\Clips;
use App\Domain\ClipState;
use App\Domain\Imports;
use App\Domain\LargePictures;
use App\Domain\OriginalPlace;
use App\Domain\OriginalRole;
use App\Domain\Originals;
use App\Domain\Photo;
use App\Domain\PhotoFile;
use App\Domain\PhotoKind;
use App\Domain\Photos;
use App\Domain\Picture;
use App\Domain\Position;
use App\Domain\SamePhotos;
use App\Domain\TakeoutPart;
use App\Domain\WantedClip;
use App\Domain\WantedPicture;
use App\Infrastructure\InMemory\InMemoryClips;
use App\Infrastructure\InMemory\InMemoryImports;
use App\Infrastructure\InMemory\InMemoryLargePictures;
use App\Infrastructure\InMemory\InMemoryOriginals;
use App\Infrastructure\InMemory\InMemoryPhotos;
use App\Infrastructure\InMemory\InMemorySamePhotos;
use App\Infrastructure\Postgres\PostgresClips;
use App\Infrastructure\Postgres\PostgresImports;
use App\Infrastructure\Postgres\PostgresLargePictures;
use App\Infrastructure\Postgres\PostgresOriginals;
use App\Infrastructure\Postgres\PostgresPhotos;
use App\Infrastructure\Postgres\PostgresSamePhotos;
use App\Infrastructure\Postgres\Store;
use App\Tests\Support\GoogleJson;
use App\Tests\Support\PostgresSchema;
use Closure;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Safe\DateTimeImmutable;
use Tkotosz\CloudEventsOutbox\EventRecorder;
use Tkotosz\CloudEventsOutbox\Pdo\PdoOutbox;

/** A contract test: the same cases for the joining in memory and in PostgreSQL (see PhotosTest). */
final class SamePhotosTest extends TestCase
{
    private const string FIRST = '01b00000-0000-7000-8000-000000000001';

    private static ?PostgresSchema $schema = null;

    /** @return iterable<string, array{Closure(): array{SamePhotos, Photos&ListedPhotos, Originals, Imports, LargePictures, Clips}}> */
    public static function adapters(): iterable
    {
        yield 'in memory' => [static function (): array {
            $photos = new InMemoryPhotos();
            $originals = new InMemoryOriginals();
            $imports = new InMemoryImports($photos, $originals);

            $largePictures = new InMemoryLargePictures($originals, $imports);
            $clips = new InMemoryClips($photos, $originals, $imports);

            return [
                new InMemorySamePhotos($photos, $originals, $imports, $largePictures, $clips),
                $photos,
                $originals,
                $imports,
                $largePictures,
                $clips,
            ];
        }];
        yield 'PostgreSQL' => [static function (): array {
            self::$schema = PostgresSchema::create();
            $store = new Store(self::$schema->pdo);
            $events = new EventRecorder(new PdoOutbox(self::$schema->pdo), 'photos');

            return [
                new PostgresSamePhotos($store),
                new PostgresPhotos($store),
                new PostgresOriginals($store),
                new PostgresImports($store, $events),
                new PostgresLargePictures($store),
                new PostgresClips($store),
            ];
        }];
    }

    protected function tearDown(): void
    {
        self::$schema?->drop();
        self::$schema = null;
    }

    /** @param Closure(): array{SamePhotos, Photos&ListedPhotos, Originals, Imports, LargePictures, Clips} $adapter */
    #[DataProvider('adapters')]
    public function testAPhotoAddedLaterGivesItsFilesAndItsPictureToTheKnownOne(Closure $adapter): void
    {
        [$same, $photos, $originals, $imports] = $adapter();
        $known = self::photo($photos, $originals, self::FIRST, 'library', '2026-07-10 10:01', 'sand');
        $import = $imports->start('album', [new TakeoutPart('album/1.zip', 1)], false, self::now())->id;
        $new = self::photo($photos, $originals, $import, 'album', '2026-07-20 18:00', 'sand');
        $imports->describes($import, 'Trip', 'beach.jpg.json', 'beach.jpg', $new);
        self::file($originals, 'edited sand', $new, OriginalRole::Edited, $import);
        $picture = new Picture(PhotoKind::Photo, 40, 30, null, null, 'thumbnail of the edited copy');
        $photos->keepPicture($new, $picture);

        self::assertSame(1, $same->join($import, self::now()));

        self::assertNull($photos->get($new));
        $photo = $photos->get($known);
        self::assertSame('https://photos.google.com/photo/library', $photo?->link->asString());
        self::assertSame('library', $photo->description);
        self::assertEquals($picture, $photo->picture);
        self::assertSame(OriginalRole::Edited, $originals->shownOf($known));
        self::assertSame($known, $imports->photoDescribedBy($import, 'Trip', 'beach.jpg.json'));
        $counted = $imports->unfinished();
        self::assertSame([0, 1], [$counted?->newPhotos, $counted?->photos]);
        self::assertSame(0, $same->join($import, self::now()), 'done twice it changes nothing');
    }

    /** @param Closure(): array{SamePhotos, Photos&ListedPhotos, Originals, Imports, LargePictures, Clips} $adapter */
    #[DataProvider('adapters')]
    public function testAPhotoAddedEarlierGivesItsLinkAndWhatGoogleSaysOfIt(Closure $adapter): void
    {
        [$same, $photos, $originals, $imports] = $adapter();
        $known = self::photo($photos, $originals, self::FIRST, 'album', '2026-07-20 18:00', 'sand');
        $picture = new Picture(PhotoKind::Photo, 40, 30, null, 'Example One', 'thumbnail');
        $photos->keepPicture($known, $picture);
        $import = $imports->start('summer', [new TakeoutPart('summer/1.zip', 1)], false, self::now())->id;
        self::photo($photos, $originals, $import, 'library', '2026-07-10 10:01', 'sand');

        self::assertSame(1, $same->join($import, self::now()));

        $page = $photos->page(new PhotoFilter(), 10, null)->photos;
        self::assertSame([$known], array_map(static fn (Photo $photo): string => $photo->id, $page));
        self::assertSame('https://photos.google.com/photo/library', $page[0]->link->asString());
        self::assertSame('library', $page[0]->description);
        self::assertSame(['library'], $page[0]->people);
        self::assertSame(10.0, $page[0]->position?->latitude);
        self::assertEquals($picture, $page[0]->picture, 'nothing new could be read');
        $again = $photos->keep(GoogleJson::metadata('library', 'beach.jpg'), $import, self::now());
        self::assertSame($known, $again, 'it is known by its new link');
    }

    /** @param Closure(): array{SamePhotos, Photos&ListedPhotos, Originals, Imports, LargePictures, Clips} $adapter */
    #[DataProvider('adapters')]
    public function testAJoinedPhotoIsKnownByBothLinksAndTheOtherOneChangesNothing(Closure $adapter): void
    {
        [$same, $photos, $originals, $imports] = $adapter();
        $first = $imports->start('album', [new TakeoutPart('album/1.zip', 1)], false, self::now())->id;
        $known = self::photo($photos, $originals, $first, 'album', '2026-07-20 18:00', 'sand');
        $second = $imports->start('summer', [new TakeoutPart('summer/1.zip', 1)], false, self::now())->id;
        self::photo($photos, $originals, $second, 'library', '2026-07-10 10:01', 'sand');
        $same->join($second, self::now());

        $again = self::photo($photos, $originals, $first, 'album', '2026-07-20 18:00', 'sand');

        self::assertSame($known, $again);
        self::assertSame(0, $same->join($first, self::now()));
        self::assertSame(1, $photos->page(new PhotoFilter(), 10, null)->totalCount);
        self::assertSame('https://photos.google.com/photo/library', $photos->get($known)?->link->asString());
        self::assertSame('library', $photos->get($known)->description);
    }

    /** @param Closure(): array{SamePhotos, Photos&ListedPhotos, Originals, Imports, LargePictures, Clips} $adapter */
    #[DataProvider('adapters')]
    public function testALargePictureOfTheNewPhotoIsTheKnownOnes(Closure $adapter): void
    {
        [$same, $photos, $originals, $imports, $largePictures] = $adapter();
        $known = self::photo($photos, $originals, self::FIRST, 'library', '2026-07-10 10:01', 'sand');
        $import = $imports->start('album', [new TakeoutPart('album/1.zip', 1)], false, self::now())->id;
        $new = self::photo($photos, $originals, $import, 'album', '2026-07-20 18:00', 'sand');
        $largePictures->want([$new], self::now());
        $picture = '01b00000-0000-7000-8000-0000000000aa';
        $largePictures->made(new WantedPicture($new, hash('sha256', 'sand'), $picture, 'sand.jpg'), $picture);

        $same->join($import, self::now());

        self::assertSame([$known => $picture], $largePictures->filesOf([$known, $new]));
    }

    /** @param Closure(): array{SamePhotos, Photos&ListedPhotos, Originals, Imports, LargePictures, Clips} $adapter */
    #[DataProvider('adapters')]
    public function testAClipOfTheNewVideoIsTheKnownOnes(Closure $adapter): void
    {
        [$same, $photos, $originals, $imports, , $clips] = $adapter();
        $known = self::photo($photos, $originals, self::FIRST, 'library', '2026-07-10 10:01', 'sand');
        $import = $imports->start('album', [new TakeoutPart('album/1.zip', 1)], false, self::now())->id;
        $new = self::photo($photos, $originals, $import, 'album', '2026-07-20 18:00', 'sand');
        $clips->want([$new], self::now());
        $clip = '01b00000-0000-7000-8000-0000000000aa';
        $clips->made(new WantedClip($new, hash('sha256', 'sand'), $clip, 'sand.mp4', 1), $clip);

        $same->join($import, self::now());

        self::assertEquals([$known => new Clip(ClipState::Ready, $clip)], $clips->of([$known, $new]));
    }

    /** @param Closure(): array{SamePhotos, Photos&ListedPhotos, Originals, Imports, LargePictures, Clips} $adapter */
    #[DataProvider('adapters')]
    public function testANameWithTheByteZeroIsNoObstacle(Closure $adapter): void
    {
        [$same, $photos, $originals, $imports] = $adapter();
        self::photo($photos, $originals, self::FIRST, "libr\0ary", '2026-07-10 10:01', 'sand');
        $import = $imports->start('album', [new TakeoutPart('album/1.zip', 1)], false, self::now())->id;
        self::photo($photos, $originals, $import, "alb\0um", '2026-07-20 18:00', 'sand');

        self::assertSame(1, $same->join($import, self::now()));
    }

    /** @param Closure(): array{SamePhotos, Photos&ListedPhotos, Originals, Imports, LargePictures, Clips} $adapter */
    #[DataProvider('adapters')]
    public function testOnlyANewPhotoWithTheFileAndTheMomentOfAKnownOneIsJoined(Closure $adapter): void
    {
        [$same, $photos, $originals, $imports] = $adapter();
        self::photo($photos, $originals, self::FIRST, 'sand', '2026-07-10 10:01', 'sand');
        self::photo($photos, $originals, self::FIRST, 'sand too', '2026-07-10 10:01', 'sand');
        $import = $imports->start('album', [new TakeoutPart('album/1.zip', 1)], false, self::now())->id;
        self::photo($photos, $originals, $import, 'sea', '2026-07-20 18:00', 'sea');
        self::photo($photos, $originals, $import, 'sea too', '2026-07-20 18:00', 'sea');
        self::photo($photos, $originals, $import, 'later', '2026-07-20 18:00', 'sand', '2026-07-10 10:01');
        $clip = self::photo($photos, $originals, $import, 'clip', '2026-07-20 18:00', 'other');
        self::file($originals, 'sand', $clip, OriginalRole::Clip, $import);

        self::assertSame(0, $same->join($import, self::now()));

        self::assertSame(6, $photos->page(new PhotoFilter(), 10, null)->totalCount);
    }

    /** @param Closure(): array{SamePhotos, Photos&ListedPhotos, Originals, Imports, LargePictures, Clips} $adapter */
    #[DataProvider('adapters')]
    public function testOnePhotoOfTwoAlbumsIsJoinedToTheFirstOfTheKnownOnes(Closure $adapter): void
    {
        [$same, $photos, $originals, $imports] = $adapter();
        $known = [
            self::photo($photos, $originals, self::FIRST, 'one', '2026-07-10 10:01', 'sand'),
            self::photo($photos, $originals, self::FIRST, 'two', '2026-07-10 10:02', 'sand'),
        ];
        $import = $imports->start('albums', [new TakeoutPart('albums/1.zip', 1)], false, self::now())->id;
        self::photo($photos, $originals, $import, 'album', '2026-07-20 18:00', 'sand');
        self::photo($photos, $originals, $import, 'other album', '2026-07-21 18:00', 'sand');

        self::assertSame(2, $same->join($import, self::now()));

        $left = array_map(
            static fn (Photo $photo): string => $photo->id,
            $photos->page(new PhotoFilter(), 10, null)->photos,
        );
        sort($left);
        sort($known);
        self::assertSame($known, $left);
        self::assertSame(1, $imports->unfinished()?->photos);
    }

    private static function photo(
        Photos $photos,
        Originals $originals,
        string $importId,
        string $link,
        string $added,
        string $content,
        string $taken = '2026-07-10 10:00',
    ): string {
        $id = $photos->keep(
            GoogleJson::metadata(
                str_replace("\0", '', $link),
                'beach.jpg',
                $taken,
                Position::from(10.0, 20.0),
                [$link],
                $link,
                $added,
            ),
            $importId,
            self::now(),
        );
        self::file($originals, $content, $id, OriginalRole::Own, $importId);

        return $id;
    }

    private static function file(
        Originals $originals,
        string $content,
        string $photoId,
        OriginalRole $role,
        string $importId,
    ): void {
        $sha256 = hash('sha256', $content);
        $originals->keep($sha256, 1, OriginalPlace::at("a/$content.jpg"), $importId);
        $originals->belongs($sha256, new PhotoFile($photoId, $role), $importId);
    }

    private static function now(): DateTimeImmutable
    {
        return new DateTimeImmutable('2026-12-31T12:00:00Z');
    }
}
