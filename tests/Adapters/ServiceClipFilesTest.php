<?php

declare(strict_types=1);

namespace App\Tests\Adapters;

use App\Domain\NoClip;
use App\Domain\NoRoom;
use App\Domain\WantedClip;
use App\Infrastructure\Clips\ServiceClipFiles;
use App\Infrastructure\HubFiles;
use App\Tests\Support\FilesServer;
use App\Tests\Support\Folder;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpClient\HttpClient;

use function Safe\file_get_contents;
use function Safe\file_put_contents;

/** The clips' files over HTTP, with the small files service of the tests (what both share: ServiceLargePictureFilesTest). */
final class ServiceClipFilesTest extends TestCase
{
    private const string VIDEO = '01b00000-0000-7000-8000-000000000001';

    private Folder $folder;
    private FilesServer $server;
    private ServiceClipFiles $files;

    protected function setUp(): void
    {
        $this->folder = new Folder();
        $this->server = FilesServer::start("{$this->folder->path}/server");
        $this->files = new ServiceClipFiles(new HubFiles(
            HttpClient::create(['buffer' => false, 'timeout' => 10]),
            $this->server->url,
            'photos.token',
            "{$this->folder->path}/work/clips",
        ));
    }

    protected function tearDown(): void
    {
        $this->server->stop();
        $this->folder->delete();
    }

    public function testAClipIsKeptFromItsFileWithItsType(): void
    {
        $id = $this->keep('a clip');

        self::assertSame(
            ['id' => $id, 'content' => 'a clip', 'type' => 'video/mp4'],
            $this->server->file('photos/clips/' . self::VIDEO . '.mp4'),
        );
    }

    public function testAClipThatDoesNotArriveWholeOrAtAllIsNone(): void
    {
        foreach (['damaged once', 'fails always', 'too large'] as $content) {
            $clip = $this->keep($content);

            self::assertInstanceOf(NoClip::class, $clip, $content);
            self::assertStringContainsString(self::VIDEO, $clip->why);
        }
    }

    public function testAVideoIsCopiedHereInPlaceOfWhatAStoppedProcessLeft(): void
    {
        $id = $this->keep('waves');
        self::assertIsString($id);
        $this->files->clear();
        file_put_contents("{$this->folder->path}/work/clips/original.mp4.clip.mp4", 'half a clip');

        $file = $this->files->fetch(new WantedClip(self::VIDEO, 'x', $id, 'waves.MOV', 5));

        self::assertSame("{$this->folder->path}/work/clips/original.mov", $file);
        self::assertSame('waves', file_get_contents($file));
        self::assertFileDoesNotExist("{$this->folder->path}/work/clips/original.mp4.clip.mp4");
    }

    public function testAVideoTheDiskHasNoRoomForIsNotCopied(): void
    {
        $id = $this->keep('waves');
        self::assertIsString($id);

        $room = $this->files->fetch(new WantedClip(self::VIDEO, 'x', $id, 'waves.mov', 2 ** 60));

        self::assertInstanceOf(NoRoom::class, $room);
        self::assertSame(2 ** 61 + 2_000_000_000, $room->needed);
        self::assertLessThan($room->needed, $room->bytes);
        self::assertFileDoesNotExist("{$this->folder->path}/work/clips/original.mov");
    }

    private function keep(string $content): string|NoClip
    {
        file_put_contents("{$this->folder->path}/clip.mp4", $content);

        return $this->files->keep(self::VIDEO, "{$this->folder->path}/clip.mp4");
    }
}
