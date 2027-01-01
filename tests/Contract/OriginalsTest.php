<?php

declare(strict_types=1);

namespace App\Tests\Contract;

use App\Domain\Original;
use App\Domain\OriginalPlace;
use App\Domain\OriginalRole;
use App\Domain\Originals;
use App\Domain\PhotoFile;
use App\Domain\Photos;
use App\Infrastructure\InMemory\InMemoryOriginals;
use App\Infrastructure\InMemory\InMemoryPhotos;
use App\Infrastructure\Postgres\PostgresOriginals;
use App\Infrastructure\Postgres\PostgresPhotos;
use App\Infrastructure\Postgres\Store;
use App\Tests\Support\GoogleJson;
use App\Tests\Support\PostgresSchema;
use Closure;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Safe\DateTimeImmutable;

/** A contract test: the same cases for the originals in memory and in PostgreSQL (see PhotosTest). */
final class OriginalsTest extends TestCase
{
    private const string FIRST = '01b00000-0000-7000-8000-000000000001';
    private const string SECOND = '01b00000-0000-7000-8000-000000000002';
    private const string FILE = '01b00000-0000-7000-8000-00000000000f';
    private const string EDITED = '01b00000-0000-7000-8000-0000000000ed';
    private const string CLIP = '01b00000-0000-7000-8000-00000000000c';

    private static ?PostgresSchema $schema = null;

    /** @return iterable<string, array{Closure(): array{Originals, Photos}}> */
    public static function adapters(): iterable
    {
        yield 'in memory' => [static fn (): array => [new InMemoryOriginals(), new InMemoryPhotos()]];
        yield 'PostgreSQL' => [static function (): array {
            self::$schema = PostgresSchema::create();
            $store = new Store(self::$schema->pdo);

            return [new PostgresOriginals($store), new PostgresPhotos($store)];
        }];
    }

    protected function tearDown(): void
    {
        self::$schema?->drop();
        self::$schema = null;
    }

    /** @param Closure(): array{Originals, Photos} $adapter */
    #[DataProvider('adapters')]
    public function testAnOriginalHasAPlaceBeforeItIsStoredAndKeepsWhereItIs(Closure $adapter): void
    {
        [$originals] = $adapter();
        $sha256 = hash('sha256', 'sand');
        $waiting = OriginalPlace::waiting('beach.jpg');
        $month = OriginalPlace::at('photos/originals/2026/07/beach.jpg');
        self::assertNull($originals->get($sha256));

        $originals->keep($sha256, 4, $waiting, self::FIRST);
        self::assertEquals(new Original($sha256, 4, $waiting), $originals->get($sha256));

        $originals->stored($sha256, $waiting->path, self::FILE);
        $originals->keep($sha256, 4, $month, self::SECOND);
        self::assertEquals(new Original($sha256, 4, $month, $waiting->path, self::FILE), $originals->get($sha256));
    }

    /** @param Closure(): array{Originals, Photos} $adapter */
    #[DataProvider('adapters')]
    public function testAPathIsTakenByWhatBelongsThereAndByWhatIsStillThere(Closure $adapter): void
    {
        [$originals] = $adapter();
        [$sand, $sea] = [hash('sha256', 'sand'), hash('sha256', 'sea')];
        $originals->keep($sand, 4, OriginalPlace::at('a/new.jpg'), self::FIRST);
        $originals->stored($sand, 'a/old.jpg', self::FILE);

        self::assertTrue($originals->isTaken('a/new.jpg', $sea));
        self::assertTrue($originals->isTaken('a/old.jpg', $sea));
        self::assertFalse($originals->isTaken('a/other.jpg', $sea));
        self::assertFalse($originals->isTaken('a/new.jpg', $sand), 'its own place');
    }

    /** @param Closure(): array{Originals, Photos} $adapter */
    #[DataProvider('adapters')]
    public function testTheEditedCopyIsShownWhileTheLatestImportHasOne(Closure $adapter): void
    {
        [$originals, $photos] = $adapter();
        $photo = $photos->keep(
            GoogleJson::metadata('a', 'a.jpg'),
            self::FIRST,
            new DateTimeImmutable('2026-12-22T12:00:00Z'),
        );
        [$own, $edited, $clip] = [hash('sha256', 'own'), hash('sha256', 'edited'), hash('sha256', 'clip')];
        foreach (['own' => $own, 'edited' => $edited, 'clip' => $clip] as $name => $sha256) {
            $originals->keep($sha256, 3, OriginalPlace::at("a/$name"), self::FIRST);
        }
        self::assertNull($originals->shownOf($photo));

        $originals->belongs($clip, new PhotoFile($photo, OriginalRole::Clip), self::FIRST);
        self::assertNull($originals->shownOf($photo), 'a clip is not the photo');
        $originals->belongs($edited, new PhotoFile($photo, OriginalRole::Edited), self::FIRST);
        $originals->belongs($own, new PhotoFile($photo, OriginalRole::Own), self::FIRST);
        self::assertSame(OriginalRole::Edited, $originals->shownOf($photo));

        $originals->belongs($own, new PhotoFile($photo, OriginalRole::Own), self::SECOND);
        self::assertSame(OriginalRole::Own, $originals->shownOf($photo), 'the edit was taken back');
        $originals->belongs($edited, new PhotoFile($photo, OriginalRole::Edited), self::SECOND);
        self::assertSame(OriginalRole::Edited, $originals->shownOf($photo));
    }

    /** @param Closure(): array{Originals, Photos} $adapter */
    #[DataProvider('adapters')]
    public function testTheFileShownIsTheEditedCopyOnceItIsStored(Closure $adapter): void
    {
        [$originals, $photos] = $adapter();
        $photo = $photos->keep(
            GoogleJson::metadata('a', 'a.jpg'),
            self::FIRST,
            new DateTimeImmutable('2026-12-22T12:00:00Z'),
        );
        self::assertNull($originals->shownFileOf('no photo'));
        self::assertNull($originals->shownFileOf($photo));

        $files = [];
        foreach ([OriginalRole::Own, OriginalRole::Edited, OriginalRole::Clip] as $role) {
            $files[$role->value] = hash('sha256', $role->value);
            $originals->keep($files[$role->value], 3, OriginalPlace::at("a/$role->value"), self::FIRST);
            $originals->belongs($files[$role->value], new PhotoFile($photo, $role), self::FIRST);
        }
        $originals->stored($files['clip'], 'a/clip', self::CLIP);
        self::assertNull($originals->shownFileOf($photo), 'a clip is not the photo');

        $originals->stored($files['own'], 'a/own', self::FILE);
        self::assertSame(self::FILE, $originals->shownFileOf($photo)?->fileId);

        $originals->stored($files['edited'], 'a/edited', self::EDITED);
        self::assertEquals(
            new Original($files['edited'], 3, OriginalPlace::at('a/edited'), 'a/edited', self::EDITED),
            $originals->shownFileOf($photo),
        );

        $originals->belongs($files['own'], new PhotoFile($photo, OriginalRole::Own), self::SECOND);
        self::assertSame(self::FILE, $originals->shownFileOf($photo)?->fileId, 'the edit was taken back');
    }
}
