<p align="center"><img src="docs/img/banner-pt-BR.png" width="100%" alt="sistema-estoque: custódia de armas"></p>

<p align="center"><b>Toda arma que entra. Toda arma que sai. Tudo registrado.</b></p>

<p align="center">Custódia de armas para oficinas de armeiro: toda arma que entra para manutenção ganha uma ordem de serviço.<br>Ela só volta para o dono, e cada movimento vai para um livro que não pode ser editado.</p>

<p align="center">
  <img src="https://img.shields.io/badge/Windows-11-334155?style=flat-square&labelColor=0f172a" alt="Windows 11">
  <img src="https://img.shields.io/badge/PHP-8.4-334155?style=flat-square&logo=php&logoColor=white&labelColor=0f172a" alt="PHP 8.4">
  <img src="https://img.shields.io/badge/Laravel-13-334155?style=flat-square&logo=laravel&logoColor=white&labelColor=0f172a" alt="Laravel 13">
  <img src="https://img.shields.io/badge/license-MIT-334155?style=flat-square&labelColor=0f172a" alt="licença MIT">
  <img src="https://img.shields.io/badge/built%20with-Claude%20Code-C99A1E?style=flat-square&labelColor=0f172a" alt="Feito com o Claude Code">
</p>

<p align="center"><a href="README.md">🇺🇸 English</a> · 🇧🇷 Português</p>

<p align="center"><b><a href="#funcionalidades">Funcionalidades</a> &nbsp;|&nbsp; <a href="#como-começar">Como começar</a> &nbsp;|&nbsp; <a href="#privacidade">Privacidade</a> &nbsp;|&nbsp; <a href="#como-foi-feito">Como foi feito</a> &nbsp;|&nbsp; <a href="#licença">Licença</a></b></p>

O sistema-estoque é um sistema web, feito com Laravel e Filament, que controla as armas de clientes numa oficina de armeiro.
Ele registra só o que entra e o que sai: sem estoque de peças, sem preços, sem quantidades.

> [!NOTE]
> Feito com vibe coding junto com o Claude Code e construído por fases: ainda não há instalador. Rode a partir do código (veja [Como começar](#como-começar)); para instalar no PC da oficina, siga o roteiro de implantação em [`docs/implantacao.md`](docs/implantacao.md).

**Estágio atual: Fase 5 concluída (backup, teste de restauração e roteiro de implantação), mais um QA geral; a próxima é a instalação na oficina** — as notas completas ficam no [CHANGELOG.md](CHANGELOG.md) (em inglês).

O nome diz o que ele faz: cada arma está *presente* na oficina ou não está.

## Como foi feito

O sistema-estoque é um projeto para uma oficina de armeiro, feito com vibe coding junto com o Claude ([Claude Code](https://claude.com/claude-code)).
Eu descrevia o que a oficina precisava em linguagem simples, conferia cada fase e aprovava cada mudança; o Claude escrevia o código.
No caminho:

- seis fases, do modelo de dados à instalação na oficina, cada uma na sua branch (as Fases 0 a 5 estão prontas, veja o [CHANGELOG.md](CHANGELOG.md));
- toda mudança passa pelo `php artisan test`: 794 testes automáticos contra um PostgreSQL de verdade (o livro imutável, a
  conciliação, a matriz de permissões de cada papel, o mascaramento de dados…);
- cada regra escrita com o seu motivo no `DECISOES.md` (decisões D1 a D25), antes de qualquer código;
- integridade garantida pelo próprio banco, com CHECKs, índices parciais e triggers, e não só pelo app.

É código aberto, sob a licença MIT, e roda com software livre: PHP, PostgreSQL e Apache, direto no Windows. Ainda não há
instalador: rode a partir do código (veja Como começar).

## Funcionalidades

### Custódia

- **Entrada, saída e estorno com ordem de serviço.** Cada passagem de uma arma pela oficina abre uma OS, numerada por sequência própria, e a arma só pode sair para o dono cadastrado. Entrar duas vezes ou sair sem estar presente é recusado.
- **Um livro de movimentos imutável.** Toda entrada e saída vira um registro que não pode ser editado nem apagado. Um erro se corrige com **estorno**, que cria um novo registro em vez de reescrever o antigo.
- **Conciliação diária.** O comando `firearms:reconcile`, agendado para todo dia ao meio-dia, confere se o estado de cada arma bate com o livro e com as OS abertas. O `--dry-run` só confere, sem gravar nada.

### Termos e relatórios

- **Termos de recebimento e de entrega.** Cada OS imprime o termo de recebimento na entrada e o de entrega na saída, na tela ou em PDF, com o cabeçalho legal da oficina.
- **O livro, por período.** O livro de entrada e saída de qualquer período, em CSV ou XLSX, ou em PDF de até 31 dias.
- **Relatórios para a vistoria.** Armas presentes na oficina, histórico de um proprietário e histórico de um número de série, em CSV, XLSX ou PDF, numa única página de Relatórios.

### Cadastros

- **Proprietários e armas.** Validação de CPF/CNPJ e arquivamento em vez de exclusão. O administrador pode restaurar o que foi arquivado.
- **Controle do DPA-BASE.** Cada OS mostra se a entrada e a saída já foram lançadas no DPA-BASE, o sistema da Polícia Federal, e aponta correções pendentes.

### O painel

- **Um painel administrativo em Filament.** Widgets de armas presentes na oficina, lançamentos pendentes no DPA-BASE, alertas de conciliação e, para o administrador, o estado do backup.
- **Três papéis de acesso.** Administrador, operador e consulta, com cada ação do painel checada por uma Policy.
- **Um registro de atividades.** Quem fez o quê e quando, consultável pelo administrador.
- **Página Movimentação.** Entradas e saídas em 7 dias, 30 dias ou 12 meses, com cartões dos últimos 30 dias.
- **Pedido de acesso.** O "Não tem login? Faça aqui" do login cria uma conta desativada e sem papel; o administrador libera e define a senha em Usuários. Não há recuperação de senha por e-mail: quem esquece pede ao administrador.
- **A cara da oficina.** Nome, logo e cor principal vêm do `.env`, com um tema neutro quando estão vazios.

### Backup

- **Backup diário cifrado.** O `scripts/backup-db.ps1`, rodado pelo Agendador de Tarefas do Windows, empacota o dump do banco, o `.env` e o `storage/app`, cifra tudo com GPG e guarda 7 dias úteis, 4 semanas, 3 meses e uma cópia por ano. Uma cópia pode ir para uma pasta sincronizada, como o OneDrive.
- **Teste de restauração.** O `scripts/restore-test.ps1` restaura um backup num banco descartável e confere, porque backup só vale depois de restaurado.
- **Aviso no painel.** O administrador vê um cartão vermelho quando o último backup falhou, está atrasado ou o log sumiu.

### Papéis lado a lado

| | Administrador | Operador | Consulta |
|---|---|---|---|
| **Ver proprietários, armas, OS e o livro** | Sim | Sim | Sim |
| **Cadastrar proprietários e armas, abrir e dar saída em OS** | Sim | Sim | Não |
| **Marcar lançamentos no DPA-BASE** | Sim | Sim | Não |
| **Imprimir termos e o livro** | Sim | Sim | Não |
| **Baixar relatórios** | Sim | Sim | Alguns, só em CSV ou XLSX |
| **Editar ou estornar uma OS** | Sim | Não | Não |
| **Arquivar, restaurar e apagar dados de contato** | Sim | Não | Não |
| **Gerenciar usuários e ver o registro de atividades** | Sim | Não | Não |
| **Dados pessoais** | Visíveis | Visíveis | Mascarados |

**Qual escolher?** Quem atende no balcão: Operador. Quem responde pela oficina: Administrador. Quem só precisa olhar, como o contador: Consulta.

## Privacidade

- Pensado para a LGPD: CPF, CNPJ e outros dados pessoais aparecem mascarados para o perfil de consulta e para quem não tem papel, e ficam fora do registro de atividades.
- O administrador pode apagar os dados de contato de um proprietário a pedido dele, desde que não haja OS aberta.
- Imprimir ou baixar o livro fica no registro de atividades, só com o período, e o perfil de consulta nunca recebe o livro.
- Tudo fica no PC da oficina, no PostgreSQL, acessado pela rede local. A senha do banco e a chave da aplicação ficam no `.env`, nunca no Git.

## Como começar

### Requisitos

- PHP 8.4 com as extensões `pdo_pgsql`, `intl`, `mbstring`, `fileinfo` e `zip` (além das que o Composer pedir)
- Composer e PostgreSQL 16

### Instalar e abrir

1. Crie o usuário `estoque_user` e o banco `estoque` no PostgreSQL, com `estoque_user` como dono.
2. Instale o projeto e preencha o `DB_PASSWORD` do `.env` com a senha desse usuário:

   ```bash
   composer install
   cp .env.example .env
   php artisan key:generate
   ```

3. Crie as tabelas, os papéis de acesso e o primeiro administrador (o seed pede nome, e-mail e uma senha de no mínimo 12 caracteres, e não grava nada disso em arquivo):

   ```bash
   php artisan migrate
   php artisan db:seed
   ```

4. Opcional: preencha as variáveis `COMPANY_*` do `.env`, lidas em [`config/company.php`](config/company.php). O painel usa o nome, o logo e a cor, e os termos e relatórios levam o cabeçalho legal e o contato de privacidade. O painel é sempre escuro e o botão principal é sempre branco; a `COMPANY_PRIMARY_COLOR` (opcional, entre aspas) só tinge o foco, os links, a bolinha da etiqueta "aberta" e a faixa dos PDFs. Vazia, fica o cinza neutro.
5. Suba o servidor e abra `http://localhost:8080/admin`:

   ```bash
   php artisan serve --port=8080
   ```

> [!TIP]
> O painel fica em `/admin`, e o endereço raiz leva até ele. Entre com o administrador que o seed criou.

> [!IMPORTANT]
> O `estoque_user` precisa ser **dono** do banco. Sem isso, o PostgreSQL 15 em diante não deixa criar tabelas e o `migrate` falha com `permission denied for schema public`.

Para conferir tudo depois de uma mudança, rode `php artisan test`: 794 testes num banco separado, o `estoque_test`, também com o `estoque_user` como dono.

> [!WARNING]
> Os testes precisam do PostgreSQL de verdade (o SQLite não é usado, porque o sistema depende de CHECKs, índices parciais e
> triggers), e o `phpunit.xml` aponta para o `estoque_test`, nunca para o `estoque`. Não rode duas suítes ao mesmo tempo:
> cada rodada recria as tabelas e quebra a outra.

## Estrutura do projeto

| Caminho | O que é |
|---|---|
| `app/Actions/Custody/` | Entrada, saída, estorno e conciliação, o único caminho para gravar no livro |
| `app/Models/` | Proprietários, armas, OS, movimentos, conciliações e usuários |
| `app/Observers/` | Mantém o livro só de inclusão |
| `app/Policies/` | Uma Policy por model, seguindo a matriz de permissões |
| `app/Filament/Resources/` | Telas do painel: proprietários, armas, OS, usuários e registro de atividades |
| `app/Filament/Widgets/` | Widgets do painel inicial |
| `app/Filament/Pages/` | A página de Relatórios |
| `app/Http/Controllers/` | Impressão dos termos e download dos relatórios |
| `app/Exports/` | O livro e os relatórios, em CSV, XLSX ou PDF |
| `app/Support/` | Mascaramento de dados pessoais e utilitários de CPF/CNPJ |
| `app/Console/Commands/` | `firearms:reconcile` |
| `config/company.php` | Dados da oficina, lidos do `.env` |
| `database/migrations/` | Tabelas, CHECKs, índices parciais e triggers |
| `database/seeders/` | Papéis, permissões e o primeiro administrador |
| `tests/Feature/` | Testes automáticos (Pest), rodados pelo `php artisan test` |
| `scripts/` | Backup e teste de restauração (Windows PowerShell 5.1) |
| `deploy/windows/` | Exemplos de configuração do Apache e do `php.ini` |
| `docs/` | Modelo de dados, notas de LGPD, roteiro de implantação e treinamento |

## Paleta

O banner e os selos do README usam tons de cinza-azulado com um detalhe em latão, a cor do estojo de um cartucho. O painel em si é preto fosco (D24).

| Papel | Onde | Hex |
|---|---|---|
| Painel | Fundo, cartões e botão principal (`public/css/painel.css`) | `#0A0A0A`, `#171717`, `#FAFAFA` |
| Cinza-azulado | Selos | `#334155` |
| Azul-marinho | Fundo do banner, rótulo dos selos | `#0F172A` |
| Latão, detalhes | Subtítulo e setas do ícone no banner, selo do Claude Code | `#C99A1E` |
| Texto no escuro | Nome no banner | `#FFFFFF` |

## Agradecimentos

- O [Laravel](https://laravel.com) e o [Filament](https://filamentphp.com), pelo framework e pelo painel administrativo
- A [Spatie](https://spatie.be), pelo laravel-permission e pelo laravel-activitylog
- O [Dompdf](https://github.com/dompdf/dompdf) e o [OpenSpout](https://github.com/openspout/openspout), pelos PDFs e planilhas
- O [Pest](https://pestphp.com), pelos testes
- O [Claude Code](https://claude.com/claude-code), o par de programação com IA com quem este sistema foi feito com vibe coding

## Como contribuir

Relatos de bug e sugestões são bem-vindos como issues; pull requests de código não são aceitos por enquanto.
Falhas de segurança: avise em particular, não em issue pública.

## Licença

[MIT](LICENSE).

---

<p align="center"><img src="docs/img/banner-pt-BR.png" width="420" alt="sistema-estoque"></p>

<p align="center"><b><a href="#funcionalidades">Funcionalidades</a> · <a href="#como-começar">Como começar</a> · <a href="CHANGELOG.md">CHANGELOG</a> · <a href="LICENSE">Licença MIT</a></b></p>

<p align="center"><sub>Feito com ♥ e o Claude Code · <a href="#readme">↑ voltar ao topo</a></sub></p>
