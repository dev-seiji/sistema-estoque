<p align="center"><img src="docs/img/banner-pt-BR.png" width="100%" alt="sistema-estoque: custódia de armas"></p>

<p align="center"><b>Toda arma que entra. Toda arma que sai. Tudo registrado.</b></p>

<p align="center">Custódia de armas para oficinas de armeiro: toda arma que entra para manutenção ganha uma ordem de serviço.<br>Ela só volta para o dono, e cada movimento vai para um livro que não pode ser editado.</p>

<p align="center">
  <img src="https://img.shields.io/badge/Windows-11-334155?style=flat-square&labelColor=0f172a" alt="Windows 11">
  <img src="https://img.shields.io/badge/license-MIT-334155?style=flat-square&labelColor=0f172a" alt="licença MIT">
  <img src="https://img.shields.io/badge/built%20with-Claude%20Code-C99A1E?style=flat-square&labelColor=0f172a" alt="Feito com o Claude Code">
  <img src="https://img.shields.io/badge/projeto-portf%C3%B3lio-334155?style=flat-square&labelColor=0f172a" alt="Projeto de portfólio">
</p>

<p align="center">
  <img src="https://img.shields.io/badge/PHP-8.4-334155?style=flat-square&labelColor=0f172a&logo=php&logoColor=white" alt="PHP 8.4">
  <img src="https://img.shields.io/badge/Laravel-13-334155?style=flat-square&labelColor=0f172a&logo=laravel&logoColor=white" alt="Laravel 13">
  <img src="https://img.shields.io/badge/Filament-5-334155?style=flat-square&labelColor=0f172a" alt="Filament 5">
  <img src="https://img.shields.io/badge/PostgreSQL-16-334155?style=flat-square&labelColor=0f172a&logo=postgresql&logoColor=white" alt="PostgreSQL 16">
  <img src="https://img.shields.io/badge/Pest-4-334155?style=flat-square&labelColor=0f172a" alt="Pest 4">
</p>

<p align="center"><a href="README.md"><img src="docs/img/flag-us.png" height="14" alt=""> English</a> · <img src="docs/img/flag-br.png" height="14" alt=""> Português</p>

<p align="center"><b><a href="#por-que-foi-feito-assim">Por que foi feito assim</a> &nbsp;|&nbsp; <a href="#telas">Telas</a> &nbsp;|&nbsp; <a href="#funcionalidades">Funcionalidades</a> &nbsp;|&nbsp; <a href="#como-começar">Como começar</a> &nbsp;|&nbsp; <a href="#como-usar-na-sua-oficina">Como usar na sua oficina</a> &nbsp;|&nbsp; <a href="#privacidade">Privacidade</a> &nbsp;|&nbsp; <a href="#licença">Licença</a></b></p>

O sistema-estoque é um sistema web, feito com Laravel e Filament, que controla as armas de clientes numa oficina de armeiro.
Ele registra só o que entra e o que sai: sem estoque de peças, sem preços, sem quantidades.

> [!NOTE]
> Construído por fases com o Claude Code: ainda não há instalador. Rode a partir do código (veja [Como começar](#como-começar)); para instalar no PC da oficina, configure a sua identidade em [Como usar na sua oficina](#como-usar-na-sua-oficina) e siga o roteiro em [`docs/implantacao.md`](docs/implantacao.md).

**Estágio atual: pronto para implantação ou avaliação local** — produto sem marca com as Fases 0 a 5 concluídas, QA geral, visual preto fosco, dados de demonstração e guia de configuração por oficina. As notas completas ficam no [CHANGELOG.md](CHANGELOG.md) (em inglês).

O nome diz o que ele faz: cada arma está *presente* na oficina ou não está.

## Por que foi feito assim

O sistema-estoque é código aberto sob a licença MIT e roda nativamente no Windows com software livre: **PHP 8.4, PostgreSQL 16 e Apache** (sem Docker nem WSL). Cada mudança passa por **849 testes automáticos** contra um PostgreSQL de verdade (`estoque_test`), e cada regra técnica e de negócio fica registrada com o seu motivo em [`DECISOES.md`](DECISOES.md) (**D1 a D39**).

Quatro decisões arquiteturais moldam o sistema inteiro:

1. **Livro imutável e correção só por estorno (D8, D20).** A tabela `firearm_movements` é somente inserção, com triggers de banco bloqueando `UPDATE`, `DELETE` e `TRUNCATE`. Erros são corrigidos apenas criando um novo lançamento de estorno no último movimento da arma, preservando `delivery_snapshot` e sinalizando automaticamente a pendência de correção no DPA-BASE.
2. **Privacidade / LGPD por desenho (D15, D20).** CPF, CNPJ, telefone, CRAF, guia e número de série ficam mascarados para o papel de consulta (`viewer`), que só busca campos mascarados pelo valor inteiro (evitando reconstrução caractere a caractere) e não busca CPF/CNPJ (D30), nunca recebe o livro completo e mantém dados pessoais fora do `activity_log`.
3. **Integridade no banco e testes contra PostgreSQL real (D10, D25).** Os 849 testes rodam em `estoque_test` (nunca SQLite) para exercitar constraints `CHECK`, índices parciais únicos (`uq_service_orders_one_open_per_firearm`), locks de concorrência e triggers de verdade, complementados por testes de navegador (Pest Browser + Playwright).
4. **Produto único sem marca e sem build de frontend na oficina (D14, D18, D24, D27, D28).** Um único repositório serve tanto ao portfólio quanto às oficinas reais (`git clone` / `git pull --ff-only` + `composer install --no-dev`), com CSS estático em `public/css/painel.css` (sem Vite nem npm no PC do cliente) e toda a identidade vinda do `.env` e de `public/images/` fora do Git.

## Telas

Todas as telas abaixo usam dados fictícios gerados para a **"Oficina Exemplo"** (via `DemoSeeder`).

**Tela de login** — visual preto fosco e pedido de acesso sem senha.

![Tela de login](docs/img/tela-login.png)

**Painel inicial** — armas na oficina, pendências no DPA-BASE, conciliação diária e status do backup em verde.

![Painel inicial](docs/img/tela-painel.png)

**Movimentação (`/admin/movimentacao`)** — cartões comparativos de 30 dias e gráfico de entradas e saídas.

![Página Movimentação](docs/img/tela-movimentacao.png)

**Ordem de serviço: seções DPA-BASE e Livro** — histórico imutável com entrada, saída e estorno da saída.

![Seções DPA-BASE e Livro na ordem de serviço](docs/img/tela-os-livro.png)

**Relatórios (`/admin/relatorios`)** — armas presentes, livro por período e históricos por proprietário e número de série.

![Página Relatórios](docs/img/tela-relatorios.png)

**Livro de Entrada e Saída (PDF)** — cabeçalho legal configurável, numeração de páginas e campo de rubrica.

![Página do Livro de Entrada e Saída em PDF](docs/img/livro-pdf.png)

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
- **A cara da oficina.** Nome, logo e cor de destaque vêm do `.env`, com um tema neutro quando estão vazios.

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

4. Opcional: personalize o nome, o cabeçalho legal, o logo e a cor de destaque da oficina no `.env` — veja [Como usar na sua oficina](#como-usar-na-sua-oficina).
5. Suba o servidor e abra `http://localhost:8080/admin`:

   ```bash
   php artisan serve --port=8080
   ```

> [!TIP]
> O painel fica em `/admin`, e o endereço raiz leva até ele. Entre com o administrador que o seed criou.

> [!IMPORTANT]
> O `estoque_user` precisa ser **dono** do banco. Sem isso, o PostgreSQL 15 em diante não deixa criar tabelas e o `migrate` falha com `permission denied for schema public`.

### Dados de demonstração local (`DemoSeeder`)

Para avaliar o sistema localmente com dados fictícios realistas (proprietários, armas, OS abertas, entregues e estornadas, pendências de DPA-BASE e histórico de movimentação), rode o `DemoSeeder` num banco **vazio** em vez do `php artisan db:seed`:

```bash
php artisan migrate
php artisan db:seed --class=DemoSeeder
```

Travas de segurança do `DemoSeeder`:

- **Aborta sempre em produção** (`APP_ENV=production`), mesmo com `--force`.
- **Recusa rodar se o banco já tiver registros**, evitando misturar dados fictícios com dados reais.
- **Nunca é chamado pelo `DatabaseSeeder`** — só roda quando invocado explicitamente.
- **Dados fixos em PHP** (sem Faker nem factories), funcionando mesmo após `composer install --no-dev`.
- **Pede a senha no terminal** (mínimo de 12 caracteres) para os três usuários de demonstração: `admin@oficina-exemplo.test`, `operador@oficina-exemplo.test` e `consulta@oficina-exemplo.test`. Cada conta cadastra a verificação em dois passos (app autenticador, como o Google ou o Microsoft Authenticator) no primeiro login (D31).
- **Termina executando a conciliação** (`ReconcileFirearmsAction`), para o painel já abrir com a conciliação em verde.

### Testes

Para conferir tudo depois de uma mudança, rode `php artisan test`: **849 testes** num banco separado, o `estoque_test`, também com o `estoque_user` como dono. Para rodar os testes de navegador (Pest Browser + Playwright, apenas no desenvolvimento), use `php artisan test tests/Browser`.

> [!WARNING]
> Os testes precisam do PostgreSQL de verdade (o SQLite não é usado, porque o sistema depende de CHECKs, índices parciais e
> triggers), e o `phpunit.xml` aponta para o `estoque_test`, nunca para o `estoque`. Não rode duas suítes ao mesmo tempo:
> cada rodada recria as tabelas e quebra a outra.

## Como usar na sua oficina

Cada oficina configura a própria identidade e os dados legais exclusivamente pelo `.env` (lidos em [`config/company.php`](config/company.php)) e por um arquivo local de logo — sem alterar nenhum arquivo do código-fonte.

### Variáveis `COMPANY_*`

| Variável | Onde aparece | Padrão neutro quando vazia |
|---|---|---|
| `COMPANY_NAME` | Menu lateral do painel, tela de login, aba do navegador, páginas de erro, termos, livro e PDFs | `APP_NAME` (`Sistema Estoque`) |
| `COMPANY_CNPJ` | Cabeçalho legal dos termos, do livro e dos relatórios em PDF | `(não configurado)` |
| `COMPANY_ADDRESS` | Cabeçalho legal dos termos, do livro e dos relatórios em PDF | `(endereço não configurado)` |
| `COMPANY_PHONE` | Cabeçalho legal dos termos, do livro e dos relatórios em PDF | Omitido |
| `COMPANY_GUNSMITH_NAME` | Cabeçalho legal ("Armeiro responsável") dos termos, do livro e dos PDFs | `(não configurado)` |
| `COMPANY_GUNSMITH_PF_LICENSE` | Cabeçalho legal ("Credenciamento PF") dos termos, do livro e dos PDFs | `(não configurado)` |
| `COMPANY_PRIVACY_CONTACT` | Linha de contato de privacidade (LGPD) nos termos de recebimento e entrega | `(canal não configurado)` |
| `COMPANY_SUPPORT_WHATSAPP` | Link de WhatsApp do administrador no aviso de "Pedir acesso" (só dígitos, com DDI e DDD, ex.: `5511999999999`) | Sem o link |
| `COMPANY_LOGO_PATH` | Menu lateral (ao lado do nome), tela de login, ícone da aba, termos e PDFs (caminho relativo a `public/`, ex.: `images/logo.png`) | Apenas o nome da oficina, sem imagem quebrada |
| `COMPANY_LOADING_PATH` | Animação opcional da tela de abertura após o login (caminho relativo a `public/`, ex.: `images/abertura.mp4` ou `.webp`, D29) | Animação em CSS com `COMPANY_LOGO_PATH` ou nome da oficina |
| `COMPANY_PRIMARY_COLOR` | Foco, links, indicador de OS "aberta" e faixa dos PDFs (hex entre aspas, ex.: `"#1e293b"`) | Cinza neutro (`#334155` nos PDFs) |

### Logo em `public/images/`

Salve o arquivo localmente em `public/images/` (por exemplo, `public/images/logo.png`) e aponte `COMPANY_LOGO_PATH=images/logo.png` no `.env`. A pasta `/public/images/*` é ignorada no `.gitignore` para nunca gerar conflito nem quebrar `git pull --ff-only` nas atualizações. Se o arquivo não existir ou o caminho for inválido (URL, caminho absoluto ou `..`), o painel e os PDFs exibem apenas o nome da oficina, sem imagem quebrada (D28).

### Regras de aspas do `.env`

- **Valores com espaço** vão entre **aspas duplas**: `COMPANY_NAME="Minha Oficina"`.
- **`COMPANY_PRIMARY_COLOR`** vai **entre aspas**: `COMPANY_PRIMARY_COLOR="#1e293b"` — senão o `#` é tratado como comentário.
- **Caminhos Windows com `\`** (como `BACKUP_LOG_PATH`) vão **sem aspas** ou entre **aspas simples** (`'C:\ProgramData\SistemaEstoque\logs\backup.log'`) — **nunca aspas duplas**, porque dentro delas o `\` vira caractere de escape.

### Painel sempre escuro (D24)

O painel é sempre preto fosco, sem botão de troca de tema e com o botão principal sempre branco, garantindo contraste independente da cor configurada. A `COMPANY_PRIMARY_COLOR` tinge apenas foco, links, o indicador de OS "aberta" e a faixa dos PDFs (vazia = cinza neutro).

### Produção e cache de configuração (D14)

O código lê `config('company.*')`, nunca `env()` diretamente. Toda vez que editar o `.env` em produção, rode:

```bash
php artisan optimize
```

Nunca rode `php artisan optimize` no desenvolvimento (o cache de configuração esconde mudanças no `.env` até ser limpo).

Para o roteiro completo de implantação no PC da oficina (Windows + Apache + PostgreSQL + conciliação agendada + backup cifrado com GPG), siga [`docs/implantacao.md`](docs/implantacao.md).

## Estrutura do projeto

| Caminho | O que é |
|---|---|
| `app/Actions/Custody/` | Entrada, saída, estorno e conciliação, o único caminho para gravar no livro |
| `app/Models/` | Proprietários, armas, OS, movimentos, conciliações e usuários |
| `app/Observers/` | Mantém o livro só de inclusão |
| `app/Policies/` | Uma Policy por model, seguindo a matriz de permissões |
| `app/Filament/Resources/` | Telas do painel: proprietários, armas, OS, usuários e registro de atividades |
| `app/Filament/Widgets/` | Widgets do painel inicial |
| `app/Filament/Pages/` | Páginas de Relatórios e Movimentação |
| `app/Http/Controllers/` | Impressão dos termos e download dos relatórios |
| `app/Exports/` | O livro e os relatórios, em CSV, XLSX ou PDF |
| `app/Support/` | Mascaramento de dados pessoais, utilitários de CPF/CNPJ e validação de caminho do `CompanyLogo` |
| `app/Console/Commands/` | `firearms:reconcile` |
| `config/company.php` | Dados da oficina, lidos do `.env` |
| `database/migrations/` | Tabelas, CHECKs, índices parciais e triggers |
| `database/seeders/` | Papéis, permissões, primeiro administrador e `DemoSeeder` para avaliação local |
| `tests/Feature/` | Testes automáticos (Pest), rodados pelo `php artisan test` |
| `tests/Browser/` | Testes de navegador (Pest Browser + Playwright), rodados por `php artisan test tests/Browser` |
| `scripts/` | Backup e teste de restauração (Windows PowerShell 5.1) |
| `deploy/windows/` | Exemplos de configuração do Apache e do `php.ini` |
| `docs/` | Modelo de dados, notas de LGPD, cartaz de privacidade, roteiro de implantação e treinamento |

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
- O [Claude Code](https://claude.com/claude-code), o par de programação com IA com quem este sistema foi construído

## Como contribuir

Relatos de bug e sugestões são bem-vindos como issues; pull requests de código não são aceitos por enquanto.
Falhas de segurança: avise em particular, não em issue pública.

## Licença

[MIT](LICENSE).

---

<p align="center"><img src="docs/img/banner-pt-BR.png" width="420" alt="sistema-estoque"></p>

<p align="center"><b><a href="#telas">Telas</a> · <a href="#funcionalidades">Funcionalidades</a> · <a href="#como-começar">Como começar</a> · <a href="#como-usar-na-sua-oficina">Como usar na sua oficina</a> · <a href="CHANGELOG.md">CHANGELOG</a> · <a href="LICENSE">Licença MIT</a></b></p>

<p align="center"><sub>Feito com ♥ e o Claude Code · <a href="#top">↑ voltar ao topo</a></sub></p>
