<?php

declare(strict_types=1);

namespace App\Tests\Adapters;

use App\Domain\PhotoKind;
use App\Domain\Picture;
use App\Infrastructure\Pictures\CommandPictures;
use App\Tests\Support\Folder;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Process\Process;

use function Safe\copy;
use function Safe\file_get_contents;
use function Safe\file_put_contents;
use function Safe\getimagesizefromstring;

/** Photos and videos made here (a test pattern), read with the real tools: vips and ffmpeg. */
final class CommandPicturesTest extends TestCase
{
    private Folder $folder;

    protected function setUp(): void
    {
        $this->folder = new Folder();
    }

    protected function tearDown(): void
    {
        $this->folder->delete();
    }

    public function testAPhotoIsReadUpright(): void
    {
        $path = $this->pattern('beach.jpg', '1200x800', '-frames:v', '1');
        $jpeg = file_get_contents($path);
        // EXIF goes right after the first two bytes; orientation 6: turned on its side
        file_put_contents($path, substr($jpeg, 0, 2) . self::exif('Example', 'Example One', 6) . substr($jpeg, 2));

        $read = new CommandPictures()->read($path);

        self::assertEquals(new Picture(PhotoKind::Photo, 800, 1200, null, 'Example One'), $read->picture);
        self::assertSame([267, 400], self::sizeOf($read->thumbnail));
        self::assertStringNotContainsString('Example', (string) $read->thumbnail, 'nothing of EXIF is in it');
        self::assertSame(['beach.jpg'], $this->folder->files(), 'the thumbnail is no file any more');
    }

    public function testASmallPictureIsNotMadeLarger(): void
    {
        $read = new CommandPictures()->read($this->pattern('icon.png', '120x90', '-frames:v', '1'));

        self::assertEquals(new Picture(PhotoKind::Photo, 120, 90), $read->picture);
        self::assertSame([120, 90], self::sizeOf($read->thumbnail));
    }

    public function testAVideoHasALengthAndAFrameAsThumbnail(): void
    {
        $read = new CommandPictures()->read($this->pattern('show.mp4', '640x360', '-t', '2'));

        self::assertEquals(new Picture(PhotoKind::Video, 640, 360, 2.0), $read->picture);
        self::assertSame([400, 225], self::sizeOf($read->thumbnail));
    }

    public function testAVideoTurnedOnItsSideIsReadUpright(): void
    {
        $flat = $this->pattern('flat.mp4', '640x360', '-t', '0.5');
        $path = "{$this->folder->path}/turned.mp4";
        self::tool('ffmpeg', '-v', 'error', '-display_rotation', '90', '-i', $flat, '-c', 'copy', $path);

        $read = new CommandPictures()->read($path);

        self::assertSame([360, 640], [$read->picture->width, $read->picture->height]);
        self::assertSame([225, 400], self::sizeOf($read->thumbnail), 'a video shorter than a second has one too');
    }

    public function testAFileWithAWrongEndingIsReadAsWhatItIs(): void
    {
        $video = $this->pattern('show.mp4', '640x360', '-t', '1');
        $path = "{$this->folder->path}/show.jpg";
        copy($video, $path);

        self::assertSame(PhotoKind::Video, new CommandPictures()->read($path)->picture->kind);
    }

    public function testADamagedFileSaysNothing(): void
    {
        $path = "{$this->folder->path}/damaged.jpg";
        file_put_contents($path, 'no picture');

        $read = new CommandPictures()->read($path);

        self::assertEquals(new Picture(PhotoKind::Photo), $read->picture);
        self::assertNull($read->thumbnail);
    }

    private function pattern(string $name, string $size, string ...$options): string
    {
        $path = "{$this->folder->path}/$name";
        $source = "testsrc2=size=$size:rate=10";
        self::tool('ffmpeg', '-v', 'error', '-f', 'lavfi', '-i', $source, ...[...$options, $path]);

        return $path;
    }

    private static function tool(string ...$command): void
    {
        new Process(array_values($command))->mustRun();
    }

    /** @return array{int, int} */
    private static function sizeOf(?string $webp): array
    {
        self::assertNotNull($webp);
        $size = getimagesizefromstring($webp);
        self::assertSame('image/webp', $size['mime']);

        return [$size[0], $size[1]];
    }

    /** The EXIF segment of a JPEG with a camera and an orientation. */
    private static function exif(string $make, string $model, int $orientation): string
    {
        $make .= "\0";
        $model .= "\0";
        // the header (8), the number of fields (2), three fields of 12, the next directory (4); then the texts
        $texts = 8 + 2 + 3 * 12 + 4;
        $tiff = "II*\0" . pack('V', 8) . pack('v', 3)
            . pack('vvVV', 0x010F, 2, strlen($make), $texts)
            . pack('vvVV', 0x0110, 2, strlen($model), $texts + strlen($make))
            . pack('vvVvv', 0x0112, 3, 1, $orientation, 0)
            . pack('V', 0) . $make . $model;

        return "\xFF\xE1" . pack('n', strlen($tiff) + 8) . "Exif\0\0" . $tiff;
    }
}
