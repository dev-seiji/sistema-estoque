<?php

// Processo filho do EntradaConcorrenteTest: uma entrada de arma nova numa conexão própria ao PostgreSQL.
// Uso: php entrada.php <ownerId> <actorId> <serie> <eu> <outro> <pastaDeSinais>
// O banco vem das variáveis de ambiente passadas pelo teste (nunca pela linha de comando).

use App\Actions\Custody\RegisterFirearmEntryAction;
use App\DTOs\RegisterFirearmEntryData;
use App\Enums\FirearmType;
use App\Enums\RegistrySystem;
use App\Enums\TransitDocType;
use App\Models\Firearm;
use App\Models\User;
use Carbon\CarbonImmutable;

[, $ownerId, $actorId, $serie, $eu, $outro, $sinais] = $argv;

$base = dirname(__DIR__, 5);
require $base.'/vendor/autoload.php';
$app = require $base.'/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

$criados = 0;

// Pior entrelaçamento: as duas transações inserem a arma (FOR KEY SHARE no dono pela FK)
// antes de qualquer uma pedir o lock do dono.
Firearm::created(function () use (&$criados, $eu, $outro, $sinais) {
    $criados++;
    touch("$sinais/$eu-criou");
    $limite = microtime(true) + 15;
    while (! file_exists("$sinais/$outro-criou")) {
        if (microtime(true) > $limite) {
            throw new RuntimeException("Timeout esperando o processo $outro criar a arma.");
        }
        usleep(10_000);
    }
});

try {
    $os = app(RegisterFirearmEntryAction::class)->execute(new RegisterFirearmEntryData(
        ownerId: (int) $ownerId, type: FirearmType::Pistola, brand: 'TAURUS', model: 'G2C',
        caliber: '9MM', serialNumber: $serie, registrySystem: RegistrySystem::Sinarm,
        registryNumber: 'REG55667788', crafNumber: 'CRAF778899', crafValidUntil: CarbonImmutable::parse('2030-01-01'),
        transitDocType: TransitDocType::GuiaPf, transitDocNumber: 'GUIA44332211', transitDocIssuer: 'PF',
        transitDocValidUntil: CarbonImmutable::parse('2027-01-01'), transitDocArchived: true,
        serviceRequested: 'Limpeza geral',
    ), User::findOrFail((int) $actorId));

    echo json_encode(['ok' => true, 'criados' => $criados, 'os' => $os->code]), PHP_EOL;
} catch (Throwable $e) {
    echo json_encode([
        'ok' => false, 'criados' => $criados, 'classe' => $e::class,
        'codigo' => $e->getCode(), 'mensagem' => $e->getMessage(),
    ]), PHP_EOL;
}
