<?php

declare(strict_types=1);

namespace App\Infrastructure\Originals;

use Symfony\Contracts\HttpClient\ResponseInterface;

/** One file on its way: being stored (from a file here) or moved (from a path in the hub's files). */
final readonly class Transfer
{
    public function __construct(
        public string $sha256,
        public string $from,
        public string $to,
        public bool $isMove,
        public int $attempt,
        public ResponseInterface $response,
    ) {
    }
}
