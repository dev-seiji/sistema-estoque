# Instruções do projeto — Sistema Estoque

Sistema web de uma oficina de armeiro: controla as armas de clientes que entram e saem para manutenção (OS, termos, livro da PF, DPA-BASE). Fonte da verdade: `decisoes-arquitetura.md`, `DECISOES.md` (decisões D1 a D25), `docs/modelo-de-dados.md` e `docs/lgpd.md`. Se o código e esses documentos divergirem, valem os documentos.

## Stack (DECISOES.md D10)

- **PHP 8.4 Thread Safe** (não 8.5), Laravel 13, Filament 5, PostgreSQL 16, Apache 2.4 (Apache Lounge) com o PHP como módulo.
- Testes com **Pest 4** contra o PostgreSQL real, no banco `estoque_test` (nunca SQLite). Testes de navegador (Pest Browser + Playwright, D25) ficam em `tests/Browser`, fora da suíte padrão: `php artisan test tests/Browser`, depois do `ativar.ps1`.
- **Não instalar Laravel Boost** nem outro pacote, ferramenta ou versão de PHP sem autorização explícita do usuário. Trocar versão da stack exige nova decisão em `DECISOES.md`.

## Ambiente de desenvolvimento portátil (DECISOES.md D11)

Tudo fica dentro de `<pasta-do-projeto>`, a pasta que contém `sistema-estoque\` e `ambiente\`. **Não criar, instalar nem gravar nada fora dessa pasta.** Não há serviços do Windows nem PATH do sistema para o projeto.

| Ação | Comando (PowerShell 7) |
|---|---|
| Ligar o PATH e as variáveis só na sessão atual | `. ..\ambiente\ativar.ps1` |
| Ligar PostgreSQL e Apache | `pwsh -File ..\ambiente\iniciar.ps1` |
| Desligar | `pwsh -File ..\ambiente\parar.ps1` |

- Ferramentas em `..\ambiente\`: `php84`, `Apache24`, `pgsql` (dados em `pgdata`), `GnuPG`, `composer`. Cache do Composer, temporários e logs ficam em `..\ambiente\composer` e `..\ambiente\dados`.
- PostgreSQL 16 escuta só em `127.0.0.1`/`::1`, porta 5432. Bancos `estoque` e `estoque_test`, dono `estoque_user`.
- Apache em `http://localhost:8080` (só esta máquina). Configuração do projeto em `..\ambiente\Apache24\conf\extra\sistema-estoque.conf` (modelo em `deploy/windows/apache-sistema-estoque.portatil.conf`, com caminhos de exemplo; o do cliente é `apache-sistema-estoque.cliente.conf`).
- No PowerShell, versões com `^` vão entre aspas e com `--%`: `composer --% require "pacote:^1.0"`.
- **Não rodar `php artisan optimize` no desenvolvimento** (só no PC do cliente, Fase 5).

## Regras

- **Senhas e chaves nunca em comando, arquivo versionado ou log.** Quem digita é o usuário (`\password`, prompts interativos). O `.env` nunca vai para o Git; o `.env.example` vai sem senha.
- Não reiniciar o PC. Pedir autorização antes de instalar qualquer coisa.
- O PC do cliente segue a arquitetura 6.2 (serviços, `C:\php84`, `C:\apps\sistema-estoque`, conta `svc-estoque`); o ambiente portátil vale só para o desenvolvimento.
- Trabalho em branch (`fase-N`), commits pequenos, testes passando (`php artisan test`).
- **Sempre usar subagentes** (pedido do usuário em 09/12/2026): divida o trabalho de cada fase em partes independentes e entregue cada uma a um subagente, em paralelo, com um contrato que fixe nomes e assinaturas antes. O agente principal coordena, integra, roda a suíte e conduz a revisão (agy, depois Codex).
