<?php

declare(strict_types=1);

namespace App\Infrastructure\Postgres;

use DateTimeZone;
use Exception;
use JsonException;
use RuntimeException;
use Safe\DateTimeImmutable;

/** One row (or JSON object) read, each value as the type it has. One of another type throws: the table is not as the code expects. */
final readonly class Row
{
    /** @param array<mixed> $values */
    public function __construct(private array $values)
    {
    }

    public static function fromJson(string $json): self
    {
        try {
            $values = json_decode($json, true, 32, JSON_THROW_ON_ERROR);
        } catch (JsonException $exception) {
            throw new RuntimeException('JSON kept in the database could not be read', 0, $exception);
        }

        return new self(is_array($values) ? $values : []);
    }

    public function text(string $name): string
    {
        return $this->maybeText($name) ?? throw self::missing($name);
    }

    public function maybeText(string $name): ?string
    {
        $value = $this->values[$name] ?? null;

        return is_string($value) ? $value : null;
    }

    /** @return non-empty-string */
    public function id(string $name): string
    {
        $id = $this->text($name);

        return $id === '' ? throw self::missing($name) : $id;
    }

    public function integer(string $name): int
    {
        return $this->maybeInteger($name) ?? throw self::missing($name);
    }

    public function maybeInteger(string $name): ?int
    {
        $value = $this->values[$name] ?? null;

        return is_numeric($value) ? (int) $value : null;
    }

    public function maybeNumber(string $name): ?float
    {
        $value = $this->values[$name] ?? null;

        return is_numeric($value) ? (float) $value : null;
    }

    public function isTrue(string $name): bool
    {
        return in_array($this->values[$name] ?? null, [true, 't', '1', 1], true);
    }

    public function time(string $name): DateTimeImmutable
    {
        return $this->maybeTime($name) ?? throw self::missing($name);
    }

    public function maybeTime(string $name): ?DateTimeImmutable
    {
        $value = $this->maybeText($name);
        if ($value === null) {
            return null;
        }
        try {
            return new DateTimeImmutable($value)->setTimezone(new DateTimeZone('UTC'));
        } catch (Exception $exception) {
            throw new RuntimeException("The time $name kept in the database could not be read", 0, $exception);
        }
    }

    /** @return list<string> the texts of a list, itself or as JSON */
    public function texts(string $name): array
    {
        $value = $this->values[$name] ?? null;
        $list = is_string($value) ? self::fromJson($value)->values : $value;

        return is_array($list) ? array_values(array_filter($list, is_string(...))) : [];
    }

    /** @return array<string, string> every text, by its name */
    public function textsByName(): array
    {
        $texts = [];
        foreach ($this->values as $name => $value) {
            if (is_string($value)) {
                $texts[(string) $name] = $value;
            }
        }

        return $texts;
    }

    private static function missing(string $name): RuntimeException
    {
        return new RuntimeException("$name is missing in a row of the database");
    }
}
