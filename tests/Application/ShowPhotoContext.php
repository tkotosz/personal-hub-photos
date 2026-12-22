<?php

declare(strict_types=1);

namespace App\Tests\Application;

use App\Application\ShowPhoto\Data\PhotoQuery;
use App\Application\ShowPhoto\ShowPhoto;
use App\Domain\NoSuchPhoto;
use App\Domain\Photo;
use Behat\Behat\Context\Context;
use Behat\Step\Then;
use Behat\Step\When;
use Turnout\Pipelines;
use Webmozart\Assert\Assert;

/** The steps of the ShowPhoto use case (features/show_photo.feature). */
final class ShowPhotoContext implements Context
{
    public function __construct(
        private readonly Pipelines $pipelines,
        private readonly KnownPhotos $known,
        private readonly LastResult $lastResult,
    ) {
    }

    #[When('the owner opens the photo :link')]
    public function theOwnerOpensThePhoto(string $link): void
    {
        $this->open($this->known->ids[$link] ?? '');
    }

    #[When('the owner opens a photo nobody knows')]
    public function theOwnerOpensAPhotoNobodyKnows(): void
    {
        $this->open('01b00000-0000-7000-8000-000000000009');
    }

    #[Then('the photo shown is :link')]
    public function thePhotoShownIs(string $link): void
    {
        Assert::isInstanceOf($this->lastResult->value, Photo::class);
        Assert::same($this->lastResult->value->link->asString(), "https://photos.google.com/photo/$link");
    }

    #[Then('there is no such photo')]
    public function thereIsNoSuchPhoto(): void
    {
        Assert::isInstanceOf($this->lastResult->value, NoSuchPhoto::class);
    }

    private function open(string $id): void
    {
        $this->lastResult->value = $this->pipelines->run(ShowPhoto::class, new PhotoQuery($id));
    }
}
