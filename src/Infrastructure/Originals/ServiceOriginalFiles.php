<?php

declare(strict_types=1);

namespace App\Infrastructure\Originals;

use App\Domain\OriginalFiles;
use App\Domain\RefusedFile;
use App\Domain\StoredFile;
use JsonException;
use League\MimeTypeDetection\ExtensionMimeTypeDetector;
use RuntimeException;
use Symfony\Contracts\HttpClient\Exception\ExceptionInterface;
use Symfony\Contracts\HttpClient\HttpClientInterface;
use Symfony\Contracts\HttpClient\ResponseInterface;

use function Safe\filesize;
use function Safe\fopen;
use function Safe\glob;
use function Safe\json_decode;
use function Safe\link;
use function Safe\mkdir;
use function Safe\unlink;

/**
 * The originals' files through the hub's files service (personal-hub `contract/files.md`, "HTTP API"),
 * with the service's own token. Flysystem has no part in it: it waits for each file, and gives neither
 * its id nor its checksum.
 *
 * Google Drive takes more than a second for a file however small, so some are sent at once. A file
 * here gets a second name in a folder of this class, so it stays while it is sent. What is there is
 * never replaced: a file found at the place of another is compared by its checksum.
 */
final class ServiceOriginalFiles implements OriginalFiles
{
    /** how often a file is tried before the hub's files count as out of reach */
    private const int ATTEMPTS = 4;

    /** answers that say nothing about the file: the next try can go well */
    private const array NOT_NOW = [401, 403, 408, 425, 429];

    /** @var array<string, Transfer> by checksum */
    private array $underWay = [];

    /** @var list<StoredFile|RefusedFile> */
    private array $ended = [];

    /** @var array<string, true> the directories known to be there */
    private array $directories = [];

    /**
     * @param string $token the service's token in the hub's files
     * @param string $folder a folder of its own, on the disk the files to store are on
     * @param int<1, max> $atOnce how many are under way at most
     * @param int<0, max> $pause seconds to wait before the second try, twice as many before the third …
     */
    public function __construct(
        private readonly HttpClientInterface $client,
        private readonly string $url,
        private readonly string $token,
        private readonly string $folder,
        private readonly int $atOnce = 4,
        private readonly int $pause = 5,
    ) {
    }

    public function clear(): void
    {
        foreach ($this->underWay as $transfer) {
            $transfer->response->cancel();
        }
        $this->underWay = [];
        $this->ended = [];
        if (!is_dir($this->folder)) {
            mkdir($this->folder, 0o755, true);
        }
        foreach (glob("$this->folder/*") as $file) {
            unlink($file);
        }
    }

    public function store(string $sha256, string $file, string $path): void
    {
        $this->waitUntilAtMost($this->atOnce - 1);
        $this->createDirectoryOf($path);
        $kept = "$this->folder/$sha256";
        link($file, $kept);
        $this->start($sha256, $kept, $path, false);
    }

    public function move(string $sha256, string $from, string $to): void
    {
        $this->waitUntilAtMost($this->atOnce - 1);
        $this->createDirectoryOf($to);
        $this->start($sha256, $from, $to, true);
    }

    public function ended(): array
    {
        $ended = $this->ended;
        $this->ended = [];

        return $ended;
    }

    public function finish(): array
    {
        $this->waitUntilAtMost(0);

        return $this->ended();
    }

    private function start(string $sha256, string $from, string $to, bool $isMove, int $attempt = 1): void
    {
        $response = $isMove
            ? $this->request('POST', '/move', [
                'json' => ['from' => $from, 'to' => $to, 'overwrite' => false],
            ])
            : $this->request('PUT', '/files/' . self::encoded($to), [
                'headers' => [
                    'Content-Type' => new ExtensionMimeTypeDetector()->detectMimeTypeFromPath($to)
                        ?? 'application/octet-stream',
                    'Content-Length' => (string) filesize($from),
                    'If-None-Match' => '*',
                ],
                'body' => fopen($from, 'rb'),
            ]);
        $this->underWay[$sha256] = new Transfer($sha256, $from, $to, $isMove, $attempt, $response);
    }

    /** Lets the files on their way go on until only so many are left. */
    private function waitUntilAtMost(int $most): void
    {
        while (count($this->underWay) > $most) {
            $this->waitForOne();
        }
    }

    private function waitForOne(): void
    {
        $responses = array_map(
            static fn (Transfer $transfer): ResponseInterface => $transfer->response,
            array_values($this->underWay),
        );
        foreach ($this->client->stream($responses) as $response => $chunk) {
            try {
                if (!$chunk->isTimeout() && !$chunk->isLast()) {
                    // read, so the client doesn't throw for an answer that is an error
                    $response->getStatusCode();
                    continue;
                }
            } catch (ExceptionInterface) {
                // the connection broke: `answerOf()` says so too
            }
            $transfer = array_find(
                $this->underWay,
                static fn (Transfer $transfer): bool => $transfer->response === $response,
            );
            if ($transfer !== null) {
                $this->end($transfer);

                return;
            }
        }
    }

    private function end(Transfer $transfer): void
    {
        [$status, $answer] = $this->answerOf($transfer->response);
        $isThere = in_array($status, [200, 201], true);
        if ($status === 0 || $status >= 500 || in_array($status, self::NOT_NOW, true)) {
            $this->again($transfer, $status);

            return;
        }
        // a file at that place, or none any more where it was: it can be this one, from a time before
        [$sha256, $id] = $isThere
            ? [$answer['sha256'] ?? null, $answer['id'] ?? null]
            : $this->fileAt($transfer->to);
        if ($sha256 === $transfer->sha256 && is_string($id)) {
            $this->done($transfer, new StoredFile($transfer->sha256, $transfer->to, $id));
        } elseif ($isThere && !$transfer->isMove) {
            // not all of it arrived: what did is taken away, for the next try
            $this->answerOf($this->request('DELETE', '/files/' . self::encoded($transfer->to)));
            $this->again($transfer, $status);
        } else {
            $said = $answer['message'] ?? null;
            $this->done($transfer, new RefusedFile(
                $transfer->sha256,
                $transfer->to,
                $sha256 !== null ? 'another file is there' : (is_string($said) ? $said : "it answered $status"),
            ));
        }
    }

    private function again(Transfer $transfer, int $status): void
    {
        $transfer->response->cancel();
        if ($transfer->attempt >= self::ATTEMPTS) {
            $answered = $status === 0 ? 'gave no answer' : "answered $status";
            throw new RuntimeException("The hub's files $answered, $transfer->attempt times, for $transfer->to");
        }
        sleep($this->pause * $transfer->attempt);
        $this->start($transfer->sha256, $transfer->from, $transfer->to, $transfer->isMove, $transfer->attempt + 1);
    }

    private function done(Transfer $transfer, StoredFile|RefusedFile $file): void
    {
        unset($this->underWay[$transfer->sha256]);
        if (!$transfer->isMove) {
            unlink($transfer->from);
        }
        $this->ended[] = $file;
    }

    /** @return array{string|null, string|null} the checksum and the id of the file at a path; null when there is none */
    private function fileAt(string $path): array
    {
        $response = $this->request('HEAD', '/files/' . self::encoded($path));
        [$status] = $this->answerOf($response);
        if ($status !== 200) {
            return [null, null];
        }
        $headers = $response->getHeaders(false);

        return [trim($headers['etag'][0] ?? '', '"'), $headers['x-file-id'][0] ?? null];
    }

    /**
     * Made before the first file for it: two files sent at once would each make it, and Google Drive
     * keeps two folders of one name.
     */
    private function createDirectoryOf(string $path): void
    {
        $directory = dirname($path);
        if (isset($this->directories[$directory])) {
            return;
        }
        [$status] = $this->answerOf($this->request('PUT', '/directories/' . self::encoded($directory)));
        if (!in_array($status, [200, 201], true)) {
            throw new RuntimeException("The hub's files answered $status for the directory $directory");
        }
        $this->directories[$directory] = true;
    }

    /** @return array{int, array<mixed>} the status (0: no answer) and the JSON of an answer, waited for */
    private function answerOf(ResponseInterface $response): array
    {
        try {
            $status = $response->getStatusCode();
            $body = $response->getContent(false);
        } catch (ExceptionInterface) {
            return [0, []];
        }
        try {
            $json = $body === '' ? [] : json_decode($body, true, 16, JSON_THROW_ON_ERROR);
        } catch (JsonException) {
            $json = [];
        }

        return [$status, is_array($json) ? $json : []];
    }

    /** @param array<string, mixed> $options */
    private function request(string $method, string $path, array $options = []): ResponseInterface
    {
        try {
            return $this->client->request($method, "$this->url$path", ['auth_bearer' => $this->token] + $options);
        } catch (ExceptionInterface $exception) {
            throw new RuntimeException("The hub's files could not be asked", 0, $exception);
        }
    }

    private static function encoded(string $path): string
    {
        return implode('/', array_map(rawurlencode(...), explode('/', $path)));
    }
}
