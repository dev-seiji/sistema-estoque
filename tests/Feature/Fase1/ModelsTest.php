<?php

use App\Models\Firearm;
use App\Models\Owner;
use App\Models\ServiceOrder;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;

uses(RefreshDatabase::class);

describe('acesso ao painel', function () {
    it('libera só usuário ativo, não arquivado e com papel', function () {
        $this->seed(RolesAndPermissionsSeeder::class);
        $painel = Filament::getPanel('admin');
        $ativo = User::factory()->create()->assignRole('viewer');
        $semPapel = User::factory()->create(); // D22: ativo sem papel não entra
        $inativo = User::factory()->create(['is_active' => false]);
        $arquivado = User::factory()->create();
        $arquivado->delete();

        expect($ativo->canAccessPanel($painel))->toBeTrue()
            ->and($inativo->canAccessPanel($painel))->toBeFalse()
            ->and($arquivado->canAccessPanel($painel))->toBeFalse()
            ->and($semPapel->canAccessPanel($painel))->toBeFalse();
    });
});

describe('activity_log sem dados protegidos (docs/lgpd.md)', function () {
    it('não grava valores da lista única nem textos livres, e marca o texto livre como alterado', function () {
        $usuario = User::factory()->create(['password' => 'senha-inicial-12']);
        $dono = Owner::create(['document_type' => 'cpf', 'document' => '52998224725', 'name' => 'Fulano de Teste',
            'phone' => '11999990000', 'email' => 'fulano@example.test', 'address_street' => 'Rua Secreta',
            'address_number' => '42', 'address_city' => 'Cidade Oculta', 'zip_code' => '01001000', 'notes' => 'nota-sigilosa-1']);
        $arma = Firearm::create(['owner_id' => $dono->id, 'type' => 'pistola', 'brand' => 'MARCA', 'model' => 'M1',
            'caliber' => '9MM', 'serial_number' => 'SERIE999', 'registry_system' => 'sinarm', 'registry_number' => 'REG777']);
        $os = ServiceOrder::create(['code' => 'OS-2026-000001', 'firearm_id' => $arma->id, 'owner_id' => $dono->id,
            'owner_snapshot' => ['document' => '52998224725'], 'firearm_snapshot' => ['serial_number' => 'SERIE999'],
            'craf_number' => 'CRAF555', 'transit_doc_type' => 'porte', 'transit_doc_number' => 'PORTE333',
            'transit_doc_issuer' => 'PF', 'transit_doc_archived' => true, 'service_requested' => 'pedido-sigiloso',
            'received_at' => now(), 'created_by' => $usuario->id]);

        $dono->update(['notes' => 'nota-sigilosa-2', 'address_street' => 'Rua Nova Secreta']);
        $arma->update(['serial_number' => 'SERIE000']);
        $os->update(['reference_notes' => 'referencia-sigilosa']);
        $usuario->update(['password' => 'senha-trocada-12']);

        $log = DB::table('activity_log')->get(['attribute_changes', 'properties'])->toJson();

        foreach (['52998224725', '11999990000', 'fulano@example.test', 'Rua Secreta', 'Rua Nova Secreta', 'Cidade Oculta',
            '01001000', 'nota-sigilosa', 'SERIE999', 'SERIE000', 'REG777', 'CRAF555', 'PORTE333', 'pedido-sigiloso',
            'referencia-sigilosa', 'senha-', $usuario->fresh()->password] as $valor) {
            expect($log)->not->toContain($valor);
        }

        $ultimoDoDono = DB::table('activity_log')->where('subject_type', Owner::class)->where('event', 'updated')->latest('id')->value('properties');
        expect(json_decode($ultimoDoDono, true))->toBe(['free_text_changed' => ['notes']]);
    });

    it('registra a troca de senha e a edição da série, mesmo sem valores', function () {
        $usuario = User::factory()->create();
        $dono = Owner::create(['document_type' => 'cpf', 'document' => '52998224725', 'name' => 'Fulano de Teste']);
        $arma = Firearm::create(['owner_id' => $dono->id, 'type' => 'pistola', 'brand' => 'MARCA', 'model' => 'M1',
            'caliber' => '9MM', 'serial_number' => 'SERIE999', 'registry_system' => 'sinarm', 'registry_number' => 'REG777']);

        $usuario->update(['password' => 'outra-senha-1234']);
        $arma->update(['serial_number' => 'SERIE000']);

        expect(DB::table('activity_log')->where('subject_type', User::class)->where('event', 'updated')->exists())->toBeTrue()
            ->and(DB::table('activity_log')->where('subject_type', Firearm::class)->where('event', 'updated')->exists())->toBeTrue();
    });
});
