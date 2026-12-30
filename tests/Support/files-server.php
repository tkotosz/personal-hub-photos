<?php

declare(strict_types=1);

use App\Tests\Support\FakeFilesService;

require __DIR__ . '/../../vendor/autoload.php';

// what PHP's own web server runs for each request (`FilesServer`)
FakeFilesService::answer();
