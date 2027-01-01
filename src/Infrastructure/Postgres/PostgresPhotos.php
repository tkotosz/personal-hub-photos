<?php

declare(strict_types=1);

namespace App\Infrastructure\Postgres;

use App\Application\CountPhotos\ReadModel\CountedPhotos;
use App\Application\CountPhotos\ReadModel\MonthCount;
use App\Application\ListPhotos\ReadModel\ListedPhotos;
use App\Application\ListPhotos\ReadModel\PhotoFilter;
use App\Application\ListPhotos\ReadModel\PhotoPage;
use App\Domain\GoogleMetadata;
use App\Domain\NotAPhoto;
use App\Domain\Photo;
use App\Domain\PhotoKind;
use App\Domain\PhotoLink;
use App\Domain\Photos;
use App\Domain\Picture;
use App\Domain\Position;
use App\Infrastructure\Uuid7;
use DateTimeImmutable;
use RuntimeException;

/** The photos in the service's PostgreSQL database (`migrations/001-photos.sql`, `004-same-photos.sql`). */
final readonly class PostgresPhotos implements Photos, ListedPhotos, CountedPhotos
{
    private const string COLUMNS = 'p.id, p.link, p.file_name, p.kind, p.taken_at, p.latitude, p.longitude, '
        . 'p.description, p.people, p.width, p.height, p.duration_seconds, p.camera, p.thumbnail';

    /** a degree of latitude, a little less than the shortest one: the box is never too small */
    private const float METERS_A_DEGREE = 110000.0;

    public function __construct(private Store $store)
    {
    }

    public function keep(GoogleMetadata $metadata, string $importId, DateTimeImmutable $at): string
    {
        // under another of its links: what Google says of it under its own link stays
        $known = $this->store->row(
            'UPDATE photos SET last_import_id = ?, updated_at = ? '
            . 'WHERE id = (SELECT photo_id FROM photo_links WHERE link = ?) RETURNING id',
            [$importId, Store::time($at), $metadata->link->asString()],
        );
        if ($known !== null) {
            return new Row($known)->id('id');
        }
        $row = $this->store->row(
            'INSERT INTO photos (id, link, file_name, kind, taken_at, added_at, latitude, longitude, description, '
            . 'people, metadata, first_import_id, last_import_id, created_at, updated_at) '
            . 'VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?) '
            . 'ON CONFLICT (link) DO UPDATE SET file_name = excluded.file_name, taken_at = excluded.taken_at, '
            . 'added_at = excluded.added_at, latitude = excluded.latitude, longitude = excluded.longitude, '
            . 'description = excluded.description, people = excluded.people, metadata = excluded.metadata, '
            . 'last_import_id = excluded.last_import_id, updated_at = excluded.updated_at RETURNING id',
            [
                Uuid7::at($at),
                $metadata->link->asString(),
                $metadata->fileName,
                PhotoKind::ofFile($metadata->fileName)->value,
                Store::time($metadata->takenAt),
                $metadata->addedAt === null ? null : Store::time($metadata->addedAt),
                $metadata->position?->latitude,
                $metadata->position?->longitude,
                $metadata->description,
                Store::json($metadata->people),
                $metadata->json,
                $importId,
                $importId,
                Store::time($at),
                Store::time($at),
            ],
        );

        return new Row($row ?? [])->id('id');
    }

    public function keepPicture(string $id, Picture $picture): void
    {
        $this->store->rows(
            'UPDATE photos SET kind = ?, width = ?, height = ?, duration_seconds = ?, camera = ?, thumbnail = ? '
            . 'WHERE id = ?',
            [
                $picture->kind->value,
                $picture->width,
                $picture->height,
                $picture->durationSeconds,
                $picture->camera,
                $picture->thumbnail,
                $id,
            ],
        );
    }

    public function get(string $id): ?Photo
    {
        $row = Store::isUuid($id)
            ? $this->store->row('SELECT ' . self::COLUMNS . ' FROM photos p WHERE p.id = ?', [$id])
            : null;

        return $row === null ? null : self::photo(new Row($row));
    }

    public function of(array $ids): array
    {
        $photos = [];
        $rows = $this->store->rows(
            'SELECT ' . self::COLUMNS . ' FROM photos p WHERE p.id = ANY (CAST(? AS uuid[]))',
            [Store::uuids($ids)],
        );
        foreach ($rows as $row) {
            $photo = self::photo(new Row($row));
            $photos[$photo->id] = $photo;
        }

        return $photos;
    }

    public function page(PhotoFilter $filter, int $first, ?string $afterId): PhotoPage
    {
        [$where, $parameters] = self::where($filter);
        $isAfter = $afterId !== null && Store::isUuid($afterId);
        $rows = $this->store->rows(
            'SELECT ' . self::COLUMNS . " FROM photos p WHERE $where"
            . ($isAfter ? ' AND (p.taken_at, p.id) < (SELECT a.taken_at, a.id FROM photos a WHERE a.id = ?)' : '')
            . ' ORDER BY p.taken_at DESC, p.id DESC LIMIT ' . ($first + 1),
            $isAfter ? [...$parameters, $afterId] : $parameters,
        );
        $count = $this->store->row("SELECT count(*) AS photos FROM photos p WHERE $where", $parameters);

        return new PhotoPage(
            array_map(
                static fn (array $row): Photo => self::photo(new Row($row)),
                array_slice($rows, 0, $first),
            ),
            count($rows) > $first,
            new Row($count ?? [])->integer('photos'),
        );
    }

    public function byMonth(PhotoFilter $filter): array
    {
        [$where, $parameters] = self::where($filter);

        return array_map(
            static fn (array $row): MonthCount => new MonthCount(
                new Row($row)->text('month'),
                new Row($row)->integer('photos'),
            ),
            $this->store->rows(
                "SELECT to_char(p.taken_at AT TIME ZONE 'UTC', 'YYYY-MM') AS month, count(*) AS photos "
                . "FROM photos p WHERE $where GROUP BY 1 ORDER BY 1 DESC",
                $parameters,
            ),
        );
    }

    /** @return array{string, list<string|int|float|null>} the condition on `photos p`, and its parameters */
    private static function where(PhotoFilter $filter): array
    {
        $conditions = ['TRUE'];
        $parameters = [];
        if ($filter->from !== null) {
            $conditions[] = 'p.taken_at >= ?';
            $parameters[] = Store::time($filter->from);
        }
        if ($filter->to !== null) {
            $conditions[] = 'p.taken_at < ?';
            $parameters[] = Store::time($filter->to);
        }
        if ($filter->kind !== null) {
            $conditions[] = 'p.kind = ?';
            $parameters[] = $filter->kind->value;
        }
        if ($filter->person !== null) {
            $conditions[] = 'EXISTS (SELECT 1 FROM jsonb_array_elements_text(p.people) AS person (name) '
                . 'WHERE person.name ILIKE ?)';
            $parameters[] = self::containing($filter->person);
        }
        if ($filter->text !== null) {
            $conditions[] = "concat_ws(' ', p.file_name, p.description) ILIKE ?";
            $parameters[] = self::containing($filter->text);
        }
        if ($filter->near !== null) {
            [$near, $nearParameters] = self::near($filter->near, $filter->meters);
            $conditions[] = $near;
            $parameters = [...$parameters, ...$nearParameters];
        }

        return [implode(' AND ', $conditions), $parameters];
    }

    /**
     * Within the distance: first the latitudes it can be in (which the index finds), then the distance
     * along the surface, as `Position::metersTo()` counts it.
     *
     * @return array{string, list<float>}
     */
    private static function near(Position $point, float $meters): array
    {
        $degrees = $meters / self::METERS_A_DEGREE;
        $distance = '2 * ' . Position::EARTH_RADIUS . ' * asin(least(1, sqrt('
            . 'power(sin(radians(p.latitude - ?) / 2), 2) + cos(radians(?)) * cos(radians(p.latitude)) '
            . '* power(sin(radians(p.longitude - ?) / 2), 2))))';

        return [
            "p.latitude BETWEEN ? AND ? AND $distance <= ?",
            [
                $point->latitude - $degrees,
                $point->latitude + $degrees,
                $point->latitude,
                $point->latitude,
                $point->longitude,
                $meters,
            ],
        ];
    }

    private static function containing(string $text): string
    {
        return '%' . addcslashes($text, '%_\\') . '%';
    }

    private static function photo(Row $row): Photo
    {
        $link = PhotoLink::from($row->text('link'));
        if ($link instanceof NotAPhoto) {
            throw new RuntimeException('A photo in the database has no address of Google Photos');
        }
        $latitude = $row->maybeNumber('latitude');
        $longitude = $row->maybeNumber('longitude');

        return new Photo(
            $row->id('id'),
            $link,
            $row->text('file_name'),
            $row->time('taken_at'),
            $latitude === null || $longitude === null ? null : Position::from($latitude, $longitude),
            $row->maybeText('description'),
            $row->texts('people'),
            new Picture(
                PhotoKind::from($row->text('kind')),
                $row->maybeInteger('width'),
                $row->maybeInteger('height'),
                $row->maybeNumber('duration_seconds'),
                $row->maybeText('camera'),
                $row->maybeText('thumbnail'),
            ),
        );
    }
}
