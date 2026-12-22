<?php

declare(strict_types=1);

namespace App\Presentation\Http\Operations;

use PDO;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Turnout\Http\Respond;
use Turnout\Http\Routing\Matched;
use Turnout\Http\Routing\Route;
use Turnout\Pipeline\BrokenPipe;
use Turnout\Pipeline\NotAccepted;
use Turnout\Pipeline\Pipeline;

/**
 * GET /metrics (personal-hub contract): Prometheus text, metric names `photos_…`, read from the
 * database at each scrape: the events waiting in the outbox (an outbox that does not drain means
 * the worker or the broker is down; the platform's alert reads it), the photos, and the parts of the
 * running imports.
 */
final readonly class MetricsEndpoint
{
    public function __construct(private PDO $pdo, private Respond $respond)
    {
    }

    /** @return Pipeline<ServerRequestInterface, ResponseInterface, NotAccepted|BrokenPipe> */
    public function __invoke(): Pipeline
    {
        return Pipeline::for(ServerRequestInterface::class, 'Metrics endpoint')
            ->pipe(Route::get('/metrics'))
            ->pipe(fn (Matched $matched): ResponseInterface => $this->respond
                ->text(200, $this->text())
                ->withHeader('content-type', 'text/plain; version=0.0.4; charset=utf-8'));
    }

    private function text(): string
    {
        return implode("\n", [
            '# HELP photos_outbox_pending Events recorded and not yet sent to the broker.',
            '# TYPE photos_outbox_pending gauge',
            'photos_outbox_pending ' . $this->count('outbox'),
            '# HELP photos_photos_total Photos and videos known.',
            '# TYPE photos_photos_total gauge',
            'photos_photos_total ' . $this->count('photos'),
            '# HELP photos_import_parts_pending Parts of Takeouts asked for and not yet read.',
            '# TYPE photos_import_parts_pending gauge',
            'photos_import_parts_pending ' . $this->count('import_parts WHERE read_at IS NULL AND problem IS NULL'),
            '# HELP photos_import_parts_failed Parts of Takeouts that could not be read.',
            '# TYPE photos_import_parts_failed gauge',
            'photos_import_parts_failed ' . $this->count('import_parts WHERE problem IS NOT NULL'),
        ]) . "\n";
    }

    /** @param literal-string $rows a table, and which of its rows */
    private function count(string $rows): int
    {
        $count = $this->pdo->query("SELECT COUNT(*) FROM $rows");

        return $count === false ? 0 : (int) $count->fetchColumn();
    }
}
