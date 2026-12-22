<?php

declare(strict_types=1);

namespace App\Tests\Support;

use App\Infrastructure\Postgres\Connection;
use PDO;
use PHPUnit\Framework\TestCase;
use Turnout\Database\Migrations;

/** The service's tables in a PostgreSQL schema of their own (`TEST_DATABASE_URL`), dropped after the case. */
final readonly class PostgresSchema
{
    private function __construct(public PDO $pdo)
    {
    }

    public static function create(): self
    {
        $url = getenv('TEST_DATABASE_URL');
        if (!is_string($url) || $url === '') {
            TestCase::markTestSkipped('No PostgreSQL: set TEST_DATABASE_URL');
        }
        $pdo = Connection::fromUrl($url);
        $pdo->exec(
            'DROP SCHEMA IF EXISTS contract_test CASCADE; CREATE SCHEMA contract_test; '
            . 'SET search_path TO contract_test',
        );
        new Migrations($pdo, dirname(__DIR__, 2) . '/migrations')->run();

        return new self($pdo);
    }

    public function drop(): void
    {
        $this->pdo->exec('DROP SCHEMA IF EXISTS contract_test CASCADE');
    }
}
