<?php

declare(strict_types=1);

namespace App\Infrastructure\Clips;

use App\Domain\ClipMaker;
use App\Domain\NoClip;
use RuntimeException;
use Symfony\Component\Process\Exception\ProcessSignaledException;
use Symfony\Component\Process\Exception\ProcessStartFailedException;
use Symfony\Component\Process\Exception\ProcessTimedOutException;
use Symfony\Component\Process\Process;

/** Clips made with ffmpeg, which reads what phones and cameras write. */
final readonly class CommandClips implements ClipMaker
{
    /** seconds for one clip: 10 seconds in 4K took 37 on a fast computer, so 15 minutes take about an hour */
    private const float TIMEOUT = 4 * 3600.0;

    private const string THREADS = '2';

    /** HDR's two ways of writing brightness, by their names in ffmpeg: HLG (phones from Apple) and PQ (HDR10) */
    private const array HDR = ['arib-std-b67', 'smpte2084'];

    public function make(string $path): string|NoClip
    {
        $clip = "$path.clip.mp4";
        $brightness = self::run(self::probe($path, 'V:0', 'color_transfer'));
        // ffmpeg turns a video upright by itself, before these
        $filters = [
            "fps='min(" . self::RATE . ",source_fps)'",
            "scale='min(" . self::SIDE . ",iw)':'min(" . self::SIDE . ",ih)'"
                . ':force_original_aspect_ratio=decrease:force_divisible_by=2:out_range=tv',
            ...in_array($brightness, self::HDR, true) ? self::ordinaryColorsOf($brightness) : [],
            'format=yuv420p',
            // what a picture says beside itself: the screen HDR was made for, captions
            'sidedata=mode=delete',
        ];
        $made = self::run([
            'nice', '-n', '19', 'ffmpeg', '-v', 'error', '-nostdin', '-y', '-threads', self::THREADS, '-i', $path,
            '-map', '0:V:0', ...self::soundOf($path), '-map_metadata', '-1', '-map_chapters', '-1',
            '-filter_threads', self::THREADS, '-vf', implode(',', $filters),
            '-c:v', 'libx264', '-preset', 'veryfast', '-crf', '23', '-threads', self::THREADS,
            '-c:a', 'aac', '-b:a', '128k', '-ac', '2', '-movflags', '+faststart', $clip,
        ]);
        if ($made instanceof NoClip) {
            return $made;
        }
        // of a video with nothing readable in it some versions write a file without a picture
        $pictures = self::run(self::probe($clip, 'v:0', 'nb_frames'));

        return (int) (is_string($pictures) ? $pictures : 0) > 0 ? $clip : new NoClip('it has no picture');
    }

    /**
     * The first sound track ffmpeg has a decoder for: iPhones write spatial audio, which it has none for, and one such
     * track would end the whole clip. Without any the clip is silent.
     *
     * @return list<string>
     */
    private static function soundOf(string $path): array
    {
        $tracks = self::run(self::probe($path, 'a', 'index'));
        foreach (is_string($tracks) ? array_filter(explode("\n", $tracks), is_numeric(...)) : [] as $track) {
            $heard = self::run([
                'ffmpeg', '-v', 'error', '-nostdin', '-i', $path,
                '-map', "0:$track", '-frames:a', '1', '-f', 'null', '-',
            ]);
            if (is_string($heard)) {
                return ['-map', "0:$track"];
            }
        }

        return [];
    }

    /**
     * HDR's brightness and colors brought into what every screen shows. Bright white (203 nits) is the
     * reference; what is brighter, up to 1000 nits, is pressed together above it. The wide colors are named, as
     * some files name only the brightness.
     *
     * @return list<string>
     */
    private static function ordinaryColorsOf(string $brightness): array
    {
        return [
            "setparams=color_primaries=bt2020:colorspace=bt2020nc:color_trc=$brightness",
            'zscale=t=linear:npl=203',
            'format=gbrpf32le',
            'zscale=p=bt709',
            'tonemap=mobius:desat=0:peak=4.93',
            'zscale=t=bt709:m=bt709:r=tv',
        ];
    }

    /** @return non-empty-list<string> */
    private static function probe(string $path, string $stream, string $what): array
    {
        return [
            'ffprobe', '-v', 'error', '-select_streams', $stream, '-show_entries', "stream=$what",
            '-of', 'default=nokey=1:noprint_wrappers=1', $path,
        ];
    }

    /** @param non-empty-list<string> $command */
    private static function run(array $command): string|NoClip
    {
        $process = new Process($command, timeout: self::TIMEOUT);
        try {
            $exit = $process->run();
        } catch (ProcessTimedOutException) {
            return new NoClip('it took longer than ' . self::TIMEOUT . ' seconds');
        } catch (ProcessSignaledException $exception) {
            // 9 when the container has no memory left
            return new NoClip("ffmpeg was ended by signal {$exception->getSignal()}");
        } catch (ProcessStartFailedException $exception) {
            throw new RuntimeException("$command[0] could not be started", 0, $exception);
        }
        if ($exit === 127) {
            throw new RuntimeException('ffmpeg is not installed');
        }
        if ($exit === 0) {
            return trim($process->getOutput());
        }
        // what went wrong first, and what came of it
        $said = explode("\n", trim(mb_scrub($process->getErrorOutput())));

        return new NoClip(mb_substr("ffmpeg ended with $exit: $said[0] ... " . end($said), 0, 500));
    }
}
