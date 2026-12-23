<?php

declare(strict_types=1);

namespace App\Tests\Unit\Domain;

use App\Domain\TakeoutNames;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/** How the files of a Takeout belong together. */
final class TakeoutNamesTest extends TestCase
{
    #[DataProvider('metadata')]
    public function testTheMetadataOfAFile(string $file, string $metadata): void
    {
        self::assertSame($metadata, TakeoutNames::metadataOf($file));
    }

    /** @return iterable<array{string, string}> */
    public static function metadata(): iterable
    {
        yield ['beach.jpg', 'beach.jpg.supplemental-metadata.json'];
        yield ['beach(12).jpg', 'beach.jpg.supplemental-metadata(12).json'];
        yield ['beach (at noon).jpg', 'beach (at noon).jpg.supplemental-metadata.json'];
        yield ['beach(2)', 'beach.supplemental-metadata(2).json'];
        yield ['x.MP.jpg', 'x.MP.jpg.supplemental-metadata.json'];
    }

    public function testEveryNameTheMetadataOfAFileCanHave(): void
    {
        self::assertSame([
            'beach(2).jpg.supplemental-metadata.json',
            'beach.jpg.supplemental-metadata(2).json',
            'beach(2).supplemental-metadata.json',
            'beach.supplemental-metadata(2).json',
        ], TakeoutNames::metadataNamesOf('beach(2).jpg'));
        self::assertSame(['beach.supplemental-metadata.json'], TakeoutNames::metadataNamesOf('beach'));
    }

    #[DataProvider('originals')]
    public function testTheOriginalOfAnEditedCopy(string $file, ?string $original): void
    {
        self::assertSame($original, TakeoutNames::originalOf($file));
    }

    /** @return iterable<array{string, ?string}> */
    public static function originals(): iterable
    {
        yield ['beach-edited.jpg', 'beach.jpg'];
        yield ['beach-szerkesztve(1).jpg', 'beach(1).jpg'];
        yield ['a-b-módosítva.jpg', 'a-b.jpg'];
        yield ['beach.jpg', null];
        yield ['beach-2.jpg', null];
    }

    public function testTheStartOfAClipsPhoto(): void
    {
        self::assertSame('beach.', TakeoutNames::photoOfClip('beach.MP4'));
        self::assertSame('beach.', TakeoutNames::photoOfClip('beach.MP'));
        self::assertNull(TakeoutNames::photoOfClip('beach.jpg'));
        self::assertNull(TakeoutNames::photoOfClip('.mp4'));
    }

    public function testTheNameBeforeThePartNumber(): void
    {
        self::assertSame('a-b.mp4', TakeoutNames::beforePartNumber('a-b-023.mp4'));
        self::assertNull(TakeoutNames::beforePartNumber('a-b.mp4'));
        self::assertNull(TakeoutNames::beforePartNumber('a-12.mp4'));
    }
}
