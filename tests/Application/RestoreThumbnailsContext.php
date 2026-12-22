<?php

declare(strict_types=1);

namespace App\Tests\Application;

use App\Application\RestoreThumbnails\Data\MissingThumbnails;
use App\Application\RestoreThumbnails\Data\Restored;
use App\Application\RestoreThumbnails\RestoreThumbnails;
use App\Infrastructure\InMemory\InMemoryThumbnails;
use Behat\Behat\Context\Context;
use Behat\Step\Given;
use Behat\Step\Then;
use Behat\Step\When;
use Turnout\Pipelines;
use Webmozart\Assert\Assert;

/** The steps of the RestoreThumbnails use case (features/restore_thumbnails.feature). */
final class RestoreThumbnailsContext implements Context
{
    public function __construct(
        private readonly Pipelines $pipelines,
        private readonly InMemoryThumbnails $thumbnails,
        private readonly LastResult $lastResult,
    ) {
    }

    #[Given('the thumbnails were lost')]
    public function theThumbnailsWereLost(): void
    {
        $this->thumbnails->lose();
    }

    #[When('the thumbnails are restored')]
    public function theThumbnailsAreRestored(): void
    {
        $this->lastResult->value = $this->pipelines->run(RestoreThumbnails::class, new MissingThumbnails());
    }

    #[Then(':count thumbnail came back')]
    public function thumbnailsCameBack(int $count): void
    {
        Assert::eq($this->lastResult->value, new Restored($count));
    }
}
