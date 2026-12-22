<?php

declare(strict_types=1);

namespace App\Tests\Application;

use App\Domain\Import;
use App\Domain\NoSuchDirectory;
use App\Infrastructure\InMemory\InMemoryImports;
use Behat\Behat\Context\Context;
use Behat\Step\Then;
use Webmozart\Assert\Assert;

/** The steps of the StartImport use case (features/start_import.feature). */
final class StartImportContext implements Context
{
    public function __construct(private readonly InMemoryImports $imports, private readonly LastResult $lastResult)
    {
    }

    #[Then('an import of :parts parts waits')]
    public function anImportWaits(int $parts): void
    {
        $import = $this->lastResult->value;
        Assert::isInstanceOf($import, Import::class);
        Assert::same($import->parts, $parts);
        Assert::same($import->partsRead, 0);
        Assert::null($import->finishedAt);
        Assert::eq($this->imports->unfinished(), $import);
    }

    #[Then('there is no such directory')]
    public function thereIsNoSuchDirectory(): void
    {
        Assert::isInstanceOf($this->lastResult->value, NoSuchDirectory::class);
        Assert::null($this->imports->unfinished());
    }

    #[Then('there is 1 import')]
    public function thereIsOneImport(): void
    {
        Assert::count($this->imports->latest(100), 1);
    }
}
