# Conferência da revisão da Fase 2

**Escopo:** `docs/revisao-fase-2/revisor.md` (7 achados) contra `git diff fase-1...fase-2` (commit `c3022a5`) e a fonte da verdade: `decisoes-arquitetura.md` (seções 3 e 7.4), `DECISOES.md`, `docs/modelo-de-dados.md`, `docs/lgpd.md`, `docs/fase-2-contrato.md` e os blocos F2-* de `docs/revisao-guia/blocos.md`.

**Como foi verificado:**
- li o código das Actions, dos Models e dos testes;
- rodei um script Pest de prova em `storage/app/revisao` (`RefreshDatabase` no `estoque_test`), com um caso para cada achado que dava para provar e para os achados novos. O script já foi apagado;
- a suíte continua passando: 63 testes e 352 asserções;
- não editei `app/` nem `tests/` e não fiz commit.

## Vereditos

| # | Achado do revisor | Veredito | Correção recomendada |
|---|---|---|---|
| 1 | [média] Arma arquivada que volta cria um segundo cadastro e permite reabrir uma passagem antiga | **Confirmado.** Reproduzi o fluxo inteiro: entrada, saída, arquivamento, nova entrada e saída, arquivamento do cadastro novo, restauração do antigo e estorno da saída antiga. O estorno **passou** e a OS da 1ª passagem voltou a `open`. A conciliação devolveu `[]`. O `restore()` com o cadastro novo ativo dá `UniqueConstraintViolationException 23505`. | **Decisão única: recusar.** Detalhes logo abaixo da tabela. |
| 2 | [baixa] O `deleting` não usa lock e lê o estado em memória | **Parcial.** O diagnóstico está certo. A prova da arma deu `QueryException 23514` (`chk_firearms_trashed_absent`), e não `ArchiveNotAllowedException`. O dono não tem nenhuma barreira no banco. Há dois problemas: (a) a corrida do dono também existe no **estorno de saída**, não só na entrada (achado novo N3); (b) a correção sugerida está incompleta. Um `lockForUpdate()` dentro do `deleting` não trava nada se o `delete()` não rodar dentro de `DB::transaction`: no autocommit, o lock se solta na hora. O soft delete do Eloquent não abre transação sozinho. | **Arma:** no `deleting`, reler do banco (`static::whereKey($firearm->id)->whereNotNull('open_service_order_id')->exists()`). Isso resolve o modelo desatualizado. A corrida que sobra continua barrada pelo CHECK; converter o 23514 é opcional. **Dono:** (1) o arquivamento do dono roda em `DB::transaction` e trava a linha do dono antes do `exists()`; (2) a entrada e o estorno de saída travam o dono (`Owner::withTrashed()->whereKey()->lockForUpdate()`) depois da arma e antes da OS, e conferem de novo `deleted_at` (e `is_active`, na entrada). Acrescentar `owners` à hierarquia da seção 3.1, entre `firearms` e `service_orders`. |
| 3 | [baixa] A conversão do 23505 não olha qual índice disparou | **Confirmado.** A prova voltou `document_sequences.last_number` para 0 e fez a entrada de uma arma nova. O resultado foi `FirearmAlreadyPresentException`, mas o erro real era a colisão de `service_orders.code`. | Como sugerido, e é o caminho mais simples. Converter só se `str_contains($e->getMessage(), …)` encontrar `uq_firearms_brand_serial_active` ou `uq_service_orders_one_open_per_firearm`; no estorno, `uq_firearm_movements_single_reversal` vira `ReversalNotAllowedException`. Qualquer outro 23505 é relançado. O PDO do pgsql não expõe o nome da constraint num campo próprio; ele vem na mensagem. |
| 4 | [baixa] O teste de estorno duplicado passa sem a regra | **Parcial.** A conclusão está certa: sem o `exists()`, o 2º estorno cairia na regra do último movimento e o teste, que só confere o tipo, continuaria verde. A evidência descreve a ordem errada. No código, o `exists()` (linha 44) roda **antes** do `max(id)` (linha 47), e é ele que dispara hoje: a prova devolveu a mensagem "Este movimento já foi estornado.". | Basta conferir a mensagem (`toThrow(ReversalNotAllowedException::class, 'já foi estornado')`). O teste do índice por `INSERT` direto é opcional. Se for feito, usar direção oposta à do movimento estornado, porque o trigger `trg_firearm_movements_reversal_target` barra antes a mesma direção e esconderia o índice. |
| 5 | [baixa] Lacunas nos testes da conciliação | **Confirmado.** O `ReconcileTest` não tem `--database`, nem arma arquivada, nem ponteiro para OS fechada da própria arma, nem fluxo real. A prova mostrou que o ramo `pointed_status !== 'open'` funciona: um ponteiro para a própria OS `delivered` devolveu `ledger_mismatch` e `pointer_to_closed_or_foreign_os`. | Como sugerido. A prioridade é o caso do ponteiro para a OS entregue e o fluxo real pelas Actions. Para o `--database`, basta apontar para um banco inexistente e esperar falha. |
| 6 | [baixa] Só um dos dois caminhos de 23505 da entrada é testado | **Confirmado.** Nenhum teste provoca `uq_firearms_brand_serial_active`; o único teste de 23505 (`EntryExitTest.php:124`) insere a OS. | Como sugerido: um listener `Firearm::creating` que insere a mesma marca e série por SQL. |
| 7 | [baixa] Divergências entre código e documentação | **Confirmado.** (a) A 7.4 ainda tem dois parâmetros. (b) Na prova, `"CPF 529.982.247-25 x"` foi **aceito** pela saída e **recusado** pela `CpfCnpj`. | (a) Atualizar a 7.4. (b) Uma linha na saída: recusar se `preg_match('/^[\d.\- ]+$/', …)` falhar, antes do `digits`. É a mesma máscara da `CpfCnpj`, e a saída aceita só CPF. |

### Achado 1: decisão recomendada
**Na entrada, buscar a arma com `withTrashed()` e travar a linha. Se ela estiver arquivada, lançar `ValidationException`, sem restaurar.** A mensagem fica em `serial_number`: "Esta arma está arquivada. Peça ao administrador para restaurar o cadastro antes de registrar a entrada."

Por que recusar, e não restaurar:
- **É o padrão que a seção 3.4 já usa:** "Primeiro restaura o cadastro, depois estorna".
- **Respeita a matriz 4.1:** arquivar e restaurar é ação só do `admin`. Uma restauração automática deixaria o `operator` desfazer uma decisão do `admin`.
- **É reversível:** trocar a recusa por "restaurar dentro da transação" depois é uma mudança local na mesma Action.

O que muda:
1. `Firearm::withTrashed()` na busca (`RegisterFirearmEntryAction.php:35`) e `if ($firearm?->trashed()) throw ValidationException::withMessages([...])` logo depois do lock, antes do `??= create`. Hoje não há produção nem cadastros duplicados, então o `first()` com `withTrashed()` não tem ambiguidade.
2. Um teste: entrada, saída, arquivamento e nova entrada esperam `ValidationException`, e `Firearm::withTrashed()->count()` continua 1.
3. Registrar como D13 em `DECISOES.md` e acrescentar a linha na tabela de erros do `docs/fase-2-contrato.md`. A seção 3.2, passo 3, ganha: "arma arquivada: recusa; o `admin` restaura antes".
4. A Fase 3 precisa da ação "Restaurar" (só `admin`) no recurso de armas, senão a arma não volta nunca.

---

## Achados novos

### N1. [baixa] Texto maior que a coluna vira erro 500 (22001)
- **Onde:**
  - `RegisterFirearmEntryAction.php:107-143` (`validate`);
  - `RegisterFirearmExitAction.php:30-45`.
- **Problema:** as Actions validam só "vazio". Um texto maior que a coluna chega ao banco e volta como `QueryException 22001`, que vira erro 500. O F2-006 e a seção 7.4 querem exceção de domínio ou de validação, nunca 500. Os limites que faltam são:
  - na entrada: `model` 60, `caliber` 30, `brand` 60, `serial_number` 40, `registry_number` 40, `craf_number` 40, `transit_doc_number` 40, `transit_doc_issuer` 60;
  - na saída: `delivered_to_name` 160, `delivered_to_id_doc` 60, `return_transit_doc_number` 40.
- **Evidência:** na prova, um modelo de 61 caracteres deu `QueryException 22001 value too long for type character varying(60)`. Um nome de quem retira com 161 caracteres deu `22001 … varying(160)`.
- **Correção:** a Action é a fronteira de confiança. Basta somar `mb_strlen($valor) > N` ao laço de obrigatórios que já existe, com `ValidationException`. O `maxLength` dos formulários da Fase 3 ajuda, mas não substitui essa checagem.

### N2. [baixa] Na entrada de arma já cadastrada, os dados digitados são descartados sem aviso
- **Onde:** `RegisterFirearmEntryAction.php:35-53` e 70.
- **Problema:** quando a arma já existe, a Action ignora `type`, `model`, `caliber`, `registry_system` e `registry_number` do DTO. O `firearm_snapshot` e o termo de recebimento saem com os dados antigos, e o operador não fica sabendo. Os documentos dizem "acha ou cria" (3.2, passo 3; F2-014), mas não dizem o que fazer quando os dados não batem. Um `registry_number` diferente pode ser erro de digitação agora ou no cadastro antigo, e isso vai para o livro.
- **Evidência:** na prova, a 2ª entrada da mesma arma foi feita com `model=OUTRO`, `caliber=380`, `registryNumber=REG9999` e `type=revolver`. O snapshot gravou `{"type":"pistola","model":"G2C","caliber":"9MM","registry_number":"REG0001",…}`.
- **Correção (a mais simples):** registrar no contrato que, para arma existente, valem os dados do cadastro, e na Fase 3 o formulário pré-preenche e trava esses campos. Se for preferível barrar no domínio, a Action compara os campos e lança `ValidationException` quando diferem ("corrija o cadastro da arma antes"). As duas opções são reversíveis.

### N3. [baixa] O estorno de saída pode reabrir a OS de um dono que acabou de ser arquivado
- **Onde:**
  - `ReverseFirearmMovementAction.php:65-67`: o dono é lido sem lock;
  - `Owner.php:29-33`: o `exists()` em OS abertas também não usa lock.
- **Problema:** é a mesma corrida do achado 2, num caminho que o revisor não citou. O estorno confere `$owner->trashed()` e, depois disso, reabre a OS (`status=open`). Um arquivamento do dono que rode no meio vê "sem OS aberta" e passa. O resultado é uma OS aberta e uma arma presente com dono arquivado, o que a seção 4.3 proíbe. O banco não tem CHECK que barre.
- **Evidência:** simulei a intercalação com um listener `ServiceOrder::updating`, que arquiva o dono logo depois da checagem do estorno. O estorno terminou `ok`, com o dono `trashed=true` e a OS `open`.
- **Correção:** a mesma do achado 2. O estorno de saída trava o dono (depois da arma, antes da OS) e confere de novo o `deleted_at`, e o arquivamento roda em transação com lock no dono.

## Conferido sem achado novo
- O `owner_snapshot` com `document_type` enum é gravado como `'cpf'`/`'cnpj'`, e a comparação da saída funciona.
- O `SequenceGenerator` roda dentro da transação da entrada: o número volta no rollback e é gerado depois do lock da arma.
- O 23505 com `attempts: 3` não é repetido (o Laravel só repete deadlock e erro de serialização).
- A conciliação dá uma linha por arma (a OS aberta é única pelo índice), e o fuso do agendamento é `America/Sao_Paulo`.
- As Actions de entrada e saída não conferem o papel do ator. Pela 4.1 isso fica para as Policies da Fase 3; não conta como defeito da Fase 2.
