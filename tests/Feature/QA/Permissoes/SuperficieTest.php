<?php

use Illuminate\Support\Facades\Route;
use Livewire\Livewire;
use Livewire\Mechanisms\HandleRequests\EndpointResolver;
use Symfony\Component\Process\Process;

it('public/index.php recusa APP_RUNNING_IN_CONSOLE no ambiente do servidor web antes de subir o Laravel (F301)', function () {
    $processo = new Process([PHP_BINARY, 'public/index.php'], base_path(), ['APP_RUNNING_IN_CONSOLE' => 'true']);
    $processo->run();

    expect($processo->getOutput())->toBe('Configuração inválida do servidor.');
});

it('disco local não registra as rotas GET e PUT /storage/{path} (F102)', function () {
    expect(Route::has('storage.local'))->toBeFalse()
        ->and(Route::has('storage.local.upload'))->toBeFalse();

    $this->get('/storage/arquivo.txt')->assertNotFound();
    $this->put('/storage/arquivo.txt')->assertNotFound();
});

it('rotas de módulo JS/CSS do Livewire respondem 404 sem procurar componente pela URL (F103)', function () {
    $procurados = [];
    Livewire::resolveMissingComponent(function (string $nome) use (&$procurados) {
        $procurados[] = $nome;

        return null;
    });

    foreach ([
        EndpointResolver::componentJsPath(),
        EndpointResolver::componentCssPath(),
        EndpointResolver::componentGlobalCssPath(),
    ] as $uri) {
        $this->get(str_replace('{component}', 'componente-inexistente', $uri))->assertNotFound();
    }

    expect($procurados)->toBe([]);
});

it('rota pública de health check /up está desabilitada (F104)', function () {
    $this->get('/up')->assertNotFound();
});
