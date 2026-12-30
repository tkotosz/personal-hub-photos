<?php

declare(strict_types=1);

namespace App\Tests\Ports\Cli;

use App\Application\ContinueImport\ContinueImport;
use App\Application\ContinueImport\Data\NextStep;
use App\Application\ContinueImport\Data\Progress;
use App\Application\ContinueImport\Data\Step;
use App\Application\MakeLargePicture\Data\NextPicture;
use App\Application\MakeLargePicture\Data\PictureProgress;
use App\Application\MakeLargePicture\Data\PictureStep;
use App\Application\MakeLargePicture\MakeLargePicture;
use App\Tests\TestContainer;
use LogicException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use RuntimeException;
use Tkotosz\Container\Container;
use Turnout\Console\Console;
use Turnout\Pipeline\BrokenPipe;
use Turnout\Pipelines;
use Turnout\Testing\CommandLines;
use Turnout\Testing\StandIn;

/** A port test: one round of `imports:run`, stand-ins in place of its use cases. */
final class ImporterCommandTest extends TestCase
{
    #[DataProvider('pictures')]
    public function testAPictureThatWasWantedIsTheWholeRound(PictureStep $step): void
    {
        $picture = StandIn::giving(new PictureProgress($step, 'a photo', 'why'));
        $import = StandIn::giving(new Progress(Step::PartRead, '1.zip'));

        self::assertSame(0, self::codeOf($picture, $import));
        self::assertEquals(new NextPicture(), $picture->received());
        $this->expectException(LogicException::class);
        $import->received();
    }

    /** @return iterable<array{PictureStep}> */
    public static function pictures(): iterable
    {
        yield [PictureStep::Made];
        yield [PictureStep::Failed];
    }

    public function testWithoutOneAnImportGoesOn(): void
    {
        $import = StandIn::giving(new Progress(Step::PartRead, '1.zip'));

        self::assertSame(0, self::codeOf(StandIn::giving(new PictureProgress(PictureStep::Nothing)), $import));
        self::assertEquals(new NextStep(), $import->received());
    }

    public function testAPictureThatBrokeFailsTheRoundAndHoldsUpNoImport(): void
    {
        $import = StandIn::giving(new Progress(Step::PartRead, '1.zip'));

        self::assertSame(1, self::codeOf(self::broken(), $import));
        self::assertEquals(new NextStep(), $import->received());
    }

    public function testAnImportStepThatBrokeFailsTheRound(): void
    {
        self::assertSame(
            1,
            self::codeOf(StandIn::giving(new PictureProgress(PictureStep::Nothing)), self::broken()),
        );
    }

    private static function broken(): StandIn
    {
        return StandIn::giving(new BrokenPipe(new RuntimeException('out of reach'), 'a step'));
    }

    /** The exit code of one round. */
    private static function codeOf(StandIn $picture, StandIn $import): int
    {
        $kernel = TestContainer::kernel([
            Pipelines::class => static fn (Container $c): Pipelines => new Pipelines($c)->with([
                MakeLargePicture::class => $picture,
                ContinueImport::class => $import,
            ]),
        ]);

        return CommandLines::run(Console::standalone($kernel, 'photos', 'test'), ['imports:run', '--once'])->code;
    }
}
