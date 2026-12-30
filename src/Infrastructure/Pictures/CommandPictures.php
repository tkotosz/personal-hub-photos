<?php

declare(strict_types=1);

namespace App\Infrastructure\Pictures;

use App\Domain\PhotoKind;
use App\Domain\Picture;
use App\Domain\Pictures;
use App\Domain\ReadPicture;
use JsonException;
use RuntimeException;
use Symfony\Component\Process\Exception\ProcessStartFailedException;
use Symfony\Component\Process\Exception\ProcessTimedOutException;
use Symfony\Component\Process\Process;

use function Safe\file_get_contents;
use function Safe\preg_match;
use function Safe\unlink;

/**
 * Photo and video files read with the tools in the service's image: vips (JPEG, HEIC, PNG, GIF,
 * WebP, and the preview in a DNG) and ffmpeg (videos). A file whose ending says one thing can be the
 * other, so when the first tool makes nothing of it, the second is tried.
 */
final readonly class CommandPictures implements Pictures
{
    /** how good a WebP file is, of 100: a thumbnail has about 10 KB, a large picture some hundred */
    private const int THUMBNAIL_QUALITY = 70;
    private const int LARGE_QUALITY = 80;

    /** seconds a tool may take for one file */
    private const float TIMEOUT = 120.0;

    /** the orientations of EXIF that turn a photo on its side */
    private const array ON_ITS_SIDE = ['5', '6', '7', '8'];

    public function read(string $path): ReadPicture
    {
        $kind = PhotoKind::ofFile($path);
        $read = $kind === PhotoKind::Video
            ? $this->video($path) ?? $this->photo($path)
            : $this->photo($path) ?? $this->video($path);

        return $read ?? new ReadPicture(new Picture($kind), null);
    }

    public function large(string $path): ?string
    {
        return PhotoKind::ofFile($path) === PhotoKind::Video
            ? $this->moment($path, self::LARGE_SIDE, self::LARGE_QUALITY)
                ?? $this->shrunk($path, self::LARGE_SIDE, self::LARGE_QUALITY)
            : $this->shrunk($path, self::LARGE_SIDE, self::LARGE_QUALITY)
                ?? $this->moment($path, self::LARGE_SIDE, self::LARGE_QUALITY);
    }

    private function photo(string $path): ?ReadPicture
    {
        $header = $this->run(['vipsheader', '-a', $path]);
        if ($header === null) {
            return null;
        }
        // of a raw photo only the preview in it is read, whose size is not the photo's
        $isRaw = str_ends_with(strtolower($path), '.dng');
        $width = $isRaw ? null : self::size($header, 'width');
        $height = $isRaw ? null : self::size($header, 'height');
        $isOnItsSide = in_array(self::field($header, 'orientation'), self::ON_ITS_SIDE, true);

        return new ReadPicture(
            new Picture(
                PhotoKind::Photo,
                $isOnItsSide ? $height : $width,
                $isOnItsSide ? $width : $height,
                null,
                self::camera(self::exif($header, 'Make'), self::exif($header, 'Model')),
            ),
            $this->shrunk($path, self::THUMBNAIL_SIDE, self::THUMBNAIL_QUALITY),
        );
    }

    private function video(string $path): ?ReadPicture
    {
        $probed = $this->run([
            'ffprobe', '-v', 'error', '-select_streams', 'v:0', '-print_format', 'json',
            '-show_entries', 'stream=width,height:stream_side_data=rotation:format=duration:format_tags', $path,
        ]);
        try {
            $said = $probed === null ? null : json_decode($probed, true, 16, JSON_THROW_ON_ERROR);
        } catch (JsonException) {
            return null;
        }
        $format = self::part($said, 'format');
        $stream = self::part(self::part($said, 'streams'), 0);
        $width = $stream['width'] ?? null;
        $height = $stream['height'] ?? null;
        // ffprobe takes a text for a video of no size
        if (!is_int($width) || !is_int($height) || $width === 0 || $height === 0) {
            return null;
        }
        $rotation = self::part(self::part($stream, 'side_data_list'), 0)['rotation'] ?? 0;
        $isOnItsSide = is_numeric($rotation) && abs((int) $rotation) % 180 === 90;
        $tags = array_change_key_case(self::part($format, 'tags'));
        $duration = $format['duration'] ?? null;

        return new ReadPicture(
            new Picture(
                PhotoKind::Video,
                $isOnItsSide ? $height : $width,
                $isOnItsSide ? $width : $height,
                is_numeric($duration) ? round((float) $duration, 3) : null,
                self::camera(
                    self::tag($tags, 'com.apple.quicktime.make'),
                    self::tag($tags, 'com.apple.quicktime.model'),
                ),
            ),
            $this->moment($path, self::THUMBNAIL_SIDE, self::THUMBNAIL_QUALITY),
        );
    }

    /**
     * A photo made smaller, its longer side at most this long. A file without its color profile has to be
     * in sRGB: phones take photos in a wider space, which would look pale. (vips 8.19 lists the option as
     * `--output-profile` and takes this name too; the older one of the checks on GitHub knows only this.)
     */
    private function shrunk(string $path, int $side, int $quality): ?string
    {
        $picture = "$path.small.webp";
        $this->run([
            'vipsthumbnail', $path, '--size', "{$side}x$side>", '--export-profile', 'srgb',
            '-o', "{$picture}[Q=$quality,keep=none]",
        ]);

        return self::take($picture);
    }

    /** A video's picture. Its first moment is often black or blurred; one shorter than a second has only that. */
    private function moment(string $path, int $side, int $quality): ?string
    {
        return $this->frame($path, '1', $side, $quality) ?? $this->frame($path, '0', $side, $quality);
    }

    private function frame(string $path, string $second, int $side, int $quality): ?string
    {
        $picture = "$path.small.webp";
        $this->run([
            'ffmpeg', '-v', 'error', '-nostdin', '-y', '-ss', $second, '-i', $path, '-map', '0:v:0', '-frames:v', '1',
            '-vf', "scale='min($side,iw)':'min($side,ih)':force_original_aspect_ratio=decrease",
            '-c:v', 'libwebp', '-quality', (string) $quality, '-map_metadata', '-1', '-f', 'webp', $picture,
        ]);

        return self::take($picture);
    }

    /**
     * @param non-empty-list<string> $command
     * @return string|null what the tool wrote; null when it could not read the file
     */
    private function run(array $command): ?string
    {
        $process = new Process($command, timeout: self::TIMEOUT);
        try {
            $exit = $process->run();
        } catch (ProcessTimedOutException) {
            return null;
        } catch (ProcessStartFailedException $exception) {
            throw new RuntimeException("$command[0] could not be started", 0, $exception);
        }
        if ($exit === 127) {
            throw new RuntimeException("$command[0] is not installed");
        }

        return $exit === 0 ? mb_scrub($process->getOutput()) : null;
    }

    /**
     * The picture a tool wrote, and its file deleted; null when it wrote none. A file is no proof:
     * asked for a moment after a video's end, some versions of ffmpeg write a WebP file with no picture.
     */
    private static function take(string $file): ?string
    {
        if (!is_file($file)) {
            return null;
        }
        $webp = file_get_contents($file);
        unlink($file);
        $hasPicture = str_starts_with($webp, 'RIFF') && substr($webp, 8, 7) === 'WEBPVP8';

        return $hasPicture ? $webp : null;
    }

    private static function field(string $header, string $name): ?string
    {
        return preg_match("/^$name: (.+)$/m", $header, $found) === 1 ? trim($found[1] ?? '') : null;
    }

    private static function size(string $header, string $name): ?int
    {
        $size = (int) self::field($header, $name);

        return $size > 0 ? $size : null;
    }

    /** vips writes a text of EXIF twice: `Example (Example, ASCII, 8 components, 8 bytes)`. */
    private static function exif(string $header, string $name): string
    {
        $isThere = preg_match("/^exif-ifd0-$name: (.*) \\(\\1, ASCII,/m", $header, $found) === 1;

        return $isThere ? trim($found[1] ?? '') : '';
    }

    /** @param array<mixed> $tags */
    private static function tag(array $tags, string $name): string
    {
        return is_string($tags[$name] ?? null) ? trim($tags[$name]) : '';
    }

    /** The maker and the model; many models start with the maker already. */
    private static function camera(string $make, string $model): ?string
    {
        $isNamedTwice = str_starts_with(strtolower($model), strtolower($make));
        $camera = $isNamedTwice ? $model : trim("$make $model");

        return $camera === '' ? null : $camera;
    }

    /** @return array<mixed> */
    private static function part(mixed $of, string|int $name): array
    {
        $part = is_array($of) ? ($of[$name] ?? null) : null;

        return is_array($part) ? $part : [];
    }
}
