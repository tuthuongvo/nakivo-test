<?php

declare(strict_types=1);

use App\App;
use App\ArticleController;
use App\ArticleRepository;
use App\ArticleValidator;
use App\HttpServer;
use App\StaticFiles;

require __DIR__ . '/src/autoload.php';

if (PHP_SAPI !== 'cli') {
    exit('Start this file from the command line: php server.php');
}

$address = $argv[1] ?? '127.0.0.1:8000';

// Everything is created once, before the server loop starts. The repository
// (and the array inside it) therefore stays in memory between requests.
$controller = new ArticleController(new ArticleRepository(), new ArticleValidator());

$app = new App($controller, new StaticFiles(__DIR__ . '/public'));

(new HttpServer($app))->listen($address);
