<?php

declare(strict_types=1);

namespace App\Tests\Application;

use App\Application\ListPhotos\ReadModel\PhotoFilter;
use App\Application\MakeLargePicture\Data\NextPicture;
use App\Application\MakeLargePicture\Data\PictureProgress;
use App\Application\MakeLargePicture\Data\PictureStep;
use App\Application\MakeLargePicture\MakeLargePicture;
use App\Application\RequestLargePictures\Data\PhotosToEnlarge;
use App\Application\RequestLargePictures\Data\RequestedPhotos;
use App\Application\RequestLargePictures\RequestLargePictures;
use App\Infrastructure\InMemory\InMemoryLargePictureFiles;
use App\Infrastructure\InMemory\InMemoryLargePictures;
use App\Infrastructure\InMemory\InMemoryPhotos;
use App\Tests\Support\MovedClock;
use Behat\Behat\Context\Context;
use Behat\Gherkin\Node\TableNode;
use Behat\Step\Given;
use Behat\Step\Then;
use Behat\Step\When;
use Turnout\Pipeline\BrokenPipe;
use Turnout\Pipelines;
use Webmozart\Assert\Assert;

/** The steps of the MakeLargePicture use case (features/make_large_picture.feature). */
final class MakeLargePictureContext implements Context
{
    public function __construct(
        private readonly Pipelines $pipelines,
        private readonly InMemoryPhotos $photos,
        private readonly InMemoryLargePictures $pictures,
        private readonly InMemoryLargePictureFiles $files,
        private readonly MovedClock $clock,
    ) {
    }

    #[Given('large pictures of :links were asked for')]
    #[When('large pictures of :links are asked for again')]
    public function largePicturesWereAskedFor(string $links): void
    {
        $ids = $this->ids();
        $command = new PhotosToEnlarge(array_map(
            static fn (string $link): string => $ids[$link],
            explode(', ', $links),
        ));
        Assert::isInstanceOf($this->pipelines->run(RequestLargePictures::class, $command), RequestedPhotos::class);
    }

    #[Given('the file :name was deleted from the hub\'s files')]
    public function theFileWasDeleted(string $name): void
    {
        $this->files->deleted[$name] = true;
    }

    #[When('the file :name is there again')]
    public function theFileIsThereAgain(string $name): void
    {
        unset($this->files->deleted[$name]);
    }

    #[Given('the wanted pictures were made')]
    #[When('the wanted pictures are made')]
    public function theWantedPicturesAreMade(): void
    {
        do {
            $progress = $this->step();
            Assert::isInstanceOf($progress, PictureProgress::class);
        } while ($progress->step !== PictureStep::Nothing);
    }

    #[When("the hub's files are out of reach for a picture")]
    public function theFilesAreOutOfReachForAPicture(): void
    {
        $this->files->isDown = true;
        Assert::isInstanceOf($this->step(), BrokenPipe::class);
        $this->files->isDown = false;
    }

    #[When(':minutes minutes pass')]
    public function minutesPass(int $minutes): void
    {
        $this->clock->pass($minutes);
    }

    #[Then('the large pictures are')]
    public function theLargePicturesAre(TableNode $expected): void
    {
        Assert::same($this->largePictures(), $expected->getColumnsHash());
    }

    #[Then('there are no large pictures')]
    public function thereAreNoLargePictures(): void
    {
        Assert::same($this->largePictures(), []);
    }

    #[Then('/^(\d+) large pictures? (?:was|were) made$/')]
    public function largePicturesWereMade(int $number): void
    {
        Assert::same($this->files->kept, $number);
    }

    #[Then('no picture waits')]
    public function noPictureWaits(): void
    {
        Assert::eq($this->step(), new PictureProgress(PictureStep::Nothing));
    }

    private function step(): PictureProgress|BrokenPipe
    {
        return $this->pipelines->run(MakeLargePicture::class, new NextPicture());
    }

    /** @return list<array{link: string, 'made of': string}> */
    private function largePictures(): array
    {
        $pictures = [];
        foreach ($this->ids() as $link => $id) {
            $file = $this->pictures->filesOf([$id])[$id] ?? null;
            if ($file !== null) {
                $picture = $this->files->get($file) ?? 'a lost picture';
                $pictures[] = ['link' => $link, 'made of' => str_replace('large picture of ', '', $picture)];
            }
        }
        sort($pictures);

        return $pictures;
    }

    /** @return array<string, string> by the end of the photo's link */
    private function ids(): array
    {
        $ids = [];
        foreach ($this->photos->page(new PhotoFilter(), 100, null)->photos as $photo) {
            $ids[basename($photo->link->asString())] = $photo->id;
        }

        return $ids;
    }
}
