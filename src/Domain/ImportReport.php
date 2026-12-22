<?php

declare(strict_types=1);

namespace App\Domain;

use Tkotosz\NoThrow\NoThrow;

/** What became of the files that no metadata describes, at the end of an import. */
final readonly class ImportReport
{
    /** @param list<string> $leftOver the files (folder/name) that belong to no photo */
    #[NoThrow]
    public function __construct(public int $editedCopies, public int $clips, public array $leftOver)
    {
    }
}
