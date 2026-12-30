<?php

declare(strict_types=1);

namespace App\Tests\Support;

use Symfony\Component\HttpClient\DecoratorTrait;
use Symfony\Contracts\HttpClient\HttpClientInterface;
use Symfony\Contracts\HttpClient\ResponseInterface;

/**
 * An HTTP client that counts how many files are being sent at once. The server can't tell: a worker of PHP's web
 * server sometimes takes two requests and answers them one after the other.
 */
final class CountingClient implements HttpClientInterface
{
    use DecoratorTrait;

    /** @var list<ResponseInterface> the answers to the files sent */
    private array $sent = [];

    private int $most = 0;

    /** @param array<mixed> $options */
    public function request(string $method, string $url, array $options = []): ResponseInterface
    {
        $response = $this->client->request($method, $url, $options);
        if ($method === 'PUT' && str_contains($url, '/files/')) {
            $this->sent[] = $response;
            $this->most = max($this->most, count(array_filter(
                $this->sent,
                // no status: not answered yet
                static fn (ResponseInterface $response): bool => $response->getInfo('http_code') === 0,
            )));
        }

        return $response;
    }

    public function mostAtOnce(): int
    {
        return $this->most;
    }
}
