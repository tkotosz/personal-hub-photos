<?php

declare(strict_types=1);

namespace App\Domain;

use Tkotosz\NoThrow\NoThrow;

/** A point on Earth, in degrees. */
final readonly class Position
{
    /** in meters, the mean one */
    public const float EARTH_RADIUS = 6371008.8;

    #[NoThrow]
    private function __construct(public float $latitude, public float $longitude)
    {
    }

    /** The point, or null when there is none: outside the Earth's degrees, or 0, 0, which Google writes for "not known". */
    #[NoThrow]
    public static function from(float $latitude, float $longitude): ?self
    {
        $isSomewhere = abs($latitude) <= 90.0 && abs($longitude) <= 180.0;

        return $isSomewhere && ($latitude !== 0.0 || $longitude !== 0.0) ? new self($latitude, $longitude) : null;
    }

    /** How far another point is, along the surface. */
    #[NoThrow]
    public function metersTo(self $other): float
    {
        $latitudes = sin(deg2rad($other->latitude - $this->latitude) / 2) ** 2;
        $longitudes = sin(deg2rad($other->longitude - $this->longitude) / 2) ** 2;
        $a = $latitudes + cos(deg2rad($this->latitude)) * cos(deg2rad($other->latitude)) * $longitudes;

        return 2 * self::EARTH_RADIUS * asin(min(1.0, sqrt($a)));
    }

    #[NoThrow]
    public function equals(self $other): bool
    {
        return $this->latitude === $other->latitude && $this->longitude === $other->longitude;
    }
}
