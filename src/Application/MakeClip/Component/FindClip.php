<?php

declare(strict_types=1);

namespace App\Application\MakeClip\Component;

use App\Application\MakeClip\Data\ClipWork;
use App\Application\MakeClip\Data\NextClip;
use App\Domain\Clips;
use Psr\Clock\ClockInterface;

/** The next clip to make. The store can be down: that throws. */
final readonly class FindClip
{
    public function __construct(private Clips $clips, private ClockInterface $clock)
    {
    }

    public function __invoke(NextClip $next): ClipWork
    {
        return new ClipWork($this->clips->next($this->clock->now()));
    }
}
