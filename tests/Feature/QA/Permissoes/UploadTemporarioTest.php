<?php

// F1 (CWE-770): nenhuma tela tem campo de arquivo, mas o endpoint de upload do Livewire aceitava 12 MB de qualquer logado.

use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\URL;
use Livewire\Features\SupportFileUploads\FileUploadConfiguration;

require_once __DIR__.'/../../Fase3/OrdensDeServico/helpers.php';

uses(RefreshDatabase::class);

it('recusa o upload temporário do Livewire e não grava nada', function (string $papel) {
    $this->seed(RolesAndPermissionsSeeder::class);
    $this->actingAs(osUsuario($papel));
    $disco = FileUploadConfiguration::storage(); // o disco que o Livewire usa de fato (nos testes, tmp-for-tests)
    $antes = $disco->allFiles('livewire-tmp');

    $url = URL::temporarySignedRoute('livewire.upload-file', now()->addMinutes(5), [], false);
    $this->postJson($url, ['files' => [UploadedFile::fake()->create('x.pdf', 10)]])->assertStatus(422);

    expect($disco->allFiles('livewire-tmp'))->toBe($antes);
})->with(['viewer', 'admin']);
