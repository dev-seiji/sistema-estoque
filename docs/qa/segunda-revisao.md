# Segunda revisão do QA (no lugar do Codex): custódia, locks, trigger e CHECK

Escopo: itens 2, 3, 4, 5, 7 e 10 de `docs/qa/agy-a.md`, mais o que ficou de fora nesses pontos. Só leitura: nada foi rodado contra o banco.

Base usada para os locks: tabela de conflitos de locks de linha do PostgreSQL 16 (docs, "Explicit Locking", Row-Level Locks):

| pedido \ já existe | FOR KEY SHARE | FOR SHARE | FOR NO KEY UPDATE | FOR UPDATE |
|---|---|---|---|---|
| FOR KEY SHARE | ok | ok | ok | conflita |
| FOR SHARE | ok | ok | conflita | conflita |
| FOR NO KEY UPDATE | ok | conflita | conflita | conflita |
| FOR UPDATE | conflita | conflita | conflita | conflita |

O que cada operação pega na linha de `owners`:
- `INSERT INTO firearms` / `INSERT INTO service_orders`: o trigger da FK roda `SELECT ... FOR KEY SHARE` no dono, no fim do comando.
- `UPDATE firearms SET owner_id` (troca de dono na entrada): FOR KEY SHARE só no dono **novo**. Nenhum lock no dono antigo. Na arma: FOR NO KEY UPDATE, que a transação já cobre com o FOR UPDATE.
- Arquivar (`ArchiveActions.php:28` + `delete()`): dois `UPDATE owners` que não mexem em colunas de chave, então FOR NO KEY UPDATE.
- `ViewOwner` (apagar contato): FOR UPDATE só em `owners`.
- Estorno: FOR UPDATE na arma e na OS. O dono é lido **sem lock**. Reabrir a OS não muda `owner_id`, então a FK não é checada e nenhum lock vai para o dono.

## Vereditos sobre o agy

1. **app/Actions/Custody/RegisterFirearmEntryAction.php:44 e :68** (agy-a item 2). Gravidade: **média** (o agy deu alta). Veredito: **CONFIRMADO** (deadlock), **PARCIAL** no resto.
   - Problema: o deadlock existe. Duas entradas de armas **novas** do mesmo dono fazem o seguinte: T1 e T2 inserem a ficha e cada uma fica com FOR KEY SHARE no dono, o que é compatível. Depois as duas pedem FOR UPDATE na linha 68, e FOR UPDATE conflita com o KEY SHARE da outra. O resultado é um ciclo, e o PostgreSQL derruba uma delas com 40P01 depois do `deadlock_timeout` (1 s). Não há perda de dado, porque é rollback. Os outros casos não travam:
     - Arma existente com arma existente: as duas pegam a arma e depois o dono, na mesma ordem.
     - Arma nova com arma existente: quem é o único dono do KEY SHARE sobe para FOR UPDATE sem esperar.
   - Sobre o resto do item:
     - (a) inserir a ficha antes de conferir o dono é só cosmético, porque o rollback desfaz tudo.
     - (b) é verdade que o lock no dono não aparece na hierarquia de `decisoes-arquitetura.md` 3.1.
     - "Mascarado por `attempts: 3`" depende do idioma da mensagem: ver o achado novo 7.
   - Correção mais simples: trocar só `lockForUpdate()` por `sharedLock()` na linha 68 (FOR SHARE), **sem reordenar**.
     - FOR SHARE não conflita com KEY SHARE nem com outro SHARE, então o ciclo some.
     - FOR SHARE conflita com o FOR NO KEY UPDATE do arquivamento, então a correção da A4 continua valendo nas duas ordens:
       - Se o arquivamento vem antes, a entrada espera, relê a linha depois do commit, encontra `deleted_at` preenchido, a linha sai do resultado e a entrada falha com ValidationException.
       - Se a entrada vem antes, o `UPDATE updated_by` espera o commit, e o `exists()` do `deleting` já vê a OS aberta e recusa.
     - A ordem continua sendo arma, depois dono (read lock), depois OS, a mesma do estorno corrigido (item 2). Basta anotar "dono: FOR SHARE, depois da arma" na seção 3.1.
     - A proposta do agy (FOR SHARE no dono **antes** da arma) também é correta e não cria ciclo com o arquivamento, que só trava `owners`. Mas ela inverte a ordem e obriga o estorno a usar FOR SHARE (ver item 2). A troca de uma palavra é menor.

2. **app/Actions/Custody/ReverseFirearmMovementAction.php:65 e app/Models/Owner.php:29-33** (agy-a item 3). Gravidade: **média** no estorno, **baixa** no `deleting`. Veredito: **CONFIRMADO** no estorno, **PARCIAL** no `deleting`.
   - Problema no estorno: a corrida é real. O arquivamento passa o `exists()` porque não vê a OS reaberta, que ainda não tem commit. O estorno leu o dono sem lock antes do commit do arquivamento. As duas transações confirmam, e fica um dono arquivado com OS aberta.
   - Correção no estorno: `Owner::withTrashed()->whereKey($order->owner_id)->sharedLock()->first()`. Tem de ser **FOR SHARE, não FOR UPDATE**, ao contrário da alternativa "ou `lockForUpdate()`" do agy:
     - Com a entrada travando o dono em FOR SHARE **antes** da arma (proposta do agy), um estorno com FOR UPDATE no dono **depois** da arma forma um ciclo. T1 (entrada) tem o SHARE do dono e quer a arma; T2 (estorno) tem a arma e quer FOR UPDATE no dono.
     - Com FOR SHARE dos dois lados não há conflito entre eles. Com o arquivamento também não há ciclo, porque ele só trava `owners` e não pede arma nem OS.
   - Problema no `deleting`: hoje o único caminho de arquivamento é `ArchiveActions`, que faz o UPDATE antes do `exists()`, dentro de uma transação. Então não há falha hoje; a ordem só é frágil.
     - A correção do agy (`lockForUpdate()` dentro do `deleting`) só funciona dentro de uma transação. Em autocommit, o lock cai no fim do SELECT.
   - Correção no `deleting`: deixar como está e acrescentar uma linha de comentário em `ArchiveActions.php:27` dizendo que o UPDATE antes do `delete()` também serializa com a entrada e com o estorno (A4).

3. **app/Actions/Custody/RegisterFirearmEntryAction.php:36-41, app/Filament/Resources/Firearms/Pages/EditFirearm.php:38-48 e app/Filament/Resources/Firearms/FirearmResource.php:54-59** (agy-a item 4). Gravidade: **média**. Veredito: **PARCIAL**.
   - Primeiro ponto: dizer que `DESC` com NULL primeiro é "comportamento implícito frágil" é **FALSO**. `NULLS FIRST` é o padrão documentado do PostgreSQL para `DESC`.
   - Segundo ponto, a ordenação antes do lock em READ COMMITTED: é verdade na teoria (`Limit -> LockRows -> Sort`; a releitura depois do lock não reordena). Mas a janela exige duas coisas:
     - arquivar B e ter o commit justamente enquanto a entrada espera o lock de B;
     - restaurar A com commit nesse mesmo instante (antes disso, o índice parcial dá 23505).
     O resultado é uma recusa segura ("ficha arquivada"), sem dado errado. Não justifica o `get()` de todas as fichas.
   - Terceiro ponto: **CONFIRMADO**, e é a causa raiz. `EditFirearm` só esbarra no índice **parcial** `uq_firearms_brand_serial_active` (`database/migrations/2026_12_07_000007_create_firearms_table.php:40`). Por isso dá para levar uma ficha ativa para a mesma marca e série de uma ficha arquivada, criando a segunda ficha que a D13 proíbe. A A2 só tratou o sintoma na entrada.
   - Correção mais simples: migration nova que troca o índice parcial por um índice único **total** `(brand, serial_number)`. Ela precisa de mais estes ajustes:
     - trocar o nome do índice no `str_contains` da linha 114 da Action (ou manter o nome antigo para não mexer no código);
     - ajustar a mensagem de `EditFirearm.php:45` para "existe outra ficha, ativa ou arquivada, com esta marca e série";
     - reescrever o teste A2 (`tests/Feature/QA/Custodia/CustodiaBugsTest.php:49-61`), que cria a duplicata pela factory, para que ele prove que a edição é recusada;
     - atualizar `docs/modelo-de-dados.md`.
     O `orderByDesc` pode ficar, sem efeito. Restaurar uma ficha nunca mais dá 23505 nas armas.
   - Alternativa sem migration: uma regra no campo de série do `FirearmResource` que consulte `firearms` com `withTrashed` e ignore o próprio registro. Ela deixa uma pequena corrida entre duas edições e não cobre SQL direto.
   - Incerteza: confirmar com o usuário que a D13 quer ficha única **absoluta** (é o que o texto da D13 indica).

4. **database/migrations/2026_12_07_000007_create_firearms_table.php:37** (agy-a item 5). Gravidade: **média**. Veredito: **CONFIRMADO**.
   - Problema: o CHECK continua aceitando `-`, `.` e `/` sozinhos, o que diverge da D20 e de `Documents::isValidSerial()` (`app/Support/Documents.php:67`).
   - Correção mais simples: migration nova com:
     - `ALTER TABLE firearms DROP CONSTRAINT chk_firearms_serial_number`
     - `ALTER TABLE firearms ADD CONSTRAINT chk_firearms_serial_number CHECK (serial_number ~ '^[A-Z0-9./-]+$' AND serial_number ~ '[A-Z0-9]')`
     - no `down()`, o CHECK antigo de volta.
   - Detalhes da migration:
     - Mesmo nome, para nada que procure o nome quebrar.
     - **Sem `NOT VALID`.** A tabela é pequena, então validar custa uma varredura rápida. Com NOT VALID, uma linha antiga inválida passaria e depois faria falhar com 23514 qualquer UPDATE dela, inclusive a troca de dono e o `open_service_order_id` na entrada. O erro viraria 500 na hora errada.
     - A migration roda em transação (`Migration::$withinTransaction = true`, DDL transacional no PostgreSQL). Se existir linha inválida, ela falha inteira e não deixa nada pela metade.
     - Antes de rodar no cliente: `SELECT id, serial_number FROM firearms WHERE serial_number !~ '[A-Z0-9]'` deve voltar vazio.
     - Atualizar `docs/modelo-de-dados.md:55`.

5. **tests/Feature/QA/Custodia/CustodiaBugsTest.php:64-74 e :77-94** (agy-a item 7). Gravidade: **baixa** (o agy deu média). Veredito: **CONFIRMADO**, com a gravidade reduzida.
   - Problema: o `catch` vazio de fato aceita qualquer erro SQL. Mesmo assim, os dois testes provam a correção como estão:
     - Sem o trigger, o TRUNCATE dá certo, a contagem vai a 0 e o teste falha. Hoje nenhuma outra tabela referencia `firearm_movements`, e a auto-referência não impede o TRUNCATE.
     - Sem a releitura do dono, a OS abre e o teste A4 falha.
     - "Passaria sem `lockForUpdate()`" é verdade e inevitável: lock só se testa com duas conexões.
   - Correção mais simples: no A3, conferir que `$e->getCode() === 'P0001'`. No A4, trocar o `try/catch` por `expect(fn () => ...)->toThrow(ValidationException::class)`. O resto é opcional.

6. **database/migrations/2026_12_09_000001_block_truncate_on_firearm_movements.php:11 e :16** (agy-a item 10). Gravidade: **baixa**. Veredito: **CONFIRMADO**.
   - Conferido:
     - Reaproveitar a função de linha em `FOR EACH STATEMENT` é válido, porque ela não lê NEW/OLD e só levanta P0001.
     - `migrate:fresh` não é afetado: a limpeza usa `drop table ... cascade` e a função tem `CREATE OR REPLACE`.
     - `RefreshDatabase` não é afetado, porque usa transação e não TRUNCATE.
     - Os scripts de backup e restauração não são afetados. `scripts/backup-db.ps1` faz `pg_dump -Fc`. `scripts/restore-test.ps1` faz `pg_restore` sem `--clean` num banco recém-criado: o COPY vem antes e os triggers são criados em post-data. O backup leva o trigger, então o banco restaurado também fica protegido.
     - O `down()` está correto: o rollback desfaz em ordem inversa, e o trigger sai antes de `2026_12_07_000010` apagar a função.
     - `DatabaseTruncation` quebraria. O Laravel trunca tabela por tabela com `restart identity cascade` (`PostgresGrammar.php:747`), e `withoutForeignKeyConstraints` só faz `SET CONSTRAINTS ALL DEFERRED`.
     - `docs/modelo-de-dados.md` (triggers e tabela de migrations), `decisoes-arquitetura.md:100` e `tests/Feature/Fase1/SchemaTest.php:38-44` continuam sem o terceiro trigger.
   - Correção mais simples: incluir `trg_firearm_movements_no_truncate` no `toContain` do `SchemaTest` e citar o trigger nos dois documentos. Os documentos estão sendo editados por outra pessoa agora: combinar com ela.

## O que o agy deixou passar nesses pontos

7. **app/Actions/Custody/RegisterFirearmEntryAction.php:110 (e todo `attempts: 3` do projeto)**. Gravidade: **média**, com **incerteza**. Veredito: **NOVO**.
   - Problema: o Laravel só repete a transação se a mensagem contiver `deadlock detected` em inglês (`vendor/laravel/framework/src/Illuminate/Database/ConcurrencyErrorDetector.php`). O código 40P01 não entra no teste (lá só o `40001` vindo de `PDOException` é checado).
     - O ambiente portátil tem `lc_messages = C` (`ambiente/pgdata/postgresql.conf:736`), então o retry funciona no desenvolvimento.
     - O instalador EDB, num Windows em português, costuma criar o cluster com o locale do sistema. Aí a mensagem sai "impasse detectado", e o `attempts: 3` não repete nada: o deadlock do item 1 (ou qualquer outro) vira erro 500 na hora.
     - Não conferi o instalador nem a tabela de SQLSTATE do PDO.
     - Os `str_contains` com nome de índice (linha 114) não sofrem com isso, porque nome de restrição não é traduzido.
   - Correção mais simples: no roteiro de implantação (`docs/implantacao.md`, passo do PostgreSQL), como `postgres`: `ALTER SYSTEM SET lc_messages = 'C'; SELECT pg_reload_conf();`. Conferir com `SHOW lc_messages`. O item 1 resolvido tira o principal deadlock conhecido de qualquer forma.

8. **app/Actions/Custody/RegisterFirearmEntryAction.php:75-79** (troca de dono). Gravidade: **nenhuma**, só registro. Veredito: **NOVO (sem falha)**.
   - Conferido: o `save()` pega FOR NO KEY UPDATE na arma, que a transação já tem, e FOR KEY SHARE no dono novo, que a transação já tem em UPDATE (ou em SHARE depois da correção). Não trava o dono antigo, e não precisa: arquivar o dono antigo só depende de OS aberta, e a ficha está saindo dele.
     - Nenhum ciclo novo com `EditFirearm`, que não edita `owner_id`, nem com `ViewOwner`, que só trava `owners`.
   - Correção: nenhuma.

9. **database/migrations/2026_12_09_000001_block_truncate_on_firearm_movements.php:11**. Gravidade: **baixa**. Veredito: **NOVO**.
   - Problema 1: o trigger também barra `TRUNCATE users/owners/firearms/service_orders ... CASCADE`, porque o PostgreSQL dispara os BEFORE TRUNCATE de todas as tabelas da cascata. Isso é desejado, mas não está escrito em lugar nenhum.
   - Problema 2: "barra até SQL direto" vale contra engano, não contra o dono das tabelas. O `estoque_user` pode rodar `ALTER TABLE firearm_movements DISABLE TRIGGER ...`, como `tests/Feature/Fase4/Relatorios/RelatoriosTest.php:131` já faz com o trigger de linha.
   - Correção mais simples: uma frase em `docs/modelo-de-dados.md` junto do trigger. Sem mudança de código.

FIM DA REVISÃO
