<?php

declare(strict_types=1);

namespace App\Tests\Adapters;

use App\Domain\WantedPicture;
use App\Infrastructure\HubFiles;
use App\Infrastructure\Pictures\ServiceLargePictureFiles;
use App\Tests\Support\FilesServer;
use App\Tests\Support\Folder;
use PHPUnit\Framework\TestCase;
use RuntimeException;
use Symfony\Component\HttpClient\HttpClient;

use function Safe\file_get_contents;
use function Safe\glob;

/** The large pictures' files over HTTP, with the small files service of the tests (see ServiceOriginalFilesTest). */
final class ServiceLargePictureFilesTest extends TestCase
{
    private const string PHOTO = '01b00000-0000-7000-8000-000000000001';
    private const string KEPT = 'photos/large/' . self::PHOTO . '.webp';

    private Folder $folder;
    private FilesServer $server;
    private ServiceLargePictureFiles $files;

    protected function setUp(): void
    {
        $this->folder = new Folder();
        $this->server = FilesServer::start("{$this->folder->path}/server");
        $this->files = new ServiceLargePictureFiles(new HubFiles(
            HttpClient::create(['buffer' => false, 'timeout' => 10]),
            $this->server->url,
            'photos.token',
            "{$this->folder->path}/work/large",
        ));
    }

    protected function tearDown(): void
    {
        $this->server->stop();
        $this->folder->delete();
    }

    public function testAPictureIsKeptWithItsTypeAndReplacedByTheNext(): void
    {
        $first = $this->files->keep(self::PHOTO, 'the first');
        $second = $this->files->keep(self::PHOTO, 'the second');

        self::assertSame($first, $second);
        self::assertSame(
            ['id' => $first, 'content' => 'the second', 'type' => 'image/webp'],
            $this->server->file(self::KEPT),
        );
    }

    public function testAnOriginalIsCopiedHereUntilTheFolderIsCleared(): void
    {
        $file = $this->files->fetch($this->wanted('sand', 'Beach.JPG'));

        self::assertNotNull($file);
        self::assertStringEndsWith('.jpg', $file, 'the ending says what it is');
        self::assertSame('sand', file_get_contents($file));
        $this->files->clear();
        self::assertSame([], glob("{$this->folder->path}/work/large/*"));
    }

    public function testAnOriginalThatIsGoneIsNone(): void
    {
        self::assertNull($this->files->fetch(new WantedPicture(self::PHOTO, 'x', 'id-of-nothing', 'beach.jpg')));
    }

    public function testACopyThatEndsEarlyThrows(): void
    {
        $this->expectException(RuntimeException::class);

        $this->files->fetch($this->wanted('ends early', 'beach.jpg'));
    }

    /** What is thrown is logged, and the log leaves the hub: a name can hold people and places. */
    public function testWhatIsThrownDoesNotNameTheFile(): void
    {
        $early = $this->wanted('ends early', 'Anna at the lake.jpg');
        $stranger = new ServiceLargePictureFiles(new HubFiles(
            HttpClient::create(['buffer' => false]),
            $this->server->url,
            'no.token',
            "{$this->folder->path}/work/large",
        ));
        foreach (['ends early' => $this->files, 'answered 401' => $stranger] as $what => $files) {
            try {
                $files->fetch($early);
                self::fail("$what was fetched");
            } catch (RuntimeException $exception) {
                self::assertStringNotContainsString('Anna', $exception->getMessage());
                self::assertStringContainsString($early->fileId, $exception->getMessage());
            }
        }
    }

    public function testAPictureThatDoesNotArriveWholeOrAtAllThrows(): void
    {
        foreach (['damaged once', 'fails always', 'too large'] as $webp) {
            try {
                $this->files->keep(self::PHOTO, $webp);
                self::fail("$webp was kept");
            } catch (RuntimeException $exception) {
                self::assertStringContainsString(self::PHOTO, $exception->getMessage());
            }
        }
    }

    /** An original with this content in the hub's files. */
    private function wanted(string $content, string $name): WantedPicture
    {
        return new WantedPicture(
            self::PHOTO,
            hash('sha256', $content),
            $this->files->keep(self::PHOTO, $content),
            $name,
        );
    }
}
