<?php

declare(strict_types=1);

namespace App\Tests\EndToEnd;

use App\Application\ListPhotos\ReadModel\PhotoFilter;
use App\Application\StartImport\Data\TakeoutToImport;
use App\Application\StartImport\StartImport;
use App\Infrastructure\InMemory\InMemoryPhotos;
use App\Infrastructure\InMemory\InMemoryTakeouts;
use App\Tests\Application\Importer;
use App\Tests\Support\GoogleJson;
use App\Tests\TestContainer;
use PHPUnit\Framework\TestCase;
use Turnout\Console\Console;
use Turnout\Pipelines;
use Turnout\Testing\CommandLines;
use Turnout\Testing\Requests;
use Turnout\Testing\Responses;

/**
 * End to end, a few on purpose: the service booted as `public/index.php` boots it, its middleware
 * included, on the test container's stores; the contract's endpoints answered, and a Takeout
 * imported and its photo read through GraphQL. The rules are the features', the answers the port tests'.
 */
final class ApplicationTest extends TestCase
{
    public function testTheContractsEndpointsAnswer(): void
    {
        $kernel = TestContainer::kernel();

        $health = $kernel->handle(Requests::get('/health'));
        $metrics = $kernel->handle(Requests::get('/metrics'));
        $tools = $kernel->handle(Requests::get('/mcp-tools/admin.graphql'));

        self::assertSame(['status' => 'ok', 'checks' => ['database' => 'ok']], Responses::json($health));
        self::assertStringContainsString("photos_outbox_pending 0\n", (string) $metrics->getBody());
        self::assertSame('application/graphql; charset=utf-8', $tools->getHeaderLine('content-type'));
        self::assertStringContainsString('@mcpTool(name: "photos_find"', (string) $tools->getBody());
        self::assertNotSame('', $health->getHeaderLine('x-correlation-id'), 'the middleware ran');
    }

    public function testATakeoutAskedForIsImportedAndItsPhotoIsRead(): void
    {
        $kernel = TestContainer::kernel();
        $takeouts = $kernel->container()->get(InMemoryTakeouts::class);
        $takeouts->put('photos/imports/a', '1.zip', 'F', 'beach.jpg');
        $takeouts->put(
            'photos/imports/a',
            '1.zip',
            'F',
            'beach.jpg.supplemental-metadata.json',
            GoogleJson::of('a', 'beach.jpg'),
        );

        $kernel->handle(Requests::json('/graphql/admin', [
            'query' => 'mutation { importPhotos(input: {directory: "photos/imports/a"}) { import { id } } }',
        ]));
        $kernel->container()->get(Importer::class)->run();
        $list = $kernel->handle(Requests::json('/graphql/admin', [
            'query' => '{ photos { nodes { fileName thumbnail original { id } } } photoImports { newPhotos } }',
        ]));

        self::assertSame(['data' => [
            'photos' => ['nodes' => [[
                'fileName' => 'beach.jpg',
                'thumbnail' => base64_encode('thumbnail of beach.jpg'),
                'original' => ['id' => '01b00000-0000-7000-8000-000000000001'],
            ]]],
            'photoImports' => [['newPhotos' => 1]],
        ]], Responses::json($list));
    }

    public function testAClipAskedForIsMadeByItsOwnCommand(): void
    {
        $kernel = TestContainer::kernel();
        $container = $kernel->container();
        $takeouts = $container->get(InMemoryTakeouts::class);
        $takeouts->put('photos/imports/a', '1.zip', 'F', 'show.mp4');
        $json = GoogleJson::of('a', 'show.mp4');
        $takeouts->put('photos/imports/a', '1.zip', 'F', 'show.mp4.supplemental-metadata.json', $json);
        $container->get(Pipelines::class)->run(StartImport::class, new TakeoutToImport('photos/imports/a'));
        $container->get(Importer::class)->run();
        $video = $container->get(InMemoryPhotos::class)->page(new PhotoFilter(), 1, null)->photos[0];

        $kernel->handle(Requests::json('/graphql/admin', [
            'query' => 'mutation($ids: [ID!]!) { makeClips(input: {photoIds: $ids}) { userErrors { code } } }',
            'variables' => ['ids' => [$video->id]],
        ]));
        CommandLines::run(Console::standalone($kernel, 'photos', 'test'), ['clips:run', '--once']);
        $answer = $kernel->handle(Requests::json('/graphql/admin', [
            'query' => '{ photos { nodes { clip { id } clipState } } }',
        ]));

        self::assertSame(
            ['data' => ['photos' => ['nodes' => [['clip' => ['id' => "clip-$video->id"], 'clipState' => 'READY']]]]],
            Responses::json($answer),
        );
    }

    public function testALargePictureAskedForIsMadeByTheImporter(): void
    {
        $kernel = TestContainer::kernel();
        $container = $kernel->container();
        $takeouts = $container->get(InMemoryTakeouts::class);
        $takeouts->put('photos/imports/a', '1.zip', 'F', 'beach.jpg');
        $json = GoogleJson::of('a', 'beach.jpg');
        $takeouts->put('photos/imports/a', '1.zip', 'F', 'beach.jpg.supplemental-metadata.json', $json);
        $container->get(Pipelines::class)->run(StartImport::class, new TakeoutToImport('photos/imports/a'));
        $container->get(Importer::class)->run();
        $photo = $container->get(InMemoryPhotos::class)->page(new PhotoFilter(), 1, null)->photos[0];

        $kernel->handle(Requests::json('/graphql/admin', [
            'query' => 'mutation($ids: [ID!]!) { makeLargePictures(input: {photoIds: $ids}) { userErrors { code } } }',
            'variables' => ['ids' => [$photo->id]],
        ]));
        CommandLines::run(Console::standalone($kernel, 'photos', 'test'), ['imports:run', '--once']);
        $answer = $kernel->handle(Requests::json('/graphql/admin', [
            'query' => '{ photos { nodes { large { id } } } }',
        ]));

        self::assertSame(
            ['data' => ['photos' => ['nodes' => [['large' => ['id' => "large-$photo->id"]]]]]],
            Responses::json($answer),
        );
    }
}
