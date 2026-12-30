<?php

declare(strict_types=1);

namespace App\Infrastructure\Pictures;

use App\Domain\LargePictureFiles;
use App\Domain\WantedPicture;
use JsonException;
use RuntimeException;
use Symfony\Contracts\HttpClient\Exception\ExceptionInterface;
use Symfony\Contracts\HttpClient\HttpClientInterface;

use function Safe\fclose;
use function Safe\fopen;
use function Safe\fwrite;
use function Safe\glob;
use function Safe\json_decode;
use function Safe\mkdir;
use function Safe\unlink;

/**
 * The files of the large pictures through the hub's files service (personal-hub `contract/files.md`, "HTTP
 * API"), with the service's own token. A video can have gigabytes: its copy goes to a folder on this
 * machine's disk, piece by piece. The pictures are in `photos/large/<photo's id>.webp`.
 */
final readonly class ServiceLargePictureFiles implements LargePictureFiles
{
    private const string FOLDER = 'photos/large';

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

    public function fetch(WantedPicture $wanted): ?string
    {
        $this->clear();
        try {
            $response = $this->client->request('GET', "$this->url/ids/$wanted->fileId", [
                'auth_bearer' => $this->token,
            ]);
            $status = $response->getStatusCode();
            if ($status === 404) {
                return null;
            }
            if ($status !== 200) {
                throw new RuntimeException("The hub's files answered $status for $wanted->fileName");
            }
            $file = "$this->work/original" . self::ending($wanted->fileName);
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
            throw new RuntimeException("$wanted->fileName could not be fetched", 0, $exception);
        }
    }

    public function keep(string $photoId, string $webp): string
    {
        try {
            $response = $this->client->request('PUT', "$this->url/files/" . self::FOLDER . "/$photoId.webp", [
                'auth_bearer' => $this->token,
                'headers' => ['Content-Type' => 'image/webp'],
                'body' => $webp,
                'buffer' => true,
            ]);
            $status = $response->getStatusCode();
            $answer = json_decode($response->getContent(false), true, 16, JSON_THROW_ON_ERROR);
        } catch (ExceptionInterface | JsonException $exception) {
            throw new RuntimeException("The large picture of $photoId could not be kept", 0, $exception);
        }
        $id = is_array($answer) ? $answer['id'] ?? null : null;
        $sha256 = is_array($answer) ? $answer['sha256'] ?? null : null;
        if (!in_array($status, [200, 201], true) || !is_string($id) || $sha256 !== hash('sha256', $webp)) {
            throw new RuntimeException("The hub's files answered $status for the large picture of $photoId");
        }

        return $id;
    }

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
