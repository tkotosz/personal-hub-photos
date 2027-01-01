<?php

declare(strict_types=1);

use App\Tests\Application\ContinueImportContext;
use App\Tests\Application\CountPhotosContext;
use App\Tests\Application\ListImportsContext;
use App\Tests\Application\ListPhotosContext;
use App\Tests\Application\MakeClipContext;
use App\Tests\Application\MakeLargePictureContext;
use App\Tests\Application\PhotosContext;
use App\Tests\Application\RequestClipsContext;
use App\Tests\Application\RequestLargePicturesContext;
use App\Tests\Application\RestoreThumbnailsContext;
use App\Tests\Application\ShowPhotoContext;
use App\Tests\Application\ShowPhotosContext;
use App\Tests\Application\StartImportContext;
use App\Tests\Application\TakeoutsContext;
use App\Tests\TestContainer;
use Behat\Config\Config;
use Behat\Config\Profile;
use Behat\Config\Suite;

// The application tests: the scenarios of features/ (one feature per use case), in the business's
// words, run through the use cases on the application's own container with the in-memory adapters
// (TestContainer, made anew for each scenario). Behat gives each context, and each step, the
// services they name by type (`autowire`). Every context is listed here: the shared ones first,
// then one per use case. The ways in are tested with PHPUnit (tests/Ports/).
return new Config()->withProfile(
    new Profile('default')->withSuite(
        new Suite('application', [
            'services' => TestContainer::class . '::create',
            'autowire' => true,
        ])->withContexts(
            TakeoutsContext::class,
            PhotosContext::class,
            StartImportContext::class,
            ContinueImportContext::class,
            ListPhotosContext::class,
            ShowPhotoContext::class,
            ShowPhotosContext::class,
            CountPhotosContext::class,
            ListImportsContext::class,
            RestoreThumbnailsContext::class,
            RequestLargePicturesContext::class,
            MakeLargePictureContext::class,
            RequestClipsContext::class,
            MakeClipContext::class,
        ),
    ),
);
