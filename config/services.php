<?php

declare(strict_types=1);

use App\Application\CountPhotos\ReadModel\CountedPhotos;
use App\Application\ListPhotos\ReadModel\ListedPhotos;
use App\Domain\ClipFiles;
use App\Domain\ClipMaker;
use App\Domain\Clips;
use App\Domain\Imports;
use App\Domain\LargePictureFiles;
use App\Domain\LargePictures;
use App\Domain\OriginalFiles;
use App\Domain\Originals;
use App\Domain\Photos;
use App\Domain\Pictures;
use App\Domain\SamePhotos;
use App\Domain\Takeouts;
use App\Domain\Thumbnails;
use App\Infrastructure\Clips\CommandClips;
use App\Infrastructure\Clips\ServiceClipFiles;
use App\Infrastructure\Events\CorrelationIdExtension;
use App\Infrastructure\HubFiles;
use App\Infrastructure\Originals\ServiceOriginalFiles;
use App\Infrastructure\Pictures\CommandPictures;
use App\Infrastructure\Pictures\ServiceLargePictureFiles;
use App\Infrastructure\Pictures\VolumeThumbnails;
use App\Infrastructure\Postgres\Connection;
use App\Infrastructure\Postgres\PostgresClips;
use App\Infrastructure\Postgres\PostgresImports;
use App\Infrastructure\Postgres\PostgresLargePictures;
use App\Infrastructure\Postgres\PostgresOriginals;
use App\Infrastructure\Postgres\PostgresPhotos;
use App\Infrastructure\Postgres\PostgresSamePhotos;
use App\Infrastructure\Takeout\FilesTakeouts;
use App\Presentation\Cli\Cli;
use App\Presentation\Http\Api;
use App\Presentation\Http\Middleware;
use League\Flysystem\Filesystem;
use League\Flysystem\FilesystemOperator;
use Monolog\Formatter\JsonFormatter;
use Monolog\Handler\StreamHandler;
use Monolog\Level;
use Monolog\Logger;
use Monolog\LogRecord;
use OpenTelemetry\API\Globals;
use PersonalHub\Sdk\Actor\Actor;
use PersonalHub\Sdk\Actor\ActorExtension;
use PersonalHub\Sdk\Correlation\CorrelationId;
use PersonalHub\Sdk\Logging\LogContext;
use Psr\Clock\ClockInterface;
use Psr\Log\LoggerInterface;
use Symfony\Component\HttpClient\HttpClient;
use Symfony\Component\HttpClient\RetryableHttpClient;
use Tkotosz\CloudEventsOutbox\Amqp\AmqpUrl;
use Tkotosz\CloudEventsOutbox\EventRecorder;
use Tkotosz\CloudEventsOutbox\Pdo\PdoOutbox;
use Tkotosz\CloudEventsOutbox\SystemClock;
use Tkotosz\CloudEventsOutbox\TraceContext;
use Tkotosz\Container\Container;
use Tkotosz\PersonalHubFlysystem\FilesServiceAdapter;
use Turnout\Application;
use Turnout\Console\Commands;
use Turnout\Environment;
use Turnout\Http\Middlewares;
use Turnout\OpenTelemetry\Spans;
use Turnout\Pipeline\Observer;
use Turnout\Trace\Keep;
use Turnout\Trace\Traces;

// What autowiring can't handle: every other class is created from its constructor. The settings
// come from environment variables (README, "The image").

// a setting the service cannot run without
$required = static fn (Container $c, string $name): string => $c->get(Environment::class)->variable($name)
    ?? throw new LogicException("$name is not set (README, \"The image\")");

// the originals that large pictures and clips are made of, each in a work folder of its own: a video can have
// gigabytes (`buffer`, `timeout`: as for the Takeouts)
$hubFiles = static fn (Container $c, string $folder): HubFiles => new HubFiles(
    new RetryableHttpClient(HttpClient::create(['buffer' => false, 'timeout' => 1800])),
    $required($c, 'FILES_URL'),
    $required($c, 'SERVICE_TOKEN'),
    dirname(__DIR__) . "/var/work/$folder",
);

return [
    // the service over HTTP, the middleware every request goes through first, its console commands
    Application::class => Api::class,
    Middlewares::class => Middleware::class,
    Commands::class => Cli::class,

    // its database and the message broker (the broker only for the worker)
    PDO::class => static fn (Container $c): PDO => Connection::fromUrl($required($c, 'DATABASE_URL')),
    AMQPChannel::class => static fn (Container $c): AMQPChannel => AmqpUrl::channel(
        $required($c, 'MESSAGE_BROKER_URL'),
    ),

    // the photos and the imports, kept and read in PostgreSQL
    Photos::class => PostgresPhotos::class,
    ListedPhotos::class => PostgresPhotos::class,
    CountedPhotos::class => PostgresPhotos::class,
    Imports::class => PostgresImports::class,
    Originals::class => PostgresOriginals::class,
    LargePictures::class => PostgresLargePictures::class,
    Clips::class => PostgresClips::class,
    SamePhotos::class => PostgresSamePhotos::class,

    // the Takeouts, in the service's own folder of the hub's files (photos/). A part has gigabytes:
    // the answer is not kept in memory (`buffer`), and the files service fetches all of it from
    // Google Drive before the first byte comes (`timeout`: seconds without one)
    FilesystemOperator::class => static fn (Container $c): FilesystemOperator => new Filesystem(new FilesServiceAdapter(
        HttpClient::create(['buffer' => false, 'timeout' => 1800]),
        $required($c, 'FILES_URL'),
        $required($c, 'SERVICE_TOKEN'),
        FilesTakeouts::FOLDER,
    )),
    Takeouts::class => static fn (Container $c): Takeouts => new FilesTakeouts(
        $c->get(FilesystemOperator::class),
        dirname(__DIR__) . '/var/work/part',
    ),
    // the photo and video files kept there: some sent at once, on the same disk as the part they come
    // from (the files service first takes a file whole, then sends it to Google Drive: `timeout`)
    OriginalFiles::class => static fn (Container $c): OriginalFiles => new ServiceOriginalFiles(
        HttpClient::create(['timeout' => 1800]),
        $required($c, 'FILES_URL'),
        $required($c, 'SERVICE_TOKEN'),
        dirname(__DIR__) . '/var/work/originals',
    ),

    // the large pictures and the clips there
    LargePictureFiles::class => static fn (Container $c): LargePictureFiles => new ServiceLargePictureFiles(
        $hubFiles($c, 'large'),
    ),
    ClipFiles::class => static fn (Container $c): ClipFiles => new ServiceClipFiles($hubFiles($c, 'clips')),
    ClipMaker::class => CommandClips::class,

    // the photo and video files read by vips and ffmpeg; the thumbnails in a folder (a volume on the hub)
    Pictures::class => CommandPictures::class,
    Thumbnails::class => static fn (Container $c): Thumbnails => new VolumeThumbnails(
        dirname(__DIR__) . '/var/thumbnails',
        $c->get(FilesystemOperator::class),
    ),
    ClockInterface::class => SystemClock::class,

    // events: recorded in the outbox table in the change's transaction, with the trace and the
    // request's correlation id
    EventRecorder::class => static fn (Container $c): EventRecorder => new EventRecorder(
        new PdoOutbox($c->get(PDO::class)),
        'photos',
        [new TraceContext(), $c->get(CorrelationIdExtension::class), $c->get(ActorExtension::class)],
    ),
    // who does what is being done (personal-hub contract/events.md): the request's client, or
    // `system` outside a request
    Actor::class => static fn (): Actor => new Actor(),

    // log lines: JSON on the error output, with service, level, correlationId and traceId
    // (personal-hub contract); LOG_LEVEL sets the lowest level written (info by default). The
    // kernel logs a step that threw with this logger (Turnout's LogFailures): its run's id
    // (`runId`, the name of the run's file in var/traces) is copied beside traceId, under "extra"
    CorrelationId::class => static fn (): CorrelationId => new CorrelationId(),
    LoggerInterface::class => static fn (Container $c): LoggerInterface => new Logger(
        'photos',
        [new StreamHandler('php://stderr', match ($c->get(Environment::class)->variable('LOG_LEVEL')) {
            'debug' => Level::Debug,
            'notice' => Level::Notice,
            'warning' => Level::Warning,
            'error' => Level::Error,
            default => Level::Info,
        })->setFormatter(new JsonFormatter())],
        [
            new LogContext($c->get(CorrelationId::class), 'photos'),
            static fn (LogRecord $record): LogRecord => is_string($record->context['runId'] ?? null)
                ? $record->with(extra: [...$record->extra, 'runId' => $record->context['runId']])
                : $record,
        ],
    ),

    // the runs where something broke (a step threw), kept to replay (README "Failed runs"):
    // without values (they may hold personal data), at most 200 a pipeline, the oldest removed
    // first, in var/traces (a volume on the hub). The tests keep none (TestContainer).
    Traces::class => static fn (): Traces => new Traces(
        dirname(__DIR__) . '/var/traces',
        Keep::Failures,
        values: false,
        most: 200,
        root: dirname(__DIR__),
    ),

    // a span for every run and each of its stages (tkotosz/turnout-opentelemetry), from the
    // tracer provider OpenTelemetry's autoloading set up (the OTEL_* settings): a run's span
    // is a child of the span current when it starts (the request's, an event's consumer span)
    Observer::class => static fn (): Observer => new Spans(Globals::tracerProvider()->getTracer('turnout')),
];
