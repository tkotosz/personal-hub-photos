<?php

declare(strict_types=1);

namespace App\Tests\Support;

use RuntimeException;
use Symfony\Component\Process\Process;

use function Safe\file;
use function Safe\file_get_contents;
use function Safe\json_decode;
use function Safe\mkdir;
use function Safe\preg_match;

/** The small files service (`FakeFilesService`), running in PHP's own web server while a test needs it. */
final readonly class FilesServer
{
    private function __construct(public string $url, private string $folder, private Process $process)
    {
    }

    public static function start(string $folder): self
    {
        mkdir("$folder/files", 0o755, true);
        mkdir("$folder/running");
        $process = new Process(
            [PHP_BINARY, '-S', '127.0.0.1:0', __DIR__ . '/files-server.php'],
            env: ['FILES_FOLDER' => $folder, 'PHP_CLI_SERVER_WORKERS' => '8'],
        );
        $process->start();
        $url = null;
        $process->waitUntil(static function (string $type, string $output) use (&$url): bool {
            if (preg_match('~\((http://127\.0\.0\.1:\d+)\) started~', $output, $found) === 1) {
                $url = $found[1] ?? null;
            }

            return $url !== null;
        });

        return new self($url ?? throw new RuntimeException($process->getErrorOutput()), $folder, $process);
    }

    public function stop(): void
    {
        $this->process->stop();
    }

    /** @return array{id: string, content: string, type: string} */
    public function file(string $path): array
    {
        $file = json_decode(file_get_contents("$this->folder/files/" . hash('sha256', $path)), true);
        if (
            !is_array($file) || !is_string($file['id'] ?? null) || !is_string($file['content'] ?? null)
            || !is_string($file['type'] ?? null)
        ) {
            throw new RuntimeException("$path is not as the server wrote it");
        }

        return ['id' => $file['id'], 'content' => $file['content'], 'type' => $file['type']];
    }

    public function mostAtOnce(): int
    {
        return max(array_map(intval(...), file("$this->folder/most")) ?: [0]);
    }

    /** @return list<string> the requests that start so, "METHOD /path" */
    public function asked(string $start): array
    {
        return array_values(array_filter(
            file("$this->folder/asked", FILE_IGNORE_NEW_LINES),
            static fn (string $asked): bool => str_starts_with($asked, $start),
        ));
    }
}
