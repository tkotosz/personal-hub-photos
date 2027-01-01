<?php

declare(strict_types=1);

namespace App\Infrastructure\Postgres;

use Closure;
use DateTimeImmutable;
use DateTimeZone;
use JsonException;
use PDO;
use PDOException;
use RuntimeException;
use Throwable;

use function Safe\preg_match;

/** What the service's tables share: queries, transactions, and how times and JSON are written and read. */
final readonly class Store
{
    private const string TIME = 'Y-m-d H:i:s.uP';

    public function __construct(private PDO $pdo)
    {
    }

    /**
     * @param list<string|int|float|null> $parameters
     * @return list<array<mixed>>
     * @throws RuntimeException the database is down
     */
    public function rows(string $sql, array $parameters = []): array
    {
        try {
            $statement = $this->pdo->prepare($sql);
            $statement->execute($parameters);

            return array_values(array_filter($statement->fetchAll(PDO::FETCH_ASSOC), is_array(...)));
        } catch (PDOException $exception) {
            throw new RuntimeException("The database failed: {$exception->getMessage()}", 0, $exception);
        }
    }

    /**
     * @param list<string|int|float|null> $parameters
     * @return array<mixed>|null
     * @throws RuntimeException the database is down
     */
    public function row(string $sql, array $parameters = []): ?array
    {
        return $this->rows($sql, $parameters)[0] ?? null;
    }

    /**
     * @template T
     * @param Closure(): T $work
     * @return T
     * @throws RuntimeException the database is down
     */
    public function inTransaction(Closure $work): mixed
    {
        try {
            $this->pdo->beginTransaction();
            $result = $work();
            $this->pdo->commit();

            return $result;
        } catch (Throwable $exception) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $exception instanceof PDOException
                ? new RuntimeException("The database failed: {$exception->getMessage()}", 0, $exception)
                : $exception;
        }
    }

    public static function isUuid(string $id): bool
    {
        return preg_match('/^[0-9a-f]{8}(-[0-9a-f]{4}){3}-[0-9a-f]{12}$/i', $id) === 1;
    }

    /**
     * Ids as the one parameter of `id = ANY (CAST(? AS uuid[]))`.
     *
     * @param list<string> $ids what is no UUID is left out: nothing has such an id
     */
    public static function uuids(array $ids): string
    {
        return '{' . implode(',', array_filter($ids, self::isUuid(...))) . '}';
    }

    public static function time(DateTimeImmutable $time): string
    {
        return $time->setTimezone(new DateTimeZone('UTC'))->format(self::TIME);
    }

    /** @param array<mixed> $value */
    public static function json(array $value): string
    {
        try {
            return json_encode(
                $value,
                JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES
                    | JSON_INVALID_UTF8_SUBSTITUTE | JSON_PRESERVE_ZERO_FRACTION,
            );
        } catch (JsonException $exception) {
            throw new RuntimeException('What was to be kept could not be written as JSON', 0, $exception);
        }
    }
}
