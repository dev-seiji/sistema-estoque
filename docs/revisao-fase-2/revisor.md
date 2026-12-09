# Revisão da Fase 2 (revisor: Claude)

**Escopo:** `git diff fase-1...fase-2` (commit `c3022a5`), contra `decisoes-arquitetura.md` (seções 3 e 7.4), `docs/modelo-de-dados.md`, `docs/lgpd.md`, `DECISOES.md`, blocos F2-* de `docs/revisao-guia/blocos.md`, ajustes F2 de `docs/revisao-guia/relatorio.md` e `docs/fase-2-contrato.md`.

**Como foi verificado:** leitura do diff e dos Models e migrations da Fase 1. `php artisan test`: 63 testes e 352 asserções passando. Scripts de prova em `storage/app/revisao` (PHPUnit com `RefreshDatabase` no `estoque_test`), apagados no fim. `firearms:reconcile --dry-run --database=estoque_test` rodado pela linha de comando.

**Resumo:** nenhum achado de severidade alta, 1 média e 6 baixas. O núcleo da custódia está correto:
- a ordem dos locks é arma → OS → sequência;
- a conversão do 23505 fica fora da transação, e o savepoint continua utilizável;
- o estorno segue a seção 3.4;
- a saída compara o CPF com o `owner_snapshot`;
- a conciliação não deu falso positivo num fluxo real;
- o `activity_log` está limpo.

---

## Achados

### 1. [média] Entrada de arma arquivada cria um segundo cadastro e parte o histórico, o que permite reabrir uma passagem antiga
- **Onde:** `app/Actions/Custody/RegisterFirearmEntryAction.php:35` (`Firearm::query()`, sem `withTrashed()`).
- **Problema:** a busca por `(brand, serial_number)` ignora armas arquivadas. Se uma arma arquivada volta à oficina, a Action cria outra linha em `firearms` com a mesma marca e série. O índice `uq_firearms_brand_serial_active` permite isso porque vale só entre as linhas ativas. O histórico da mesma arma física fica dividido em dois `firearm_id`. Há duas consequências:
  - **O "restaure antes de estornar" (arquitetura 3.4) quebra.** Enquanto o novo cadastro estiver ativo, `restore()` do antigo dá `UniqueConstraintViolationException` 23505, que não é tratada.
  - **A regra "só o último movimento da arma" (D8) pode ser burlada.** Se o novo cadastro também for arquivado, o antigo pode ser restaurado. O `out` antigo dele volta a ser o "último movimento" do seu `firearm_id`, e o admin consegue estornar uma saída antiga, reabrindo uma passagem que a D8 quer impedir. A conciliação não acusa nada, porque cada `firearm_id` está coerente sozinho.
- **Evidência:** script de prova com entrada, saída, `delete()` da arma e nova entrada da mesma marca e série. Resultado: `Firearm::withTrashed()->count() = 2`, e o `restore()` do cadastro arquivado lançou `Illuminate\Database\UniqueConstraintViolationException 23505`. A arquitetura 4.3 manda os relatórios históricos usarem `withTrashed()` e pressupõe uma identidade só por arma.
- **Correção sugerida:** na entrada, buscar com `withTrashed()` e travar a linha. Se a arma achada estiver arquivada, lançar `ValidationException` ("arma arquivada: restaure o cadastro antes da entrada") ou restaurar dentro da mesma transação, com `updated_by`. Registrar a escolha em `DECISOES.md`, porque hoje os documentos não dizem o que fazer quando uma arma arquivada volta.

### 2. [baixa] Os bloqueios de arquivamento (`deleting`) não usam lock e leem o estado em memória
- **Onde:** `app/Models/Firearm.php:26-30`, `app/Models/Owner.php:29-33`.
- **Problema:**
  - **Arma:** o bloqueio confere o `open_service_order_id` do objeto carregado, não o do banco, e sem lock. Com um modelo desatualizado, ou com uma entrada concorrente, a checagem passa. Quem barra o arquivamento é o `CHECK chk_firearms_trashed_absent`, com uma `QueryException` 23514, que vira erro 500 e não a `ArchiveNotAllowedException` do contrato.
  - **Dono:** ninguém trava o dono. O `exists()` em OS abertas e a validação da entrada (`RegisterFirearmEntryAction.php:112`, fora do lock) podem se cruzar. Resultado: uma OS aberta para um dono arquivado, sem nenhuma barreira no banco.
- **Evidência:** a prova carregou `$arma`, rodou a entrada e depois `$arma->delete()`. Saiu `Illuminate\Database\QueryException 23514`, não `ArchiveNotAllowedException`. A corrida do dono foi deduzida da leitura do código: não há `lockForUpdate` em `owners` em nenhum ponto.
- **Correção sugerida:** no `deleting`, reler a linha com `lockForUpdate()` (arma: `open_service_order_id`; dono: a própria linha) antes de decidir, ou converter o 23514 de `chk_firearms_trashed_absent` em `ArchiveNotAllowedException`. Na entrada, travar o dono (`Owner::whereKey()->lockForUpdate()`) dentro da transação, depois da arma, e conferir de novo `is_active` e `deleted_at`. Isso fecha a corrida com o arquivamento do dono. Se o lock do dono entrar, acrescentá-lo à hierarquia da seção 3.1.

### 3. [baixa] A conversão do 23505 não olha qual índice disparou
- **Onde:** `RegisterFirearmEntryAction.php:98`, `ReverseFirearmMovementAction.php:111`.
- **Problema:** qualquer 23505 vira `FirearmAlreadyPresentException`. Na entrada, uma colisão de `service_orders.code` também vira "arma já presente". Isso acontece, por exemplo, se `document_sequences` ficar atrás das OS depois de uma restauração parcial ou de uma OS inserida à mão. O operador recebe a mensagem errada e o defeito real some. No estorno, um 23505 de `uq_firearm_movements_single_reversal` também viraria `FirearmAlreadyPresentException`, e não `ReversalNotAllowedException`. Hoje esse caso é inalcançável por causa do lock da arma, mas a conversão está errada em princípio.
- **Evidência:** a prova zerou `document_sequences.last_number` e fez a entrada de uma arma nova e ausente. Resultado: `FirearmAlreadyPresentException`.
- **Correção sugerida:** converter só quando o nome da constraint (`$e->errorInfo` ou `$e->getPrevious()`, campo `constraint_name` da mensagem) for `uq_firearms_brand_serial_active` ou `uq_service_orders_one_open_per_firearm` (e `uq_firearm_movements_single_reversal` → `ReversalNotAllowedException` no estorno). Qualquer outro 23505 deve ser relançado.

### 4. [baixa] O teste de "estorno duplicado" passa mesmo sem a regra que diz provar
- **Onde:** `tests/Feature/Custody/ReversalTest.php:116-123`. Código testado: `ReverseFirearmMovementAction.php:43-45`.
- **Problema:** depois do primeiro estorno, o movimento de estorno é sempre o último da arma. Por isso a segunda tentativa cai também na regra "não é o último movimento". O teste só confere o tipo da exceção, não a mensagem. Se a checagem `reverses_movement_id ... exists()` fosse apagada, o teste continuaria verde. Nenhum teste exercita o `uq_firearm_movements_single_reversal`.
- **Evidência:** leitura do código. A sequência In(1) → RevOut(2) faz `max(id) = 2 ≠ 1` antes de qualquer outra regra relevante.
- **Correção sugerida:** conferir a mensagem (`toThrow(ReversalNotAllowedException::class, 'já foi estornado')`) e cobrir o índice com um `INSERT` direto, dentro de `DB::transaction` (savepoint), de um segundo estorno do mesmo movimento, esperando 23505. Do jeito que está, a checagem `exists()` também pode ser declarada como defesa redundante.

### 5. [baixa] Lacunas nos testes da conciliação: `--database`, OS fechada apontada e arma arquivada
- **Onde:** `tests/Feature/Custody/ReconcileTest.php`.
- **Problema:**
  - O único cenário com divergência (a arma A aponta para a OS aberta da B) exercita só o ramo `pointed_firearm_id !== id` da regra 2. O ramo `pointed_status !== 'open'` (ponteiro para uma OS `delivered` ou `reversed` da própria arma) não é testado, e removê-lo não quebra nenhum teste.
  - Também não há teste de `--database` (F2-023 e contrato), de uma arma arquivada sendo conferida (`withTrashed`) nem de uma arma sem movimento.
  - Não há teste de ausência de falso positivo depois de um fluxo real pelas Actions. Todos os cenários são montados por SQL.
- **Evidência:** leitura dos testes. Rodei por conta própria um fluxo real (entrada, saída, estorno da saída, nova saída, entrada e estorno da entrada, outra arma presente e arquivamento da primeira). A conciliação deu `[]`, ou seja, o código está correto, mas sem teste que o proteja. `--dry-run --database=estoque_test` pela linha de comando funcionou.
- **Correção sugerida:** acrescentar testes:
  - ponteiro para a própria OS com `status='delivered'` por SQL, esperando só `pointer_to_closed_or_foreign_os` (o livro também diverge, então conferir o conjunto de `kind`);
  - arma arquivada e arma sem movimento contadas em `firearms_checked`;
  - fluxo real pelas Actions, com 0 divergências;
  - `--database` apontando para uma conexão em que o cenário é visível (com `DatabaseTruncation`), ou ao menos para um banco inexistente, esperando falha, para provar que a conexão trocada é a usada.

### 6. [baixa] Só um dos dois caminhos de 23505 da entrada é testado
- **Onde:** `tests/Feature/Custody/EntryExitTest.php:124-145`.
- **Problema:** o teste provoca só o `uq_service_orders_one_open_per_firearm`. O caminho da arma nova (`uq_firearms_brand_serial_active`, arquitetura 3.2, passo 3) não tem teste.
- **Evidência:** na prova, um listener `Firearm::creating` inseriu a mesma marca e série por SQL antes do `INSERT` da Action. A conversão funcionou (`FirearmAlreadyPresentException`) e o savepoint ficou utilizável (`Firearm::count() = 0` logo depois). O código está certo; falta o teste.
- **Correção sugerida:** acrescentar esse teste (o listener por `creating` simula a corrida sem duas conexões).

### 7. [baixa] Divergências entre código e documentação
- **Onde:** `ReconcileFirearmsAction.php:76` contra a arquitetura 7.4; `RegisterFirearmExitAction.php:41` contra o ajuste F2-007 do `relatorio.md`.
- **Problema:**
  - **(a)** A assinatura real é `execute(?User $triggeredBy = null, bool $dryRun = false, ?string $connection = null)`. A seção 7.4 da arquitetura ainda mostra dois parâmetros; só o contrato da fase foi atualizado.
  - **(b)** O F2-007 pede que a saída use "a regra única (`App\Rules\CpfCnpj`)". A Action chama `Documents::isValidCpf` direto e, antes, aplica `Documents::digits`, que tira qualquer caractere. Assim, `"CPF 529.982.247-25 x"` é aceito, enquanto a `CpfCnpj` recusaria letras. O dígito verificador é o mesmo código (a regra delega para `Documents`), então o risco é só de inconsistência.
- **Correção sugerida:**
  - **(a)** atualizar a 7.4 com o terceiro parâmetro;
  - **(b)** ou registrar no relatório que a "regra única" é `Documents::isValidCpf/isValidCnpj`, ou recusar na saída um CPF com caracteres fora de `[\d.\- ]` antes de extrair os dígitos.

---

## Conferido e sem achado
- **Locks:**
  - a entrada trava a arma por marca e série (`FOR UPDATE`) e gera a sequência dentro do `ServiceOrder::create`, depois do lock;
  - saída e estorno travam a arma e depois a OS;
  - as leituras feitas antes do lock são de dados imutáveis (`owner_snapshot`, `firearm_id`, `is_reversal`);
  - as decisões usam as linhas travadas.
- **23505 e savepoint:** a captura fica fora do `DB::transaction`. Dentro de uma transação externa (RefreshDatabase), o rollback para o savepoint deixa a conexão utilizável; o teste e a prova consultam depois do erro.
- **Estorno:**
  - só o admin estorna, com motivo de pelo menos 10 caracteres depois do `trim`;
  - estorno de estorno é barrado;
  - só o último movimento pode ser estornado;
  - a entrada exige que a OS seja a aberta da arma;
  - a saída é bloqueada com arma ou dono arquivado;
  - os campos limpos atendem o `chk_so_not_delivered`;
  - `dpa_base_fix_pending` só liga na direção que já foi lançada;
  - as notas recebem data e protocolo antes da limpeza.
- **Saída:** compara com o `document` (CPF) ou com o `responsible_cpf` (CNPJ) do snapshot e grava o `delivery_snapshot` com as 7 chaves.
- **Conciliação:** as 3 regras da seção 3.5 com `withTrashed()`, numa consulta só (mesmo snapshot). Grava só ids; o `--dry-run` não grava; o código de saída é 1 quando há divergência; o `--database` é montado em tempo de execução, com `url` nulo; o agendamento é às 12:00 no fuso `America/Sao_Paulo`.
- **LGPD:** inspecionei o `activity_log` de um fluxo completo com dono CNPJ: entrada com troca de dono, saída, marcação no DPA-BASE e estorno da saída.
  - Nenhum campo da lista única nem texto livre aparece em `properties` ou `attribute_changes`.
  - Os textos livres aparecem só em `free_text_changed`.
  - Os eventos `custody.*` levam só `service_order_id`, `code` e `movement_id`.
  - Aparecem `delivered_to_name`, `transit_doc_issuer` e `dpa_base_exit_protocol`, que não estão na lista única (coerente com `docs/lgpd.md`).
- **Autoria e datas:** `created_by` e `updated_by` na arma, `created_by` na OS e no movimento, `delivered_by` na saída. `received_at`, `delivered_at` e `occurred_at` usam o `now()` do servidor.
