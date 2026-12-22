<?php

declare(strict_types=1);

namespace App\Tests\Application;

use App\Domain\Position;
use App\Infrastructure\InMemory\InMemoryPhotos;
use App\Tests\Support\GoogleJson;
use Behat\Behat\Context\Context;
use Behat\Gherkin\Node\TableNode;
use Behat\Step\Given;
use Safe\DateTimeImmutable;

/** Steps more than one feature uses: photos known before the scenario's use case. */
final class PhotosContext implements Context
{
    public function __construct(private readonly InMemoryPhotos $photos, private readonly KnownPhotos $known)
    {
    }

    #[Given('these photos are known')]
    public function thesePhotosAreKnown(TableNode $photos): void
    {
        foreach ($photos->getColumnsHash() as $photo) {
            $latitude = $photo['latitude'] ?? '';
            $people = $photo['people'] ?? '';
            $this->known->ids[$photo['link']] = $this->photos->keep(
                GoogleJson::metadata(
                    $photo['link'],
                    $photo['file'],
                    $photo['taken'],
                    $latitude === '' ? null : Position::from((float) $latitude, (float) $photo['longitude']),
                    $people === '' ? [] : explode(', ', $people),
                    $photo['description'] ?? '',
                ),
                '01b00000-0000-7000-8000-000000000000',
                new DateTimeImmutable('2026-12-22T12:00:00Z'),
            );
        }
    }
}
