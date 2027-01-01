<?php

declare(strict_types=1);

namespace App\Tests\Ports\Http;

use App\Domain\Thumbnails;
use App\Infrastructure\InMemory\InMemoryThumbnails;
use App\Tests\TestContainer;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Psr\Http\Message\ResponseInterface;
use RuntimeException;
use Turnout\Testing\Requests;

/** The thumbnails as the owner's browser gets them. */
final class ThumbnailEndpointTest extends TestCase
{
    public function testAThumbnailIsKeptByTheBrowser(): void
    {
        $thumbnails = new InMemoryThumbnails();
        $id = $thumbnails->keep('webp');

        $answer = self::get("/thumbnails/$id.webp", $thumbnails);

        self::assertSame([200, 'webp'], [$answer->getStatusCode(), (string) $answer->getBody()]);
        self::assertSame('image/webp', $answer->getHeaderLine('content-type'));
        self::assertSame('private, max-age=31536000, immutable', $answer->getHeaderLine('cache-control'));
        self::assertSame('nosniff', $answer->getHeaderLine('x-content-type-options'));
    }

    #[DataProvider('others')]
    public function testAnythingElseIsNotFoundAndNotKept(string $path): void
    {
        $thumbnails = new InMemoryThumbnails();
        $id = $thumbnails->keep('webp');

        $answer = self::get(str_replace('ID', $id, $path), $thumbnails);

        self::assertSame(404, $answer->getStatusCode());
        self::assertFalse($answer->hasHeader('cache-control'));
    }

    /** @return iterable<array{string}> */
    public static function others(): iterable
    {
        yield ['/thumbnails/0123456789abcdef0123456789abcdef.webp'];
        yield ['/thumbnails/ID'];
        yield ['/thumbnails/ID.jpg'];
        yield ['/thumbnails/ID/ID.webp'];
        yield ['/thumbnails/..%2F..%2Fcomposer.json'];
        yield ['/thumbnails/.webp'];
        yield ['/thumbnails/'];
    }

    public function testADiskThatCannotBeReadIsAnErrorAndNotKept(): void
    {
        $broken = self::createStub(Thumbnails::class);
        $broken->method('get')->willThrowException(new RuntimeException('The disk is gone'));

        $answer = self::get('/thumbnails/0123456789abcdef0123456789abcdef.webp', $broken);

        self::assertSame(500, $answer->getStatusCode());
        self::assertFalse($answer->hasHeader('cache-control'));
    }

    private static function get(string $path, Thumbnails $thumbnails): ResponseInterface
    {
        return TestContainer::kernel([Thumbnails::class => $thumbnails])->handle(Requests::get($path));
    }
}
