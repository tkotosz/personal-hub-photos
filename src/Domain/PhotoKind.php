<?php

declare(strict_types=1);

namespace App\Domain;

use Tkotosz\NoThrow\NoThrow;

enum PhotoKind: string
{
    case Photo = 'photo';
    case Video = 'video';

    /** the endings of video files; `mp` is the clip of a motion photo */
    private const array VIDEO = [
        'mp4', 'mov', 'avi', '3gp', 'mpg', 'mpeg', 'm4v', 'mts', 'm2ts', 'webm', 'mkv', 'wmv', 'mp',
    ];

    /** What a file is, by its name's ending. */
    #[NoThrow]
    public static function ofFile(string $name): self
    {
        return in_array(strtolower(pathinfo($name, PATHINFO_EXTENSION)), self::VIDEO, true) ? self::Video : self::Photo;
    }
}
