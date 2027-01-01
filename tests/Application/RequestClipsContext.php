<?php

declare(strict_types=1);

namespace App\Tests\Application;

use App\Application\RequestClips\Data\RequestedVideos;
use App\Application\RequestClips\Data\VideosToPlay;
use App\Application\RequestClips\RequestClips;
use App\Domain\Clip;
use App\Domain\ClipState;
use App\Domain\NoSuchPhoto;
use App\Domain\Photo;
use App\Domain\PhotoKind;
use App\Domain\Picture;
use App\Domain\TooManyPhotos;
use App\Infrastructure\InMemory\InMemoryClips;
use App\Infrastructure\InMemory\InMemoryPhotos;
use Behat\Behat\Context\Context;
use Behat\Step\Given;
use Behat\Step\Then;
use Behat\Step\When;
use Turnout\Pipelines;
use Webmozart\Assert\Assert;

/** The steps of the RequestClips use case (features/request_clips.feature). */
final class RequestClipsContext implements Context
{
    public function __construct(
        private readonly Pipelines $pipelines,
        private readonly InMemoryPhotos $photos,
        private readonly InMemoryClips $clips,
        private readonly KnownPhotos $known,
        private readonly LastResult $lastResult,
    ) {
    }

    #[Given('the video :link takes :minutes minutes')]
    public function theVideoTakes(string $link, float $minutes): void
    {
        $picture = new Picture(PhotoKind::Video, 1920, 1080, $minutes * 60);
        $this->photos->keepPicture($this->known->ids[$link], $picture);
    }

    #[When('the owner asks for clips of :links')]
    public function theOwnerAsksForClipsOf(string $links): void
    {
        $this->ask(array_map(fn (string $link): string => $this->known->ids[$link] ?? $link, explode(', ', $links)));
    }

    #[When('the owner asks for clips of :number videos')]
    public function theOwnerAsksForClipsOfSoMany(int $number): void
    {
        $this->ask(array_map(static fn (int $id): string => "video $id", range(1, $number)));
    }

    #[Then('the answer names :links')]
    public function theAnswerNames(string $links): void
    {
        $requested = $this->lastResult->value;
        Assert::isInstanceOf($requested, RequestedVideos::class);
        Assert::same(
            array_map(static fn (Photo $photo): string => $photo->id, $requested->photos),
            array_map(fn (string $link): string => $this->known->ids[$link], explode(', ', $links)),
        );
    }

    #[Then('clips of :links are wanted')]
    public function clipsAreWanted(string $links): void
    {
        $wanted = array_intersect($this->known->ids, array_keys(array_filter(
            $this->clips->of(array_values($this->known->ids)),
            static fn (Clip $clip): bool => $clip->state === ClipState::Waiting,
        )));
        Assert::same(implode(', ', array_keys($wanted)), $links);
    }

    #[Then('no clip is wanted')]
    public function noClipIsWanted(): void
    {
        $this->clipsAreWanted('');
    }

    #[Then('no clip is asked for, as a video is not known')]
    public function noneIsAskedForAsAVideoIsNotKnown(): void
    {
        Assert::isInstanceOf($this->lastResult->value, NoSuchPhoto::class);
    }

    #[Then('no clip is asked for, as :number are too many')]
    public function noneIsAskedForAsTheyAreTooMany(int $number): void
    {
        Assert::eq($this->lastResult->value, new TooManyPhotos($number, 50));
    }

    /** @param list<string> $ids */
    private function ask(array $ids): void
    {
        $this->lastResult->value = $this->pipelines->run(RequestClips::class, new VideosToPlay($ids));
    }
}
