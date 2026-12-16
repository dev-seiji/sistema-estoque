# Notas de LGPD

**Data:** 04/12/2026. Levantamento inicial de conformidade. Nao e parecer juridico. **[confirmar com o cliente]** com o contador ou advogado da oficina.

## Papel da oficina
A oficina e **controladora** dos dados. Por ser micro ou pequena empresa sem tratamento de alto risco, pode dispensar o encarregado (DPO), mas precisa ter um **canal para o titular** (Res. CD/ANPD 2/2022). Dados de pessoa juridica (CNPJ, razao social) nao sao dados pessoais; os do responsavel sao.

## Quais dados guardamos e com que base legal

| Dado | Onde | Base legal (LGPD art. 7) | Sensivel (art. 5, II)? |
|---|---|---|---|
| Nome e CPF do dono (ou do responsavel, se CNPJ) | `owners`, `service_orders.owner_snapshot` | II: obrigacao legal (livro da PF e DPA-BASE) | Nao |
| N° de serie, marca, modelo, calibre, n° do registro SINARM/SIGMA | `firearms`, `firearm_snapshot` | II: obrigacao legal | Nao, mas **sigilo reforcado** (risco de seguranca fisica) |
| N° e validade do CRAF | `service_orders` | II: obrigacao legal | Nao, sigilo reforcado |
| Tipo, n°, emissor e validade da guia/porte, guia de retorno | `service_orders`; a guia de retorno também em `firearm_movements.delivery_snapshot` | II: obrigacao legal | Nao, sigilo reforcado |
| Nome, CPF e documento de quem retirou | `service_orders.delivered_to_*`, `firearm_movements.delivery_snapshot` | II: obrigacao legal + VI: exercicio regular de direitos (provar a entrega) | Nao |
| Telefone, e-mail, endereco | **so** em `owners`, nunca em snapshot | V: execucao de contrato (avisar que a arma esta pronta) | Nao |
| Nome, e-mail, senha (em hash) e segredo do 2FA (criptografado) dos funcionarios | `users` | V: contrato de trabalho [confirmar com advogado] | Nao |
| Nome e e-mail de quem pede acesso pelo "Faça aqui" (D22), ainda nao liberado | `users` (desativado, sem papel) e o evento `created` no `activity_log` | V: procedimentos preliminares a pedido do titular [confirmar com advogado] | Nao. Pedido recusado: o admin arquiva e o pedido fica guardado por 180 dias depois do arquivamento. Por enquanto a exclusao depois desse prazo e manual (sem rotina automatica, pendente) |
| Nome do dono e do responsavel, nome e e-mail dos usuarios, IP do login e da falha de login | `activity_log` | IX: legitimo interesse (seguranca e prestacao de contas) e II, no que servir ao livro [confirmar com advogado] | Nao |
| IP e n° de serie pesquisado no relatorio 4 (D16) | `access.log` do Apache | IX: legitimo interesse (seguranca) [confirmar com advogado] | Nao, mas a serie tem sigilo reforcado |
| Arquivos exportados (CSV, XLSX, PDF) | PCs da oficina, fora do sistema | A mesma do dado exportado | Igual ao dado exportado |
| Motivo do estorno (texto livre) | `firearm_movements.reversal_reason` | II: obrigacao legal (faz parte do livro) [confirmar com advogado] | Nao |

### Lista unica de campos protegidos
Esta lista vale para o mascaramento e para o `logExcept`.
- **Documentos pessoais:** `owners.document`, `owners.responsible_cpf`, `service_orders.delivered_to_document`, `service_orders.delivered_to_id_doc`
- **Arma e documentos da arma:** `firearms.serial_number`, `firearms.registry_number`, `service_orders.craf_number`, `service_orders.transit_doc_number`, `service_orders.return_transit_doc_number`
- **Snapshots** (contem os campos acima): `service_orders.owner_snapshot`, `service_orders.firearm_snapshot`, `firearm_movements.delivery_snapshot`
- **Contato:** `owners.phone`, `owners.email`, `owners.address_*`, `owners.zip_code`

**Nao guardamos:** fotos ou scans de documentos, dados de saude, biometria, senha do cliente.

## Quem acessa

| Papel | Ve CPF completo | Ve CRAF/guia | Exporta relatorios |
|---|---|---|---|
| `admin` | Sim | Sim | Sim |
| `operator` | Sim (balcao e lancamento no DPA-BASE) | Sim | Sim |
| `viewer` | **Nao (mascarado)** | **Nao (mascarado)** | So os relatorios 1, 3 e 4 em CSV/XLSX, com todos os campos da lista unica mascarados. Nao imprime termos nem o livro. |

- Login individual, sem usuario compartilhado (o DPA-BASE tambem exige login individual).
- Usuario desativado perde acesso na hora (`canAccessPanel`).
- **Recomendado:** proteger o PC servidor com senha do Windows e bloqueio de tela, expor a porta do sistema so na rede privada e nao expor o banco na rede.
- **Recomendado:** usar o PC no dia a dia numa **conta Padrao**, nao Administrador. Um administrador le o `.env` e a senha do banco mesmo com as permissoes NTFS (arquitetura 6.3).
- **PC roubado:** recomenda-se criptografar o disco (Criptografia do dispositivo do Windows ou BitLocker, conforme a edicao e o hardware). Sem criptografia, quem levar o disco le o banco. **[confirmar com o cliente]** a decisao.

## Por quanto tempo fica guardado
- **Nada e apagado automaticamente na v1.** Base: art. 16, I (cumprimento de obrigacao legal ou regulatoria).
- Prazo documentado: **no minimo 5 anos apos a devolucao da arma**. A PF nao fixa prazo; 5 anos acompanha a validade da licenca de armeiro e os prazos fiscais e de consumidor.
- **Pedido de acesso recusado (D22):** guardado por **180 dias depois do arquivamento**. Ainda nao ha rotina automatica, e o painel nao apaga usuario de vez (D15), entao a exclusao depois do prazo e manual, pelo banco, e fica **pendente**. Tambem esta pendente decidir o que fazer com o evento `created` do `activity_log`, que guarda o nome e o e-mail.
- Descarte futuro so depois de confirmar com a DELEARM e com registro no `activity_log`. **[confirmar com o cliente/DELEARM]**
- Backups seguem a mesma regra (backup anual sem expiracao, ver `DECISOES.md` D3) e sao **criptografados antes de ir para o Google Drive ou OneDrive** (secao 6.4 da arquitetura). Assim o provedor de nuvem, que pode estar fora do Brasil, so guarda arquivo cifrado.

## Mascaramento
- **Para `viewer` (telas, listas e exportacoes):** CPF como `***.456.789-**`. Os demais documentos e o numero de serie mostram so os 4 ultimos caracteres. Telefone, e-mail e endereco ficam ocultos.
- **`activity_log`:** **nenhum campo da lista unica** entra em `properties` nem em `attribute_changes`. Cada Model usa `logExcept([...])` com a lista **mais** os textos livres (`service_requested`, `service_performed`, `reference_notes`, `notes`, `dpa_base_fix_notes`), e `User` tambem exclui `password` e `remember_token`. A mudanca de um texto livre e registrada so como "alterado", sem o conteudo, via `beforeActivityLogged` (nome da v5; o `tapActivity` da v4 nao existe mais). Como o `logExcept` compara nomes exatos, `owners.address_*` e listado coluna a coluna. Os eventos de negocio levam so ids e o codigo da OS.
- **`activity_log` e imutavel so pela aplicacao:** nao ha trigger no banco. Quem tem a senha do banco consegue alterar ou apagar um evento.
- **Exportacoes:** cada exportacao de relatorio gera o evento `report.exported` no `activity_log`, com o relatorio, o formato e o id do dono, sem serie nem documento. O livro ja gera `book.printed`.
- **Planilhas do viewer continuam sendo dado pessoal:** tem o nome do dono em claro, o fim da serie e os textos livres. Pedem o mesmo cuidado dos outros arquivos exportados.
- **Logs do Laravel (`storage/logs`):** nunca logar request com esses campos. Ja e o padrao com `APP_DEBUG=false`.
- **Termos impressos e livro em PDF:** CPF completo, porque o documento legal precisa dele.

## Direitos do titular (art. 18)
- **Acesso e correcao:** atendidos pelo `admin`. Pequeno porte tem prazo em dobro (Res. 2/2022). Correcao de cadastro nao altera OS antigas (snapshot).
- **Eliminacao, anonimizacao e bloqueio:** **negados com justificativa** durante o prazo de guarda, porque os dados atendem obrigacao legal (art. 16, I). Telefone, e-mail e endereco podem ser apagados a pedido depois da devolucao: as colunas aceitam vazio e nao sao copiadas para nenhum snapshot. A acao e do `admin` e fica registrada no `activity_log` (so o evento, sem os valores). E a unica alteracao de dados pessoais permitida; nada e apagado automaticamente.
- **Registro dos pedidos:** cada pedido (data, pedido, resposta, quem atendeu) fica num registro fora do sistema e fora do Git.
- **Backup restaurado:** restaurar um backup anterior a um apagamento de contato traz o contato de volta. Depois de restaurar, reaplicar os apagamentos desse registro.
- **Textos livres:** o botao "Apagar contato" nao limpa os textos livres (observacoes, servico). Se o texto tiver telefone ou CPF, o admin revisa a mao.

## Incidente de seguranca (art. 48; Res. CD/ANPD 2/2022 e 15/2024)
1. Quem perceber o incidente (PC roubado, acesso indevido, backup vazado) avisa o dono da oficina no mesmo dia. Anotar a data e a hora em que a oficina soube.
2. **Antes de restaurar** um backup, copiar os logs (`storage/logs`, `access.log` do Apache) e uma copia do banco atual para um pendrive, como prova. Restaurar apaga o rastro.
3. Medidas imediatas: trocar as senhas, desativar usuarios, revogar a chave de backup se ela tiver vazado e restaurar de um backup integro.
4. O dono registra num documento simples: data, o que aconteceu, quais dados e quantos titulares foram afetados, a avaliacao de risco, o que foi feito e, se decidir nao comunicar, o motivo. Guardar por 5 anos.
5. Se houver risco relevante aos titulares, o que e provavel para dados de armas e CRAF, comunicar a ANPD e os titulares em ate **3 dias uteis** a partir de quando a oficina soube, e avisar a DELEARM se envolver dados de armas. O prazo em dobro do pequeno porte provavelmente nao vale quando ha risco a integridade fisica do titular, o que e o caso de dados de armas [confirmar com advogado].
6. A comunicacao a ANPD e aos titulares (Res. CD/ANPD 15/2024) diz, no minimo: o que aconteceu, quais dados, quantos titulares, os riscos, as medidas tomadas e o contato.
7. **[confirmar com o cliente]** quem e o responsavel por isso.

## Aviso de privacidade (art. 9)
- **Cartaz no balcao:** o que coletamos; para que (ordem de servico e registro obrigatorio na Policia Federal, DPA-BASE); por quanto tempo; e o contato para pedidos sobre os dados.
- **Rodape do termo de recebimento:** o mesmo aviso em 2 linhas, com o canal do titular (`COMPANY_PRIVACY_CONTACT`). Assim o cliente leva o aviso por escrito.
- **[confirmar com o cliente]** qual canal usar (e-mail ou WhatsApp).

## O que entra no codigo (Fases 1 a 4)
1. `logExcept` com a lista unica e os textos livres (`notes`, `service_requested`, `service_performed`, `reference_notes`, `dpa_base_fix_notes`) em `Owner`, `Firearm` e `ServiceOrder`; em `User`, `password` e `remember_token`. `FirearmMovement` nao usa `LogsActivity`, porque ja e o proprio livro.
2. Um helper de mascara, aplicado nas tabelas, telas de detalhe e widgets do Filament e nos exports quando o papel e `viewer`.
3. Teste Pest: depois de uma entrada, uma saida, um estorno e uma troca de senha, nenhum valor da lista unica, dos textos livres ou de `password` e `remember_token` aparece em `activity_log.properties` nem em `activity_log.attribute_changes` (activitylog 5, `DECISOES.md` D10).
4. Rodape de privacidade no termo de recebimento.
