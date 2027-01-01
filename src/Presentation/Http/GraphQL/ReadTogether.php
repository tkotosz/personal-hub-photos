<?php

declare(strict_types=1);

namespace App\Presentation\Http\GraphQL;

use Closure;
use GraphQL\Deferred;
use RuntimeException;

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
    /** Why the last reading failed: it is not tried again for each of its photos. */
    private ?RuntimeException $failure = null;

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
                $this->readNamed();
            }

            return $this->failure === null ? $answer($this->read[$id] ?? null) : throw $this->failure;
        });
    }

    private function readNamed(): void
    {
        $ids = array_keys($this->named);
        $this->named = [];
        $this->failure = null;
        try {
            $this->read = ($this->all)($ids) + $this->read;
        } catch (RuntimeException $exception) {
            $this->failure = $exception;
        }
    }
}
