<?php

declare(strict_types=1);

namespace App\Presentation\Cli\Worker;

use AMQPChannel;
use Generator;
use OpenTelemetry\Context\Context;
use PDO;
use Psr\Log\LoggerInterface;
use Throwable;
use Tkotosz\CloudEventsOutbox\Amqp\AmqpPublisher;
use Tkotosz\CloudEventsOutbox\Pdo\OutboxRelay;
use Turnout\Console\Outcome;
use Turnout\Console\Tone;
use Turnout\Pipeline\Ask;
use Turnout\Pipeline\Effects;
use Turnout\Pipeline\Stop;

/**
 * The worker's rounds, until asked to stop: the outbox sent to the broker. The service consumes no
 * events. A round that fails is logged and the next one tries again (a broker restarting, a database
 * busy). After each round it reports, so a stop (Ctrl+C, SIGTERM from `docker stop`) ends it between
 * rounds.
 */
final readonly class Work
{
    public function __construct(
        private PDO $pdo,
        private AMQPChannel $channel,
        private LoggerInterface $logger,
    ) {
    }

    /** @return Generator<int, Round, mixed, Outcome> */
    #[Effects]
    public function __invoke(WorkerInput $input): Generator
    {
        $relay = new OutboxRelay($this->pdo, new AmqpPublisher($this->channel));
        $failed = new FailedRounds();
        for ($round = 1;; ++$round) {
            $sent = $this->round($relay);
            if ($sent === null && $failed->oneMore()) {
                $this->logger->error('Worker rounds failed in a row: stopping, to start again with new connections', [
                    'rounds' => $failed->inARow(),
                ]);

                return Outcome::failure(
                    "{$failed->inARow()} rounds failed in a row: stopping, so the container starts again with new"
                    . ' connections',
                );
            }
            if ($sent !== null) {
                $failed->none();
            }
            if ($input->once || (yield from Ask::for(new Round($round, $sent ?? 0))) instanceof Stop) {
                return Outcome::text()->with(Tone::Note, "Stopped after $round rounds");
            }
            if (($sent ?? 0) === 0) {
                sleep($input->pause);
            }
        }
    }

    /**
     * A round on the root context: its spans (the outbox's queries) start traces of their own, and
     * its log lines name no trace. The worker's run has a span too (the container's Observer), open
     * as long as the worker runs: a round inside it would make the worker's whole life one trace.
     *
     * @return int|null how many events it sent; null when the round failed
     */
    private function round(OutboxRelay $relay): ?int
    {
        $scope = Context::getRoot()->activate();
        try {
            // at most 100 a round, so a stop never waits long
            $sent = $relay->relay(100);
        } catch (Throwable $exception) {
            $this->logger->error(
                'A worker round failed: {message}',
                ['message' => $exception->getMessage(), 'exception' => $exception],
            );

            return null;
        } finally {
            $scope->detach();
        }
        if ($sent > 0) {
            $this->logger->info('Worker round', ['sent' => $sent]);
        }

        return $sent;
    }
}
