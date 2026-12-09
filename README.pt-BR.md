<p align="center"><img src="docs/img/banner-pt-BR.png" width="100%" alt="sistema-estoque: custódia de armas em oficinas de armeiro"></p>

<p align="center"><b>Cada arma que entra na oficina tem dono, ordem de serviço e registro de saída.</b></p>

<p align="center">
Sistema web para oficinas de armeiro registrarem as armas de clientes<br>
que entram para manutenção e voltam ao dono, com livro de movimentos imutável.
</p>

<p align="center">
<img src="https://img.shields.io/badge/PHP-8.4-475569?style=flat-square&labelColor=0f172a&logo=php&logoColor=white" alt="PHP 8.4">
<img src="https://img.shields.io/badge/Laravel-13-475569?style=flat-square&labelColor=0f172a&logo=laravel&logoColor=white" alt="Laravel 13">
<img src="https://img.shields.io/badge/Filament-5-475569?style=flat-square&labelColor=0f172a" alt="Filament 5">
<img src="https://img.shields.io/badge/PostgreSQL-16-475569?style=flat-square&labelColor=0f172a&logo=postgresql&logoColor=white" alt="PostgreSQL 16">
<img src="https://img.shields.io/badge/licença-MIT-475569?style=flat-square&labelColor=0f172a" alt="Licença MIT">
</p>

<p align="center">🇺🇸 <a href="README.md">English</a> · 🇧🇷 Português</p>

<p align="center"><b><a href="#funcionalidades">Funcionalidades</a> &nbsp;|&nbsp; <a href="#como-começar">Como começar</a> &nbsp;|&nbsp; <a href="#configuração-da-oficina">Configuração</a> &nbsp;|&nbsp; <a href="#testes">Testes</a> &nbsp;|&nbsp; <a href="#licença">Licença</a></b></p>

O sistema-estoque registra **somente as armas que entram e saem**. Não há estoque de peças, preços nem quantidades: cada arma está *presente* ou *ausente* da oficina, e cada passagem dela gera uma ordem de serviço (OS). Roda nativamente no Windows, num PC da oficina, com acesso pela rede local.

> [!NOTE]
> O projeto está em desenvolvimento por fases. As telas de cadastro, a ordem de serviço e as permissões já funcionam; termos em PDF, livro em PDF e relatórios para vistoria ainda estão por vir (veja [Estado do projeto](#estado-do-projeto)).

## Funcionalidades

### Custódia

- **Entrada, saída e estorno com ordem de serviço.** Cada passagem de uma arma pela oficina abre uma OS, numerada por sequência própria, e a arma só pode sair para o dono cadastrado. Entrar duas vezes ou sair sem estar presente é recusado.
- **Livro de movimentos imutável.** Toda entrada e saída vira um registro que não pode ser editado nem apagado. Um erro se corrige com **estorno**, que cria um novo registro em vez de reescrever o antigo.
- **Conciliação diária.** O comando `firearms:reconcile`, agendado para rodar todo dia ao meio-dia, confere se o estado de cada arma bate com o livro e com as OS abertas. A opção `--dry-run` só confere, sem gravar.

### Cadastros e painel

- **Proprietários e armas** com validação de CPF/CNPJ, máscara nos dados pessoais e arquivamento em vez de exclusão. O administrador pode restaurar o que foi arquivado.
- **Painel administrativo em Filament** com widgets de armas presentes na oficina, pendências de lançamento no DPA-BASE e alertas de conciliação.
- **Três papéis de acesso:** administrador, operador e consulta. Cada ação do painel é checada por uma Policy.
- **Registro de atividades** de quem fez o quê, consultável no painel.

### Dados pessoais

- **Pensado para a LGPD.** CPF, CNPJ e outros dados pessoais aparecem mascarados para o perfil de consulta e para quem não é administrador nem operador, e ficam fora do registro de atividades.

## Stack

| Camada | Tecnologia |
|---|---|
| Linguagem | PHP 8.4 (Thread Safe, no Windows) |
| Framework | Laravel 13 |
| Painel | Filament 5 |
| Banco de dados | PostgreSQL 16 |
| Servidor | Apache 2.4 com o PHP como módulo |
| Permissões e auditoria | spatie/laravel-permission e spatie/laravel-activitylog |
| PDF e planilhas (previstos na Fase 4) | barryvdh/laravel-dompdf e openspout/openspout |
| Testes | Pest 4, contra o PostgreSQL real |

## Como começar

Você precisa de PHP 8.4, Composer e PostgreSQL 16. No PHP, habilite as extensões `pdo_pgsql`, `intl`, `mbstring`, `fileinfo` e `zip`, além das que o Composer pedir.

1. Crie o usuário `estoque_user` e o banco `estoque` no PostgreSQL, com `estoque_user` como **dono** (`OWNER`) do banco. O `.env.example` espera esses nomes. Sem ser dono, o `migrate` falha com `permission denied for schema public`.
2. Instale e prepare o projeto:

   ```bash
   composer install
   cp .env.example .env
   php artisan key:generate
   ```

3. Abra o `.env` e preencha `DB_PASSWORD` com a senha do usuário do banco.
4. Crie as tabelas, os papéis de acesso e o primeiro administrador:

   ```bash
   php artisan migrate
   php artisan db:seed
   ```

   O seed pergunta o nome, o e-mail e a senha do primeiro administrador (mínimo de 12 caracteres). Nada disso fica gravado em arquivo.
5. Suba o servidor e abra o painel em `http://localhost:8080/admin`, o endereço que o `.env.example` usa em `APP_URL`:

   ```bash
   php artisan serve --port=8080
   ```

> [!WARNING]
> Nunca coloque o `.env` no Git. Ele guarda a senha do banco e a chave da aplicação.

Para uso na oficina, a ideia é rodar o Apache e o PostgreSQL como serviços do Windows. Esse passo, com instalação e backup, está planejado para a Fase 5.

## Configuração da oficina

Os dados da oficina (cabeçalho legal, contato de privacidade, nome, logo e cor do painel) vêm do `.env` e são lidos em [`config/company.php`](config/company.php):

| Variável | Para que serve |
|---|---|
| `COMPANY_NAME` | Nome mostrado no painel e nos documentos |
| `COMPANY_CNPJ`, `COMPANY_ADDRESS`, `COMPANY_PHONE` | Cabeçalho legal |
| `COMPANY_GUNSMITH_NAME`, `COMPANY_GUNSMITH_PF_LICENSE` | Armeiro responsável e registro na PF |
| `COMPANY_PRIVACY_CONTACT` | Contato para pedidos sobre dados pessoais |
| `COMPANY_LOGO_PATH` | Logo, com caminho relativo a `public/` (vazio = sem logo) |
| `COMPANY_PRIMARY_COLOR` | Cor principal do painel, entre aspas, como `"#1e293b"` (vazio = cinza neutro) |

Hoje o painel aplica o nome, o logo e a cor. O cabeçalho legal e o contato de privacidade serão usados nos termos em PDF da Fase 4. Sem nenhuma dessas variáveis, o painel usa um tema neutro.

## Testes

Os testes usam o **PostgreSQL de verdade**, num banco separado chamado `estoque_test`. Nunca rode contra o banco `estoque`. SQLite não é usado, porque o sistema depende de recursos do PostgreSQL (CHECKs, índices parciais e triggers).

1. Crie o banco `estoque_test`, também com `estoque_user` como **dono** (`OWNER`).
2. Rode a suíte:

   ```bash
   php artisan test
   ```

O `phpunit.xml` já aponta para `estoque_test`. O host, o usuário e a senha vêm do seu `.env`. Não rode duas suítes ao mesmo tempo: cada rodada recria as tabelas e quebra a outra.

## Estado do projeto

| Fase | Conteúdo | Situação |
|---|---|---|
| 0 | Ambiente e esqueleto do projeto | Concluída |
| 1 | Modelo de dados, enums, Models e livro de movimentos | Concluída |
| 2 | Entrada, saída, estorno e conciliação | Concluída |
| 3 | Permissões e painel Filament | Concluída |
| 4 | Termos em PDF, livro em PDF e relatórios para vistoria | Em andamento |
| 5 | Instalação e backup na oficina | Planejada |

## Licença

[MIT](LICENSE). Use, copie e modifique à vontade, mantendo o aviso de copyright.

---

<p align="center"><b><a href="#funcionalidades">Funcionalidades</a> · <a href="#como-começar">Como começar</a> · <a href="#testes">Testes</a> · <a href="LICENSE">Licença</a></b></p>

<p align="center"><sub>🇺🇸 <a href="README.md">English</a> · <a href="#readme">↑ voltar ao topo</a></sub></p>
