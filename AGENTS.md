# photos: the owner's photos in Google Photos, as references

See `README.md` for how it is laid out, run and checked. It meets personal-hub's service contract
(its `docs/architecture.md`, section 7, and `contract/`); `make contract-verify` in
personal-hub checks it. Everything runs in containers (`make test`, `make lint`), and needs only
Docker. The image has the PHP extensions the service needs (amqp, pdo_pgsql, opentelemetry, zip), and
vips and ffmpeg, which read the photos and videos.

**This repository is public, the photos are not.** Tests, examples, commits and issues use invented
people, places, dates and file names, and pictures the tests make. No file of a real Takeout, and
nothing read from one, ever goes in here.

**This repository builds a Docker image and knows nothing of where or how it runs.** What the image accepts is
in the README ("The image"): keep it in step with the code. Which version runs, with which settings,
containers, labels and volumes, is decided in personal-hub (`services/photos.yaml`), and so is running this
checkout on the local hub (there: `make dev service=photos`).

**A release** is a GitHub release `vX.Y.Z` on `main` (`gh release create v1.2.3 --generate-notes`): it runs the
checks and publishes `tkotosz/personal-hub-photos:X.Y.Z`, once; the tag is the only version. Its notes say
when a release needs a new setting, container or event label, which then changes in personal-hub with the version.

- Hub conventions as plain code: `src/Presentation/Http/GraphQL/` (the subgraph, resolvers
  running use cases; expected problems as `userErrors`, a `BrokenPipe` as a GraphQL error),
  `src/Presentation/Http/Thumbnails/` (the thumbnails: the only endpoint with a route from outside, which asks for
  the login; it has no login code), `src/Presentation/Http/Operations/` (health, metrics, tool file),
  `src/Presentation/Cli/` (`db:migrate`, `worker:run`, `imports:run`, `clips:run`, `thumbnails:restore`),
  `config/services.php` (database, broker, the hub's files, outbox, logger, the runs kept, the
  spans). The service consumes no events. A change that records an event records it through
  `EventRecorder` inside the change's own transaction (`PostgresImports::finish()`).
- What another service asks for many photos at once is read for all of them at once: the photos themselves
  (`Photos::of()`), and what a resolver adds to each (`ReadTogether`). A new field of `Photo` that needs the store goes
  through `ReadTogether` too: 200 photos must not be 200 queries.
- Runs: the runs where a step threw are kept in `var/traces/` (`Traces`: no values, 200 a
  pipeline), a named volume in production (README "Failed runs"); every run and stage is a span
  (`Spans`, the container's `Observer`), nested in the request's span; the kernel's
  log line for a step that threw carries `runId` beside `traceId`. Use cases run from resolvers and
  the importer through `Pipelines::run()`, so they are kept, logged and traced as requests are. The tests keep no runs (`TestContainer`: `Traces => null`).
- The labels in personal-hub's `services/photos.yaml` describe the service to the platform (its
  `contract/labels.md`): keep `personal-hub.events.publishes` in step with what the code records; a volume a container writes to, besides
  `<service>-cache`, is listed in `personal-hub.writable-volumes` (the traces, the thumbnails and the work folder are).

- Layers: `src/Domain/` (the model, the interfaces of what it needs), `src/Application/<UseCase>/`
  (a use case: a command in, a domain result or domain errors out; `Data/`, `Component/`,
  `Error/`, and `ReadModel/` for one that only reads), `src/Infrastructure/` (adapters of the
  domain's interfaces and of the read models, listed in the adapters' phpat rule), and the ways in,
  `src/Presentation/Http/` and `src/Presentation/Cli/`. Dependencies point inward, checked by
  PHPStan (`tests/Architecture/Layers.php`, phpat): what the inner layers may use is listed;
  a package or PHP class a layer needs is added there, on purpose.
- The application over HTTP is one pipeline (`src/Presentation/Http/Api.php`): endpoints named in
  `Pipeline::choose(...)` by class, listed by hand, then what is left answered. Nothing is found
  by scanning: an endpoint answers requests only once `Api` names it. Console commands are listed
  by hand in `src/Presentation/Cli/Cli.php`.
- An endpoint, a use case, a command, and a flow several share, is a class making its pipeline:
  the flow returned by `__invoke()`, its `@return` naming the errors it can give, its steps named
  by class (`->pipe(SaveImport::class)`). The kernel has the container make every class named; a
  class's dependencies go in its own constructor, never passed along.
- A console command is marked `#[Command('group:name', …)]`: from its input class (constructor
  parameters marked `#[Argument]` / `#[Option]`) to an `Outcome`, every error answered
  (`SomethingBroke` last).
- Steps are small classes with typed `__invoke()`. A domain error is a value returned, never an
  exception thrown.
- A value with a rule is a value object (`PhotoLink`: a private constructor, `from()` giving the
  value or a domain error, `asString()`, `equals()`); what holds one holds a valid one. Every
  dependency is required: no optional constructor argument with a default object.
- PHP's functions that fail by returning `false` are called as their `Safe\` versions
  (`use function Safe\fopen;`); PHPStan reports one that isn't. An adapter catches Safe's
  exceptions and throws what its interface promises. Where `false` is an answer, PHP's own
  function stays, the rule silenced on that line with the reason.
- The container builds classes from their constructors. `config/services.php` defines only what
  it can't build: an interface's class, a class built from settings.
- Tests:
  - business rules only as scenarios in `features/` (Behat, the `application` suite: the use
    cases on the application's container with the in-memory adapters, `tests/TestContainer.php`),
    in the business's words; one feature and one context per use case (`tests/Application/`),
    shared contexts for steps more than one feature uses, the last use case's result in
    `LastResult`, every context listed in `behat.php`; no base contexts; contexts take services as
    typed step or constructor parameters (Behat autowires them; no container lookups in steps),
    check with `webmozart/assert`;
  - unit tests (`tests/Unit/`) for a component's edges;
  - a port test for each endpoint and command (`tests/Ports/`): the translation only, the use
    case replaced by a stand-in (`StandIn::giving(...)`, `Pipelines::with([UseCase::class => ...])`):
    the command it received, and each result and error answered;
  - a contract test for each interface the application tests fake (`tests/Contract/`): the same
    cases for the in-memory and the real adapter, through a data provider;
  - `tests/Adapters/` for the adapters with a real tool behind them: real ZIP files, and pictures and
    videos made by the test and read by vips and ffmpeg; the originals sent to a small files service in a
    process of its own (`FilesServer`);
  - end to end (`tests/EndToEnd/`): a few, through the booted kernel.
  A behavior is tested at one level only. The conventions are tested too
  (`tests/Architecture/ConventionsTest.php`, PHPUnit): every context is listed in `behat.php`,
  every endpoint is named in `Api` and every command in `Cli`; a failure names the line to write.
  A service that drops a convention deletes its test.
- `composer.lock` is committed. CI (`.github/workflows/ci.yml`) installs from it and audits it
  (`composer audit --locked`), daily too. Composer runs on the host (it needs git for the VCS
  repositories): `composer require … --ignore-platform-req=ext-amqp
  --ignore-platform-req=ext-opentelemetry --ignore-platform-req=ext-pdo_pgsql`.
- Check every change with `make test` (Behat, PHPUnit) and `make lint` (PHPStan level max,
  strict rules, the layers; PHPCS: PSR-12, and classes imported with `use`, root-namespace ones
  too: `use RuntimeException;`, never `\RuntimeException`; `vendor/bin/phpcbf` fixes what it
  reports, long lines are wrapped by hand).

## Finding your way

Read the service's shape and its runs as text before opening files (`vendor/bin/turnout`, on the
host after `composer install`, or in the dev container: `docker compose -f compose.test.yaml run --rm --no-deps photos-test
vendor/bin/turnout …`; on the host, PHP warns that the opentelemetry extension is
missing: harmless here):

- `vendor/bin/turnout map`: every route and console command, one block each: its stages with
  their file and line, the errors each stage gives, what answers them, and `⚡` on a stage that may
  throw. `turnout map <text>` shows only the routes and commands whose name, path or class holds
  the text; `--no-files` leaves the files out. The GraphQL endpoint is one route: the use cases its
  resolvers run are in `src/Presentation/Http/GraphQL/AdminSubgraph.php`.
- `vendor/bin/turnout runs`: the runs kept in `var/traces/`, newest first, one line each: when,
  the label, the outcome (a value, which error, or broken) and the stage that broke. `--failed`
  shows the failed runs only.
- `vendor/bin/turnout run <id>`: one run, stage by stage, nested stages indented, each with its
  rail and its time, and where a stage threw, the exception with its file and line. Production
  keeps no values.
- `runs` and `run` take `--traces <folder>` for runs copied from elsewhere: production's, copied
  by personal-hub's `bin/run-fetch` (README "Failed runs"). A log line's `runId` names the run.
- `vendor/bin/turnout view`: the same on boards, in the browser, for a person to look at.

## The import

- One step at a time (`ContinueImport`): the importer runs it in a loop (`RunImports`). A step reads one
  part, or ends the import. Stopped in the middle, the part is read again, so everything a step does
  can be done twice: photos by their link, thumbnails by their content, the rest by its name.
- How the files of an export belong together is only in their names: `TakeoutNames`. A new shape found in
  an export goes there, with a case in `TakeoutNamesTest` (an invented name) and a scenario.
- A part has gigabytes. It is never in memory and never in `/tmp` (memory on the hub): the HTTP client is
  made with `buffer: false`, and the copy goes to `var/work`.
- An album has links of its own for the photos in it, so the same photo comes under two links. Which file a new photo
  has is only known at the import's end: there it is joined to the one known before (`SamePhotos`).
- What is unreadable forever (`UnreadablePart`) and what may work the next time (an exception) are kept
  apart: only the first fails a part at once. A download that ended early is an exception.
- An original's place is kept before it is stored there, so no other file gets it, and what was broken off
  goes on. `ServiceOriginalFiles` never replaces a file (`If-None-Match: *`): what is at the place already is
  compared by its checksum. It makes a directory before the first file for it: two uploads at once would make it
  twice in Google Drive.
- What is under way at `OriginalFiles` ends in no order. `KeepOriginals` waits for all of it before a part is
  marked as read: a Takeout may be deleted only when all its files are in the hub's files.
- The importer also makes the large pictures (`MakeLargePicture`): one a round, before the next part. What waits
  is told by `LargePictures::next()` alone, in one query: a photo that is wanted, whose shown original is stored
  and is not the one its picture was made of. Nothing has to say that a photo changed.
- Clips (`MakeClip`) are made by `clips:run`, not by the importer: one can take an hour. What waits is told by `Clips::next()`
  in the same way. A lock in PostgreSQL (kept by the connection, so it ends with the process) says that only one process
  makes them, because a clip takes longer than the minutes after which a broken off one is given out again.
- What `CommandClips` gives to ffmpeg works with the version in the image and with the older one of the checks on GitHub
  (6.1). A video's own data can be in four places: the file's tags, the streams' tags, the chapters, and beside each picture
  (`sidedata`). None of it may reach a clip.
- PHP's ZIP reader only warns of a wrong checksum. `FilesTakeouts` checks it: a Takeout with a damaged
  file must not be deleted as if all of it had been read.

## Pitfalls

Each with what to do instead. Add one when you find it; one fixed in Turnout or the SDK leaves the
list.

- List cursors: the SDK's `Connection::encodeCursor()` / `decodeCursor()` hold an id (a UUID),
  as the example's list pages by id. A list paged by offset writes and reads its own cursor (the
  offset, base64; bills' and matters' `Arguments::cursor()` / `paging()`): `decodeCursor()`
  refuses an offset, and every `after` would give the first page again.
- Behat: one step text has one definition, whatever its keyword. A method marked `#[Given]` and
  `#[When]` with the same text is defined twice and fails every scenario; give it one of them, or
  two different texts ("the owner corrected", "the owner corrects").
- PHPStan reads no `@param` PHPDoc on an arrow function, so a handler typed there loses what the
  PHPDoc said (`Invalid<InvalidName>` read as `Invalid`). A handler taking `Invalid<X>`, or
  anything only PHPDoc can say, is a class with a typed `__invoke()`, or a named function.
- `Pipeline::validateAll()` gives each part's value with its type widened: a part giving a
  `non-empty-string` arrives as `string`. The step after it takes the wider type, and checks the
  value again where the narrower one matters (a value object's `from()`).
- A command that runs as long as its container (`worker:run`) is one run with one span, open all
  that time: whatever its rounds do would be one trace of the worker's whole life. Each round runs
  on the root context (`Context::getRoot()->activate()`, detached after it: `Work::round()`), so
  its spans start traces of their own.
- The container builds a use case's steps when `Pipelines::run()` resolves it, before its run
  starts: a dependency that can't be built (the database not there when `PDO` is made) throws from
  `Pipelines::run()`, and no run of the use case is kept. Over HTTP the request's run is kept (the
  GraphQL stage broke); in the worker the round fails and is logged.

## GitHub setup

Keep the Dependabot configuration and both Dependabot workflows. After the first push to
`main`, compare the CI job names with `.github/ci-ruleset.json` and run
`bash .github/setup-dependabot.sh` as a repository administrator. Keep the required checks
in sync with CI. Verify that the first Dependabot pull request has auto-merge enabled and
waits for required checks.
