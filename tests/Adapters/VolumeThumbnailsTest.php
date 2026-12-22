<?php

declare(strict_types=1);

namespace App\Tests\Adapters;

use App\Infrastructure\Pictures\VolumeThumbnails;
use App\Tests\Support\Folder;
use League\Flysystem\Filesystem;
use League\Flysystem\InMemory\InMemoryFilesystemAdapter;
use PHPUnit\Framework\TestCase;

/** The thumbnails as files on a real disk, their packs in a file system in memory. */
final class VolumeThumbnailsTest extends TestCase
{
    private Folder $folder;
    private Filesystem $files;

    protected function setUp(): void
    {
        $this->folder = new Folder();
        $this->files = new Filesystem(new InMemoryFilesystemAdapter());
    }

    protected function tearDown(): void
    {
        $this->folder->delete();
    }

    public function testTheSamePictureIsKeptOnce(): void
    {
        $thumbnails = new VolumeThumbnails($this->folder->path, $this->files);
        $id = $thumbnails->keep('beach');

        self::assertSame($id, $thumbnails->keep('beach'));
        self::assertNotSame($id, $thumbnails->keep('lake'));
        self::assertSame('beach', $thumbnails->get($id));
        self::assertCount(2, $this->folder->files());
    }

    public function testWhatIsNoIdFindsNothing(): void
    {
        $thumbnails = new VolumeThumbnails($this->folder->path, $this->files);

        self::assertNull($thumbnails->get(str_repeat('0', 32)));
        self::assertNull($thumbnails->get('../../etc/passwd'));
    }

    public function testALostDiskIsFilledAgainFromThePacks(): void
    {
        $thumbnails = new VolumeThumbnails($this->folder->path, $this->files);
        $beach = $thumbnails->keep('beach');
        $lake = $thumbnails->keep('lake');
        $thumbnails->backUp([$beach, $lake], 'import/1.zip');
        $thumbnails->backUp([$lake], 'import/show-002.mp4');
        $lost = new Folder();
        try {
            $new = new VolumeThumbnails($lost->path, $this->files);
            $new->keep('lake');

            self::assertSame(1, $new->restore());
            self::assertSame('beach', $new->get($beach));
            self::assertSame(0, $new->restore());
        } finally {
            $lost->delete();
        }
        self::assertTrue($this->files->fileExists('thumbnails/import/1.zip'));
        self::assertTrue($this->files->fileExists('thumbnails/import/show-002.mp4.zip'));
    }
}
