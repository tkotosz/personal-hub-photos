<?php

declare(strict_types=1);

namespace App\Tests\Unit\Domain;

use App\Domain\Position;
use PHPUnit\Framework\TestCase;

final class PositionTest extends TestCase
{
    public function testOnlyAPointOnEarthIsOne(): void
    {
        self::assertNull(Position::from(0.0, 0.0));
        self::assertNull(Position::from(90.1, 0.0));
        self::assertNull(Position::from(0.0, -180.1));
        self::assertNotNull(Position::from(0.0, 180.0));
    }

    public function testADegreeOfLatitudeIs111Kilometers(): void
    {
        $from = Position::from(10.0, 20.0);
        $to = Position::from(11.0, 20.0);
        self::assertNotNull($from);
        self::assertNotNull($to);

        self::assertEqualsWithDelta(111195.0, $from->metersTo($to), 1.0);
        self::assertSame(0.0, $from->metersTo($from));
    }
}
