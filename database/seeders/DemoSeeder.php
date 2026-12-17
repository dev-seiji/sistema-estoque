<?php

namespace Database\Seeders;

use App\Actions\Custody\ReconcileFirearmsAction;
use App\Actions\Custody\RegisterFirearmEntryAction;
use App\Actions\Custody\RegisterFirearmExitAction;
use App\Actions\Custody\ReverseFirearmMovementAction;
use App\DTOs\RegisterFirearmEntryData;
use App\DTOs\RegisterFirearmExitData;
use App\Enums\FirearmType;
use App\Enums\MovementDirection;
use App\Enums\OwnerDocumentType;
use App\Enums\RegistrySystem;
use App\Enums\TransitDocType;
use App\Enums\UserRole;
use App\Models\Firearm;
use App\Models\FirearmMovement;
use App\Models\FirearmReconciliation;
use App\Models\Owner;
use App\Models\ServiceOrder;
use App\Models\User;
use Carbon\Carbon;
use Carbon\CarbonImmutable;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Str;
use RuntimeException;

/**
 * Popula dados fictícios para demonstração local (nunca chamado pelo DatabaseSeeder).
 * Bloqueado em produção e em bancos que já tenham registros.
 */
class DemoSeeder extends Seeder
{
    public function run(): void
    {
        if (app()->isProduction()) {
            throw new RuntimeException('O DemoSeeder não pode rodar em produção.');
        }

        $this->ensureDatabaseIsEmpty();

        $password = $this->resolvePassword();

        $this->call(RolesAndPermissionsSeeder::class);

        $today = CarbonImmutable::today(config('app.timezone'));
        $previousUser = Auth::guard()->hasUser() ? Auth::guard()->user() : null;

        $entryAction = app(RegisterFirearmEntryAction::class);
        $exitAction = app(RegisterFirearmExitAction::class);
        $reverseAction = app(ReverseFirearmMovementAction::class);

        try {
            $this->travelTo($today->subDays(54)->setTime(9, 30));

            Auth::guard()->forgetUser();
            $admin = $this->createUser('Marina Silva', 'admin@oficina-exemplo.test', $password, UserRole::Admin);

            Auth::guard()->setUser($admin);
            $operator = $this->createUser('Carlos Mendes', 'operador@oficina-exemplo.test', $password, UserRole::Operator, $admin);
            $viewer = $this->createUser('Fernanda Costa', 'consulta@oficina-exemplo.test', $password, UserRole::Viewer, $admin);

            $owners = $this->createOwners($admin, $operator);

            // OS #1 — Janela anterior (-54d -> -48d), entregue e lançada no DPA-BASE.
            $os1 = $this->registerEntry($entryAction, $operator, $today->subDays(54)->setTime(10, 0), new RegisterFirearmEntryData(
                ownerId: $owners['eduardo']->id,
                type: FirearmType::Pistola,
                brand: 'TAURUS',
                model: 'G3 Tactical',
                caliber: '9x19mm',
                serialNumber: 'TGE48210',
                registrySystem: RegistrySystem::Sinarm,
                registryNumber: 'SIN-2023-41820',
                crafNumber: 'CRAF-SP-41820',
                crafValidUntil: $today->addYears(3),
                transitDocType: TransitDocType::GuiaPf,
                transitDocNumber: 'GT-PF-88410',
                transitDocIssuer: 'Polícia Federal — SR/SP',
                transitDocValidUntil: $today->addDays(10),
                transitDocArchived: true,
                serviceRequested: 'Limpeza técnica completa, inspeção do conjunto de percussão e regulagem de mira.',
            ));
            $this->markDpaBase($os1, 'in', $operator, $today->subDays(54)->setTime(11, 15), 412);

            $os1 = $this->registerExit($exitAction, $os1, $operator, $today->subDays(48)->setTime(16, 20), new RegisterFirearmExitData(
                servicePerformed: 'Desmontagem completa, limpeza ultrassônica, lubrificação e aferição de mira.',
                deliveredToName: $owners['eduardo']->name,
                deliveredToDocument: $owners['eduardo']->document,
                deliveredToIdDoc: 'RG 00.000.001-0 SSP/SP',
                returnTransitDocNumber: 'GT-PF-88940',
                returnTransitDocValidUntil: $today->subDays(30),
            ));
            $this->markDpaBase($os1, 'out', $operator, $today->subDays(48)->setTime(17, 10), 438);

            // OS #2 — Janela anterior (-46d -> -40d), entregue e lançada no DPA-BASE.
            $os2 = $this->registerEntry($entryAction, $operator, $today->subDays(46)->setTime(10, 15), new RegisterFirearmEntryData(
                ownerId: $owners['patricia']->id,
                type: FirearmType::Revolver,
                brand: 'TAURUS',
                model: 'RT 856',
                caliber: '.38 SPL',
                serialNumber: 'TRV91504',
                registrySystem: RegistrySystem::Sinarm,
                registryNumber: 'SIN-2022-77412',
                crafNumber: 'CRAF-SP-77412',
                crafValidUntil: $today->addYears(2),
                transitDocType: TransitDocType::Porte,
                transitDocNumber: 'PF-PORTE-19204',
                transitDocIssuer: 'Polícia Federal — SR/SP',
                transitDocValidUntil: $today->addMonths(18),
                transitDocArchived: true,
                serviceRequested: 'Revisão do sincronismo do tambor e substituição da mola real.',
            ));
            $this->markDpaBase($os2, 'in', $operator, $today->subDays(46)->setTime(14, 0), 451);

            $os2 = $this->registerExit($exitAction, $os2, $admin, $today->subDays(40)->setTime(15, 10), new RegisterFirearmExitData(
                servicePerformed: 'Ajuste de sincronismo do tambor, troca da mola real e teste funcional em bancada.',
                deliveredToName: $owners['patricia']->name,
                deliveredToDocument: $owners['patricia']->document,
                deliveredToIdDoc: 'RG 00.000.002-0 SSP/SP',
                returnTransitDocNumber: null,
                returnTransitDocValidUntil: null,
            ));
            $this->markDpaBase($os2, 'out', $admin, $today->subDays(40)->setTime(16, 30), 479);

            // OS #3 — Janela anterior (-39d -> -33d), proprietário PJ com retirada pelo responsável CPF.
            $os3 = $this->registerEntry($entryAction, $admin, $today->subDays(39)->setTime(11, 0), new RegisterFirearmEntryData(
                ownerId: $owners['clube']->id,
                type: FirearmType::Pistola,
                brand: 'GLOCK',
                model: 'G17 Gen5',
                caliber: '9x19mm',
                serialNumber: 'GLK73194',
                registrySystem: RegistrySystem::Sigma,
                registryNumber: 'SIG-2024-10394',
                crafNumber: 'CRAF-EB-10394',
                crafValidUntil: $today->addYears(4),
                transitDocType: TransitDocType::GuiaEb,
                transitDocNumber: 'GT-EB-30291',
                transitDocIssuer: 'Exército Brasileiro — 2ª RM',
                transitDocValidUntil: $today->addMonths(6),
                transitDocArchived: true,
                serviceRequested: 'Revisão preventiva de acervo de instrução e troca da mola recuperadora.',
            ));
            $this->markDpaBase($os3, 'in', $admin, $today->subDays(39)->setTime(13, 20), 486);

            // OS #4 — Entrada na janela anterior (-34d) e entrega na janela atual (-26d).
            $os4 = $this->registerEntry($entryAction, $operator, $today->subDays(34)->setTime(9, 45), new RegisterFirearmEntryData(
                ownerId: $owners['ricardo']->id,
                type: FirearmType::Carabina,
                brand: 'CBC',
                model: '7022 Tactical',
                caliber: '.22 LR',
                serialNumber: 'CBC55281',
                registrySystem: RegistrySystem::Sigma,
                registryNumber: 'SIG-2023-88510',
                crafNumber: 'CRAF-EB-88510',
                crafValidUntil: $today->addYears(3),
                transitDocType: TransitDocType::GuiaEb,
                transitDocNumber: 'GT-EB-31045',
                transitDocIssuer: 'Exército Brasileiro — 2ª RM',
                transitDocValidUntil: $today->addMonths(5),
                transitDocArchived: true,
                serviceRequested: 'Instalação de trilho óptico e limpeza do bloco do ferrolho.',
            ));
            $this->markDpaBase($os4, 'in', $operator, $today->subDays(34)->setTime(11, 30), 509);

            // Entrega da OS #3 (PJ — responsável Sérgio Augusto Ferreira).
            $os3 = $this->registerExit($exitAction, $os3, $operator, $today->subDays(33)->setTime(14, 40), new RegisterFirearmExitData(
                servicePerformed: 'Troca da mola recuperadora, limpeza do percussor e conferência de ciclagem.',
                deliveredToName: $owners['clube']->responsible_name,
                deliveredToDocument: $owners['clube']->responsible_cpf,
                deliveredToIdDoc: 'RG 00.000.003-0 SSP/SP',
                returnTransitDocNumber: 'GT-EB-31102',
                returnTransitDocValidUntil: $today->addMonths(4),
            ));
            $this->markDpaBase($os3, 'out', $operator, $today->subDays(33)->setTime(16, 5), 514);

            // Entrega da OS #4 (já dentro dos últimos 29 dias).
            $os4 = $this->registerExit($exitAction, $os4, $operator, $today->subDays(26)->setTime(15, 30), new RegisterFirearmExitData(
                servicePerformed: 'Instalação e alinhamento de trilho Picatinny, limpeza geral e lubrificação.',
                deliveredToName: $owners['ricardo']->name,
                deliveredToDocument: $owners['ricardo']->document,
                deliveredToIdDoc: 'CNH 00000000001 DETRAN/SP',
                returnTransitDocNumber: 'GT-EB-31520',
                returnTransitDocValidUntil: $today->addMonths(5),
            ));
            $this->markDpaBase($os4, 'out', $operator, $today->subDays(26)->setTime(16, 45), 547);

            // OS #5 — Janela atual (-23d -> -17d), entregue.
            $os5 = $this->registerEntry($entryAction, $operator, $today->subDays(23)->setTime(10, 20), new RegisterFirearmEntryData(
                ownerId: $owners['juliana']->id,
                type: FirearmType::Pistola,
                brand: 'IMBEL',
                model: 'MD2 LX',
                caliber: '.380 ACP',
                serialNumber: 'IMB30947',
                registrySystem: RegistrySystem::Sinarm,
                registryNumber: 'SIN-2021-65209',
                crafNumber: 'CRAF-SP-65209',
                crafValidUntil: $today->addYears(2),
                transitDocType: TransitDocType::GuiaPf,
                transitDocNumber: 'GT-PF-90112',
                transitDocIssuer: 'Polícia Federal — SR/SP',
                transitDocValidUntil: $today->addDays(40),
                transitDocArchived: true,
                serviceRequested: 'Polimento da rampa de alimentação e ajuste do extrator.',
            ));
            $this->markDpaBase($os5, 'in', $operator, $today->subDays(23)->setTime(11, 50), 562);

            // OS #6 — Janela atual (-19d -> -12d), entregue.
            $os6 = $this->registerEntry($entryAction, $admin, $today->subDays(19)->setTime(9, 10), new RegisterFirearmEntryData(
                ownerId: $owners['andre']->id,
                type: FirearmType::Espingarda,
                brand: 'BOITO',
                model: 'Miura II',
                caliber: '12 GA',
                serialNumber: 'BTO64128',
                registrySystem: RegistrySystem::Sigma,
                registryNumber: 'SIG-2022-39104',
                crafNumber: 'CRAF-EB-39104',
                crafValidUntil: $today->addYears(3),
                transitDocType: TransitDocType::GuiaEb,
                transitDocNumber: 'GT-EB-32018',
                transitDocIssuer: 'Exército Brasileiro — 2ª RM',
                transitDocValidUntil: $today->addMonths(7),
                transitDocArchived: true,
                serviceRequested: 'Revisão do conjunto de báscula e substituição dos percussores.',
            ));
            $this->markDpaBase($os6, 'in', $admin, $today->subDays(19)->setTime(10, 30), 585);

            // Entrega da OS #5.
            $os5 = $this->registerExit($exitAction, $os5, $operator, $today->subDays(17)->setTime(14, 15), new RegisterFirearmExitData(
                servicePerformed: 'Polimento técnico da rampa de alimentação, revisão do extrator e teste com munição inerte.',
                deliveredToName: $owners['juliana']->name,
                deliveredToDocument: $owners['juliana']->document,
                deliveredToIdDoc: 'RG 00.000.004-0 SSP/SP',
                returnTransitDocNumber: 'GT-PF-90488',
                returnTransitDocValidUntil: $today->addDays(45),
            ));
            $this->markDpaBase($os5, 'out', $operator, $today->subDays(17)->setTime(15, 40), 598);

            // OS #7 — Janela atual (-14d -> -9d), segunda entrega para proprietário PJ.
            $os7 = $this->registerEntry($entryAction, $operator, $today->subDays(14)->setTime(10, 0), new RegisterFirearmEntryData(
                ownerId: $owners['clube']->id,
                type: FirearmType::Carabina,
                brand: 'TAURUS',
                model: 'CTT 40',
                caliber: '.40 S&W',
                serialNumber: 'CTT81205',
                registrySystem: RegistrySystem::Sigma,
                registryNumber: 'SIG-2024-51902',
                crafNumber: 'CRAF-EB-51902',
                crafValidUntil: $today->addYears(4),
                transitDocType: TransitDocType::GuiaEb,
                transitDocNumber: 'GT-EB-32490',
                transitDocIssuer: 'Exército Brasileiro — 2ª RM',
                transitDocValidUntil: $today->addMonths(6),
                transitDocArchived: true,
                serviceRequested: 'Limpeza pesada do conjunto de ferrolho e troca da alavanca de manejo.',
            ));
            $this->markDpaBase($os7, 'in', $operator, $today->subDays(14)->setTime(11, 45), 610);

            // Entrega da OS #6.
            $os6 = $this->registerExit($exitAction, $os6, $operator, $today->subDays(12)->setTime(11, 20), new RegisterFirearmExitData(
                servicePerformed: 'Substituição dos dois percussores, ajuste da trava da báscula e lubrificação.',
                deliveredToName: $owners['andre']->name,
                deliveredToDocument: $owners['andre']->document,
                deliveredToIdDoc: 'RG 00.000.005-0 SSP/SP',
                returnTransitDocNumber: 'GT-EB-32601',
                returnTransitDocValidUntil: $today->addMonths(6),
            ));
            $this->markDpaBase($os6, 'out', $operator, $today->subDays(12)->setTime(13, 0), 621);

            // OS #8 — Segunda passagem da Arma 1 (Taurus G3 Tactical), entregue no dia de pico (-5d), saída DPA-BASE pendente.
            $os8 = $this->registerEntry($entryAction, $operator, $today->subDays(11)->setTime(9, 30), new RegisterFirearmEntryData(
                ownerId: $owners['eduardo']->id,
                type: FirearmType::Pistola,
                brand: 'TAURUS',
                model: 'G3 Tactical',
                caliber: '9x19mm',
                serialNumber: 'TGE48210',
                registrySystem: RegistrySystem::Sinarm,
                registryNumber: 'SIN-2023-41820',
                crafNumber: 'CRAF-SP-41820',
                crafValidUntil: $today->addYears(3),
                transitDocType: TransitDocType::GuiaPf,
                transitDocNumber: 'GT-PF-91204',
                transitDocIssuer: 'Polícia Federal — SR/SP',
                transitDocValidUntil: $today->addDays(35),
                transitDocArchived: true,
                serviceRequested: 'Instalação de conjunto de miras de trítio e ajuste do peso do gatilho.',
            ));
            $this->markDpaBase($os8, 'in', $operator, $today->subDays(11)->setTime(11, 0), 631);

            // OS #9 — Entrada (-10d) -> Saída com DPA-BASE (-6d) -> Estorno da saída (-6d): reaberta, 3 linhas no Livro e correção pendente.
            $os9 = $this->registerEntry($entryAction, $operator, $today->subDays(10)->setTime(14, 0), new RegisterFirearmEntryData(
                ownerId: $owners['eduardo']->id,
                type: FirearmType::Revolver,
                brand: 'SMITH & WESSON',
                model: 'Model 686',
                caliber: '.357 Mag',
                serialNumber: 'SWM44073',
                registrySystem: RegistrySystem::Sigma,
                registryNumber: 'SIG-2020-29418',
                crafNumber: 'CRAF-EB-29418',
                crafValidUntil: $today->addYears(2),
                transitDocType: TransitDocType::GuiaEb,
                transitDocNumber: 'GT-EB-32711',
                transitDocIssuer: 'Exército Brasileiro — 2ª RM',
                transitDocValidUntil: $today->addMonths(5),
                transitDocArchived: true,
                serviceRequested: 'Ajuste de folga axial do tambor e revisão do mecanismo de ação dupla.',
            ));
            $this->markDpaBase($os9, 'in', $operator, $today->subDays(10)->setTime(15, 30), 637);

            // Entrega da OS #7 (PJ — responsável Sérgio Augusto Ferreira).
            $os7 = $this->registerExit($exitAction, $os7, $admin, $today->subDays(9)->setTime(16, 0), new RegisterFirearmExitData(
                servicePerformed: 'Limpeza completa, troca da alavanca de manejo e inspeção do extrator.',
                deliveredToName: $owners['clube']->responsible_name,
                deliveredToDocument: $owners['clube']->responsible_cpf,
                deliveredToIdDoc: 'RG 00.000.003-0 SSP/SP',
                returnTransitDocNumber: 'GT-EB-32880',
                returnTransitDocValidUntil: $today->addMonths(6),
            ));
            $this->markDpaBase($os7, 'out', $admin, $today->subDays(9)->setTime(17, 15), 642);

            // OS #10 — Entrada (-7d) seguida de estorno da entrada (status = reversed, 2 linhas no Livro).
            $os10 = $this->registerEntry($entryAction, $operator, $today->subDays(7)->setTime(11, 0), new RegisterFirearmEntryData(
                ownerId: $owners['patricia']->id,
                type: FirearmType::Pistola,
                brand: 'SIG SAUER',
                model: 'P320 Compact',
                caliber: '9x19mm',
                serialNumber: 'SSP61982',
                registrySystem: RegistrySystem::Sinarm,
                registryNumber: 'SIN-2024-60814',
                crafNumber: 'CRAF-SP-60810',
                crafValidUntil: $today->addYears(3),
                transitDocType: TransitDocType::Porte,
                transitDocNumber: 'PF-PORTE-19204',
                transitDocIssuer: 'Polícia Federal — SR/SP',
                transitDocValidUntil: $today->addMonths(18),
                transitDocArchived: true,
                serviceRequested: 'Revisão geral e troca das molas de gatilho.',
            ));

            $this->reverseMovement(
                $reverseAction,
                $os10->movements()->sole(),
                'Número do CRAF divergente do documento físico apresentado; entrada estornada para novo registro correto.',
                $admin,
                $today->subDays(7)->setTime(11, 35),
            );

            // Saída e posterior estorno da saída da OS #9 (-6d).
            $os9 = $this->registerExit($exitAction, $os9, $operator, $today->subDays(6)->setTime(16, 10), new RegisterFirearmExitData(
                servicePerformed: 'Calibragem do eixo central, ajuste de folga do tambor e limpeza geral.',
                deliveredToName: $owners['eduardo']->name,
                deliveredToDocument: $owners['eduardo']->document,
                deliveredToIdDoc: 'RG 00.000.001-0 SSP/SP',
                returnTransitDocNumber: 'GT-EB-33012',
                returnTransitDocValidUntil: $today->addMonths(4),
            ));
            $this->markDpaBase($os9, 'out', $operator, $today->subDays(6)->setTime(16, 50), 659);

            $os9ExitMovement = $os9->movements()
                ->where('direction', MovementDirection::Out)
                ->where('is_reversal', false)
                ->sole();

            $this->reverseMovement(
                $reverseAction,
                $os9ExitMovement,
                'Cliente retornou antes de deixar a oficina ao notar folga residual no tambor; arma mantida para ajuste fino.',
                $admin,
                $today->subDays(6)->setTime(17, 45),
            );

            // Dia de pico (-5d): 3 entradas + 1 saída (4 movimentos reais no mesmo dia).
            // OS #11 — Nova entrada correta da Sig Sauer P320 após o estorno da OS #10 (aberta, DPA-BASE lançada).
            $os11 = $this->registerEntry($entryAction, $operator, $today->subDays(5)->setTime(9, 20), new RegisterFirearmEntryData(
                ownerId: $owners['patricia']->id,
                type: FirearmType::Pistola,
                brand: 'SIG SAUER',
                model: 'P320 Compact',
                caliber: '9x19mm',
                serialNumber: 'SSP61982',
                registrySystem: RegistrySystem::Sinarm,
                registryNumber: 'SIN-2024-60814',
                crafNumber: 'CRAF-SP-60814',
                crafValidUntil: $today->addYears(3),
                transitDocType: TransitDocType::Porte,
                transitDocNumber: 'PF-PORTE-19204',
                transitDocIssuer: 'Polícia Federal — SR/SP',
                transitDocValidUntil: $today->addMonths(18),
                transitDocArchived: true,
                serviceRequested: 'Revisão geral do conjunto de disparo e substituição das molas do gatilho.',
            ));
            $os11->update(['reference_notes' => 'Nova OS aberta após conferência do CRAF atualizado.']);

            // OS #12 — Aberta, DPA-BASE lançada.
            $os12 = $this->registerEntry($entryAction, $admin, $today->subDays(5)->setTime(10, 45), new RegisterFirearmEntryData(
                ownerId: $owners['ricardo']->id,
                type: FirearmType::Fuzil,
                brand: 'TAURUS',
                model: 'T4',
                caliber: '5.56x45mm',
                serialNumber: 'TT419350',
                registrySystem: RegistrySystem::Sigma,
                registryNumber: 'SIG-2024-94217',
                crafNumber: 'CRAF-EB-94217',
                crafValidUntil: $today->addYears(4),
                transitDocType: TransitDocType::GuiaEb,
                transitDocNumber: 'GT-EB-33190',
                transitDocIssuer: 'Exército Brasileiro — 2ª RM',
                transitDocValidUntil: $today->addMonths(8),
                transitDocArchived: true,
                serviceRequested: 'Revisão do sistema de gases, troca do guarda-mão e conferência de headspace.',
            ));
            $os12->update(['reference_notes' => 'Cliente solicitou conferência do torque do cano antes da montagem final.']);

            $this->markDpaBase($os11, 'in', $operator, $today->subDays(5)->setTime(11, 30), 668);

            // OS #13 — Aberta, DPA-BASE entrada pendente.
            $this->registerEntry($entryAction, $operator, $today->subDays(5)->setTime(14, 10), new RegisterFirearmEntryData(
                ownerId: $owners['andre']->id,
                type: FirearmType::Pistola,
                brand: 'BERETTA',
                model: 'APX Full Size',
                caliber: '9x19mm',
                serialNumber: 'BRT72604',
                registrySystem: RegistrySystem::Sinarm,
                registryNumber: 'SIN-2023-14780',
                crafNumber: 'CRAF-SP-14780',
                crafValidUntil: $today->addYears(2),
                transitDocType: TransitDocType::GuiaPf,
                transitDocNumber: 'GT-PF-91870',
                transitDocIssuer: 'Polícia Federal — SR/SP',
                transitDocValidUntil: $today->addDays(30),
                transitDocArchived: true,
                serviceRequested: 'Limpeza técnica, inspeção da trava do percussor e substituição da alça de mira.',
            ));

            $this->markDpaBase($os12, 'in', $admin, $today->subDays(5)->setTime(14, 35), 671);

            // Entrega da OS #8 no dia de pico (-5d) — saída pendente no DPA-BASE.
            $this->registerExit($exitAction, $os8, $operator, $today->subDays(5)->setTime(15, 20), new RegisterFirearmExitData(
                servicePerformed: 'Instalação e colimação das miras de trítio e regulagem do conjunto de gatilho.',
                deliveredToName: $owners['eduardo']->name,
                deliveredToDocument: $owners['eduardo']->document,
                deliveredToIdDoc: 'RG 00.000.001-0 SSP/SP',
                returnTransitDocNumber: 'GT-PF-91915',
                returnTransitDocValidUntil: $today->addDays(30),
            ));

            // OS #14 — Retorno da Glock G17 Gen5 do Clube PJ (-2d), aberta, DPA-BASE entrada pendente.
            $this->registerEntry($entryAction, $operator, $today->subDays(2)->setTime(10, 30), new RegisterFirearmEntryData(
                ownerId: $owners['clube']->id,
                type: FirearmType::Pistola,
                brand: 'GLOCK',
                model: 'G17 Gen5',
                caliber: '9x19mm',
                serialNumber: 'GLK73194',
                registrySystem: RegistrySystem::Sigma,
                registryNumber: 'SIG-2024-10394',
                crafNumber: 'CRAF-EB-10394',
                crafValidUntil: $today->addYears(4),
                transitDocType: TransitDocType::GuiaEb,
                transitDocNumber: 'GT-EB-33420',
                transitDocIssuer: 'Exército Brasileiro — 2ª RM',
                transitDocValidUntil: $today->addMonths(6),
                transitDocArchived: true,
                serviceRequested: 'Manutenção periódica de 5.000 disparos e troca do conector do gatilho.',
            ));

            // Pedido de acesso pendente (ilustra D22: inativo, sem papel, senha aleatória).
            $this->travelTo($today->subDays(1)->setTime(16, 40));
            Auth::guard()->forgetUser();
            User::create([
                'name' => 'Rafael Almeida',
                'email' => 'pendente@oficina-exemplo.test',
                'password' => Str::password(32),
                'is_active' => false,
            ]);
        } finally {
            Carbon::setTestNow();
            CarbonImmutable::setTestNow();

            if ($previousUser !== null) {
                Auth::guard()->setUser($previousUser);
            } else {
                Auth::guard()->forgetUser();
            }
        }

        $reconciliation = app(ReconcileFirearmsAction::class)->execute($admin);
        if ($reconciliation->discrepancies !== []) {
            throw new RuntimeException('A conciliação após o DemoSeeder encontrou divergências inesperadas.');
        }

        $this->command?->info('Dados de demonstração criados com sucesso (conciliação OK, sem divergências).');
    }

    private function ensureDatabaseIsEmpty(): void
    {
        $hasData = User::withTrashed()->exists()
            || Owner::withTrashed()->exists()
            || Firearm::withTrashed()->exists()
            || ServiceOrder::exists()
            || FirearmMovement::exists()
            || FirearmReconciliation::exists();

        if ($hasData) {
            throw new RuntimeException(
                'O banco já possui registros. O DemoSeeder só pode rodar em um banco limpo para não misturar dados fictícios com dados reais.'
            );
        }
    }

    private function resolvePassword(): string
    {
        $configured = config('demo.password');

        if ($configured !== null && $configured !== '') {
            if (! is_string($configured) || mb_strlen($configured) < 12) {
                throw new RuntimeException('A senha configurada em demo.password precisa ter pelo menos 12 caracteres.');
            }

            return $configured;
        }

        if (! $this->command || $this->command->option('no-interaction') || ! defined('STDIN') || ! stream_isatty(STDIN)) {
            throw new RuntimeException(
                'Não há senha configurada em config(\'demo.password\') e o console não é interativo. '
                .'Informe demo.password (mínimo 12 caracteres) ou rode o seeder em um terminal interativo.'
            );
        }

        while (true) {
            $password = (string) $this->command->secret('Senha dos usuários de demonstração (mínimo 12 caracteres)', false);

            if (mb_strlen($password) < 12) {
                $this->command->error('A senha precisa ter pelo menos 12 caracteres.');
            } elseif ($password !== (string) $this->command->secret('Repita a senha', false)) {
                $this->command->error('As senhas não conferem.');
            } else {
                return $password;
            }
        }
    }

    private function createUser(string $name, string $email, string $password, UserRole $role, ?User $createdBy = null): User
    {
        $user = User::create([
            'name' => $name,
            'email' => $email,
            'password' => $password,
            'is_active' => true,
            'created_by' => $createdBy?->id,
            'updated_by' => $createdBy?->id,
        ]);

        $user->assignRole($role->value);

        return $user;
    }

    /** @return array{eduardo: Owner, patricia: Owner, ricardo: Owner, juliana: Owner, andre: Owner, clube: Owner} */
    private function createOwners(User $admin, User $operator): array
    {
        return [
            'eduardo' => Owner::create([
                'document_type' => OwnerDocumentType::Cpf,
                'document' => '52998224725',
                'name' => 'Eduardo Nogueira Campos',
                'phone' => '11900000001',
                'email' => 'eduardo.campos@exemplo.test',
                'address_street' => 'Rua das Acácias',
                'address_number' => '245',
                'address_district' => 'Itaim Bibi',
                'address_city' => 'São Paulo',
                'address_state' => 'SP',
                'zip_code' => '04538132',
                'created_by' => $operator->id,
                'updated_by' => $operator->id,
            ]),
            'patricia' => Owner::create([
                'document_type' => OwnerDocumentType::Cpf,
                'document' => '11144477735',
                'name' => 'Patrícia Helena Duarte',
                'phone' => '11900000002',
                'email' => 'patricia.duarte@exemplo.test',
                'address_street' => 'Rua dos Pinheiros',
                'address_number' => '810',
                'address_complement' => 'Apto 62',
                'address_district' => 'Pinheiros',
                'address_city' => 'São Paulo',
                'address_state' => 'SP',
                'zip_code' => '05414001',
                'created_by' => $operator->id,
                'updated_by' => $operator->id,
            ]),
            'ricardo' => Owner::create([
                'document_type' => OwnerDocumentType::Cpf,
                'document' => '12345678909',
                'name' => 'Ricardo Vasconcelos Moura',
                'phone' => '11900000003',
                'email' => 'ricardo.moura@exemplo.test',
                'address_street' => 'Alameda Rio Negro',
                'address_number' => '503',
                'address_district' => 'Alphaville',
                'address_city' => 'Barueri',
                'address_state' => 'SP',
                'zip_code' => '06454000',
                'created_by' => $admin->id,
                'updated_by' => $admin->id,
            ]),
            'juliana' => Owner::create([
                'document_type' => OwnerDocumentType::Cpf,
                'document' => '39053344705',
                'name' => 'Juliana Teixeira Prado',
                'phone' => '11900000004',
                'email' => 'juliana.prado@exemplo.test',
                'address_street' => 'Avenida Dom Pedro II',
                'address_number' => '1140',
                'address_district' => 'Jardim',
                'address_city' => 'Santo André',
                'address_state' => 'SP',
                'zip_code' => '09080500',
                'created_by' => $operator->id,
                'updated_by' => $operator->id,
            ]),
            'andre' => Owner::create([
                'document_type' => OwnerDocumentType::Cpf,
                'document' => '16899535009',
                'name' => 'André Luiz Barbosa',
                'phone' => '11900000005',
                'email' => 'andre.barbosa@exemplo.test',
                'address_street' => 'Rua Bela Cintra',
                'address_number' => '1420',
                'address_district' => 'Consolação',
                'address_city' => 'São Paulo',
                'address_state' => 'SP',
                'zip_code' => '01415000',
                'created_by' => $admin->id,
                'updated_by' => $admin->id,
            ]),
            'clube' => Owner::create([
                'document_type' => OwnerDocumentType::Cnpj,
                'document' => '11222333000181',
                'name' => 'Clube de Tiro Horizonte Ltda.',
                'responsible_name' => 'Sérgio Augusto Ferreira',
                'responsible_cpf' => '86288366757',
                'phone' => '1110000001',
                'email' => 'contato@clubehorizonte.exemplo.test',
                'address_street' => 'Estrada da Aldeia',
                'address_number' => '1850',
                'address_district' => 'Granja Viana',
                'address_city' => 'Cotia',
                'address_state' => 'SP',
                'zip_code' => '06709015',
                'notes' => 'Clube esportivo conveniado — acervo para instrução.',
                'created_by' => $admin->id,
                'updated_by' => $admin->id,
            ]),
        ];
    }

    private function registerEntry(
        RegisterFirearmEntryAction $action,
        User $actor,
        CarbonImmutable $at,
        RegisterFirearmEntryData $data,
    ): ServiceOrder {
        $this->travelTo($at);
        Auth::guard()->setUser($actor);

        return $action->execute($data, $actor);
    }

    private function registerExit(
        RegisterFirearmExitAction $action,
        ServiceOrder $order,
        User $actor,
        CarbonImmutable $at,
        RegisterFirearmExitData $data,
    ): ServiceOrder {
        $this->travelTo($at);
        Auth::guard()->setUser($actor);

        return $action->execute($order, $data, $actor);
    }

    private function reverseMovement(
        ReverseFirearmMovementAction $action,
        FirearmMovement $movement,
        string $reason,
        User $actor,
        CarbonImmutable $at,
    ): FirearmMovement {
        $this->travelTo($at);
        Auth::guard()->setUser($actor);

        return $action->execute($movement, $reason, $actor);
    }

    private function markDpaBase(
        ServiceOrder $order,
        string $direction,
        User $actor,
        CarbonImmutable $at,
        int $protocolNumber,
    ): ServiceOrder {
        $this->travelTo($at);
        Auth::guard()->setUser($actor);

        $prefix = $direction === 'in' ? 'dpa_base_entry' : 'dpa_base_exit';
        $protocol = sprintf('DPA-%d-%05d', $at->year, $protocolNumber);

        $order->update([
            "{$prefix}_at" => now(),
            "{$prefix}_by" => $actor->id,
            "{$prefix}_protocol" => $protocol,
        ]);

        activity()
            ->causedBy($actor)
            ->performedOn($order)
            ->event('custody.dpa_base_marked')
            ->withProperties(['service_order_id' => $order->id, 'code' => $order->code, 'direction' => $direction])
            ->log('Lançado no DPA-BASE');

        return $order->refresh();
    }

    private function travelTo(CarbonImmutable $at): void
    {
        Carbon::setTestNow($at);
        CarbonImmutable::setTestNow($at);
    }
}
