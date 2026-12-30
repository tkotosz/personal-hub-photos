<?php

declare(strict_types=1);

namespace App\Tests\Contract;

use App\Domain\Import;
use App\Domain\ImportReport;
use App\Domain\Imports;
use App\Domain\OriginalPlace;
use App\Domain\Originals;
use App\Domain\PhotoKind;
use App\Domain\Photos;
use App\Domain\Picture;
use App\Domain\TakeoutPart;
use App\Domain\WaitingFile;
use App\Infrastructure\InMemory\InMemoryImports;
use App\Infrastructure\InMemory\InMemoryOriginals;
use App\Infrastructure\InMemory\InMemoryPhotos;
use App\Infrastructure\Postgres\PostgresImports;
use App\Infrastructure\Postgres\PostgresOriginals;
use App\Infrastructure\Postgres\PostgresPhotos;
use App\Infrastructure\Postgres\Store;
use App\Tests\Support\GoogleJson;
use App\Tests\Support\PostgresSchema;
use Closure;
use PDO;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Safe\DateTimeImmutable;
use Tkotosz\CloudEventsOutbox\EventRecorder;
use Tkotosz\CloudEventsOutbox\Pdo\PdoOutbox;

use function Safe\json_decode;

/** A contract test: the same cases for the imports in memory and in PostgreSQL (see PhotosTest). */
final class ImportsTest extends TestCase
{
    private const string DIRECTORY = 'photos/imports/spring';

    private static ?PostgresSchema $schema = null;

    /** @return iterable<string, array{Closure(): array{Imports, Photos, Originals}}> */
    public static function adapters(): iterable
    {
        yield 'in memory' => [static function (): array {
            $photos = new InMemoryPhotos();
            $originals = new InMemoryOriginals();

            return [new InMemoryImports($photos, $originals), $photos, $originals];
        }];
        yield 'PostgreSQL' => [static fn (): array => self::postgres()];
    }

    protected function tearDown(): void
    {
        self::$schema?->drop();
        self::$schema = null;
    }

    /** @param Closure(): array{Imports, Photos, Originals} $adapter */
    #[DataProvider('adapters')]
    public function testThePartsAreReadByNameAndTheImportIsCounted(Closure $adapter): void
    {
        [$imports, $photos, $originals] = $adapter();
        self::assertNull($imports->unfinished());
        $import = self::start($imports, '2.zip', '1.zip');
        self::assertSame([2, 0], [$import->parts, $import->partsRead]);
        self::assertEquals($import, self::start($imports, '1.zip'), 'the one that runs is given back');

        $first = $imports->nextPart($import->id);
        self::assertNotNull($first);
        self::assertEquals(new TakeoutPart(self::DIRECTORY . '/1.zip', 3000000000), $first);
        $id = $photos->keep(GoogleJson::metadata('a', 'a.jpg'), $import->id, self::at());
        $photos->keep(GoogleJson::metadata('b', 'b.jpg'), $import->id, self::at());
        $photos->keepPicture($id, new Picture(PhotoKind::Photo, thumbnail: 'a'));
        $earlier = '01a00000-0000-7000-8000-000000000000';
        foreach (['new' => $import->id, 'known' => $earlier, 'not stored' => $import->id] as $content => $by) {
            $originals->keep(hash('sha256', $content), 1, OriginalPlace::waiting($content), $by);
            if ($content !== 'not stored') {
                $originals->stored(hash('sha256', $content), $content, $import->id);
            }
            $originals->keep(hash('sha256', $content), 1, OriginalPlace::waiting($content), $import->id);
        }
        $imports->partRead($import->id, $first, self::at());
        $second = $imports->nextPart($import->id);
        self::assertSame('2.zip', $second?->name());
        $imports->partFailed($import->id, $second, 'it is gone');
        self::assertNull($imports->nextPart($import->id));

        $running = $imports->unfinished();
        self::assertSame(1, $running?->partsRead);
        self::assertSame([self::DIRECTORY . '/2.zip' => 'it is gone'], $running->failedParts);
        self::assertSame([2, 2, 1], [$running->newPhotos, $running->photos, $running->withoutThumbnail]);
        self::assertSame([1, 2], [$running->newOriginals, $running->originals]);

        $finished = $imports->finish($import->id, new ImportReport(1, 2, ['x/y.jpg']), self::at());
        self::assertNull($imports->unfinished());
        self::assertEquals(new ImportReport(1, 2, ['x/y.jpg']), $finished->report);
        self::assertEquals(self::at(), $finished->finishedAt);
        self::assertSame([1, 2], [$finished->newOriginals, $finished->originals]);
        self::assertEquals([$finished], $imports->latest(5));
    }

    /** @param Closure(): array{Imports, Photos, Originals} $adapter */
    #[DataProvider('adapters')]
    public function testAPartTheServiceWasAlwaysStoppedInFails(Closure $adapter): void
    {
        [$imports] = $adapter();
        $import = self::start($imports, '1.zip', '2.zip');
        for ($attempt = 1; $attempt <= Imports::ATTEMPTS; ++$attempt) {
            self::assertSame('1.zip', $imports->nextPart($import->id)?->name());
        }

        self::assertSame('2.zip', $imports->nextPart($import->id)?->name());
        self::assertArrayHasKey(self::DIRECTORY . '/1.zip', $imports->unfinished()->failedParts ?? []);
    }

    /** @param Closure(): array{Imports, Photos, Originals} $adapter */
    #[DataProvider('adapters')]
    public function testAnImportWithFailedPartsGoesOnWithThemAndWhatItKnew(Closure $adapter): void
    {
        [$imports, $photos] = $adapter();
        $import = self::start($imports, '1.zip', '2.zip');
        $photo = $photos->keep(GoogleJson::metadata('a', 'a.jpg'), $import->id, self::at());
        $imports->describes($import->id, 'F', 'a.jpg.supplemental-metadata.json', 'a.jpg', $photo);
        foreach (['read', 'failed'] as $end) {
            $part = $imports->nextPart($import->id);
            self::assertNotNull($part);
            $end === 'read'
                ? $imports->partRead($import->id, $part, self::at())
                : $imports->partFailed($import->id, $part, 'damaged');
        }
        $imports->finish($import->id, new ImportReport(0, 0, []), self::at());

        $again = self::start($imports, '1.zip', '2.zip');

        self::assertSame($import->id, $again->id);
        self::assertNull($again->finishedAt);
        self::assertSame([], $again->failedParts);
        self::assertSame('2.zip', $imports->nextPart($again->id)?->name());
        self::assertSame(
            $photo,
            $imports->photoDescribedBy($again->id, 'F', 'a.jpg.supplemental-metadata.json'),
        );
    }

    /** @param Closure(): array{Imports, Photos, Originals} $adapter */
    #[DataProvider('adapters')]
    public function testAFinishedDirectoryIsImportedAnew(Closure $adapter): void
    {
        [$imports] = $adapter();
        $first = self::start($imports, '1.zip');
        $part = $imports->nextPart($first->id);
        self::assertNotNull($part);
        $imports->partRead($first->id, $part, self::at());
        $imports->finish($first->id, new ImportReport(0, 0, []), self::at());

        $second = $imports->start(
            self::DIRECTORY,
            [new TakeoutPart(self::DIRECTORY . '/1.zip', 1)],
            true,
            new DateTimeImmutable('2026-12-23T12:00:00Z'),
        );

        self::assertNotSame($first->id, $second->id);
        self::assertTrue($second->deletesTakeout);
        self::assertSame(
            [$second->id, $first->id],
            array_map(static fn (Import $import): string => $import->id, $imports->latest(5)),
        );
    }

    /** @param Closure(): array{Imports, Photos, Originals} $adapter */
    #[DataProvider('adapters')]
    public function testThePhotoOfAFileIsFoundOnlyWhenItIsTheOnlyOne(Closure $adapter): void
    {
        [$imports, $photos] = $adapter();
        $id = self::start($imports, '1.zip')->id;
        $a = $photos->keep(GoogleJson::metadata('a', 'a.HEIC'), $id, self::at());
        $b = $photos->keep(GoogleJson::metadata('b', 'a_b.jpg'), $id, self::at());
        $c = $photos->keep(GoogleJson::metadata('c', 'a_b.jpg'), $id, self::at());
        $imports->describes($id, 'F', 'a.HEIC.supplemental-metadata.json', 'a.HEIC', $a);
        $imports->describes($id, 'F', 'a_b.jpg.supplemental-metadata.json', 'a_b.jpg', $b);
        $imports->describes($id, 'G', 'a_b.jpg.supplemental-metadata.json', 'a_b.jpg', $c);

        self::assertSame($c, $imports->photoDescribedBy($id, 'G', 'a_b.jpg.supplemental-metadata.json'));
        self::assertNull($imports->photoDescribedBy($id, 'H', 'a_b.jpg.supplemental-metadata.json'));
        self::assertSame($a, $imports->photoDescribedByStart($id, 'F', 'a.'));
        self::assertNull($imports->photoDescribedByStart($id, 'F', 'a'), 'two start so');
        self::assertSame($a, $imports->photoTitled($id, 'a.HEIC'));
        self::assertNull($imports->photoTitled($id, 'a_b.jpg'), 'two have that name');
    }

    /** @param Closure(): array{Imports, Photos, Originals} $adapter */
    #[DataProvider('adapters')]
    public function testAFileWaitsUntilItIsTaken(Closure $adapter): void
    {
        [$imports] = $adapter();
        $id = self::start($imports, '1.zip')->id;
        $picture = new Picture(PhotoKind::Video, 1, 2, 3.5, 'Example "One"', 'abc');
        $file = new WaitingFile('F', 'a(1).jpg', $picture, hash('sha256', 'a'));
        $imports->wait($id, $file);
        $imports->wait($id, $file);
        $imports->wait($id, new WaitingFile('', 'z-001.mp4', new Picture(PhotoKind::Video), hash('sha256', 'z')));

        self::assertSame(['z-001.mp4', 'a(1).jpg'], array_map(
            static fn (WaitingFile $file): string => $file->name,
            $imports->waiting($id),
        ));
        self::assertNull($imports->takeWaitingFor($id, 'F', 'a(1).jpg.supplemental-metadata.json'));
        self::assertEquals($file, $imports->takeWaitingFor($id, 'F', 'a.jpg.supplemental-metadata(1).json'));
        self::assertNull($imports->takeWaitingFor($id, 'F', 'a.jpg.supplemental-metadata(1).json'));
        self::assertCount(1, $imports->waiting($id));
    }

    public function testTheEndIsAnnouncedAndNothingOfTheFilesIsKept(): void
    {
        [$imports, $photos] = self::postgres();
        $id = self::start($imports, '1.zip')->id;
        $photo = $photos->keep(GoogleJson::metadata('a', 'a.jpg'), $id, self::at());
        $imports->describes($id, 'F', 'a.jpg.supplemental-metadata.json', 'a.jpg', $photo);
        $imports->wait($id, new WaitingFile('F', 'b.jpg', new Picture(PhotoKind::Photo), hash('sha256', 'b')));

        $imports->finish($id, new ImportReport(0, 0, ['F/b.jpg']), self::at());

        $events = [];
        foreach (self::column('SELECT event FROM outbox ORDER BY type') as $json) {
            self::assertIsString($json);
            $event = json_decode($json, true);
            self::assertIsArray($event);
            $events[] = [$event['type'], $event['data']];
        }
        self::assertSame([
            ['photos.import.finished', ['id' => $id]],
            ['photos.notification.requested', [
                'dedupeKey' => "import-finished:$id:1797940800",
                'title' => 'Photos imported',
                'text' => '1 new, 1 in all.',
                'link' => '/photos',
                'urgency' => 'low',
            ]],
        ], $events);
        foreach (['import_metadata', 'import_waiting'] as $table) {
            self::assertSame(0, self::column("SELECT count(*) FROM $table")[0], $table);
        }
    }

    private static function start(Imports $imports, string ...$parts): Import
    {
        return $imports->start(self::DIRECTORY, array_values(array_map(
            static fn (string $name): TakeoutPart => new TakeoutPart(self::DIRECTORY . "/$name", 3000000000),
            $parts,
        )) ?: self::fail('no parts'), false, self::at());
    }

    /** @return list<mixed> the first column of what a query finds */
    private static function column(string $sql): array
    {
        $found = self::$schema?->pdo->query($sql);

        return array_values(($found ?: self::fail('no PostgreSQL'))->fetchAll(PDO::FETCH_COLUMN));
    }

    private static function at(): DateTimeImmutable
    {
        return new DateTimeImmutable('2026-12-22T12:00:00Z');
    }

    /** @return array{Imports, Photos, Originals} */
    private static function postgres(): array
    {
        self::$schema = PostgresSchema::create();
        $store = new Store(self::$schema->pdo);
        $events = new EventRecorder(new PdoOutbox(self::$schema->pdo), 'photos');

        return [new PostgresImports($store, $events), new PostgresPhotos($store), new PostgresOriginals($store)];
    }
}
