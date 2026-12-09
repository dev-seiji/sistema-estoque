# HANDOFF — Sistema Estoque: Controle de Armas em Custódia para Manutenção (v2)

**Data:** 05/12/2026 (atualizado: Windows nativo e versões novas, D10; 07/12/2026: Fase 0 concluída em ambiente portátil, D11; 09/12/2026: Fases 1 a 4 concluídas, D13 a D17)
**Pasta do projeto:** `<pasta-do-projeto>/` (todos os documentos ficam aqui)

---

## 1. Contexto e Objetivo
O cliente é uma **oficina de armeiro**: recebe **armas de clientes para manutenção**, guarda e devolve ao dono. O sistema web registra **somente as armas que entram e saem**, sem estoque de peças, preços nem quantidades. Para isso ele tem:
- **ordem de serviço (OS)** por passagem da arma;
- **termo de recebimento** e **termo de entrega**;
- o **livro de entrada e saída** exigido pela Polícia Federal (Portaria 2.259/2011);
- controle do **lançamento manual no DPA-BASE** (Portaria DG/PF 19.109/2026);
- relatórios para a vistoria da PF.

Roda **nativo no Windows**, como serviços do Windows e sem Linux, WSL ou Docker, num **PC com Windows 11 Home e 16 GB de RAM** na oficina, com acesso pela rede local.

## 2. Documentos (fonte da verdade)
| Documento | Conteúdo |
|---|---|
| [decisoes-arquitetura.md](../decisoes-arquitetura.md) | Arquitetura v2: stack, fluxos de entrada, saída e estorno, locks, segurança, termos, relatórios, Windows nativo (instalação, serviços, agendador, atualização), backup e fases |
| [DECISOES.md](../DECISOES.md) | Decisões de negócio e premissas, com motivo e a marca **[confirmar com o cliente]** |
| [docs/modelo-de-dados.md](modelo-de-dados.md) | Tabelas, CHECKs, índices, triggers e ordem das migrations |
| [docs/lgpd.md](lgpd.md) | Dados guardados, base legal, acesso, prazo de guarda, mascaramento e resposta a incidentes |
| [docs/decisoes-arquitetura-v1.md](decisoes-arquitetura-v1.md) | v1 arquivada (estoque por quantidade). **Só para referência, não vale mais** |
| Guia passo a passo das Fases 0 a 5 (documento externo, fora do repositório) | Checklist de execução de cada fase, com verificações de pronto. Segue estes documentos; se divergir, valem os documentos |
| [docs/setup-docker-arquivado/](setup-docker-arquivado/README.md) | Compose, Dockerfile e script da versão com Docker e WSL2. **Arquivado em 05/12/2026, não vale mais** |

## 3. Estado Atual
- **Concluído:** arquitetura v2, decisões de negócio, modelo de dados e notas de LGPD, escritos e revisados pelo agy, e o guia passo a passo das Fases 0 a 5 (link na seção 2).
- **Fase 0 concluída nesta máquina em 07/12/2026**, em ambiente portátil dentro da pasta do projeto (`DECISOES.md` D11):
  - ferramentas em `ambiente\` (PHP 8.4.28 TS, Apache 2.4.71, PostgreSQL 16.16, Composer 2.11.3, GnuPG 2.5.24); ligar com `pwsh -File ambiente\iniciar.ps1`, desligar com `ambiente\parar.ps1`, e usar `. ambiente\ativar.ps1` antes de `php`, `composer` ou `psql`;
  - projeto em `sistema-estoque\` (Laravel 13.45, Filament 5.12), Git com commit em `main` e trabalho na branch `fase-0`;
  - o passo 5 (conta `svc-estoque` e permissões NTFS) e as verificações de serviço ficam para o PC do cliente, na Fase 5.
- **Fase 1 concluída em 07/12/2026** na branch `fase-1`: migrations, enums, Models, Observer, seeders e 28 testes; revisão em `sistema-estoque/docs/revisao-fase-1/resolucao.md`. Admin criado pelo seed interativo.
- **Fase 2 concluída em 07/12/2026** na branch `fase-2`: Actions de custódia, conciliação, 70 testes; revisão em `sistema-estoque/docs/revisao-fase-2/resolucao.md`; nova decisão D13.
- **Fase 3 concluída em 09/12/2026** na branch `fase-3`: Policies da matriz 4.1, telas, máscara para `viewer`, ações de custódia e DPA-BASE, 3 widgets, tema neutro (D14) e D15. Revisão: `docs/revisao-fase-3/resolucao.md`.
- **Fase 4 concluída em 09/12/2026** na branch `fase-4`: termos de recebimento e entrega (HTML e PDF, marca d'água de estorno), livro em PDF de até 31 dias com rubrica e páginas numeradas, 4 relatórios em CSV/XLSX/PDF com máscara para o `viewer`, página Relatórios, D16 e D17. São 675 testes, incluindo os pendentes da revisão (PDF dos históricos, entrega sem guia de retorno, botão de entrega após estorno, logo no cabeçalho). **Revisão:** subagente Claude (7 achados) e agy (8 achados), todos conferidos e corrigidos (`docs/revisao-fase-4/resolucao.md`). O Codex das Fases 3 e 4 fica para depois de 19/12/2026 (sem cota).
- **Fase 5 pronta (09/12/2026)** na branch `fase-5`: aviso de backup no painel do admin, `scripts/backup-db.ps1` e `restore-test.ps1` (PowerShell 5.1, retenção GFS e restauração testadas por `scripts/testar-backup.ps1`), roteiro `docs/implantacao.md`, treinamento, cartaz de privacidade, D18 e D19. São 706 testes. Revisão do agy em partes, aplicada (`docs/revisao-fase-5/resolucao.md`). **Falta:** testes do usuário no front e no back, o Codex (Fases 3 a 5, depois de 19/12/2026) e a implantação no PC do cliente. **Publicação:** o histórico foi reescrito sem dados pessoais e vai para o repositório público `dev-seiji/sistema-estoque` (o antigo `sistema-estoque` fica privado).
- **Revisão de cada bloco:** o agy revisa (bugs, falhas de permissão e vazamento de dado protegido) e o Codex confere a revisão do agy (`ambiente\scripts\revisar-fase.ps1`). A regra temporária "só Claude" valeu até 08/12/2026.
- O WSL e o Docker não foram instalados e saíram do plano (D9).

## 4. Resumo das Decisões Fechadas
- **Stack:** PHP 8.4 + Laravel 13 + Filament 5 + Blade + PostgreSQL 16 + **Apache 2.4 (Apache Lounge)**, com o PHP Thread Safe como módulo, **tudo nativo no Windows** como serviços (`DECISOES.md` D9; versões em D10).
- **Modelo:**
  - `owners` (CPF ou CNPJ; para CNPJ, nome e CPF do responsável);
  - `firearms` (ficha permanente, chave marca + série);
  - `service_orders` (OS com snapshots, CRAF, guia ou porte, dados da entrega e controle do DPA-BASE);
  - `firearm_movements` (o livro: imutável, protegido por trigger, um registro por entrada, saída ou estorno).
- **Regras-chave:**
  - **Só o dono retira**, conferido pelo CPF contra o `owner_snapshot`.
  - Uma arma por OS.
  - Arma sem série, ou com série ilegível ou raspada, não pode ser cadastrada.
  - **Só se estorna o último movimento da arma**, e só o `admin` estorna.
  - **Nada é apagado automaticamente.**
- **Concorrência:** a ordem de locks é a mesma em todas as operações: `firearms`, depois `service_orders`, depois `document_sequences`. Uma regra do banco garante no máximo uma OS aberta por arma.
- **Segurança e LGPD:**
  - papéis `admin`, `operator` e `viewer`, com dados mascarados para `viewer`;
  - `activity_log` sem dados sensíveis;
  - guarda mínima de 5 anos após a devolução;
  - aviso de privacidade no termo de recebimento.
- **Backup:** `pg_dump.exe` pelo Agendador de Tarefas às 12:30 e às 17:45, com retenção GFS 7/4/3 mais um backup anual por ano que nunca é apagado. É **cifrado com chave pública (gpg) antes de ir para a nuvem**, e a chave privada fica fora do PC.
- **Fora da v1 do sistema:** peças e insumos, valores e orçamento, fotos e scans, envio da arma a terceiros, migração do livro em papel, armas da própria oficina e retirada por terceiro com procuração (evolução já prevista no banco).

## 5. Premissas e Pendências Abertas
1. **Identidade visual do cliente não confirmada.** **Pendência aberta, não bloqueia a Fase 3:** o tema é neutro, com cor, logo e nome num único ponto de configuração (D14), para trocar depois sem mexer em telas.
2. **Regras da PF a confirmar com a DELEARM:**
   - se o livro físico ainda é exigido ou se o PDF impresso pelo sistema basta;
   - o prazo de guarda dos registros;
   - o rito para porte (cópia arquivada);
   - armas de órgãos públicos;
   - as datas de vigência da Portaria 19.109/2026 (`DECISOES.md` D1).
3. **Risco aceito: HTTP sem TLS na rede local**, desde que o **Wi-Fi de visitantes fique isolado** da rede dos PCs. Se não der para isolar, a solução é HTTPS no Apache (`mod_ssl`).
4. **Itens marcados [confirmar com o cliente]** em [DECISOES.md](../DECISOES.md) e [docs/lgpd.md](lgpd.md):
   - termo único para várias armas;
   - atendimento a órgãos públicos;
   - envio de armas a terceiros;
   - anexos de fotos e scans;
   - formato do livro;
   - armas que já estão na bancada no dia da implantação;
   - prazo de guarda;
   - isolamento do Wi-Fi;
   - canal do titular (e-mail ou WhatsApp);
   - responsável por incidentes de segurança;
   - PC roubado: ligar a Criptografia do dispositivo ou aceitar o risco residual (`docs/lgpd.md`);
   - validar as notas de LGPD com o contador ou advogado da oficina.

   **Nenhum deles bloqueia a Fase 0.**

## 6. Próximo Passo: Fase 0 (detalhes nas seções 6 e 8 de `decisoes-arquitetura.md`)
**Mudança de 05/12/2026 (`DECISOES.md` D9):** o sistema roda **nativo no Windows**, sem Linux, WSL ou Docker, por exigência do cliente.
- O WSL e o Docker **nunca chegaram a ser instalados**: o UAC foi cancelado duas vezes.
- Os arquivos de Docker que foram preparados estão arquivados em [docs/setup-docker-arquivado/](setup-docker-arquivado/README.md), só para referência.
- O `C:\Users\<usuario>\.wslconfig` criado em 04/12 **ficou obsoleto**. Foi mantido de propósito, porque não atrapalha.

1. **Criar as pastas** da tabela da seção 6.2 antes de tudo.
2. **Instalar**, em PowerShell como administrador e **com autorização do usuário antes**:
   - Visual C++ Redistributable 2015–2022 x64, na versão mais recente (VS17);
   - **PostgreSQL 16** (serviço `postgresql-x64-16`, ouvindo só em `localhost`);
   - **PHP 8.4 x64 Thread Safe** em `C:\php84`, no PATH do sistema, **reiniciando o Windows** depois;
   - Composer;
   - **Apache 2.4** (Apache Lounge): só extrair em `C:\Apache24`. A configuração vem no passo 4, depois do projeto;
   - Gpg4win.
   - O passo a passo e o `php.ini` estão na seção 6.2. O Git já está instalado nesta máquina; no PC do cliente, ele entra junto, antes do `git clone`. A senha do banco é definida com `\password estoque_user`, e o PostgreSQL é reiniciado depois de editar `postgresql.conf` e `pg_hba.conf`.
3. **Criar o projeto** em `C:\apps\sistema-estoque`, fora de `Documentos` e de pastas sincronizadas:
   - Laravel 13 e os pacotes da seção 7.2 de `decisoes-arquitetura.md`, inicializando o Filament (`filament:install --panels`) e o Pest (`.\vendor\bin\pest --init`);
   - o `.env` e o `.env.example` (sem a senha) como na 6.2, item 5; o `phpunit.xml` apontando para `estoque_test`; o `config/company.php` com as chaves `COMPANY_*` da seção 5.1;
   - o repositório Git com commit numa branch de trabalho;
   - copiar `decisoes-arquitetura.md`, `DECISOES.md` e `docs/` para dentro dele.
4. **Configurar o Apache** na porta 8080, como serviço `Apache2.4`, com o PHP como módulo (`php8apache2_4.dll`), conferindo com `C:\Apache24\bin\httpd.exe -t` (6.2, item 6).
5. **Conta e permissões na Fase 0** (seção 6.3):
   - conta `svc-estoque` sem privilégio de administrador, no grupo `Usuários`, com senha que não expira, rodando o Apache;
   - permissões NTFS (tabela da 6.3): **sem herança** em `C:\apps`, `C:\apps\sistema-estoque`, `C:\Backups`, `C:\php84`, `C:\Apache24`, `C:\ProgramData\SistemaEstoque` e `C:\Backups\SistemaEstoque`, porque a raiz do `C:\` dá Modificar a "Usuários autenticados";
   - para `svc-estoque`: só leitura no código e gravação em `storage\`, `bootstrap\cache\`, `C:\Apache24\logs\`, `C:\ProgramData\SistemaEstoque\` e `C:\Backups\SistemaEstoque\`.
   - **Ficam para a Fase 5:**
     - as tarefas do Agendador (`schedule:run` e backup), como `svc-estoque`, "estando o usuário conectado ou não";
     - o firewall da 8080 (perfil Privado e sub-rede local);
     - a conta Padrão no balcão e a Criptografia do dispositivo.
6. **Prova da Fase 0:** os serviços `Apache2.4` e `postgresql-x64-16` rodando, `php artisan --version` respondendo, migrations aplicadas e a página abrindo em `http://localhost:8080`.
7. **Ambiente de desenvolvimento:** também no Windows, com as mesmas versões e pastas do cliente. Os testes Pest rodam no PostgreSQL local, no banco `estoque_test`.
8. **Atualização manual** de PHP, Apache e PostgreSQL: uma conferência por mês, sempre com backup antes (seção 6.5).

## 7. Pontos de Atenção na Implementação
- A **FK circular** `firearms.open_service_order_id` <-> `service_orders.firearm_id` é criada sem a FK na migration 07, e a FK entra na 11.
- Os triggers do livro (imutabilidade e validação do estorno) entram na migration 10. Os testes Pest rodam contra PostgreSQL real.
- Os nomes técnicos `sistema-estoque` e `estoque*` foram mantidos de propósito (`DECISOES.md` D4).
- **Windows:**
  - o PHP precisa ser **Thread Safe**, com `extension_dir` definido no `php.ini`;
  - `C:\php84` precisa estar no **PATH do sistema**, com reinício do Windows, senão o Apache não carrega `pdo_pgsql` e `intl`;
  - os scripts chamam `pg_dump`, `gpg` e `php` pelo caminho completo;
  - arquivos criados pelo administrador em `storage\` e `bootstrap\cache\` precisam herdar a permissão de gravação de `svc-estoque`.
