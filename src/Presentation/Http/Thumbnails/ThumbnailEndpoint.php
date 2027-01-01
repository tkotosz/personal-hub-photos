<?php

declare(strict_types=1);

namespace App\Presentation\Http\Thumbnails;

use App\Domain\Thumbnails;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Turnout\Http\Respond;
use Turnout\Http\Routing\Matched;
use Turnout\Http\Routing\Route;
use Turnout\Pipeline\BrokenPipe;
use Turnout\Pipeline\NotAccepted;
use Turnout\Pipeline\Pipeline;

/**
 * GET /thumbnails/{id}.webp: a thumbnail (`Photo.thumbnailPath`). It is reached from outside: the proxy asks the
 * platform's login-check first, so there is no login code here. The id is made from the picture, so what is behind an
 * address never changes, and browsers keep it for a year.
 */
final readonly class ThumbnailEndpoint
{
    private const string PATH = '/thumbnails/';
    private const string ENDING = '.webp';

    public function __construct(private Thumbnails $thumbnails, private Respond $respond)
    {
    }

    /** The address of a thumbnail, as this endpoint answers it. */
    public static function pathOf(string $id): string
    {
        return self::PATH . $id . self::ENDING;
    }

    /** @return Pipeline<ServerRequestInterface, ResponseInterface, NotAccepted|BrokenPipe> */
    public function __invoke(): Pipeline
    {
        return Pipeline::for(ServerRequestInterface::class, 'Thumbnail endpoint')
            ->pipe(Route::get('/thumbnails/{file}'))
            ->pipe(fn (Matched $matched): ResponseInterface => $this->answer($matched->params['file']));
    }

    private function answer(string $file): ResponseInterface
    {
        $webp = str_ends_with($file, self::ENDING)
            ? $this->thumbnails->get(substr($file, 0, -strlen(self::ENDING)))
            : null;

        return $webp === null
            ? $this->respond->text(404, 'Not found')
            : $this->respond->text(200, $webp)
                ->withHeader('content-type', 'image/webp')
                ->withHeader('cache-control', 'private, max-age=31536000, immutable')
                ->withHeader('x-content-type-options', 'nosniff');
    }
}
