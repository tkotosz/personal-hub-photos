<?php

declare(strict_types=1);

namespace App\Domain;

use RuntimeException;

/** Makes clips of video files. */
interface ClipMaker
{
    /** a clip's longer side at most, in pixels */
    public const int SIDE = 1920;

    /** its pictures a second at most */
    public const int RATE = 30;

    /**
     * Makes a video's clip: MP4 with H.264 (8 bit) and AAC, upright, in ordinary colors, its start at the front of
     * the file. Nothing of what the video says (where and when it was taken, the camera) is in it.
     *
     * @param string $path the video on this machine
     * @return string|NoClip the clip's path, in the same folder
     * @throws RuntimeException the tools that make clips are missing
     */
    public function make(string $path): string|NoClip;
}
