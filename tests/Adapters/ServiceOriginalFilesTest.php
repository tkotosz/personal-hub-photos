<?php

declare(strict_types=1);

namespace App\Tests\Adapters;

use App\Domain\RefusedFile;
use App\Domain\StoredFile;
use App\Infrastructure\Originals\ServiceOriginalFiles;
use App\Tests\Support\CountingClient;
use App\Tests\Support\FilesServer;
use App\Tests\Support\Folder;
use PHPUnit\Framework\TestCase;
use RuntimeException;
use Symfony\Component\HttpClient\HttpClient;

use function Safe\file_put_contents;
use function Safe\glob;
use function Safe\unlink;

/**
 * The originals' files sent over HTTP: a small files service in a process of its own
 * (`tests/Support/files-server.php`), so several requests really are under way at once.
 */
final class ServiceOriginalFilesTest extends TestCase
{
    private const string WAITING = 'photos/originals/waiting';
    private const string MONTH = 'photos/originals/2026/07';

    private Folder $folder;
    private FilesServer $server;
    private CountingClient $client;
    private ServiceOriginalFiles $files;

    protected function setUp(): void
    {
        $this->folder = new Folder();
        $this->server = FilesServer::start("{$this->folder->path}/server");
        $this->client = new CountingClient(HttpClient::create(['timeout' => 10]));
        $this->files = new ServiceOriginalFiles(
            $this->client,
            $this->server->url,
            'photos.token',
            "{$this->folder->path}/work/originals",
            pause: 0,
        );
        $this->files->clear();
    }

    protected function tearDown(): void
    {
        $this->server->stop();
        $this->folder->delete();
    }

    public function testFilesAreStoredSeveralAtATimeAndNothingStaysHere(): void
    {
        $contents = array_map(static fn (int $number): string => "photo $number", range(1, 9));
        foreach ($contents as $number => $content) {
            $this->store($content, self::MONTH . "/tó $number.jpg");
        }
        $ended = [...$this->files->ended(), ...$this->files->finish()];

        self::assertCount(9, $ended);
        foreach ($ended as $file) {
            self::assertInstanceOf(StoredFile::class, $file);
            $stored = $this->server->file($file->path);
            self::assertSame([$file->sha256, $file->fileId, 'image/jpeg'], [
                hash('sha256', $stored['content']), $stored['id'], $stored['type'],
            ]);
        }
        self::assertSame(4, $this->client->mostAtOnce());
        self::assertSame(['PUT /directories/' . self::MONTH], $this->server->asked('PUT /directories'));
        self::assertSame([], glob("{$this->folder->path}/work/originals/*"));
        self::assertSame([], $this->files->finish(), 'each is told once');
    }

    public function testAFileIsMovedAndKeepsItsId(): void
    {
        $sha256 = $this->store('sand', self::WAITING . '/beach.jpg');
        [$stored] = $this->files->finish();
        self::assertInstanceOf(StoredFile::class, $stored);

        $this->files->move($sha256, self::WAITING . '/beach.jpg', self::MONTH . '/beach.jpg');
        $moved = new StoredFile($sha256, self::MONTH . '/beach.jpg', $stored->fileId);
        self::assertEquals([$moved], $this->files->finish());

        // asked again, as after an importer that was stopped before it knew: it is there already
        $this->files->move($sha256, self::WAITING . '/beach.jpg', self::MONTH . '/beach.jpg');
        self::assertEquals([$moved], $this->files->finish());
    }

    public function testAFileThatIsThereAlreadyCountsAndAnotherIsNeverReplaced(): void
    {
        $sand = $this->store('sand', self::MONTH . '/beach.jpg');
        [$first] = $this->files->finish();
        $this->store('sand', self::MONTH . '/beach.jpg');
        self::assertEquals([$first], $this->files->finish());

        $sea = $this->store('sea', self::MONTH . '/beach.jpg');
        self::assertEquals(
            [new RefusedFile($sea, self::MONTH . '/beach.jpg', 'another file is there')],
            $this->files->finish(),
        );
        self::assertSame($sand, hash('sha256', $this->server->file(self::MONTH . '/beach.jpg')['content']));
    }

    public function testAFileThatIsNotTakenIsRefusedWithTheReason(): void
    {
        $sha256 = $this->store('too large', self::MONTH . '/show.mp4');

        self::assertEquals(
            [new RefusedFile($sha256, self::MONTH . '/show.mp4', 'The file is over the limit.')],
            $this->files->finish(),
        );
    }

    public function testAFileThatFailsOrArrivesDamagedIsSentAgain(): void
    {
        foreach (['fails twice', 'breaks once', 'damaged once'] as $content) {
            $this->store($content, self::MONTH . "/$content.jpg");
            [$stored] = $this->files->finish();

            self::assertInstanceOf(StoredFile::class, $stored, $content);
            self::assertSame($content, $this->server->file($stored->path)['content']);
        }
        self::assertCount(3 + 2 + 2, $this->server->asked('PUT /files'));
    }

    public function testFilesOutOfReachThrowAndWhatWasUnderWayCanBeForgotten(): void
    {
        $this->store('fails always', self::MONTH . '/a.jpg');
        try {
            $this->files->finish();
            self::fail('it was out of reach');
        } catch (RuntimeException $exception) {
            self::assertStringContainsString('answered 503, 4 times', $exception->getMessage());
        }

        $this->files->clear();

        self::assertSame([], $this->files->finish());
        self::assertSame([], glob("{$this->folder->path}/work/originals/*"));
    }

    /** A file on this machine that is stored, and gone right after, as the reader of a Takeout deletes it. */
    private function store(string $content, string $path): string
    {
        $sha256 = hash('sha256', $content);
        $file = "{$this->folder->path}/file.jpg";
        file_put_contents($file, $content);
        $this->files->store($sha256, $file, $path);
        unlink($file);

        return $sha256;
    }
}
