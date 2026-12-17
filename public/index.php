<?php

use Illuminate\Foundation\Application;
use Illuminate\Http\Request;
use Illuminate\Support\Env;

define('LARAVEL_START', microtime(true));

// Determine if the application is in maintenance mode...
if (file_exists($maintenance = __DIR__.'/../storage/framework/maintenance.php')) {
    require $maintenance;
}

// Register the Composer autoloader...
require __DIR__.'/../vendor/autoload.php';

// O servidor web nunca é console: com APP_RUNNING_IN_CONSOLE, o query string escolhe o ambiente (?x+--env=testing).
if (Env::get('APP_RUNNING_IN_CONSOLE')) {
    error_log('APP_RUNNING_IN_CONSOLE não pode estar definido no ambiente do servidor web (Apache SetEnv/PassEnv ou variável do Windows).');
    http_response_code(500);
    exit('Configuração inválida do servidor.');
}

// Bootstrap Laravel and handle the request...
/** @var Application $app */
$app = require_once __DIR__.'/../bootstrap/app.php';

$app->handleRequest(Request::capture());
