<?php

declare(strict_types=1);

namespace App\Infrastructure;

use JsonException;
use RuntimeException;
use Symfony\Contracts\HttpClient\Exception\ExceptionInterface;
use Symfony\Contracts\HttpClient\HttpClientInterface;

use function Safe\disk_free_space;
use function Safe\fclose;
use function Safe\fopen;
use function Safe\fstat;
use function Safe\fwrite;
use function Safe\glob;
use function Safe\json_decode;
use function Safe\mkdir;
use function Safe\unlink;

/**
 * Originals copied from the hub's files service (personal-hub `contract/files.md`, "HTTP API") to a folder on
 * this machine's disk, and what is made of them stored there, with the service's own token. A video can have
 * gigabytes: no file is in memory.
 */
final readonly class HubFiles
{
    /**
     * @param HttpClientInterface $client one that keeps no answer in memory (`buffer`)
     * @param string $token the service's token in the hub's files
     * @param string $work a folder of its own: `clear()` deletes everything in it
     */
    public function __construct(
        private HttpClientInterface $client,
        private string $url,
        private string $token,
        private string $work,
    ) {
    }

    /**
     * What it throws names the file by its id: the message is logged, and a name can hold people and places.
     *
     * @return string|null the copy's path; null when there is no such file
     * @throws RuntimeException the hub's files are out of reach
     */
    public function fetch(string $fileId, string $fileName): ?string
    {
        $this->clear();
        try {
            $response = $this->client->request('GET', "$this->url/ids/$fileId", ['auth_bearer' => $this->token]);
            $status = $response->getStatusCode();
            if ($status === 404) {
                return null;
            }
            if ($status !== 200) {
                throw new RuntimeException("The hub's files answered $status for the file $fileId");
            }
            $file = "$this->work/original" . self::ending($fileName);
            $to = fopen($file, 'wb');
            try {
                foreach ($this->client->stream($response) as $chunk) {
                    fwrite($to, $chunk->getContent());
                }
            } finally {
                fclose($to);
            }

            return $file;
        } catch (ExceptionInterface $exception) {
            throw new RuntimeException("The file $fileId could not be fetched", 0, $exception);
        }
    }

    /**
     * Stores a file, in place of the one at that path.
     *
     * @param string|resource $content
     * @return string its id
     * @throws RuntimeException the hub's files are out of reach, or not all of it arrived
     */
    public function store(string $path, string $mediaType, mixed $content, string $sha256): string
    {
        $bytes = is_string($content) ? strlen($content) : fstat($content)['size'];
        try {
            $response = $this->client->request('PUT', "$this->url/files/$path", [
                'auth_bearer' => $this->token,
                'headers' => ['Content-Type' => $mediaType, 'Content-Length' => (string) $bytes],
                'body' => $content,
                'buffer' => true,
            ]);
            $status = $response->getStatusCode();
            $answer = json_decode($response->getContent(false), true, 16, JSON_THROW_ON_ERROR);
        } catch (ExceptionInterface | JsonException $exception) {
            throw new RuntimeException("$path could not be stored", 0, $exception);
        }
        $id = is_array($answer) ? $answer['id'] ?? null : null;
        $stored = is_array($answer) ? $answer['sha256'] ?? null : null;
        if (!in_array($status, [200, 201], true) || !is_string($id) || $stored !== $sha256) {
            throw new RuntimeException("The hub's files answered $status for $path");
        }

        return $id;
    }

    /** How many bytes the disk has room for. */
    public function room(): int
    {
        return (int) disk_free_space($this->work);
    }

    /** Deletes the copies, and what was made beside them. */
    public function clear(): void
    {
        if (!is_dir($this->work)) {
            mkdir($this->work, 0o755, true);
        }
        foreach (glob("$this->work/*") as $file) {
            unlink($file);
        }
    }

    /** The ending with its dot, in lower case; only letters and digits, so it can stand in a file's name. */
    private static function ending(string $name): string
    {
        $ending = strtolower(pathinfo($name, PATHINFO_EXTENSION));

        return $ending !== '' && ctype_alnum($ending) ? ".$ending" : '';
    }
}
