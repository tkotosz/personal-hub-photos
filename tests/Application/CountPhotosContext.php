<?php

declare(strict_types=1);

namespace App\Tests\Application;

use App\Application\CountPhotos\CountPhotos;
use App\Application\CountPhotos\Data\Months;
use App\Application\CountPhotos\ReadModel\MonthCount;
use App\Application\ListPhotos\ReadModel\PhotoFilter;
use Behat\Behat\Context\Context;
use Behat\Step\Then;
use Behat\Step\When;
use Turnout\Pipelines;
use Webmozart\Assert\Assert;

/** The steps of the CountPhotos use case (features/count_photos.feature). */
final class CountPhotosContext implements Context
{
    public function __construct(private readonly Pipelines $pipelines, private readonly LastResult $lastResult)
    {
    }

    #[When('the owner counts the photos by month')]
    public function theOwnerCountsThePhotos(): void
    {
        $this->lastResult->value = $this->pipelines->run(CountPhotos::class, new PhotoFilter());
    }

    #[Then('the months are :months')]
    public function theMonthsAre(string $months): void
    {
        Assert::isInstanceOf($this->lastResult->value, Months::class);
        Assert::same(implode(', ', array_map(
            static fn (MonthCount $month): string => "$month->month: $month->count",
            $this->lastResult->value->months,
        )), $months);
    }
}
