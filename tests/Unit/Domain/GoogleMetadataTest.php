<?php

declare(strict_types=1);

namespace App\Tests\Unit\Domain;

use App\Domain\GoogleMetadata;
use App\Domain\NotAPhoto;
use App\Domain\Position;
use App\Tests\Support\GoogleJson;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/** What is read from Google's JSON file beside a photo. */
final class GoogleMetadataTest extends TestCase
{
    public function testAPhotoIsRead(): void
    {
        $json = GoogleJson::of(
            'a',
            'beach.jpg',
            '2026-07-10 10:00',
            Position::from(10.5, -20.25),
            ['Ada Example', ' ', 'Ada Example'],
            ' At the sea ',
        );

        $metadata = GoogleMetadata::from($json);

        self::assertInstanceOf(GoogleMetadata::class, $metadata);
        self::assertSame('https://photos.google.com/photo/a', $metadata->link->asString());
        self::assertSame('beach.jpg', $metadata->fileName);
        self::assertSame('2026-07-10T10:00:00+00:00', $metadata->takenAt->format('c'));
        self::assertSame('2026-07-14T03:33:00+00:00', $metadata->addedAt?->format('c'));
        self::assertEquals(Position::from(10.5, -20.25), $metadata->position);
        self::assertSame(['Ada Example'], $metadata->people);
        self::assertSame('At the sea', $metadata->description);
        self::assertFalse($metadata->isTrashed);
        self::assertSame($json, $metadata->json);
    }

    public function testWhatGoogleDoesNotKnowIsNull(): void
    {
        $metadata = GoogleMetadata::from(GoogleJson::of('a', "bea\0ch.jpg", isTrashed: true));

        self::assertInstanceOf(GoogleMetadata::class, $metadata);
        self::assertNull($metadata->position, '0, 0 is "not known"');
        self::assertNull($metadata->description);
        self::assertSame([], $metadata->people);
        self::assertTrue($metadata->isTrashed);
        self::assertSame('beach.jpg', $metadata->fileName, 'no database takes the byte 0');
    }

    public function testThePlaceInThePhotosFileStandsIn(): void
    {
        $metadata = GoogleMetadata::from('{"title": "a.jpg", "url": "https://photos.google.com/photo/a", '
            . '"photoTakenTime": {"timestamp": "-5"}, "geoData": {"latitude": 0.0, "longitude": 0.0}, '
            . '"geoDataExif": {"latitude": 1.5, "longitude": 2.5}}');

        self::assertInstanceOf(GoogleMetadata::class, $metadata);
        self::assertEquals(Position::from(1.5, 2.5), $metadata->position);
        self::assertNull($metadata->addedAt);
        self::assertSame('1969-12-31T23:59:55+00:00', $metadata->takenAt->format('c'));
    }

    #[DataProvider('others')]
    public function testAnythingElseIsNoPhoto(string $json): void
    {
        self::assertInstanceOf(NotAPhoto::class, GoogleMetadata::from($json));
    }

    /** @return iterable<string, array{string}> */
    public static function others(): iterable
    {
        yield 'no JSON' => ['<html>'];
        yield 'an album' => ['{"title": "Summer", "access": "protected"}'];
        yield 'a list' => ['[1, 2]'];
        yield 'another address' => ['{"title": "a", "url": "https://example.com/photo/a", '
            . '"photoTakenTime": {"timestamp": "5"}}'];
        yield 'no time' => ['{"title": "a", "url": "https://photos.google.com/photo/a"}'];
    }
}
