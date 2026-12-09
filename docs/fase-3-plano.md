# Fase 3: plano (Policies e painel Filament)

**Estado em 09/12/2026:** concluída na branch `fase-3`. Os 4 critérios de pronto estão cobertos por testes (605 passando). Revisão do agy com 23 achados, todos conferidos e corrigidos (`docs/revisao-fase-3/resolucao.md`). O Codex ficou sem cota até 19/12/2026 e a conferência foi feita por subagentes Claude. Contrato da divisão: `docs/fase-3-contrato.md`.

Fonte da verdade: `decisoes-arquitetura.md` (4.1 a 4.4, 5.2, 5.3), `docs/lgpd.md` (lista única e mascaramento), `DECISOES.md` (D13, D14), blocos F3-001 a F3-067 em `docs/revisao-guia/blocos.md` e os ajustes F3 em `docs/revisao-guia/relatorio.md` (F3-004, 057, 058, 060, 061, 062, 063, 064, 065, 067).

## Escopo
- **Policies da matriz 4.1** para os 3 papéis: `OwnerPolicy`, `FirearmPolicy`, `ServiceOrderPolicy`, `UserPolicy`, `ActivityPolicy` (registrada à mão, o model é do pacote) e `FirearmMovementPolicy` só de leitura. Todos os métodos que o Filament consulta, inclusive `restoreAny`, `deleteAny` e `forceDelete` (bloqueado quando há histórico).
- **Telas:** `OwnerResource`, `FirearmResource`, `ServiceOrderResource`, `UserResource` e `ActivityLogResource` (só leitura, só `admin`). Sem `DeleteAction` nem `DeleteBulkAction` para OS e movimentos.
- **Máscara para o `viewer`** em tabelas, telas de detalhe (infolist, nunca formulário desabilitado), widgets, busca global, filtros e exportações: CPF `***.456.789-**`; CNPJ, série e demais documentos só com os 4 últimos caracteres; telefone, e-mail e endereço ocultos; snapshots JSONB também.
- **Ações:** entrada (formulário que cadastra o dono novo antes e oferece "nova OS para o mesmo dono"), saída, estorno com motivo, "Estornar e Duplicar", "Lançado no DPA-BASE" (entrada e saída separadas) e "Corrigido no DPA-BASE". Cada ação só aparece quando faz sentido e quando a Policy permite.
- **Ação do `admin` para apagar telefone, e-mail e endereço** de um dono a pedido, só sem OS aberta, registrando só o evento.
- **3 widgets:** `FirearmsPresentWidget`, `DpaBasePendingWidget` (a mais antiga primeiro) e `ReconciliationAlertWidget` (só `admin`). Tirar o `FilamentInfoWidget`.
- **Filtros** da arquitetura 5.3, com o termo normalizado (série em maiúsculas sem espaço; CPF/CNPJ reduzido a dígitos).
- **Auditoria:** `custody.dpa_base_marked`, `custody.dpa_base_fixed`, `auth.login` e `auth.failed` (só id do usuário e IP, nunca as credenciais).
- **Login:** limite de 5 tentativas por minuto (já vem no Filament 5, só testar); usuário desativado ou arquivado sem acesso na hora.
- **Herdado da Fase 2:** "Restaurar" do `admin` (D13) e `maxLength` igual ao da coluna em todos os campos.
- **Tema neutro (D14):** cor, logo e nome num único ponto (`config/company.php` + `AdminPanelProvider`), com padrão neutro. **Pendência aberta:** identidade visual aguardando a identidade visual do cliente.

## Como trabalhar
- **Sempre com subagentes** (regra do `AGENTS.md`): partes independentes em paralelo, por exemplo: (A) Policies e testes de permissão; (B) Resources, telas e ações; (C) widgets, tema e eventos de login. Um contrato fixa nomes e assinaturas antes, como na Fase 2.
- Ao fechar cada bloco, o agy revisa (bugs, falhas de permissão e vazamento de dado protegido) e o Codex confere a revisão do agy (`ambiente\scripts\revisar-fase.ps1`). As correções apontadas são aplicadas.

## A fase só termina quando
1. Os testes cobrem cada permissão nos 3 papéis.
2. Nenhum dado protegido aparece sem máscara para o `viewer`: CPF e série, também em exportação, busca, filtros e páginas de detalhe (inclusive no HTML/estado do Livewire).
3. Usuário desativado ou arquivado não consegue entrar.
4. As operações funcionam pelas telas, com erros de negócio exibidos como aviso e nunca como erro 500.

## Entrega
- A saída da suíte completa de testes passando.
- O resumo das revisões do agy e do Codex, com o que foi corrigido.
- O commit na branch `fase-3`.
