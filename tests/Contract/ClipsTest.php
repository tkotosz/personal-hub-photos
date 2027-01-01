<?php

declare(strict_types=1);

namespace App\Tests\Contract;

use App\Domain\Clip;
use App\Domain\Clips;
use App\Domain\ClipState;
use App\Domain\ImportReport;
use App\Domain\Imports;
use App\Domain\OriginalPlace;
use App\Domain\OriginalRole;
use App\Domain\Originals;
use App\Domain\PhotoFile;
use App\Domain\PhotoKind;
use App\Domain\Photos;
use App\Domain\Picture;
use App\Domain\TakeoutPart;
use App\Domain\WantedClip;
use App\Infrastructure\InMemory\InMemoryClips;
use App\Infrastructure\InMemory\InMemoryImports;
use App\Infrastructure\InMemory\InMemoryOriginals;
use App\Infrastructure\InMemory\InMemoryPhotos;
use App\Infrastructure\Postgres\Connection;
use App\Infrastructure\Postgres\PostgresClips;
use App\Infrastructure\Postgres\PostgresImports;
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

/** A contract test: the same cases for the clips in memory and in PostgreSQL (see PhotosTest). */
final class ClipsTest extends TestCase
{
    private const string FIRST = '01b00000-0000-7000-8000-000000000001';
    private const string SECOND = '01b00000-0000-7000-8000-000000000002';
    private const string CLIP = '01b00000-0000-7000-8000-0000000000aa';

    private static ?PostgresSchema $schema = null;

    /** @return iterable<string, array{Closure(): array{Clips, Originals, Photos, Imports}}> */
    public static function adapters(): iterable
    {
        yield 'in memory' => [static function (): array {
            $photos = new InMemoryPhotos();
            $originals = new InMemoryOriginals();
            $imports = new InMemoryImports($photos, $originals);

            return [new InMemoryClips($photos, $originals, $imports), $originals, $photos, $imports];
        }];
        yield 'PostgreSQL' => [static function (): array {
            self::$schema = PostgresSchema::create();
            $store = new Store(self::$schema->pdo);
            $events = new EventRecorder(new PdoOutbox(self::$schema->pdo), 'photos');

            return [
                new PostgresClips($store),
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

    /** @param Closure(): array{Clips, Originals, Photos, Imports} $adapter */
    #[DataProvider('adapters')]
    public function testOneNotTriedYetComesBeforeOneThatWasBrokenOff(Closure $adapter): void
    {
        [$clips, $originals, $photos] = $adapter();
        [$show, $waves] = [self::video($photos, 'show'), self::video($photos, 'waves')];
        $clips->want([$waves], self::at('10:00'));
        $clips->want([$show], self::at('10:01'));
        self::assertNull($clips->next(self::at('10:02')), 'neither has a file');

        $ofShow = self::original($originals, $show, 'show.mp4', 1);
        $ofWaves = self::original($originals, $waves, 'waves.mp4', 2);
        self::assertEquals($ofWaves, $clips->next(self::at('10:02')), 'the one asked for first');
        self::assertEquals($ofShow, $clips->next(self::at('10:08')), 'the one not tried yet');
        self::assertEquals($ofWaves, $clips->next(self::at('10:09')), 'broken off: given out again');
        self::assertNull($clips->next(self::at('10:12')), 'both are begun');
        self::assertEquals($ofShow, $clips->next(self::at('10:13')));
    }

    /** @param Closure(): array{Clips, Originals, Photos, Imports} $adapter */
    #[DataProvider('adapters')]
    public function testAClipIsKeptAndAskedForAgainStaysAsItIs(Closure $adapter): void
    {
        [$clips, $originals, $photos] = $adapter();
        $video = self::video($photos, 'show');
        $wanted = self::original($originals, $video, 'show.mp4', 1);
        self::assertSame([], $clips->of([$video]));
        self::assertSame([], $clips->of(['no id']));
        self::assertSame([], $clips->of([]));

        $clips->want([$video], self::at('10:00'));
        self::assertEquals([$video => new Clip(ClipState::Waiting)], $clips->of([$video]));
        $clips->next(self::at('10:00'));
        $clips->made($wanted, self::CLIP);
        $clips->want([$video], self::at('11:00'));

        self::assertEquals([$video => new Clip(ClipState::Ready, self::CLIP)], $clips->of([$video]));
        self::assertNull($clips->next(self::at('12:00')));
    }

    /** @param Closure(): array{Clips, Originals, Photos, Imports} $adapter */
    #[DataProvider('adapters')]
    public function testOneIsTriedThreeTimesAndAgainWhenItIsAskedForAgain(Closure $adapter): void
    {
        [$clips, $originals, $photos] = $adapter();
        $video = self::video($photos, 'show');
        $wanted = self::original($originals, $video, 'show.mp4', 1);
        $clips->want([$video], self::at('10:00'));
        foreach (['10:00', '10:05', '10:10'] as $time) {
            self::assertEquals([$video => new Clip(ClipState::Waiting)], $clips->of([$video]));
            self::assertEquals($wanted, $clips->next(self::at($time)));
            $clips->failed($wanted, 'it has no picture');
            self::assertNull($clips->next(self::at($time)), 'not at once');
        }
        self::assertEquals([$video => new Clip(ClipState::Failed)], $clips->of([$video]));
        self::assertNull($clips->next(self::at('12:00')));

        $clips->want([$video], self::at('12:00'));

        self::assertEquals($wanted, $clips->next(self::at('12:00')));
        $clips->failed($wanted, 'it has no picture');
        // it is counted from the start
        self::assertEquals([$video => new Clip(ClipState::Waiting)], $clips->of([$video]));
    }

    /** @param Closure(): array{Clips, Originals, Photos, Imports} $adapter */
    #[DataProvider('adapters')]
    public function testOneTheDiskHadNoRoomForWaitsAnHourEachTimeAndNeverFails(Closure $adapter): void
    {
        [$clips, $originals, $photos] = $adapter();
        $video = self::video($photos, 'show');
        $wanted = self::original($originals, $video, 'show.mp4', 1);
        $clips->want([$video], self::at('10:00'));
        foreach (['10:00' => '10:59', '11:00' => '11:59', '12:00' => '12:59', '13:00' => '13:59'] as $time => $later) {
            self::assertEquals($wanted, $clips->next(self::at($time)));
            $clips->hadNoRoom($wanted, self::at($time));
            self::assertNull($clips->next(self::at($later)));
        }
        self::assertEquals([$video => new Clip(ClipState::Waiting)], $clips->of([$video]));
    }

    /** @param Closure(): array{Clips, Originals, Photos, Imports} $adapter */
    #[DataProvider('adapters')]
    public function testAVideoThatTurnsOutTooLongOrAPhotoGetsNone(Closure $adapter): void
    {
        [$clips, $originals, $photos] = $adapter();
        $video = self::video($photos, 'show');
        self::original($originals, $video, 'show.mp4', 1);
        $clips->want([$video], self::at('10:00'));

        $photos->keepPicture($video, new Picture(PhotoKind::Video, 1920, 1080, 900.5));
        self::assertNull($clips->next(self::at('10:00')));
        $photos->keepPicture($video, new Picture(PhotoKind::Photo, 1920, 1080));
        self::assertNull($clips->next(self::at('10:00')));
        $photos->keepPicture($video, new Picture(PhotoKind::Video, 1920, 1080, 900.0));
        self::assertNotNull($clips->next(self::at('10:00')));
    }

    /** @param Closure(): array{Clips, Originals, Photos, Imports} $adapter */
    #[DataProvider('adapters')]
    public function testAnotherOriginalHasTheClipMadeAgainWhenNoImportRuns(Closure $adapter): void
    {
        [$clips, $originals, $photos, $imports] = $adapter();
        $video = self::video($photos, 'show');
        $own = self::original($originals, $video, 'show.mp4', 1);
        $clips->want([$video], self::at('10:00'));
        $clips->next(self::at('10:00'));
        $clips->made($own, self::CLIP);

        $part = new TakeoutPart('photos/imports/a/1.zip', 1);
        $import = $imports->start('photos/imports/a', [$part], false, self::at('11:00'));
        $edited = self::original($originals, $video, 'show-edited.mp4', 2, OriginalRole::Edited, self::SECOND);
        self::assertNull($clips->next(self::at('11:00')), 'the import can bring another still');
        $imports->finish($import->id, new ImportReport(0, 0, []), self::at('11:30'));

        self::assertEquals($edited, $clips->next(self::at('11:30')));
        // the old one stays until then
        self::assertEquals([$video => new Clip(ClipState::Ready, self::CLIP)], $clips->of([$video]));
    }

    /** @param Closure(): array{Clips, Originals, Photos, Imports} $adapter */
    #[DataProvider('adapters')]
    public function testTheClipsOfManyAreReadAtOnce(Closure $adapter): void
    {
        [$clips, $originals, $photos] = $adapter();
        [$show, $waves, $march] = array_map(
            static fn (string $name): string => self::video($photos, $name),
            ['show', 'waves', 'march'],
        );
        $clips->want([$show, $waves], self::at('10:00'));
        $clips->made(self::original($originals, $waves, 'waves.mp4', 1), self::CLIP);

        $found = $clips->of([$march, 'no id', $waves, $show]);

        ksort($found);
        $expected = [$show => new Clip(ClipState::Waiting), $waves => new Clip(ClipState::Ready, self::CLIP)];
        ksort($expected);
        self::assertEquals($expected, $found);
    }

    /** Only in PostgreSQL, where two processes can meet. */
    public function testWhileOneProcessMakesClipsAnotherIsGivenNone(): void
    {
        $schema = self::$schema = PostgresSchema::create();
        $store = new Store($schema->pdo);
        [$photos, $originals, $clips] = [
            new PostgresPhotos($store), new PostgresOriginals($store), new PostgresClips($store),
        ];
        $videos = [self::video($photos, 'show'), self::video($photos, 'waves')];
        self::original($originals, $videos[0], 'show.mp4', 1);
        self::original($originals, $videos[1], 'waves.mp4', 2);
        $clips->want($videos, self::at('10:00'));
        $connection = Connection::fromUrl((string) getenv('TEST_DATABASE_URL'));
        $connection->exec('SET search_path TO contract_test');
        $other = new PostgresClips(new Store($connection));

        self::assertNotNull($other->next(self::at('10:00')));
        self::assertNull($clips->next(self::at('10:00')), 'a clip waits, but the other process makes them');
        self::assertNotNull($other->next(self::at('10:00')));
        unset($other, $connection);
        self::assertNotNull($clips->next(self::at('10:05')), 'the other one is gone');
    }

    private static function video(Photos $photos, string $name): string
    {
        return $photos->keep(GoogleJson::metadata($name, "$name.mp4"), self::FIRST, self::at('09:00'));
    }

    /** A stored original of a video, as the clip to make of it. */
    private static function original(
        Originals $originals,
        string $video,
        string $name,
        int $number,
        OriginalRole $role = OriginalRole::Own,
        string $import = self::FIRST,
    ): WantedClip {
        $sha256 = hash('sha256', $name);
        $fileId = "01b00000-0000-7000-8000-00000000000$number";
        $originals->keep($sha256, 7, OriginalPlace::at("a/$name"), $import);
        $originals->stored($sha256, "a/$name", $fileId);
        $originals->belongs($sha256, new PhotoFile($video, $role), $import);

        return new WantedClip($video, $sha256, $fileId, $name, 7);
    }

    private static function at(string $time): DateTimeImmutable
    {
        return new DateTimeImmutable("2026-12-22T$time:00Z");
    }
}
