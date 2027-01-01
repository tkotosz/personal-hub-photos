<?php

declare(strict_types=1);

namespace App\Presentation\Http\GraphQL;

use App\Application\CountPhotos\CountPhotos;
use App\Application\CountPhotos\ReadModel\MonthCount;
use App\Application\ListImports\Data\ImportsQuery;
use App\Application\ListImports\ListImports;
use App\Application\ListPhotos\Data\PhotosQuery;
use App\Application\ListPhotos\ListPhotos;
use App\Application\RequestClips\Data\RequestedVideos;
use App\Application\RequestClips\Data\VideosToPlay;
use App\Application\RequestClips\RequestClips;
use App\Application\RequestLargePictures\Data\PhotosToEnlarge;
use App\Application\RequestLargePictures\Data\RequestedPhotos;
use App\Application\RequestLargePictures\RequestLargePictures;
use App\Application\ShowPhoto\Data\PhotoQuery;
use App\Application\ShowPhoto\ShowPhoto;
use App\Application\ShowPhotos\Data\PhotosByIdQuery;
use App\Application\ShowPhotos\ShowPhotos;
use App\Application\StartImport\Data\TakeoutToImport;
use App\Application\StartImport\StartImport;
use App\Domain\Clip;
use App\Domain\Clips;
use App\Domain\ClipState;
use App\Domain\Import;
use App\Domain\LargePictures;
use App\Domain\NoSuchDirectory;
use App\Domain\NoSuchPhoto;
use App\Domain\Originals;
use App\Domain\Photo;
use App\Domain\PhotoKind;
use App\Domain\Picture;
use App\Domain\Thumbnails;
use App\Domain\TooManyPhotos;
use Closure;
use GraphQL\Deferred;
use GraphQL\Error\UserError;
use PersonalHub\Sdk\GraphQL\Connection;
use RuntimeException;
use Tkotosz\GraphQLFederation\Subgraph;
use Turnout\Pipeline\BrokenPipe;
use Turnout\Pipelines;

use function Safe\file_get_contents;

/**
 * The admin GraphQL subgraph (`schema/admin.graphql`, a Federation v2 subgraph): each field that
 * needs one resolved by running a use case. Expected problems come back as `userErrors`; a store
 * that is down (a `BrokenPipe`) is a GraphQL error, as the conventions say.
 */
final class AdminSubgraph
{
    private ?Subgraph $subgraph = null;
    /** @var ReadTogether<string> */
    private readonly ReadTogether $largePictures;
    /** @var ReadTogether<Clip> */
    private readonly ReadTogether $clips;

    public function __construct(
        private readonly Pipelines $pipelines,
        private readonly Thumbnails $thumbnails,
        private readonly Originals $originals,
        LargePictures $largePictures,
        Clips $clips,
    ) {
        $this->largePictures = new ReadTogether($largePictures->filesOf(...));
        $this->clips = new ReadTogether($clips->of(...));
    }

    public function subgraph(): Subgraph
    {
        return $this->subgraph ??= new Subgraph(
            sdl: file_get_contents(dirname(__DIR__, 4) . '/schema/admin.graphql'),
            resolvers: [
                'Query.photos' => fn (mixed $root, array $args): array => $this->photos($args),
                'Query.photo' => fn (mixed $root, array $args): ?array => $this->photo($args),
                'Query.photosById' => fn (mixed $root, array $args): array => $this->photosById($args),
                'Query.photoMonths' => fn (mixed $root, array $args): array => $this->months($args),
                'Query.photoImports' => fn (mixed $root, array $args): array => $this->imports($args),
                'Photo.thumbnail' => fn (mixed $photo): ?string => $this->thumbnail($photo),
                'Photo.original' => fn (mixed $photo): ?array => $this->original($photo),
                'Photo.large' => fn (mixed $photo): ?Deferred => $this->large($photo),
                'Photo.clip' => fn (mixed $photo): mixed => $this->ofClip($photo, static fn (Clip $clip): ?array
                    => $clip->fileId === null ? null : ['id' => $clip->fileId]),
                'Photo.clipState' => fn (mixed $photo): mixed
                    => $this->ofClip($photo, static fn (Clip $clip): string => $clip->state->value),
                'Mutation.importPhotos' => fn (mixed $root, array $args): array => $this->import($args),
                'Mutation.makeLargePictures' => fn (mixed $root, array $args): array => $this->enlarge($args),
                'Mutation.makeClips' => fn (mixed $root, array $args): array => $this->makeClips($args),
            ],
        );
    }

    /**
     * @param array<string, mixed> $args
     * @return array<string, mixed>
     */
    private function photos(array $args): array
    {
        $after = Connection::decodeCursor(is_string($args['after'] ?? null) ? $args['after'] : null);
        $page = $this->pipelines->run(
            ListPhotos::class,
            new PhotosQuery(FilterInput::of($args), self::first($args), $after),
        );
        if ($page instanceof BrokenPipe) {
            throw new RuntimeException('The photos could not be read', 0, $page->exception);
        }
        $last = $page->photos === [] ? null : $page->photos[array_key_last($page->photos)];

        return [
            'nodes' => array_map(PhotoAnswer::of(...), $page->photos),
            'pageInfo' => [
                'hasNextPage' => $page->hasNextPage,
                'endCursor' => $last === null ? null : Connection::encodeCursor($last->id),
            ],
            'totalCount' => $page->totalCount,
        ];
    }

    /**
     * @param array<string, mixed> $args
     * @return array<string, mixed>|null
     */
    private function photo(array $args): ?array
    {
        $photo = $this->pipelines->run(
            ShowPhoto::class,
            new PhotoQuery(is_string($args['id'] ?? null) ? $args['id'] : ''),
        );
        if ($photo instanceof BrokenPipe) {
            throw new RuntimeException('The photo could not be read', 0, $photo->exception);
        }

        return $photo instanceof NoSuchPhoto ? null : PhotoAnswer::of($photo);
    }

    /**
     * @param array<string, mixed> $args
     * @return list<array<string, mixed>|null>
     */
    private function photosById(array $args): array
    {
        $ids = is_array($args['ids'] ?? null) ? array_values(array_filter($args['ids'], is_string(...))) : [];
        $found = $this->pipelines->run(ShowPhotos::class, new PhotosByIdQuery($ids));

        return match (true) {
            $found instanceof BrokenPipe => throw new RuntimeException(
                'The photos could not be read',
                0,
                $found->exception,
            ),
            $found instanceof TooManyPhotos => throw new UserError(self::tooMany($found)),
            default => array_map(
                static fn (?Photo $photo): ?array => $photo === null ? null : PhotoAnswer::of($photo),
                $found->photos,
            ),
        };
    }

    private function thumbnail(mixed $photo): ?string
    {
        $id = is_array($photo) ? ($photo[PhotoAnswer::THUMBNAIL_ID] ?? null) : null;
        $webp = is_string($id) ? $this->thumbnails->get($id) : null;

        return $webp === null ? null : base64_encode($webp);
    }

    /** @return array<string, mixed>|null */
    private function original(mixed $photo): ?array
    {
        $id = is_array($photo) ? ($photo['id'] ?? null) : null;
        $file = is_string($id) ? $this->originals->shownFileOf($id)?->fileId : null;

        return $file === null ? null : ['id' => $file];
    }

    private function large(mixed $photo): ?Deferred
    {
        $id = is_array($photo) ? ($photo['id'] ?? null) : null;

        return is_string($id)
            ? $this->largePictures->of($id, static fn (?string $file): ?array
                => $file === null ? null : ['id' => $file])
            : null;
    }

    /**
     * What a field says about the clip of a video. Null for a photo.
     *
     * @param Closure(Clip): mixed $answer
     */
    private function ofClip(mixed $photo, Closure $answer): mixed
    {
        $picture = is_array($photo) ? ($photo[PhotoAnswer::PICTURE] ?? null) : null;
        $id = is_array($photo) ? ($photo['id'] ?? null) : null;
        if (!$picture instanceof Picture || $picture->kind !== PhotoKind::Video || !is_string($id)) {
            return null;
        }

        return $picture->isForAClip()
            ? $this->clips->of($id, static fn (?Clip $clip): mixed => $answer($clip ?? new Clip(ClipState::None)))
            : $answer(new Clip(ClipState::TooLong));
    }

    /**
     * @param array<string, mixed> $args
     * @return list<array<string, mixed>>
     */
    private function months(array $args): array
    {
        $months = $this->pipelines->run(CountPhotos::class, FilterInput::of($args));
        if ($months instanceof BrokenPipe) {
            throw new RuntimeException('The photos could not be counted', 0, $months->exception);
        }

        return array_map(
            static fn (MonthCount $month): array => ['month' => $month->month, 'count' => $month->count],
            $months->months,
        );
    }

    /**
     * @param array<string, mixed> $args
     * @return list<array<string, mixed>>
     */
    private function imports(array $args): array
    {
        $latest = $this->pipelines->run(ListImports::class, new ImportsQuery(self::first($args)));
        if ($latest instanceof BrokenPipe) {
            throw new RuntimeException('The imports could not be read', 0, $latest->exception);
        }

        return array_map(ImportAnswer::of(...), $latest->imports);
    }

    /**
     * @param array<string, mixed> $args
     * @return array<string, mixed>
     */
    private function import(array $args): array
    {
        $input = is_array($args['input'] ?? null) ? $args['input'] : [];
        $import = $this->pipelines->run(StartImport::class, new TakeoutToImport(
            is_string($input['directory'] ?? null) ? $input['directory'] : '',
            ($input['deletesTakeout'] ?? false) === true,
        ));

        return match (true) {
            $import instanceof Import => ['import' => ImportAnswer::of($import), 'userErrors' => []],
            $import instanceof NoSuchDirectory => ['import' => null, 'userErrors' => [[
                'path' => ['input', 'directory'],
                'code' => 'NO_SUCH_DIRECTORY',
                'message' => 'There is no such directory with files in it under photos/imports/.',
            ]]],
            $import instanceof BrokenPipe => throw new RuntimeException(
                'The import could not be started',
                0,
                $import->exception,
            ),
        };
    }

    /**
     * @param array<string, mixed> $args
     * @return array<string, mixed>
     */
    private function enlarge(array $args): array
    {
        $requested = $this->pipelines->run(RequestLargePictures::class, new PhotosToEnlarge(self::photoIds($args)));

        return match (true) {
            $requested instanceof RequestedPhotos => [
                'photos' => array_map(PhotoAnswer::of(...), $requested->photos),
                'userErrors' => [],
            ],
            $requested instanceof TooManyPhotos, $requested instanceof NoSuchPhoto => self::refused($requested),
            $requested instanceof BrokenPipe => throw new RuntimeException(
                'The large pictures could not be asked for',
                0,
                $requested->exception,
            ),
        };
    }

    /**
     * @param array<string, mixed> $args
     * @return array<string, mixed>
     */
    private function makeClips(array $args): array
    {
        $requested = $this->pipelines->run(RequestClips::class, new VideosToPlay(self::photoIds($args)));

        return match (true) {
            $requested instanceof RequestedVideos => [
                'photos' => array_map(PhotoAnswer::of(...), $requested->photos),
                'userErrors' => [],
            ],
            $requested instanceof TooManyPhotos, $requested instanceof NoSuchPhoto => self::refused($requested),
            $requested instanceof BrokenPipe => throw new RuntimeException(
                'The clips could not be asked for',
                0,
                $requested->exception,
            ),
        };
    }

    /**
     * @param array<string, mixed> $args
     * @return list<string>
     */
    private static function photoIds(array $args): array
    {
        $input = is_array($args['input'] ?? null) ? $args['input'] : [];
        $ids = is_array($input['photoIds'] ?? null) ? $input['photoIds'] : [];

        return array_values(array_filter($ids, is_string(...)));
    }

    private static function tooMany(TooManyPhotos $error): string
    {
        return "These are $error->photos photos; at most $error->most can be asked for at once.";
    }

    /** @return array<string, mixed> the payload when nothing was asked for */
    private static function refused(TooManyPhotos|NoSuchPhoto $error): array
    {
        [$code, $message] = $error instanceof TooManyPhotos
            ? ['TOO_MANY_PHOTOS', self::tooMany($error)]
            : ['NO_SUCH_PHOTO', "There is no photo $error->id."];

        return ['photos' => [], 'userErrors' => [[
            'path' => ['input', 'photoIds'],
            'code' => $code,
            'message' => $message,
        ]]];
    }

    /**
     * @param array<string, mixed> $args
     * @return int<1, 100>
     */
    private static function first(array $args): int
    {
        return max(1, min(100, Connection::first(is_int($args['first'] ?? null) ? $args['first'] : null)));
    }
}
