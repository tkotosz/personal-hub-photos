<?php

declare(strict_types=1);

namespace App\Presentation\Http\GraphQL;

use Closure;
use GraphQL\Deferred;

/**
 * Reads what a field says for all photos of an answer at once: each photo's resolver only names it, and GraphQL asks
 * for the values when all of them are named.
 *
 * @template T
 */
final class ReadTogether
{
    /** @var array<string, true> the ids named since the last reading */
    private array $named = [];
    /** @var array<string, T> */
    private array $read = [];

    /** @param Closure(list<string>): array<string, T> $all what is there, by id */
    public function __construct(private readonly Closure $all)
    {
    }

    /** @param Closure(?T): mixed $answer the field's value, from what was read */
    public function of(string $id, Closure $answer): Deferred
    {
        $this->named[$id] = true;

        return new Deferred(function () use ($id, $answer): mixed {
            if ($this->named !== []) {
                $this->read = ($this->all)(array_keys($this->named)) + $this->read;
                $this->named = [];
            }

            return $answer($this->read[$id] ?? null);
        });
    }
}
