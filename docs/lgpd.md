# Notas de LGPD — Sistema Estoque

**Data:** 04/12/2026. Checagem feita antes da Fase 0 com apoio do agy. Nao e parecer juridico. **[confirmar com o cliente]** com o contador ou advogado da oficina.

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
- O PC servidor usa senha do Windows e bloqueio de tela. Porta `8080` so na rede privada; o banco nao fica exposto na rede.
- O uso diario do PC e numa **conta Padrao**, nao Administrador. Um administrador le o `.env` e a senha do banco mesmo com as permissoes NTFS (arquitetura 6.3).
- **PC roubado:** ligar a Criptografia do dispositivo do Windows, se o hardware suportar. O Windows 11 Home nao tem o BitLocker completo. Sem criptografia, quem levar o disco le o banco: **risco residual aceito** ate o cliente decidir. **[confirmar com o cliente]**

## Por quanto tempo fica guardado
- **Nada e apagado automaticamente na v1.** Base: art. 16, I (cumprimento de obrigacao legal ou regulatoria).
- Prazo documentado: **no minimo 5 anos apos a devolucao da arma**. A PF nao fixa prazo; 5 anos acompanha a validade da licenca de armeiro e os prazos fiscais e de consumidor.
- Descarte futuro so depois de confirmar com a DELEARM e com registro no `activity_log`. **[confirmar com o cliente/DELEARM]**
- Backups seguem a mesma regra (backup anual sem expiracao, ver `DECISOES.md` D3) e sao **criptografados antes de ir para o Google Drive ou OneDrive** (secao 6.4 da arquitetura). Assim o provedor de nuvem, que pode estar fora do Brasil, so guarda arquivo cifrado.

## Mascaramento
- **Para `viewer` (telas, listas e exportacoes):** CPF como `***.456.789-**`. Os demais documentos e o numero de serie mostram so os 4 ultimos caracteres. Telefone, e-mail e endereco ficam ocultos.
- **`activity_log`:** **nenhum campo da lista unica** entra em `properties` nem em `attribute_changes`. Cada Model usa `logExcept([...])` com a lista **mais** os textos livres (`service_requested`, `service_performed`, `reference_notes`, `notes`, `dpa_base_fix_notes`), e `User` tambem exclui `password` e `remember_token`. A mudanca de um texto livre e registrada so como "alterado", sem o conteudo, via `beforeActivityLogged` (nome da v5; o `tapActivity` da v4 nao existe mais). Como o `logExcept` compara nomes exatos, `owners.address_*` e listado coluna a coluna. Os eventos de negocio levam so ids e o codigo da OS.
- **Logs do Laravel (`storage/logs`):** nunca logar request com esses campos. Ja e o padrao com `APP_DEBUG=false`.
- **Termos impressos e livro em PDF:** CPF completo, porque o documento legal precisa dele.

## Direitos do titular (art. 18)
- **Acesso e correcao:** atendidos pelo `admin`. Pequeno porte tem prazo em dobro (Res. 2/2022). Correcao de cadastro nao altera OS antigas (snapshot).
- **Eliminacao, anonimizacao e bloqueio:** **negados com justificativa** durante o prazo de guarda, porque os dados atendem obrigacao legal (art. 16, I). Telefone, e-mail e endereco podem ser apagados a pedido depois da devolucao: as colunas aceitam vazio e nao sao copiadas para nenhum snapshot. A acao e do `admin` e fica registrada no `activity_log` (so o evento, sem os valores). E a unica alteracao de dados pessoais permitida; nada e apagado automaticamente.

## Incidente de seguranca (art. 48; Res. CD/ANPD 2/2022 e 15/2024)
1. Quem perceber o incidente (PC roubado, acesso indevido, backup vazado) avisa o dono da oficina no mesmo dia.
2. O dono registra num documento simples: data, o que aconteceu, quais dados e quantos titulares foram afetados, e o que foi feito. Guardar por 5 anos.
3. Se houver risco relevante aos titulares, o que e provavel para dados de armas e CRAF, comunicar a ANPD e os titulares no prazo da resolucao vigente (pequeno porte tem prazo em dobro), e avisar a DELEARM se envolver dados de armas. **[confirmar com o cliente]** quem e o responsavel por isso.
4. Medidas imediatas: trocar as senhas, desativar usuarios, revogar a chave de backup se ela tiver vazado e restaurar de um backup integro.

## Aviso de privacidade (art. 9)
- **Cartaz no balcao:** o que coletamos; para que (ordem de servico e registro obrigatorio na Policia Federal, DPA-BASE); por quanto tempo; e o contato para pedidos sobre os dados.
- **Rodape do termo de recebimento:** o mesmo aviso em 2 linhas, com o canal do titular (`COMPANY_PRIVACY_CONTACT`). Assim o cliente leva o aviso por escrito.
- **[confirmar com o cliente]** qual canal usar (e-mail ou WhatsApp).

## O que entra no codigo (Fases 1 a 4)
1. `logExcept` com a lista unica e os textos livres (`notes`, `service_requested`, `service_performed`, `reference_notes`, `dpa_base_fix_notes`) em `Owner`, `Firearm` e `ServiceOrder`; em `User`, `password` e `remember_token`. `FirearmMovement` nao usa `LogsActivity`, porque ja e o proprio livro.
2. Um helper de mascara, aplicado nas tabelas, telas de detalhe e widgets do Filament e nos exports quando o papel e `viewer`.
3. Teste Pest: depois de uma entrada, uma saida, um estorno e uma troca de senha, nenhum valor da lista unica, dos textos livres ou de `password` e `remember_token` aparece em `activity_log.properties` nem em `activity_log.attribute_changes` (activitylog 5, `DECISOES.md` D10).
4. Rodape de privacidade no termo de recebimento.
