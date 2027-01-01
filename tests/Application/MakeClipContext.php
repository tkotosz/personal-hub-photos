<?php

declare(strict_types=1);

namespace App\Tests\Application;

use App\Application\ListPhotos\ReadModel\PhotoFilter;
use App\Application\MakeClip\Data\ClipProgress;
use App\Application\MakeClip\Data\ClipStep;
use App\Application\MakeClip\Data\NextClip;
use App\Application\MakeClip\MakeClip;
use App\Application\RequestClips\Data\RequestedVideos;
use App\Application\RequestClips\Data\VideosToPlay;
use App\Application\RequestClips\RequestClips;
use App\Domain\ClipState;
use App\Infrastructure\InMemory\InMemoryClipFiles;
use App\Infrastructure\InMemory\InMemoryClips;
use App\Infrastructure\InMemory\InMemoryPhotos;
use App\Infrastructure\InMemory\NamedClips;
use App\Tests\Support\MovedClock;
use Behat\Behat\Context\Context;
use Behat\Gherkin\Node\TableNode;
use Behat\Step\Given;
use Behat\Step\Then;
use Behat\Step\When;
use Turnout\Pipeline\BrokenPipe;
use Turnout\Pipelines;
use Webmozart\Assert\Assert;

/** The steps of the MakeClip use case (features/make_clip.feature). */
final class MakeClipContext implements Context
{
    public function __construct(
        private readonly Pipelines $pipelines,
        private readonly InMemoryPhotos $photos,
        private readonly InMemoryClips $clips,
        private readonly InMemoryClipFiles $files,
        private readonly NamedClips $maker,
        private readonly MovedClock $clock,
    ) {
    }

    #[Given('clips of :links were asked for')]
    #[When('clips of :links are asked for again')]
    public function clipsWereAskedFor(string $links): void
    {
        $ids = $this->ids();
        $command = new VideosToPlay(array_map(
            static fn (string $link): string => $ids[$link],
            explode(', ', $links),
        ));
        Assert::isInstanceOf($this->pipelines->run(RequestClips::class, $command), RequestedVideos::class);
    }

    #[Given('the file :name is gone when its clip is made')]
    public function theFileIsGone(string $name): void
    {
        $this->files->deleted[$name] = true;
    }

    #[Given("the hub's files take no clip")]
    public function theFilesTakeNoClip(): void
    {
        $this->files->takesNone = true;
    }

    #[Given('the disk has no room for :name')]
    public function theDiskHasNoRoomFor(string $name): void
    {
        $this->files->tooLarge[$name] = true;
    }

    #[When('the disk has room for :name again')]
    public function theDiskHasRoomAgain(string $name): void
    {
        unset($this->files->tooLarge[$name]);
    }

    #[When('the wanted clips are made')]
    public function theWantedClipsAreMade(): void
    {
        do {
            $progress = $this->step();
            Assert::isInstanceOf($progress, ClipProgress::class);
        } while ($progress->step !== ClipStep::Nothing);
    }

    #[When("the hub's files are out of reach for a clip :times times, :minutes minutes apart")]
    public function theFilesAreOutOfReachForAClip(int $times, int $minutes): void
    {
        $this->files->isDown = true;
        for ($time = 1; $time <= $times; ++$time) {
            Assert::isInstanceOf($this->step(), BrokenPipe::class);
            $this->clock->pass($minutes);
        }
        $this->files->isDown = false;
    }

    #[Then('the clips are')]
    public function theClipsAre(TableNode $expected): void
    {
        $clips = [];
        foreach ($this->ids() as $link => $id) {
            $file = ($this->clips->of([$id])[$id] ?? null)?->fileId;
            if ($file !== null) {
                $clips[] = ['link' => $link, 'made of' => str_replace('clip of ', '', $this->files->clips[$file])];
            }
        }
        sort($clips);

        Assert::same($clips, $expected->getColumnsHash());
    }

    #[Then('the clip of :link was not asked for')]
    public function theClipWasNotAskedFor(string $link): void
    {
        Assert::same($this->stateOf($link), ClipState::None);
    }

    #[Then('the clip of :link is waiting')]
    public function theClipIsWaiting(string $link): void
    {
        Assert::same($this->stateOf($link), ClipState::Waiting);
    }

    #[Then('the clip of :link is ready')]
    public function theClipIsReady(string $link): void
    {
        Assert::same($this->stateOf($link), ClipState::Ready);
    }

    #[Then('the clip of :link has failed')]
    public function theClipHasFailed(string $link): void
    {
        Assert::same($this->stateOf($link), ClipState::Failed);
    }

    #[Then('/^(\d+) clips? (?:was|were) tried$/')]
    public function clipsWereTried(int $number): void
    {
        Assert::same($this->maker->tried, $number);
    }

    private function step(): ClipProgress|BrokenPipe
    {
        return $this->pipelines->run(MakeClip::class, new NextClip());
    }

    private function stateOf(string $link): ClipState
    {
        $id = $this->ids()[$link];

        return ($this->clips->of([$id])[$id] ?? null)->state ?? ClipState::None;
    }

    /** @return array<string, string> by the end of the video's link */
    private function ids(): array
    {
        $ids = [];
        foreach ($this->photos->page(new PhotoFilter(), 100, null)->photos as $photo) {
            $ids[basename($photo->link->asString())] = $photo->id;
        }

        return $ids;
    }
}
