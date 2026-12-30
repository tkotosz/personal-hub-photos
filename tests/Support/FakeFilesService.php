<?php

declare(strict_types=1);

namespace App\Tests\Support;

use LogicException;

use function Safe\file_get_contents;
use function Safe\file_put_contents;
use function Safe\getmypid;
use function Safe\glob;
use function Safe\json_decode;
use function Safe\json_encode;
use function Safe\rename;
use function Safe\touch;
use function Safe\unlink;

/**
 * A small stand-in for the hub's files service, a request at a time (`FilesServer` runs it): what
 * ServiceOriginalFiles and ServiceLargePictureFiles ask of it, with the files in the folder FILES_FOLDER. The
 * content of a file says what goes wrong with it: "fails twice", "fails always", "breaks once", "damaged
 * once", "too large", and when it is read "ends early".
 */
final readonly class FakeFilesService
{
    private function __construct(private string $folder, private string $method, private string $body)
    {
    }

    public static function answer(): void
    {
        $service = new self(
            self::text(getenv('FILES_FOLDER')),
            self::server('REQUEST_METHOD'),
            file_get_contents('php://input'),
        );
        $service->take(rawurldecode(self::server('REQUEST_URI')));
    }

    private function take(string $path): void
    {
        file_put_contents("$this->folder/asked", "$this->method $path\n", FILE_APPEND | LOCK_EX);
        match (true) {
            self::server('HTTP_AUTHORIZATION') !== 'Bearer photos.token' => self::send(401),
            str_starts_with($path, '/directories/') => self::send(201, ['path' => substr($path, 13)]),
            $path === '/move' => $this->move(),
            str_starts_with($path, '/ids/id-of-') => $this->get(substr($path, 11)),
            $this->method === 'HEAD' => $this->head(substr($path, 7)),
            $this->method === 'DELETE' => $this->delete(substr($path, 7)),
            default => $this->put(substr($path, 7)),
        };
    }

    private function move(): void
    {
        $asked = json_decode($this->body, true);
        $from = self::text(is_array($asked) ? $asked['from'] ?? null : null);
        $to = self::text(is_array($asked) ? $asked['to'] ?? null : null);
        if (!is_file($this->fileOf($from))) {
            self::send(404, ['error' => 'not_found', 'message' => 'There is no such file.']);

            return;
        }
        rename($this->fileOf($from), $this->fileOf($to));
        self::send(200, $this->jsonOf($to));
    }

    private function head(string $path): void
    {
        if (!is_file($this->fileOf($path))) {
            self::send(404);

            return;
        }
        $file = $this->jsonOf($path);
        self::send(200, [], ["ETag: \"{$file['sha256']}\"", "X-File-Id: {$file['id']}"]);
    }

    private function get(string $path): void
    {
        if (!is_file($this->fileOf($path))) {
            self::send(404, ['error' => 'not_found', 'message' => 'There is no such file.']);

            return;
        }
        $content = $this->contentOf($path);
        if ($content === 'ends early') {
            header('Content-Length: 1000');
        }
        echo $content;
    }

    private function delete(string $path): void
    {
        unlink($this->fileOf($path));
        self::send(204);
    }

    private function put(string $path): void
    {
        $this->countWhoIsHere();
        $try = $this->tryOf($this->body);
        if ($this->body === 'too large') {
            self::send(413, ['error' => 'too_large', 'message' => 'The file is over the limit.']);
        } elseif ($this->body === 'fails always' || ($this->body === 'fails twice' && $try <= 2)) {
            self::send(503);
        } elseif ($this->body === 'breaks once' && $try === 1) {
            // fewer bytes than announced: the connection ends in the middle of the answer
            self::send(201, [], ['Content-Length: 1000']);
        } elseif (is_file($this->fileOf($path)) && self::server('HTTP_IF_NONE_MATCH') === '*') {
            self::send(412, ['error' => 'precondition_failed', 'message' => 'It exists.']);
        } else {
            file_put_contents($this->fileOf($path), json_encode([
                'id' => "id-of-$path",
                'content' => $this->body === 'damaged once' && $try === 1 ? 'damag' : $this->body,
                'type' => self::server('CONTENT_TYPE'),
            ]));
            self::send(201, $this->jsonOf($path));
        }
    }

    /** How many files are being stored at once, counted while each takes a moment. */
    private function countWhoIsHere(): void
    {
        $here = "$this->folder/running/" . getmypid();
        touch($here);
        usleep(100_000);
        $count = count(glob("$this->folder/running/*"));
        file_put_contents("$this->folder/most", "$count\n", FILE_APPEND | LOCK_EX);
        unlink($here);
    }

    /** Which time it is that a file with this content is sent. */
    private function tryOf(string $content): int
    {
        $tries = "$this->folder/tries-" . hash('sha256', $content);
        file_put_contents($tries, '.', FILE_APPEND);

        return strlen(file_get_contents($tries));
    }

    /** @return array{id: string, path: string, sha256: string} */
    private function jsonOf(string $path): array
    {
        $file = json_decode(file_get_contents($this->fileOf($path)), true);

        return [
            'id' => self::text(is_array($file) ? $file['id'] ?? null : null),
            'path' => $path,
            'sha256' => hash('sha256', $this->contentOf($path)),
        ];
    }

    private function contentOf(string $path): string
    {
        $file = json_decode(file_get_contents($this->fileOf($path)), true);

        return self::text(is_array($file) ? $file['content'] ?? null : null);
    }

    private function fileOf(string $path): string
    {
        return "$this->folder/files/" . hash('sha256', $path);
    }

    /**
     * @param array<string, string> $json
     * @param list<string> $headers
     */
    private static function send(int $status, array $json = [], array $headers = []): void
    {
        http_response_code($status);
        foreach ($headers as $header) {
            header($header);
        }
        echo $json === [] ? '' : json_encode($json);
    }

    private static function server(string $name): string
    {
        $value = $_SERVER[$name] ?? '';

        return self::text($value);
    }

    private static function text(mixed $value): string
    {
        return is_string($value) ? $value : throw new LogicException('Expected a text');
    }
}
