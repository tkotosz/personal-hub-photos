<?php

declare(strict_types=1);

namespace App\Tests\Application;

use App\Application\ListPhotos\ReadModel\PhotoFilter;
use App\Application\StartImport\Data\TakeoutToImport;
use App\Application\StartImport\StartImport;
use App\Domain\Import;
use App\Domain\Photo;
use App\Domain\TakeoutNames;
use App\Infrastructure\InMemory\InMemoryPhotos;
use App\Infrastructure\InMemory\InMemoryTakeouts;
use App\Infrastructure\InMemory\InMemoryThumbnails;
use App\Tests\Support\GoogleJson;
use Behat\Behat\Context\Context;
use Behat\Gherkin\Node\TableNode;
use Behat\Step\Given;
use Behat\Step\Then;
use Behat\Step\When;
use Turnout\Pipelines;
use Webmozart\Assert\Assert;

/** Steps more than one feature uses: Takeouts in the hub's files, imported whole, and the photos known then. */
final class TakeoutsContext implements Context
{
    public function __construct(
        private readonly Pipelines $pipelines,
        private readonly InMemoryTakeouts $takeouts,
        private readonly InMemoryPhotos $photos,
        private readonly InMemoryThumbnails $thumbnails,
        private readonly Importer $importer,
        private readonly LastResult $lastResult,
    ) {
    }

    #[Given('the Takeout :name holds')]
    public function theTakeoutHolds(string $name, TableNode $files): void
    {
        foreach ($files->getColumnsHash() as $row) {
            ['part' => $part, 'file' => $file, 'link' => $link] = $row;
            $slash = strrpos($file, '/');
            $folder = $slash === false ? '' : substr($file, 0, $slash);
            $file = $slash === false ? $file : substr($file, $slash + 1);
            $title = explode('.supplemental-metadata', $file)[0];
            $taken = ($row['taken'] ?? '') ?: '2026-07-10 10:00';
            $added = ($row['added'] ?? '') ?: '2026-07-14 03:33';
            $text = TakeoutNames::isJson($file)
                ? GoogleJson::of($link, $title, $taken, added: $added)
                : $row['content'] ?? '';
            $this->takeouts->put(Importer::directory($name), $part, $folder, $file, $text);
        }
    }

    #[Given('the Takeout :name holds a photo that is in the trash')]
    public function theTakeoutHoldsAPhotoInTheTrash(string $name): void
    {
        $this->takeouts->put(Importer::directory($name), '1.zip', 'Trash', 'old.jpg');
        $this->takeouts->put(
            Importer::directory($name),
            '1.zip',
            'Trash',
            'old.jpg.supplemental-metadata.json',
            GoogleJson::of('old', 'old.jpg', isTrashed: true),
        );
    }

    #[Given('part :part of :name is damaged')]
    public function partIsDamaged(string $part, string $name): void
    {
        $this->takeouts->damage(Importer::directory($name), $part);
    }

    #[Given('part :part of :name was repaired')]
    public function partWasRepaired(string $part, string $name): void
    {
        $this->takeouts->repair(Importer::directory($name), $part);
    }

    #[Given('the owner asked to import :name')]
    #[When('the owner asks to import :name')]
    public function theOwnerAsksToImport(string $name): void
    {
        $this->lastResult->value = $this->pipelines->run(
            StartImport::class,
            new TakeoutToImport(Importer::directory($name)),
        );
    }

    #[Given(':name was imported')]
    #[When(':name is imported')]
    public function isImported(string $name): void
    {
        $this->theOwnerAsksToImport($name);
        Assert::isInstanceOf($this->lastResult->value, Import::class);
        $this->importer->run();
    }

    #[Then('the photos are')]
    public function thePhotosAre(TableNode $expected): void
    {
        $photos = array_map(fn (Photo $photo): array => [
            'link' => substr($photo->link->asString(), strlen('https://photos.google.com/photo/')),
            'file' => $photo->fileName,
            'thumbnail of' => $photo->picture->thumbnail === null ? '' : str_replace(
                'thumbnail of ',
                '',
                $this->thumbnails->get($photo->picture->thumbnail) ?? 'a lost thumbnail',
            ),
        ], $this->photos->page(new PhotoFilter(), 100, null)->photos);
        sort($photos);

        Assert::same($photos, $expected->getColumnsHash());
    }

    #[Then('there are no photos')]
    public function thereAreNoPhotos(): void
    {
        Assert::same($this->photos->page(new PhotoFilter(), 100, null)->totalCount, 0);
    }
}
