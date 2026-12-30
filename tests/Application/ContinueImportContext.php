<?php

declare(strict_types=1);

namespace App\Tests\Application;

use App\Application\ContinueImport\Data\Progress;
use App\Application\StartImport\Data\TakeoutToImport;
use App\Application\StartImport\StartImport;
use App\Domain\Import;
use App\Domain\ImportReport;
use App\Infrastructure\InMemory\InMemoryImports;
use App\Infrastructure\InMemory\InMemoryOriginalFiles;
use App\Infrastructure\InMemory\InMemoryTakeouts;
use App\Infrastructure\InMemory\NamedPictures;
use Behat\Behat\Context\Context;
use Behat\Gherkin\Node\TableNode;
use Behat\Step\Then;
use Behat\Step\When;
use Turnout\Pipeline\BrokenPipe;
use Turnout\Pipelines;
use Webmozart\Assert\Assert;

/** The steps of the ContinueImport use case (features/continue_import.feature). */
final class ContinueImportContext implements Context
{
    public function __construct(
        private readonly Pipelines $pipelines,
        private readonly InMemoryImports $imports,
        private readonly InMemoryTakeouts $takeouts,
        private readonly InMemoryOriginalFiles $originalFiles,
        private readonly NamedPictures $pictures,
        private readonly Importer $importer,
    ) {
    }

    #[When(':name is imported and deleted')]
    public function isImportedAndDeleted(string $name): void
    {
        $this->pipelines->run(StartImport::class, new TakeoutToImport(Importer::directory($name), true));
        $this->importer->run();
    }

    #[When("the hub's files are out of reach for a step")]
    public function theFilesAreOutOfReachForAStep(): void
    {
        $this->takeouts->isDown = true;
        Assert::isInstanceOf($this->importer->step(), BrokenPipe::class);
        $this->takeouts->isDown = false;
    }

    #[When("the hub's files take nothing for a step")]
    public function theFilesTakeNothingForAStep(): void
    {
        $this->originalFiles->isDown = true;
        Assert::isInstanceOf($this->importer->step(), BrokenPipe::class);
        $this->originalFiles->isDown = false;
    }

    #[When('the importer does a step')]
    public function theImporterDoesAStep(): void
    {
        Assert::isInstanceOf($this->importer->step(), Progress::class);
    }

    #[When('the importer goes on')]
    public function theImporterGoesOn(): void
    {
        $this->importer->run();
    }

    #[Then('/^the import brought (\d+) new photos? of (\d+)$/')]
    public function theImportBrought(int $new, int $photos): void
    {
        $import = $this->lastImport();
        Assert::same([$import->newPhotos, $import->photos], [$new, $photos]);
    }

    #[Then('/^the import found (\d+) edited cop(?:y|ies), (\d+) clips? and no file left over$/')]
    public function theImportFound(int $edited, int $clips): void
    {
        Assert::eq($this->lastImport()->report, new ImportReport($edited, $clips, []));
    }

    #[Then('the file :file is left over')]
    public function theFileIsLeftOver(string $file): void
    {
        Assert::eq($this->lastImport()->report, new ImportReport(0, 0, [$file]));
    }

    #[Then('/^the import has (\d+) failed parts?$/')]
    public function theImportHasFailedParts(int $parts): void
    {
        Assert::count($this->lastImport()->failedParts, $parts);
    }

    #[Then('the Takeout :name is still there')]
    public function theTakeoutIsStillThere(string $name): void
    {
        Assert::true($this->takeouts->has(Importer::directory($name)));
    }

    #[Then('the Takeout :name is gone')]
    public function theTakeoutIsGone(string $name): void
    {
        Assert::false($this->takeouts->has(Importer::directory($name)));
    }

    #[Then('the files kept are')]
    public function theFilesKeptAre(TableNode $expected): void
    {
        $files = [];
        foreach ($expected->getColumnsHash() as ['file' => $file, 'content' => $content]) {
            $files[$file] = hash('sha256', $content);
        }
        ksort($files);

        Assert::same($this->originalFiles->all(), $files);
    }

    #[Then('/^the import stored (\d+) files? of (\d+)$/')]
    public function theImportStored(int $new, int $files): void
    {
        $import = $this->lastImport();
        Assert::same([$import->newOriginals, $import->originals], [$new, $files]);
    }

    #[Then("/^(\\d+) files? (?:was|were) sent to the hub's files$/")]
    public function filesWereSent(int $files): void
    {
        Assert::same($this->originalFiles->sent, $files);
    }

    #[Then('/^(\d+) pictures were read$/')]
    public function picturesWereRead(int $pictures): void
    {
        Assert::same($this->pictures->read, $pictures);
    }

    private function lastImport(): Import
    {
        $import = $this->imports->latest(1)[0] ?? null;
        Assert::notNull($import);
        Assert::notNull($import->finishedAt, 'the import ended');

        return $import;
    }
}
