<?php

declare(strict_types=1);

namespace App\Tests\Application;

use App\Application\RequestLargePictures\Data\PhotosToEnlarge;
use App\Application\RequestLargePictures\Data\RequestedPhotos;
use App\Application\RequestLargePictures\RequestLargePictures;
use App\Domain\NoSuchPhoto;
use App\Domain\Photo;
use App\Domain\TooManyPhotos;
use Behat\Behat\Context\Context;
use Behat\Step\Then;
use Behat\Step\When;
use Turnout\Pipelines;
use Webmozart\Assert\Assert;

/** The steps of the RequestLargePictures use case (features/request_large_pictures.feature). */
final class RequestLargePicturesContext implements Context
{
    public function __construct(
        private readonly Pipelines $pipelines,
        private readonly KnownPhotos $known,
        private readonly LastResult $lastResult,
    ) {
    }

    #[When('the owner asks for large pictures of :links')]
    public function theOwnerAsksForLargePicturesOf(string $links): void
    {
        $this->ask(array_map(fn (string $link): string => $this->known->ids[$link] ?? $link, explode(', ', $links)));
    }

    #[When('the owner asks for large pictures of :number photos')]
    public function theOwnerAsksForLargePicturesOfSoMany(int $number): void
    {
        $this->ask(array_map(static fn (int $id): string => "photo $id", range(1, $number)));
    }

    #[Then('large pictures of :links are asked for')]
    public function largePicturesAreAskedFor(string $links): void
    {
        $requested = $this->lastResult->value;
        Assert::isInstanceOf($requested, RequestedPhotos::class);
        Assert::same(
            array_map(static fn (Photo $photo): string => $photo->id, $requested->photos),
            array_map(fn (string $link): string => $this->known->ids[$link], explode(', ', $links)),
        );
    }

    #[Then('no large picture is asked for, as a photo is not known')]
    public function noneIsAskedForAsAPhotoIsNotKnown(): void
    {
        Assert::isInstanceOf($this->lastResult->value, NoSuchPhoto::class);
    }

    #[Then('no large picture is asked for, as :number are too many')]
    public function noneIsAskedForAsTheyAreTooMany(int $number): void
    {
        Assert::eq($this->lastResult->value, new TooManyPhotos($number, 50));
    }

    /** @param list<string> $ids */
    private function ask(array $ids): void
    {
        $this->lastResult->value = $this->pipelines->run(RequestLargePictures::class, new PhotosToEnlarge($ids));
    }
}
