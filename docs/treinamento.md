# Treinamento da oficina

Roteiro curto para ensinar cada pessoa, no próprio sistema, no dia da implantação (`docs/implantacao.md`, passo 16). Cada um entra com o **próprio login**: nunca usar o login de outra pessoa nem deixar a tela aberta ao sair do balcão. O sistema registra o login, o IP e as ações de cada um, para auditoria.

O sistema é o controle interno da oficina. **O livro físico e o DPA-BASE da Polícia Federal continuam obrigatórios.**

**Incidente (vale para todos, inclusive a consulta):** PC roubado, acesso indevido, login usado por outra pessoa ou backup vazado: avise o dono da oficina **no mesmo dia** (`docs/lgpd.md`).

**Treino sem dados fictícios:** o livro é imutável e nada se apaga, então não se cria OS de teste. Pratique nas entradas e entregas reais, acompanhado.

## Quem faz o quê

| Tarefa | Admin | Operador | Consulta (viewer) |
|---|:---:|:---:|:---:|
| Registrar entrada e saída, imprimir termos | Sim | Sim | Não |
| Marcar "Lançado" ou "Corrigido no DPA-BASE" | Sim | Sim | Não |
| Estornar (corrigir um registro errado) | Sim | Não | Não |
| Relatórios | Todos | Todos | Só 1, 3 e 4, em planilha, com dados escondidos |
| Criar usuários, arquivar e restaurar cadastros | Sim | Não | Não |
| Apagar contato (pedido do titular, LGPD) | Sim | Não | Não |

## 1. Entrada (operador)

1. **Ordens de serviço > Registrar entrada.**
2. Escolha o dono. Se for a primeira vez dele, clique no botão **`+`** ao lado do campo *Proprietário* (CPF ou CNPJ; se for empresa, nome e CPF do responsável).
3. Preencha a arma: tipo, marca, modelo, calibre, **número de série**, registro SINARM/SIGMA, CRAF.
   - **Arma que já tem ficha no sistema: a entrada não altera a ficha** (só troca o dono). Se tipo, modelo, calibre ou registro estiverem errados, corrija antes em **Armas**; o que for digitado de diferente na entrada é ignorado.
   - **Arma sem número de série, ilegível ou raspado: o sistema não aceita.** A oficina recusa a arma e comunica a PF.
   - Se aparecer "peça ao administrador para restaurar o cadastro", a arma tem ficha arquivada: chame o admin.
4. Guia ou porte: tipo, número, emissor, validade. Com guia, a oficina **fica com a guia**; com porte, **arquiva uma cópia**. Marque "Guia retida / cópia arquivada".
5. Escreva o serviço pedido e salve. Nos campos de texto livre (serviço, observações), não anote telefone, CPF nem endereço.
6. Imprima o **Termo de recebimento**, colha a assinatura do cliente e assine. O cliente leva uma via (o aviso de privacidade está no rodapé).
7. Lance a entrada no **DPA-BASE** (site da PF) e, de volta à OS, clique em **Lançado no DPA-BASE (entrada)** (protocolo, se tiver).
8. Mais de uma arma do mesmo dono: uma OS por arma, com **Nova OS para o mesmo dono**.

## 2. Entrega (operador)

1. Abra a OS (busque pelo código, pela série ou pelo dono) e clique em **Registrar saída**.
2. **Só o dono retira** (ou o responsável, se o dono for empresa). O sistema confere o CPF de quem retira: se não bater, não entrega.
3. Preencha o serviço realizado, nome, CPF e documento de quem retira, e a guia de retorno, se houver.
4. Imprima o **Termo de entrega** e colha as assinaturas.
5. Lance a saída no DPA-BASE e clique em **Lançado no DPA-BASE (saída)**.

## 3. Estorno (só admin)

Para corrigir um registro feito errado. Nada é apagado: o estorno fica no livro com o motivo.

1. Abra a OS e clique em **Estornar**.
   - **Entrada errada** (OS aberta): **Estornar e Duplicar** estorna e já abre uma entrada nova com os dados para corrigir.
   - **Saída errada** (a arma continua na oficina): o estorno reabre a própria OS. Se a arma ou o dono estiverem arquivados, restaure o cadastro antes.
2. Escreva o motivo (pelo menos 10 caracteres).
3. Só dá para estornar o **último movimento** da arma.
4. Se aquele movimento já estava lançado no DPA-BASE, a OS aparece como **correção pendente**: corrija no site da PF e clique em **Corrigido no DPA-BASE**.

## 4. DPA-BASE todo dia

No painel, o quadro **Pendente no DPA-BASE** lista, da mais antiga para a mais nova, as entradas, saídas e correções que ainda não foram lançadas na PF. **Deixar de lançar pode levar ao descredenciamento.** A meta é o quadro vazio no fim do dia.

## 5. Relatórios

Em **Relatórios**:

1. **Armas presentes agora**: para a vistoria da PF.
2. **Livro de entrada e saída**: escolha o período (até 31 dias) e imprima o PDF, com páginas numeradas e espaço para rubrica.
3. **Histórico por proprietário**: todas as OS de um dono.
4. **Histórico por número de série**: todas as passagens de uma arma.

Planilhas (CSV/XLSX) e PDFs têm dados pessoais: não mande por e-mail nem WhatsApp, e apague do PC quando não precisar mais. A planilha da consulta (viewer), mesmo com dados escondidos, também tem dados pessoais.

## 6. O que a consulta (viewer) vê

- Vê armas, donos e OS, mas com o **CPF parcialmente escondido** (`***.456.789-**`), **CNPJ, documentos, série, registro SINARM/SIGMA, CRAF e guia** mostrando só os **4 últimos caracteres**, e **sem telefone, e-mail e endereço**.
- Entre os dados escondidos, só consegue buscar pelo **número de série exato**. A busca por CPF, CNPJ e telefone não acha nada para ele (nome, marca, modelo e código da OS ele busca normalmente).
- **Não** registra entrada nem saída, **não** imprime termos nem o livro, e só baixa os relatórios 1, 3 e 4 em planilha, com os dados escondidos.

## 7. Painel do admin

- **Pedidos de acesso ("Faça aqui"):** chegam em **Usuários** como conta desativada e sem papel. Antes de liberar, **confirme a pessoa pessoalmente** (o pedido não prova quem pediu). Para liberar: editar, marcar "Ativo", escolher o papel e digitar uma senha; entregue a senha em mãos ou para um número que você já conhece. Pedido que não é de ninguém da oficina: **Arquivar**.
- **Esqueceu a senha:** não há recuperação por e-mail. Em **Usuários**, edite a pessoa e digite uma senha nova (mínimo 12 caracteres).
- **Perdeu o celular (verificação em dois passos):** a pessoa ainda entra com um dos códigos de recuperação que guardou. Sem eles, em **Usuários**, abra a pessoa e use **Desligar verificação em dois passos**; no próximo login ela cadastra o app de novo.
- **Último backup:** o quadro mostra a data do último backup. **Se ficar vermelho**, o backup falhou ou está atrasado: avise quem cuida do sistema no mesmo dia.
- **Conciliação:** todo dia às 12:00 o sistema confere se as armas "na oficina" batem com o livro. Se apontar divergência, confira a bancada.
- Pedidos de clientes sobre os próprios dados (o canal do cartaz) chegam ao admin (`docs/lgpd.md`):
  - **ver ou corrigir:** o admin atende. Corrigir o cadastro não altera OS antigas (elas guardam os dados da época);
  - **apagar telefone, e-mail e endereço:** na ficha do proprietário, **Apagar contato**. Só aparece sem OS aberta e não dá para desfazer;
  - **apagar, anonimizar ou bloquear os outros dados:** negar, explicando que a lei exige guardar o registro da arma (no mínimo 5 anos depois da devolução).
- Incidente: além do aviso no mesmo dia (início deste roteiro), o dono registra o que aconteceu e o que foi feito, como manda `docs/lgpd.md`.
