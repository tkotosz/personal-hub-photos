<?php

declare(strict_types=1);

namespace App\Domain;

use Tkotosz\NoThrow\NoThrow;

/**
 * A photo's or video's file as it came, kept in the hub's files. It is known by its content, so the
 * same file is kept once.
 */
final readonly class Original
{
    /**
     * @param OriginalPlace $place where it belongs; no other file gets this place
     * @param string|null $path where it is; null until it is stored, another than its place until it is moved
     * @param string|null $fileId its id in the hub's files, which stays when it is moved; null until it is stored
     */
    #[NoThrow]
    public function __construct(
        public string $sha256,
        public int $bytes,
        public OriginalPlace $place,
        public ?string $path = null,
        public ?string $fileId = null,
    ) {
    }
}
