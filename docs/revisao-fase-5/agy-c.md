Revisão dos arquivos [BackupStatusWidget.php](app/Filament/Widgets/BackupStatusWidget.php), [backup.php](config/backup.php), [.env.example](.env.example) e [BackupStatusWidgetTest.php](tests/Feature/Fase5/BackupStatusWidgetTest.php).

Não foram encontrados segredos, dados pessoais, problemas em [config/backup.php](config/backup.php) nem falha de controle de acesso no widget (`canView()` usa `Roles::admin()`, o Filament 5 aplica `CanAuthorizeAccess` com HTTP 403 em `mount()`/`hydrate()`, e `readLines()` é estático, portanto não invocável pelo Livewire).

1. **[app/Filament/Widgets/BackupStatusWidget.php:54-63](app/Filament/Widgets/BackupStatusWidget.php#L54-L63)** — **Gravidade:** média
   - **Problema:** `readLines()` não valida `is_file($path)` antes de `@fopen()` e não trata falhas de `fstat()`, `fseek()` nem `stream_get_contents()`. Em sistemas POSIX (relevante para repositório público/CI), `fopen()` em um diretório retorna stream válido em vez de `false`, fazendo `readLines()` devolver `[]` ("Nenhum backup concluído no log") em vez de `null`. Além disso, se `fstat($handle)` retornar `false`, `fstat($handle)['size']` dispara warning convertido em `ErrorException` (HTTP 500 no `/admin`) e vaza `$handle`; e `(string) stream_get_contents($handle)` transforma erro de leitura (`false`) em string vazia (`[]`) em vez de `null`.
   - **Correção:** Retornar `null` se `! $path || ! is_file($path)`; abrir com `@fopen($path, 'rb')` e envolver o uso em `try { ... } finally { fclose($handle); }`; validar `$stat = fstat($handle)` (`$stat === false`), `$offset > 0 && fseek($handle, $offset) !== 0` e `$chunk = stream_get_contents($handle)` (`$chunk === false`), retornando `null` em qualquer falha.

2. **[app/Filament/Widgets/BackupStatusWidget.php:38-44](app/Filament/Widgets/BackupStatusWidget.php#L38-L44)** — **Gravidade:** média
   - **Problema:** No Filament 5 (`stat.blade.php`), `Stat::color($color)` só é aplicado na descrição (e no gráfico, que este widget não usa) e o bloco da descrição só é renderizado quando `$description` é truthy (`@if ($description = $getDescription())`). Como o regex na linha 73 aceita linha `ERRO` ou `OK` sem mensagem (`message === ''`), uma linha `2026-12-09T12:30:05-03:00 ERRO` (sem texto) faz o widget renderizar **sem nenhuma classe `fi-color-danger`**, deixando de "acender (perigo)" conforme o contrato.
   - **Correção:** Garantir descrição não vazia como fallback: na linha 38 usar `$last['message'] !== '' ? $last['message'] : 'Confira a tarefa de backup no Agendador'` e na linha 41 usar `$lastOk['message'] !== '' ? $lastOk['message'] : 'Backup em dia'`.

3. **[tests/Feature/Fase5/BackupStatusWidgetTest.php:61-64](tests/Feature/Fase5/BackupStatusWidgetTest.php#L61-L64)** — **Gravidade:** média
   - **Problema:** O teste `'log ilegível (o caminho é uma pasta)'` aponta para `storage_path('framework/testing')`, mas nem o `beforeEach` nem nenhum teste anterior cria essa pasta (somente `bkLog()` chama `mkdir`, a partir da linha 67). Em um clone limpo ou rodando o teste isolado, o caminho não existe e o teste passa como falso positivo (exercitando o mesmo caso de `'log ausente'`).
   - **Correção:** Criar explicitamente a pasta no teste (`@mkdir($dir, 0777, true); expect(is_dir($dir))->toBeTrue();`) antes de configurar `backup.log_path`.

4. **[tests/Feature/Fase5/BackupStatusWidgetTest.php:56-119](tests/Feature/Fase5/BackupStatusWidgetTest.php#L56-L119)** — **Gravidade:** média
   - **Problema:** Os testes conferem apenas texto, nunca a cor renderizada (`fi-color-danger` nos cenários de alerta vs. `fi-color-success` nos cenários de sucesso), nem o requisito do contrato "Sem polling" (`wire:poll` ausente). Remover `->color($color)` ou `$pollingInterval = null` (ou cair no bug do item 2) não quebra nenhum teste.
   - **Correção:** Asserir `assertSeeHtml('fi-color-danger')` / `assertDontSeeHtml('fi-color-success')` nos casos de perigo, `assertSeeHtml('fi-color-success')` / `assertDontSeeHtml('fi-color-danger')` nos casos `ok`, cobrir `ERRO` sem mensagem e validar `assertDontSeeHtml('wire:poll')`.

5. **[tests/Feature/Fase5/BackupStatusWidgetTest.php:37-54](tests/Feature/Fase5/BackupStatusWidgetTest.php#L37-L54)** — **Gravidade:** média
   - **Problema:** `describe('quem vê')` só testa `canView()` e a ausência do widget no HTML de `/admin`, sem testar bloqueio direto do componente Livewire (`403`) para `operator` e `viewer`, nem `canView()`/`403` para visitante não autenticado ou `admin` desativado (`is_active = false`) / arquivado (`soft delete`, conforme `docs/lgpd.md`).
   - **Correção:** Adicionar casos em `canView()` para guest, `admin` inativo e `admin` arquivado, além de `Livewire::actingAs($user)->test(BackupStatusWidget::class)->assertForbidden()` para `operator`, `viewer` e `admin` inativo/arquivado.

6. **[app/Filament/Widgets/BackupStatusWidget.php:37-38](app/Filament/Widgets/BackupStatusWidget.php#L37-L38)** — **Gravidade:** baixa
   - **Problema:** Quando o log contém apenas linhas `ERRO` (ex.: primeiras execuções após a implantação falham, ou mais de 64 KB de erros seguidos), `$lastOk === null` (linha 37) dispara antes de `$last['status'] === 'ERRO'` (linha 38) e descarta `$last['message']`, escondendo a causa do erro atrás da descrição genérica.
   - **Correção:** Mesmo mantendo o título `'Nenhum backup concluído no log'` quando `$lastOk === null`, exibir `$last['message']` na descrição quando `$last !== null && $last['status'] === 'ERRO' && $last['message'] !== ''` (ou priorizar `$last['status'] === 'ERRO'` ajustando o teste da linha 71).

7. **[app/Filament/Widgets/BackupStatusWidget.php:76-80](app/Filament/Widgets/BackupStatusWidget.php#L76-L80)** — **Gravidade:** baixa
   - **Problema:** A validação de ida e volta `$at->format(DATE_ATOM) !== $m[1]` rejeita timestamps ISO 8601 válidos em UTC com sufixo `Z` (ex.: `2026-12-09T15:30:05Z`), porque `DATE_ATOM` formata UTC como `+00:00` e nunca como `Z`.
   - **Correção:** Normalizar `Z` final para `+00:00` antes da comparação de ida e volta (`$expected = str_ends_with($m[1], 'Z') ? substr($m[1], 0, -1).'+00:00' : $m[1];`) e comparar `$at->format(DATE_ATOM) !== $expected`.

8. **[app/Filament/Widgets/BackupStatusWidget.php:40](app/Filament/Widgets/BackupStatusWidget.php#L40)** — **Gravidade:** baixa
   - **Problema:** A linha 33 lê `$tz = config('app.timezone')` e usa `->timezone($tz)` na formatação, mas a linha 40 chama `now()->subWeekday()->startOfDay()` sem passar `$tz`. Se `config('app.timezone')` divergir do timezone padrão do PHP em tempo de execução ou em testes, o corte de atraso usa fuso diferente do exibido.
   - **Correção:** Usar `now($tz)->subWeekday()->startOfDay()`.

9. **[.env.example:67-81](.env.example#L67-L81)** — **Gravidade:** baixa
   - **Problema:** Divergência parcial com `GERAL-1` (`docs/revisao-guia/relatorio.md`): o bloco `COMPANY_*` (linhas 67-74) não avisa que valores com espaço (`COMPANY_NAME`, `COMPANY_ADDRESS`, `COMPANY_GUNSMITH_NAME`, etc.) exigem aspas duplas para o `phpdotenv` não falhar na subida; e o comentário de `BACKUP_LOG_PATH` (linha 80) não menciona o uso de aspas simples caso o caminho contenha espaço e `\` (como previsto em `GERAL-1`), nem informa o caminho padrão assumido quando deixado vazio (`C:\ProgramData\SistemaEstoque\logs\backup.log`), diferentemente das linhas 75 e 77.
   - **Correção:** Acrescentar no comentário das linhas 67-74 que valores com espaço vão entre aspas duplas, e atualizar a linha 80 para orientar sem aspas ou com aspas simples (`'...'`, se houver espaço) indicando o padrão quando vazio (`vazio = C:\ProgramData\SistemaEstoque\logs\backup.log`).

10. **[tests/Feature/Fase5/BackupStatusWidgetTest.php:16,92-119](tests/Feature/Fase5/BackupStatusWidgetTest.php#L16)** — **Gravidade:** baixa
    - **Problema:** Faltam cenários relevantes: (a) recuperação após falha (`ERRO` seguido de `OK` mais recente voltando a `success`), (b) leitura em sábado/domingo (validando `subWeekday()` contra sexta/quinta) e (c) cobertura do fallback de [config/backup.php](config/backup.php#L6) quando `BACKUP_LOG_PATH` está vazio/ausente, já que o `beforeEach` sempre sobrescreve `backup.log_path`.
    - **Correção:** Incluir testes para sequência `[ERRO, OK]`, execução simulada em sábado/domingo e validação de que [config/backup.php](config/backup.php) retorna `C:\ProgramData\SistemaEstoque\logs\backup.log` com `BACKUP_LOG_PATH` vazio ou ausente.

FIM DA REVISÃO
