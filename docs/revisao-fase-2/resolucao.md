# Revisão da Fase 2: como cada achado foi resolvido

Revisão por um subagente Claude (`revisor.md`, 7 achados), conferida por outro (`conferencia.md`: 5 confirmados, 2 parciais, mais 3 novos). Até 08/12/2026 a revisão é só com Claude, sem agy e Codex. Critério do usuário: "pelo mais simples e fácil". Data: 07/12/2026.

| # | Achado | Veredito | Resolução |
|---|---|---|---|
| 1 | Arma arquivada que volta ganhava segunda ficha; o restaurar quebrava e uma saída antiga podia ser estornada (fura a D8) | Confirmado (pior do que parecia) | **D13:** a entrada acha a ficha com `withTrashed()` e recusa com `ValidationException` pedindo ao admin para restaurar. Teste novo |
| 2 | Bloqueio de arquivar arma lia o ponteiro do modelo em memória (dava erro 500 em vez da exceção de domínio) | Parcial | O `deleting` lê `open_service_order_id` do banco. Teste novo. A corrida com uma entrada ao mesmo tempo fica como limite aceito (ver N3) |
| 3 | Qualquer 23505 virava "arma já presente" | Confirmado | Só os índices `uq_firearms_brand_serial_active` e `uq_service_orders_one_open_per_firearm` viram `FirearmAlreadyPresentException`; o resto sobe como erro. Teste novo |
| 4 | Teste de estorno duplicado não provava a regra | Parcial | O teste confere a mensagem de cada regra ("já foi estornado" e "estornar um estorno") |
| 5 | Faltavam testes da conciliação | Confirmado | Testes novos: ponteiro para OS fechada, arma arquivada sem movimento, e nenhum alarme falso depois de entrada, saída e nova entrada pelas Actions. `--database` sem teste automático (exige outro banco); a conexão agora zera o `url` para o `DB_URL` não vencer |
| 6 | Faltava teste do 23505 do índice da arma | Confirmado | Teste novo |
| 7 | Saída aceitava CPF com letras; seção 7.4 desatualizada | Confirmado | A saída aceita só dígitos e máscara. A 7.4 ganha o `?string $connection` da conciliação |
| N1 | Texto maior que a coluna vira erro 500 | Novo (baixo) | Fica para a Fase 3: os formulários do Filament levam `maxLength` igual ao da coluna |
| N2 | Entrada de arma existente descarta modelo/calibre digitados | Novo (baixo) | Registrado na D13: a ficha se corrige pelo cadastro, antes da entrada |
| N3 | Arquivar o dono ao mesmo tempo que uma entrada ou estorno pode deixar OS aberta com dono arquivado | Novo (baixo) | Limite aceito (oficina pequena, só o admin arquiva). O admin restaura o dono se acontecer |

Resultado: 70 testes passando duas vezes seguidas.
