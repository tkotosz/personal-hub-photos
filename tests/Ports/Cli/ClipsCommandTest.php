<?php

declare(strict_types=1);

namespace App\Tests\Ports\Cli;

use App\Application\MakeClip\Data\ClipProgress;
use App\Application\MakeClip\Data\ClipStep;
use App\Application\MakeClip\Data\NextClip;
use App\Application\MakeClip\MakeClip;
use App\Tests\TestContainer;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use RuntimeException;
use Tkotosz\Container\Container;
use Turnout\Console\Console;
use Turnout\Pipeline\BrokenPipe;
use Turnout\Pipelines;
use Turnout\Testing\CommandLines;
use Turnout\Testing\StandIn;

/** A port test: one round of `clips:run`, a stand-in in place of its use case. */
final class ClipsCommandTest extends TestCase
{
    #[DataProvider('rounds')]
    public function testARoundIsAClipAndFailsOnlyWhenItBroke(ClipProgress|BrokenPipe $given, int $code): void
    {
        $clip = StandIn::giving($given);
        $kernel = TestContainer::kernel([
            Pipelines::class => static fn (Container $c): Pipelines => new Pipelines($c)->with([
                MakeClip::class => $clip,
            ]),
        ]);

        $ended = CommandLines::run(Console::standalone($kernel, 'photos', 'test'), ['clips:run', '--once']);

        self::assertSame($code, $ended->code);
        self::assertEquals(new NextClip(), $clip->received());
    }

    /** @return iterable<array{ClipProgress|BrokenPipe, int}> */
    public static function rounds(): iterable
    {
        yield [new ClipProgress(ClipStep::Nothing), 0];
        yield [new ClipProgress(ClipStep::Made, 'a video'), 0];
        yield [new ClipProgress(ClipStep::Failed, 'a video', 'why'), 0];
        yield [new ClipProgress(ClipStep::NoRoom, 'a video', 'why'), 0];
        yield [new BrokenPipe(new RuntimeException('out of reach'), 'a step'), 1];
    }
}
