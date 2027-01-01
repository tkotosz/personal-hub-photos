<?php

declare(strict_types=1);

namespace App\Tests\Application;

use App\Application\ShowPhotos\Data\PhotosByIdQuery;
use App\Application\ShowPhotos\Data\PhotosInOrder;
use App\Application\ShowPhotos\ShowPhotos;
use App\Domain\Photo;
use App\Domain\TooManyPhotos;
use Behat\Behat\Context\Context;
use Behat\Step\Then;
use Behat\Step\When;
use Turnout\Pipelines;
use Webmozart\Assert\Assert;

/** The steps of the ShowPhotos use case (features/show_photos.feature). */
final class ShowPhotosContext implements Context
{
    public function __construct(
        private readonly Pipelines $pipelines,
        private readonly KnownPhotos $known,
        private readonly LastResult $lastResult,
    ) {
    }

    #[When('the owner opens the photos :links')]
    public function theOwnerOpensThePhotos(string $links): void
    {
        $this->open(array_map(fn (string $link): string => $this->known->ids[$link] ?? $link, explode(', ', $links)));
    }

    #[When('the owner opens :number photos nobody knows')]
    public function theOwnerOpensPhotosNobodyKnows(int $number): void
    {
        $this->open(array_map(static fn (int $id): string => "photo $id", range(1, $number)));
    }

    #[Then('the photos shown are :links')]
    public function thePhotosShownAre(string $links): void
    {
        Assert::same(implode(', ', array_map(
            static fn (?Photo $photo): string => $photo === null ? '-' : basename($photo->link->asString()),
            $this->shown(),
        )), $links);
    }

    #[Then(':number photos are not there')]
    public function photosAreNotThere(int $number): void
    {
        Assert::same($this->shown(), array_fill(0, $number, null));
    }

    #[Then('none is shown, as :number are too many')]
    public function noneIsShownAsTheyAreTooMany(int $number): void
    {
        Assert::eq($this->lastResult->value, new TooManyPhotos($number, 200));
    }

    /** @return list<?Photo> */
    private function shown(): array
    {
        Assert::isInstanceOf($this->lastResult->value, PhotosInOrder::class);

        return $this->lastResult->value->photos;
    }

    /** @param list<string> $ids */
    private function open(array $ids): void
    {
        $this->lastResult->value = $this->pipelines->run(ShowPhotos::class, new PhotosByIdQuery($ids));
    }
}
