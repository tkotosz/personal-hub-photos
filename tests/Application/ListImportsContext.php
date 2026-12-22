<?php

declare(strict_types=1);

namespace App\Tests\Application;

use App\Application\ListImports\Data\ImportsQuery;
use App\Application\ListImports\Data\LatestImports;
use App\Application\ListImports\ListImports;
use App\Domain\Import;
use Behat\Behat\Context\Context;
use Behat\Gherkin\Node\TableNode;
use Behat\Step\Then;
use Behat\Step\When;
use Turnout\Pipelines;
use Webmozart\Assert\Assert;

/** The steps of the ListImports use case (features/list_imports.feature). */
final class ListImportsContext implements Context
{
    public function __construct(private readonly Pipelines $pipelines, private readonly LastResult $lastResult)
    {
    }

    #[When('the owner looks at the imports')]
    public function theOwnerLooksAtTheImports(): void
    {
        $this->lastResult->value = $this->pipelines->run(ListImports::class, new ImportsQuery());
    }

    #[Then('the imports are')]
    public function theImportsAre(TableNode $imports): void
    {
        Assert::isInstanceOf($this->lastResult->value, LatestImports::class);
        Assert::same(array_map(static fn (Import $import): array => [
            'directory' => substr($import->directory, strlen('photos/imports/')),
            'read' => (string) $import->partsRead,
            'of' => (string) $import->parts,
            'ended' => $import->finishedAt === null ? 'no' : 'yes',
        ], $this->lastResult->value->imports), $imports->getColumnsHash());
    }
}
