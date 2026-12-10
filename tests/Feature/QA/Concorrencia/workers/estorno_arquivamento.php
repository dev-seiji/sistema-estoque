<?php

/*
 * Processo filho do EstornoArquivamentoTest: uma conexão própria com o banco.
 * Uso: php estorno_arquivamento.php <estorno|arquivamento> <pausar 0|1> <ownerId> <movementId> <adminId> <pastaSinais>
 * Com pausar=1, para no ponto crítico (dentro da transação), grava "pausado-<papel>" e espera "pode-commitar".
 * Saída: uma linha JSON no stdout.
 */

use App\Actions\Custody\ReverseFirearmMovementAction;
use App\Models\FirearmMovement;
use App\Models\Owner;
use App\Models\User;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\DB;

[, $papel, $pausar, $ownerId, $movementId, $adminId, $pasta] = $argv;

require __DIR__.'/../../../../../vendor/autoload.php';
$app = require __DIR__.'/../../../../../bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

$pausa = function () use ($papel, $pasta): void {
    file_put_contents("$pasta/pausado-$papel", '1');
    $limite = microtime(true) + 25; // nunca trava para sempre: o teste falha pelas asserções
    while (! file_exists("$pasta/pode-commitar") && microtime(true) < $limite) {
        usleep(20_000);
    }
};

try {
    if ($papel === 'estorno') {
        if ($pausar === '1') {
            $jaPausou = false;
            // Primeira leitura do dono = a leitura com FOR SHARE dentro do estorno.
            Owner::retrieved(function () use (&$jaPausou, $pausa) {
                if (! $jaPausou) {
                    $jaPausou = true;
                    $pausa();
                }
            });
        }
        app(ReverseFirearmMovementAction::class)->execute(
            FirearmMovement::findOrFail((int) $movementId), 'Estorno no teste de concorrência', User::findOrFail((int) $adminId),
        );
    } elseif ($papel === 'arquivamento') {
        if ($pausar === '1') {
            Owner::deleted(fn () => $pausa()); // depois do soft delete, antes do commit
        }
        $dono = Owner::findOrFail((int) $ownerId);
        // Mesma sequência do ArchiveActions::run (DeleteAction).
        DB::transaction(function () use ($dono, $adminId) {
            $dono->newQuery()->whereKey($dono->getKey())->update(['updated_by' => (int) $adminId]);

            return $dono->delete();
        });
    } else {
        throw new InvalidArgumentException("Papel desconhecido: $papel");
    }
    echo json_encode(['ok' => true, 'papel' => $papel]).PHP_EOL;
} catch (Throwable $e) {
    echo json_encode(['ok' => false, 'papel' => $papel, 'classe' => $e::class, 'mensagem' => $e->getMessage()]).PHP_EOL;
}
