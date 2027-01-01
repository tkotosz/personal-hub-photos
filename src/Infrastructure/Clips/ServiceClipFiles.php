<?php

declare(strict_types=1);

namespace App\Infrastructure\Clips;

use App\Domain\ClipFiles;
use App\Domain\NoClip;
use App\Domain\NoRoom;
use App\Domain\WantedClip;
use App\Infrastructure\HubFiles;
use RuntimeException;

use function Safe\fopen;
use function Safe\hash_file;

/** The files of the clips in the hub's files: `photos/clips/<photo's id>.mp4`. */
final readonly class ServiceClipFiles implements ClipFiles
{
    /** bytes that stay free beside a video and its clip: the disk is not only for them */
    private const int STAYS_FREE = 2_000_000_000;

    public function __construct(private HubFiles $files)
    {
    }

    public function fetch(WantedClip $wanted): string|NoRoom|null
    {
        $this->files->clear();
        // a clip is rarely larger than its video
        $needed = 2 * $wanted->bytes + self::STAYS_FREE;
        $room = $this->files->room();
        if ($room < $needed) {
            return new NoRoom($room, $needed);
        }

        return $this->files->fetch($wanted->fileId, $wanted->fileName);
    }

    public function keep(string $photoId, string $file): string|NoClip
    {
        $sha256 = hash_file('sha256', $file);
        try {
            return $this->files->store("photos/clips/$photoId.mp4", 'video/mp4', fopen($file, 'rb'), $sha256);
        } catch (RuntimeException $exception) {
            return new NoClip($exception->getMessage());
        }
    }

    public function clear(): void
    {
        $this->files->clear();
    }
}
