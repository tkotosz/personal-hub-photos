<?php

declare(strict_types=1);

namespace App\Tests\Application;

use App\Application\ListPhotos\Data\PhotosQuery;
use App\Application\ListPhotos\ListPhotos;
use App\Application\ListPhotos\ReadModel\PhotoFilter;
use App\Application\ListPhotos\ReadModel\PhotoPage;
use App\Domain\Photo;
use App\Domain\PhotoKind;
use App\Domain\Position;
use Behat\Behat\Context\Context;
use Behat\Step\Then;
use Behat\Step\When;
use Safe\DateTimeImmutable;
use Turnout\Pipelines;
use Webmozart\Assert\Assert;

/** The steps of the ListPhotos use case (features/list_photos.feature). */
final class ListPhotosContext implements Context
{
    private ?PhotoPage $page = null;

    public function __construct(private readonly Pipelines $pipelines, private readonly KnownPhotos $known)
    {
    }

    #[When('the owner looks at the first :first photos')]
    public function theOwnerLooksAtTheFirst(int $first): void
    {
        $this->find(new PhotoFilter(), $first);
    }

    #[When('the owner looks at the next :first photos')]
    public function theOwnerLooksAtTheNext(int $first): void
    {
        $photos = $this->page->photos ?? [];
        Assert::notEmpty($photos);
        $this->find(new PhotoFilter(), $first, $photos[count($photos) - 1]->id);
    }

    #[When('the owner looks for photos from :from to :to')]
    public function theOwnerLooksFromTo(string $from, string $to): void
    {
        $this->find(new PhotoFilter(new DateTimeImmutable("$from UTC"), new DateTimeImmutable("$to UTC")));
    }

    #[When('/^the owner looks for photos at most (\d+) meters from ([\d.-]+), ([\d.-]+)$/')]
    public function theOwnerLooksNear(string $meters, string $latitude, string $longitude): void
    {
        $this->find(new PhotoFilter(
            near: Position::from((float) $latitude, (float) $longitude),
            meters: (float) $meters,
        ));
    }

    #[When('the owner looks for photos with :person')]
    public function theOwnerLooksForPhotosWith(string $person): void
    {
        $this->find(new PhotoFilter(person: $person));
    }

    #[When('the owner looks for photos about :text')]
    public function theOwnerLooksForPhotosAbout(string $text): void
    {
        $this->find(new PhotoFilter(text: $text));
    }

    #[When('the owner looks for videos')]
    public function theOwnerLooksForVideos(): void
    {
        $this->find(new PhotoFilter(kind: PhotoKind::Video));
    }

    #[Then('/^the photos found are "([^"]*)" of (\d+)(, and more follow)?$/')]
    public function thePhotosFoundAre(string $links, int $total, string $more = ''): void
    {
        Assert::notNull($this->page);
        $found = array_map(
            fn (Photo $photo): string => (string) array_search($photo->id, $this->known->ids, true),
            $this->page->photos,
        );
        Assert::same(implode(', ', $found), $links);
        Assert::same($this->page->totalCount, $total);
        Assert::same($this->page->hasNextPage, $more !== '');
    }

    private function find(PhotoFilter $filter, int $first = 20, ?string $after = null): void
    {
        $page = $this->pipelines->run(ListPhotos::class, new PhotosQuery($filter, max(1, min(100, $first)), $after));
        Assert::isInstanceOf($page, PhotoPage::class);
        $this->page = $page;
    }
}
