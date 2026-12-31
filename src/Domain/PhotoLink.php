<?php

declare(strict_types=1);

namespace App\Domain;

use Tkotosz\NoThrow\NoThrow;

/**
 * The address that opens a photo in Google Photos: what a photo is known by. The same link is the
 * same photo, however often it is imported; another link can be the same photo too (`SamePhotos`). Only
 * an address of Google Photos is one, so a link shown to the owner leads nowhere else.
 */
final readonly class PhotoLink
{
    private const string START = 'https://photos.google.com/';

    #[NoThrow]
    private function __construct(private string $address)
    {
    }

    #[NoThrow]
    public static function from(string $address): self|NotAPhoto
    {
        return str_starts_with($address, self::START) && strlen($address) > strlen(self::START)
            ? new self($address)
            : new NotAPhoto('its address is not one of Google Photos');
    }

    #[NoThrow]
    public function asString(): string
    {
        return $this->address;
    }

    #[NoThrow]
    public function equals(self $other): bool
    {
        return $this->address === $other->address;
    }
}
