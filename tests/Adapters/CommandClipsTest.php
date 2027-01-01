<?php

declare(strict_types=1);

namespace App\Tests\Adapters;

use App\Domain\NoClip;
use App\Infrastructure\Clips\CommandClips;
use App\Tests\Support\Folder;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Process\Process;

use function Safe\chmod;
use function Safe\file_get_contents;
use function Safe\file_put_contents;
use function Safe\json_decode;

/** Clips of videos made here (a test pattern), made and looked at with the real ffmpeg. */
final class CommandClipsTest extends TestCase
{
    private const array SOUND = ['-f', 'lavfi', '-i', 'sine=frequency=440:sample_rate=48000', '-c:a', 'aac'];
    private const string HLG = 'setparams=color_primaries=bt2020:colorspace=bt2020nc:color_trc=arib-std-b67:range=tv';

    private Folder $folder;

    protected function setUp(): void
    {
        $this->folder = new Folder();
    }

    protected function tearDown(): void
    {
        $this->folder->delete();
    }

    /** What a phone writes: HEVC with 10 bit in HDR, 60 pictures a second, turned by a note in the file. */
    public function testAPhonesVideoBecomesOneThatPlaysEverywhere(): void
    {
        $flat = $this->video('flat.mov', '2560x1440', 60, [
            ...self::SOUND, '-vf', 'format=yuv420p10le,' . self::HLG, '-c:v', 'libx265', '-preset', 'ultrafast',
            '-x265-params', 'log-level=error:hdr10=1:max-cll=1000,400:master-display=G(13250,34500)B(7500,3000)'
                . 'R(34000,16000)WP(15635,16450)L(10000000,1)',
            '-tag:v', 'hvc1',
        ]);
        $path = "{$this->folder->path}/phone.mov";
        self::tool(
            'ffmpeg',
            ...['-v', 'error', '-display_rotation', '90', '-i', $flat, '-c', 'copy'],
            ...['-metadata', 'creation_time=2026-07-10T10:00:00Z', '-metadata', 'location=+10.5000-020.2500/'],
            ...['-metadata', 'com.apple.quicktime.model=Example One', '-metadata:s:v', 'handler_name=Example'],
            ...['-movflags', 'use_metadata_tags', $path],
        );

        $clip = self::clipOf($path);
        [$video, $sound] = self::streamsOf($clip);

        self::assertSame(
            ['h264', 'yuv420p', 1080, 1920, '30/1', 'bt709', 'bt709', 'bt709', 'tv'],
            array_map(static fn (string $name): mixed => $video[$name] ?? null, [
                'codec_name', 'pix_fmt', 'width', 'height', 'avg_frame_rate',
                'color_space', 'color_transfer', 'color_primaries', 'color_range',
            ]),
        );
        self::assertSame('aac', $sound['codec_name'] ?? null);
        self::assertArrayNotHasKey('side_data_list', $video, 'it is turned itself, and says nothing of HDR');
        self::assertEqualsWithDelta(1.0, self::secondsOf($clip), 0.1);
        $content = file_get_contents($clip);
        self::assertLessThan(strpos($content, 'mdat'), strpos($content, 'moov'), 'its start is at the front');
        foreach (['2026', '10.5', 'Example', 'quicktime'] as $told) {
            self::assertStringNotContainsString($told, $content);
        }
    }

    /**
     * @param list<string> $options
     * @param array{int, int, string, int} $expected width, height, rate, streams
     */
    #[DataProvider('others')]
    public function testOthersKeepTheirSizeAndTheirRate(
        string $name,
        string $size,
        int $rate,
        array $options,
        array $expected,
    ): void {
        $clip = self::clipOf($this->video($name, $size, $rate, $options));
        $said = self::streamsOf($clip);

        self::assertSame(['h264', 'yuv420p', ...$expected], [
            $said[0]['codec_name'] ?? null, $said[0]['pix_fmt'] ?? null,
            $said[0]['width'] ?? null, $said[0]['height'] ?? null, $said[0]['r_frame_rate'] ?? null, count($said),
        ]);
        self::assertEqualsWithDelta(1.0, self::secondsOf($clip), 0.1);
    }

    /** @return iterable<string, array{string, string, int, list<string>, array{int, int, string, int}}> */
    public static function others(): iterable
    {
        yield 'an odd size, without sound' => ['odd.mov', '641x361', 25, [
            '-vf', 'format=yuv444p', '-c:v', 'libx264',
        ], [640, 360, '25/1', 1]];
        yield 'a variable rate' => ['uneven.mp4', '640x360', 60, [
            '-vf', "select='lt(t,0.5)+not(mod(n,3))'", '-fps_mode', 'vfr',
        ], [640, 360, '30/1', 1]];
        yield 'a track of time codes' => ['timed.mov', '640x360', 30, [
            ...self::SOUND, '-timecode', '01:00:00:00',
        ], [640, 360, '30/1', 2]];
        yield 'a WebM file' => ['web.webm', '640x360', 30, [
            '-c:v', 'libvpx',
        ], [640, 360, '30/1', 1]];
    }

    /** HLG writes the white of a sheet of paper as 75%, and a gray card as 38%. */
    public function testHdrGetsOrdinaryBrightness(): void
    {
        foreach ([75 => 0.84, 38 => 0.42] as $written => $shown) {
            $gray = 64 + 876 * $written / 100;
            $path = $this->video("gray-$written.mov", '320x180', 10, [
                '-vf', "format=yuv420p10le,geq=lum=$gray:cb=512:cr=512," . self::HLG, '-c:v', 'libx265',
                '-x265-params', 'log-level=error',
            ]);

            $pixels = self::tool(
                'ffmpeg',
                ...['-v', 'error', '-i', self::clipOf($path), '-frames:v', '1', '-pix_fmt', 'gray'],
                ...['-f', 'rawvideo', '-'],
            );

            self::assertEqualsWithDelta($shown, ord($pixels[0]) / 255, 0.04, "$written%");
        }
    }

    /** As an iPhone's spatial audio: a sound track no ffmpeg reads, here one that only says so. */
    public function testASoundTrackNobodyReadsIsLeftOut(): void
    {
        $unread = ['-f', 'lavfi', '-i', 'sine=sample_rate=48000', '-map', '0:v', '-map', '1:a', '-c:a:0', 'alac'];
        $files = [
            'silent.mov' => [$unread, ['video']],
            'second.mov' => [[...$unread, '-map', '1:a', '-c:a:1', 'aac'], ['video', 'audio']],
        ];
        foreach ($files as $name => [$options, $expected]) {
            $path = $this->video($name, '320x180', 30, $options);
            file_put_contents($path, str_replace('alac', 'apac', file_get_contents($path)));

            $clip = self::clipOf($path);

            self::assertSame($expected, array_column(self::streamsOf($clip), 'codec_type'), $name);
            self::assertEqualsWithDelta(1.0, self::secondsOf($clip), 0.1);
        }
    }

    public function testAFileThatIsNoVideoGivesNoneAndSaysWhy(): void
    {
        $broken = "{$this->folder->path}/broken.mp4";
        file_put_contents($broken, 'no video');
        $sound = "{$this->folder->path}/sound.mp4";
        self::tool('ffmpeg', '-v', 'error', ...[...self::SOUND, '-t', '1', $sound]);

        foreach ([$broken, $sound] as $path) {
            $clip = new CommandClips()->make($path);

            self::assertInstanceOf(NoClip::class, $clip);
            self::assertStringStartsWith('ffmpeg ended with', $clip->why);
        }
    }

    /** As the system does when a container has no memory left. */
    public function testAnFfmpegThatIsKilledGivesNone(): void
    {
        $tool = "{$this->folder->path}/ffmpeg";
        file_put_contents($tool, "#!/bin/sh\nkill -9 \$\$\n");
        chmod($tool, 0o755);
        $environment = $_ENV;
        // what a process is started with: Symfony takes $_ENV before getenv()
        $_ENV['PATH'] = "{$this->folder->path}:" . getenv('PATH');
        try {
            $clip = new CommandClips()->make("{$this->folder->path}/show.mp4");
        } finally {
            $_ENV = $environment;
        }

        self::assertEquals(new NoClip('ffmpeg was ended by signal 9'), $clip);
    }

    /**
     * A video of a second.
     *
     * @param list<string> $options
     */
    private function video(string $name, string $size, int $rate, array $options): string
    {
        $path = "{$this->folder->path}/$name";
        $source = "testsrc2=size=$size:rate=$rate";
        self::tool('ffmpeg', ...['-v', 'error', '-f', 'lavfi', '-i', $source, ...$options, '-t', '1', $path]);

        return $path;
    }

    private static function clipOf(string $path): string
    {
        $clip = new CommandClips()->make($path);
        self::assertIsString($clip, $clip instanceof NoClip ? $clip->why : '');

        return $clip;
    }

    /** @return list<array<mixed>> */
    private static function streamsOf(string $path): array
    {
        $said = json_decode(self::tool('ffprobe', '-v', 'error', '-show_streams', '-of', 'json', $path), true);
        $streams = is_array($said) ? $said['streams'] ?? null : null;

        return array_values(array_filter(is_array($streams) ? $streams : [], is_array(...)));
    }

    private static function secondsOf(string $path): float
    {
        return (float) self::tool(
            'ffprobe',
            ...['-v', 'error', '-show_entries', 'format=duration', '-of', 'csv=p=0', $path],
        );
    }

    private static function tool(string ...$command): string
    {
        return new Process(array_values($command))->mustRun()->getOutput();
    }
}
