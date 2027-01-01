<?php

declare(strict_types=1);

namespace App\Tests\Ports\Http;

use App\Application\CountPhotos\CountPhotos;
use App\Application\CountPhotos\Data\Months;
use App\Application\CountPhotos\ReadModel\MonthCount;
use App\Application\ListImports\Data\ImportsQuery;
use App\Application\ListImports\Data\LatestImports;
use App\Application\ListImports\ListImports;
use App\Application\ListPhotos\Data\PhotosQuery;
use App\Application\ListPhotos\ListPhotos;
use App\Application\ListPhotos\ReadModel\PhotoFilter;
use App\Application\ListPhotos\ReadModel\PhotoPage;
use App\Application\RequestClips\Data\RequestedVideos;
use App\Application\RequestClips\Data\VideosToPlay;
use App\Application\RequestClips\RequestClips;
use App\Application\RequestLargePictures\Data\PhotosToEnlarge;
use App\Application\RequestLargePictures\Data\RequestedPhotos;
use App\Application\RequestLargePictures\RequestLargePictures;
use App\Application\ShowPhoto\Data\PhotoQuery;
use App\Application\ShowPhoto\ShowPhoto;
use App\Application\ShowPhotos\Data\PhotosByIdQuery;
use App\Application\ShowPhotos\Data\PhotosInOrder;
use App\Application\ShowPhotos\ShowPhotos;
use App\Application\StartImport\Data\TakeoutToImport;
use App\Application\StartImport\StartImport;
use App\Domain\Clip;
use App\Domain\Clips;
use App\Domain\ClipState;
use App\Domain\Import;
use App\Domain\ImportReport;
use App\Domain\LargePictures;
use App\Domain\NoSuchDirectory;
use App\Domain\NoSuchPhoto;
use App\Domain\Photo;
use App\Domain\PhotoKind;
use App\Domain\PhotoLink;
use App\Domain\Picture;
use App\Domain\Position;
use App\Domain\Thumbnails;
use App\Domain\TooManyPhotos;
use App\Infrastructure\InMemory\InMemoryThumbnails;
use App\Presentation\Http\GraphQL\AdminGraphQLEndpoint;
use App\Tests\TestContainer;
use LogicException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Psr\Http\Message\ServerRequestInterface;
use RuntimeException;
use Safe\DateTimeImmutable;
use Tkotosz\Container\Container;
use Turnout\Pipeline\BrokenPipe;
use Turnout\Pipeline\DomainError;
use Turnout\Pipeline\NotAccepted;
use Turnout\Pipelines;
use Turnout\Testing\Requests;
use Turnout\Testing\Responses;
use Turnout\Testing\StandIn;

use function Safe\json_encode;

/**
 * A port test: the GraphQL endpoint on requests, stand-ins in place of its use cases. It checks
 * the endpoint's own work: the arguments made into the use cases' commands and queries, and each
 * result and error answered in GraphQL's shape (user errors, GraphQL errors).
 */
final class AdminGraphQLEndpointTest extends TestCase
{
    private const string ID = '01a27107-56df-7b9b-a174-24084c7e6578';
    private const string OTHER = '01a27107-56df-7b9b-a174-24084c7e6579';

    public function testAPhotoIsAnsweredWithItsThumbnail(): void
    {
        $thumbnails = new InMemoryThumbnails();
        $thumbnail = $thumbnails->keep('webp');
        $show = StandIn::giving(self::photo($thumbnail));

        $answer = self::send(self::query(
            'query($id: ID!) { photo(id: $id) { id link fileName kind takenAt position { latitude longitude } '
            . 'description people width height durationSeconds camera thumbnailPath thumbnail '
            . 'original { id } large { id } clip { id } clipState } }',
            ['id' => self::ID],
        ), [ShowPhoto::class => $show], $thumbnails);

        self::assertEquals(new PhotoQuery(self::ID), $show->received());
        self::assertSame(['data' => ['photo' => [
            'id' => self::ID,
            'link' => 'https://photos.google.com/photo/a',
            'fileName' => 'show.mp4',
            'kind' => 'VIDEO',
            'takenAt' => '2026-07-10T10:00:00.000Z',
            'position' => ['latitude' => 10.5, 'longitude' => -20.25],
            'description' => null,
            'people' => ['Ada Example'],
            'width' => 1920,
            'height' => 1080,
            'durationSeconds' => 12.5,
            'camera' => 'Example One',
            'thumbnailPath' => "/thumbnails/$thumbnail.webp",
            'thumbnail' => base64_encode('webp'),
            'original' => null,
            'large' => null,
            'clip' => null,
            'clipState' => 'NONE',
        ]]], Responses::json($answer));
    }

    public function testAPhotoNobodyKnowsIsNull(): void
    {
        $answer = self::send(
            self::query('{ photo(id: "x") { id } }'),
            [ShowPhoto::class => StandIn::giving(new NoSuchPhoto('x'))],
        );

        self::assertSame(['data' => ['photo' => null]], Responses::json($answer));
    }

    public function testPhotosByIdAreAnsweredInOrderTheirPicturesAndClipsReadAtOnce(): void
    {
        $show = StandIn::giving(new PhotosInOrder([self::photo(null), null, self::photo(null, id: self::OTHER)]));
        $clips = self::createMock(Clips::class);
        $clips->expects(self::once())->method('of')->with([self::ID, self::OTHER])
            ->willReturn([self::OTHER => new Clip(ClipState::Waiting)]);
        $largePictures = self::createMock(LargePictures::class);
        $largePictures->expects(self::once())->method('filesOf')->with([self::ID, self::OTHER])
            ->willReturn([self::ID => 'large-a']);

        $answer = self::send(self::query(
            'query($ids: [ID!]!) { photosById(ids: $ids) { id large { id } clip { id } clipState } }',
            ['ids' => [self::ID, 'x', self::OTHER]],
        ), [ShowPhotos::class => $show], clips: $clips, largePictures: $largePictures);

        self::assertEquals(new PhotosByIdQuery([self::ID, 'x', self::OTHER]), $show->received());
        self::assertSame(['data' => ['photosById' => [
            ['id' => self::ID, 'large' => ['id' => 'large-a'], 'clip' => null, 'clipState' => 'NONE'],
            null,
            ['id' => self::OTHER, 'large' => null, 'clip' => null, 'clipState' => 'WAITING'],
        ]]], Responses::json($answer));
    }

    public function testTooManyPhotosByIdAreAnErrorThatSaysWhy(): void
    {
        $json = Responses::json(self::send(
            self::query('{ photosById(ids: ["x"]) { id } }'),
            [ShowPhotos::class => StandIn::giving(new TooManyPhotos(201, 200))],
        ));

        self::assertIsArray($json);
        self::assertStringContainsString('at most 200', json_encode($json['errors'] ?? null));
    }

    public function testTheFilterIsTheQueryAndAPageIsAConnection(): void
    {
        $list = StandIn::giving(new PhotoPage([self::photo(null)], true, 7));

        $answer = self::send(self::query(
            'query($f: PhotoFilterInput) { photos(first: 1, after: "'
            . base64_encode('01a27108-0000-7000-8000-000000000000')
            . '", filter: $f) { nodes { fileName thumbnailPath thumbnail } '
            . 'pageInfo { hasNextPage endCursor } totalCount } }',
            ['f' => [
                'from' => '2026-07-01T00:00:00.000Z',
                'to' => '2026-08-01',
                'near' => ['latitude' => 10, 'longitude' => 20.5, 'meters' => 250],
                'person' => ' ada ',
                'text' => ' ',
                'kind' => 'VIDEO',
            ]],
        ), [ListPhotos::class => $list]);

        self::assertEquals(new PhotosQuery(new PhotoFilter(
            new DateTimeImmutable('2026-07-01T00:00:00Z'),
            new DateTimeImmutable('2026-08-01T00:00:00Z'),
            Position::from(10.0, 20.5),
            250.0,
            'ada',
            null,
            PhotoKind::Video,
        ), 1, '01a27108-0000-7000-8000-000000000000'), $list->received());
        self::assertSame(['data' => ['photos' => [
            'nodes' => [['fileName' => 'show.mp4', 'thumbnailPath' => null, 'thumbnail' => null]],
            'pageInfo' => ['hasNextPage' => true, 'endCursor' => base64_encode(self::ID)],
            'totalCount' => 7,
        ]]], Responses::json($answer));
    }

    #[DataProvider('noFilters')]
    public function testAFilterThatCannotBeMeantIsAnErrorThatSaysWhy(string $filter, string $why): void
    {
        $json = Responses::json(self::send(self::query("{ photos(filter: {{$filter}}) { totalCount } }"), []));

        self::assertIsArray($json);
        self::assertStringContainsString($why, json_encode($json['errors'] ?? null));
    }

    /** @return iterable<array{string, string}> */
    public static function noFilters(): iterable
    {
        yield ['from: "yesterday"', 'from is no time'];
        yield ['to: "2026-13-45"', 'to is no time'];
        yield ['near: {latitude: 91, longitude: 0}', 'near is no point'];
        yield ['near: {latitude: 1, longitude: 1, meters: 0}', 'near.meters'];
    }

    public function testTheMonthsAreAnswered(): void
    {
        $answer = self::send(
            self::query('{ photoMonths { month count } }'),
            [CountPhotos::class => StandIn::giving(new Months([new MonthCount('2026-07', 2)]))],
        );

        self::assertSame(
            ['data' => ['photoMonths' => [['month' => '2026-07', 'count' => 2]]]],
            Responses::json($answer),
        );
    }

    public function testAnImportIsStarted(): void
    {
        $start = StandIn::giving(new Import(self::ID, 'photos/imports/a', true, self::at(), 3));

        $answer = self::send(self::query(
            'mutation { importPhotos(input: {directory: "photos/imports/a", deletesTakeout: true}) '
            . '{ import { id parts finishedAt editedCopies leftOver } userErrors { code } } }',
        ), [StartImport::class => $start]);

        self::assertEquals(new TakeoutToImport('photos/imports/a', true), $start->received());
        self::assertSame(['data' => ['importPhotos' => [
            'import' => [
                'id' => self::ID, 'parts' => 3, 'finishedAt' => null, 'editedCopies' => null, 'leftOver' => null,
            ],
            'userErrors' => [],
        ]]], Responses::json($answer));
    }

    public function testADirectoryThatIsNoneIsAUserError(): void
    {
        $answer = self::send(
            self::query(
                'mutation { importPhotos(input: {directory: "x"}) { import { id } userErrors { path code } } }',
            ),
            [StartImport::class => StandIn::giving(new NoSuchDirectory('x'))],
        );

        self::assertSame(['data' => ['importPhotos' => [
            'import' => null,
            'userErrors' => [['path' => ['input', 'directory'], 'code' => 'NO_SUCH_DIRECTORY']],
        ]]], Responses::json($answer));
    }

    public function testLargePicturesAreAskedFor(): void
    {
        $request = StandIn::giving(new RequestedPhotos([self::photo(null)]));

        $answer = self::send(self::query(
            'mutation($ids: [ID!]!) { makeLargePictures(input: {photoIds: $ids}) '
            . '{ photos { id large { id } } userErrors { code } } }',
            ['ids' => [self::ID]],
        ), [RequestLargePictures::class => $request]);

        self::assertEquals(new PhotosToEnlarge([self::ID]), $request->received());
        self::assertSame(['data' => ['makeLargePictures' => [
            'photos' => [['id' => self::ID, 'large' => null]],
            'userErrors' => [],
        ]]], Responses::json($answer));
    }

    #[DataProvider('clips')]
    public function testAClipIsAnsweredWithHowFarItIs(Picture $picture, Clip $clip, ?string $file, ?string $state): void
    {
        $clips = self::createStub(Clips::class);
        $clips->method('of')->willReturn([self::ID => $clip]);

        $answer = self::send(
            self::query('{ photo(id: "x") { clip { id } clipState } }'),
            [ShowPhoto::class => StandIn::giving(self::photo(null, $picture))],
            clips: $clips,
        );

        self::assertSame(['data' => ['photo' => [
            'clip' => $file === null ? null : ['id' => $file],
            'clipState' => $state,
        ]]], Responses::json($answer));
    }

    /** @return iterable<array{Picture, Clip, ?string, ?string}> */
    public static function clips(): iterable
    {
        $video = new Picture(PhotoKind::Video, durationSeconds: 900.0);
        $ready = new Clip(ClipState::Ready, self::ID);
        yield [$video, $ready, self::ID, 'READY'];
        yield [$video, new Clip(ClipState::Waiting), null, 'WAITING'];
        yield [$video, new Clip(ClipState::Failed), null, 'FAILED'];
        yield [new Picture(PhotoKind::Video, durationSeconds: 900.1), $ready, null, 'TOO_LONG'];
        yield [new Picture(PhotoKind::Video), $ready, self::ID, 'READY'];
        yield [new Picture(PhotoKind::Photo), $ready, null, null];
    }

    public function testClipsAreAskedFor(): void
    {
        $request = StandIn::giving(new RequestedVideos([self::photo(null)]));

        $answer = self::send(self::query(
            'mutation($ids: [ID!]!) { makeClips(input: {photoIds: $ids}) '
            . '{ photos { id clipState } userErrors { code } } }',
            ['ids' => [self::ID]],
        ), [RequestClips::class => $request]);

        self::assertEquals(new VideosToPlay([self::ID]), $request->received());
        self::assertSame(['data' => ['makeClips' => [
            'photos' => [['id' => self::ID, 'clipState' => 'NONE']],
            'userErrors' => [],
        ]]], Responses::json($answer));
    }

    #[DataProvider('refusedLargePictures')]
    public function testClipsThatCannotBeAskedForAreAUserError(DomainError $error, string $code): void
    {
        $answer = self::send(self::query(
            'mutation { makeClips(input: {photoIds: ["x"]}) { photos { id } userErrors { path code } } }',
        ), [RequestClips::class => StandIn::giving($error)]);

        self::assertSame(['data' => ['makeClips' => [
            'photos' => [],
            'userErrors' => [['path' => ['input', 'photoIds'], 'code' => $code]],
        ]]], Responses::json($answer));
    }

    #[DataProvider('refusedLargePictures')]
    public function testLargePicturesThatCannotBeAskedForAreAUserError(DomainError $error, string $code): void
    {
        $answer = self::send(self::query(
            'mutation { makeLargePictures(input: {photoIds: ["x"]}) { photos { id } userErrors { path code } } }',
        ), [RequestLargePictures::class => StandIn::giving($error)]);

        self::assertSame(['data' => ['makeLargePictures' => [
            'photos' => [],
            'userErrors' => [['path' => ['input', 'photoIds'], 'code' => $code]],
        ]]], Responses::json($answer));
    }

    /** @return iterable<array{DomainError, string}> */
    public static function refusedLargePictures(): iterable
    {
        yield [new TooManyPhotos(51, 50), 'TOO_MANY_PHOTOS'];
        yield [new NoSuchPhoto('x'), 'NO_SUCH_PHOTO'];
    }

    public function testTheImportsAreAnswered(): void
    {
        $list = StandIn::giving(new LatestImports([new Import(
            self::ID,
            'photos/imports/a',
            false,
            self::at(),
            3,
            2,
            ['photos/imports/a/3.zip' => 'it is gone'],
            10,
            20,
            1,
            new ImportReport(4, 5, ['x/y.jpg']),
            self::at(),
            30,
            40,
        )]));

        $answer = self::send(self::query(
            '{ photoImports(first: 5) { directory deletesTakeout requestedAt finishedAt partsRead '
            . 'failedParts { path problem } newPhotos photos withoutThumbnail newOriginals originals '
            . 'editedCopies clips leftOver } }',
        ), [ListImports::class => $list]);

        self::assertEquals(new ImportsQuery(5), $list->received());
        self::assertSame(['data' => ['photoImports' => [[
            'directory' => 'photos/imports/a',
            'deletesTakeout' => false,
            'requestedAt' => '2026-07-10T10:00:00.000Z',
            'finishedAt' => '2026-07-10T10:00:00.000Z',
            'partsRead' => 2,
            'failedParts' => [['path' => 'photos/imports/a/3.zip', 'problem' => 'it is gone']],
            'newPhotos' => 10,
            'photos' => 20,
            'withoutThumbnail' => 1,
            'newOriginals' => 30,
            'originals' => 40,
            'editedCopies' => 4,
            'clips' => 5,
            'leftOver' => ['x/y.jpg'],
        ]]]], Responses::json($answer));
    }

    public function testAStoreThatIsDownIsAGraphQLError(): void
    {
        $answer = self::send(
            self::query('{ photos { totalCount } }'),
            [ListPhotos::class => StandIn::giving(new BrokenPipe(new RuntimeException('down'), 'FindPage'))],
        );

        self::assertSame(200, Responses::status($answer));
        $json = Responses::json($answer);
        self::assertIsArray($json);
        self::assertArrayHasKey('errors', $json);
    }

    public function testABodyThatIsNoGraphQLRequestIs400(): void
    {
        $answer = self::send(Requests::json('/graphql/admin', ['nothing' => 'here']), []);

        self::assertSame(400, Responses::status($answer));
        self::assertSame(
            ['errors' => [['message' => 'Expected a JSON body with a "query" string.']]],
            Responses::json($answer),
        );
    }

    /** @param array<string, mixed> $variables */
    private static function query(string $query, array $variables = []): ServerRequestInterface
    {
        return Requests::json('/graphql/admin', ['query' => $query, 'variables' => $variables]);
    }

    /** @param non-empty-string $id */
    private static function photo(?string $thumbnail, ?Picture $picture = null, string $id = self::ID): Photo
    {
        $link = PhotoLink::from('https://photos.google.com/photo/a');

        return new Photo(
            $id,
            $link instanceof PhotoLink ? $link : throw new LogicException($link->why),
            'show.mp4',
            self::at(),
            Position::from(10.5, -20.25),
            null,
            ['Ada Example'],
            $picture ?? new Picture(PhotoKind::Video, 1920, 1080, 12.5, 'Example One', $thumbnail),
        );
    }

    private static function at(): DateTimeImmutable
    {
        return new DateTimeImmutable('2026-07-10T10:00:00Z');
    }

    /** @param array<class-string, StandIn> $standIns */
    private static function send(
        ServerRequestInterface $request,
        array $standIns,
        InMemoryThumbnails $thumbnails = new InMemoryThumbnails(),
        ?Clips $clips = null,
        ?LargePictures $largePictures = null,
    ): mixed {
        // the resolvers run the use cases through the container's Pipelines: the stand-ins go there
        $container = TestContainer::create([
            Pipelines::class => static fn (Container $c): Pipelines => new Pipelines($c)->with($standIns),
            Thumbnails::class => $thumbnails,
            ...($clips === null ? [] : [Clips::class => $clips]),
            ...($largePictures === null ? [] : [LargePictures::class => $largePictures]),
        ]);
        $endpoint = $container->get(Pipelines::class)->resolve(AdminGraphQLEndpoint::class);
        $answer = $endpoint($request);
        if ($answer instanceof NotAccepted) {
            throw new LogicException('The endpoint did not take the request');
        }

        return $answer;
    }
}
