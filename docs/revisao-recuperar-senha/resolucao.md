# Revisão: "Esqueci a senha" e seção Movimentação (10/12/2026, D21)

> **O "Esqueci a senha" foi retirado depois (D23):** sem conta de e-mail para enviar, o admin troca as senhas em Usuários. O que segue fica como registro da revisão; o código está no commit `5dce72c`.

Revisado por um subagente Claude (só leitura) e pelo agy em duas rodadas. Cada achado foi conferido no código e no `vendor/` antes de corrigir; toda correção tem teste.

## Corrigidos

| Origem | Achado | Correção |
|---|---|---|
| subagente, agy 1 | O link do e-mail usava o Host do pedido: na rede, um pedido com `Host` falso mandava o token para outro endereço | Raiz do link fixada no `APP_URL` só durante o pedido (teste falha sem a correção) |
| subagente, agy 6 | Tempo de resposta e erro de SMTP só para e-mail cadastrado revelavam quem tem conta | Pedido leva pelo menos 3 s (`auth.password_reset_timebox`, só nessa tela); `TransportException` vai para o log com a mesma resposta |
| agy 2.1 | `finally` gravava `null` em `auth.timebox_duration` e quebrava o login seguinte | `timebox_duration` definido em `config/auth.php` (200 ms, padrão do Laravel) |
| agy 2.2 | SMTP sem resposta segurava o pedido por 60 s; token não entregue travava o reenvio | `timeout` de 5 s no mailer smtp; token apagado quando o envio falha |
| agy 1.2 | Link pendente sobrevivia à troca de e-mail ou senha, desativação ou arquivamento (e valia para quem recadastrasse o mesmo e-mail) | `User::booted()` apaga o token nesses casos |
| agy 1.3 | Tela de nova senha mostrava "enviamos um link" como erro | `passwords.user` com a mesma mensagem de link inválido |
| subagente, agy 1.5 | E-mail com maiúsculas não achava a conta | E-mail normalizado em minúsculas |
| subagente, agy 1.8 | Troca de senha sem registro na auditoria | `auth.password_reset` com só id e IP |
| agy 2.3 | Grupo fora do intervalo criava item incompleto no gráfico | Só preenche grupos do intervalo |
| agy 2.6 | Cartão mostrava "+0%" com seta para baixo | Variação abaixo de 1% aparece como `+<1%` ou `-<1%` |
| agy 2.7 | Widgets da Movimentação atualizavam a cada 5 s | Sem atualização automática, como os outros widgets |
| subagente, agy 1.7, 2.4, 2.8 | Testes fracos (Host, validade, notificação, fuso, timebox) | Host falso determinístico, validade aos 29 e 31 min, notificação completa, sessão do PostgreSQL em UTC, link assinado adulterado dá 403 |

## Mantidos (D21)

- Senha mínima de 8 caracteres na nova senha, igual ao cadastro de usuários (já era assim antes).
- Sessões abertas caem no próximo clique pelo `AuthenticateSession`, não no instante da troca.
- Esquema do link (`http`/`https`) segue o do pedido: só importa quando houver HTTPS (D7).
- Item "Movimentação" fica antes de "Relatórios" no menu (empate de ordem do Filament).

## "Não tem login? Faça aqui" (D22), revisão do agy

| Achado | Correção |
|---|---|
| Pré-cadastro: alguém pedia acesso antes com o e-mail de um futuro funcionário e a própria senha | O pedido não tem senha; quem define a senha ao liberar é o admin |
| Conta ativada sem papel entrava no painel | `canAccessPanel` = `Roles::any` (ativa, não arquivada e com papel) |
| Clique duplo dava erro 500 (índice único) | Conflito tratado, resposta igual |
| Limite de 2 por minuto permitia milhares de pedidos por dia; faltava a trava de chamada dupla | 5 pedidos por hora por IP e a trava do Filament de volta |
| Espaços no nome e no e-mail; `not_regex` sem tradução | `trim()` nos dois campos; mensagem em português |
| Testes fracos | Campos extras pelo Livewire, e-mail pendente repetido, limite por hora, fluxo completo até o login com a senha definida pelo admin |
