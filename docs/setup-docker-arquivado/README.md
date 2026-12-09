> **ARQUIVADO em 05/12/2026. Não vale mais.** O sistema roda nativo no Windows, sem WSL nem Docker (DECISOES.md D9; arquitetura, seção 6). Guardado só para referência.

# Setup da Fase 0 — sistema-estoque

Arquivos prontos para virar o repositório em `~/apps/sistema-estoque` (dentro do Ubuntu/WSL2). Esta pasta só guarda os modelos; o código mora no Linux (`DECISOES.md`).

| Arquivo | O que é |
|---|---|
| `sistema-estoque/docker-compose.yml` | `app` (PHP 8.3-FPM), `nginx` (porta 8080), `db` (PostgreSQL 16, só em `127.0.0.1:5432`) e `scheduler` |
| `sistema-estoque/docker/php/Dockerfile` | Extensões da seção 6.2, sem `mbstring` (já vem no núcleo), Composer e UID/GID do usuário do Ubuntu |
| `sistema-estoque/docker/nginx/default.conf` | Nginx padrão do Laravel, `client_max_body_size 16M` |
| `sistema-estoque/env.overrides` | Chaves aplicadas ao `.env` e ao `.env.example` do Laravel (pgsql, pt_BR, fuso, `COMPANY_*`) |
| `sistema-estoque/bootstrap.sh` | Faz tudo de uma vez, descrito abaixo |

## 1. Ambiente (uma vez, com ação física)
Em **PowerShell como administrador**, na ordem revisada pelo agy:
1. `wsl --install -d Ubuntu` e aceitar o UAC.
2. **Reiniciar** o PC.
3. Abrir o **Ubuntu** pelo menu Iniciar e criar o usuário e a senha.
4. `winget install -e --id Docker.DockerDesktop --accept-package-agreements --accept-source-agreements`. Reiniciar ou relogar se pedir.
5. Abrir o Docker Desktop e conferir *Settings > Resources > WSL integration > Enable integration with my default WSL distro*.
6. No Ubuntu: `docker run hello-world`, que deve responder "Hello from Docker!".

O `%UserProfile%\.wslconfig` (4 GB, 4 CPUs, 2 GB de swap) já está criado.

## 2. Projeto (no Ubuntu)
```bash
git config --global user.name "Seu Nome"        # se ainda não tiver
git config --global user.email "seu@email"
bash /mnt/c/Users/<usuario>/Documents/<pasta-do-projeto>/setup/sistema-estoque/bootstrap.sh
```
O script:
1. Cria `~/apps/sistema-estoque` e `C:\Backups\SistemaEstoque`.
2. Constrói a imagem PHP.
3. Instala o Laravel 12 e ajusta o `.env`. A senha do banco é gerada aleatoriamente só no `.env`, que não vai para o Git.
4. Instala os pacotes da seção 7.2.
5. Sobe os containers e roda as migrations.
6. Copia os documentos e faz o primeiro commit na branch `fase-0`.

No fim, mostra `docker compose ps`, `php artisan --version` e o código HTTP de `http://localhost:8080`.

**Antes de produção:** `APP_ENV=production` e `APP_DEBUG=false` no `.env` (`docs/lgpd.md`).
