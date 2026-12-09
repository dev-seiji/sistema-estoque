"""Junta resultado-A..D.json, confere a cobertura contra blocos.json e gera relatorio.md.
Uso: python -I consolidar.py  (rodar dentro de docs/revisao-guia)"""
import json, glob, sys
from collections import Counter

blocos = json.load(open('blocos.json', encoding='utf-8'))
por_id = {b['id']: b for b in blocos}
res = []
for f in sorted(glob.glob('resultado-*.json')):
    for r in json.load(open(f, encoding='utf-8')):
        r['_lote'] = f[10:11]
        res.append(r)

ids = [r['id'] for r in res]
faltando = [i for i in por_id if i not in ids]
duplicados = [i for i, n in Counter(ids).items() if n > 1]
estranhos = [i for i in ids if i not in por_id]
invalidos = [r['id'] for r in res if r.get('status') not in ('OK', 'ajustar', 'conflito')]
assert not (faltando or duplicados or estranhos or invalidos), (faltando, duplicados, estranhos, invalidos)

# segunda revisão (opcional, subagente revisor): revisao-2.json = [{"id": ..., "status_final": ..., "nota": ...}] sobrescreve o status
rev = {}
try:
    rev = {r['id']: r for r in json.load(open('revisao-2.json', encoding='utf-8'))}
except FileNotFoundError:
    pass
for r in res:
    if r['id'] in rev:
        r['status_lote'] = r['status']
        r['status'] = rev[r['id']].get('status_final') or r['status']
        r['nota_revisao'] = rev[r['id']].get('nota')

ordem = {i: n for n, i in enumerate(por_id)}
res.sort(key=lambda r: ordem[r['id']])
cont = Counter(r['status'] for r in res)
secoes = ['F1', 'F2', 'F3', 'F4', 'F5', 'RT']
nome = {'F1': 'Fase 1', 'F2': 'Fase 2', 'F3': 'Fase 3', 'F4': 'Fase 4', 'F5': 'Fase 5', 'RT': 'Rotina'}
cel = lambda s: (s or '').replace('|', '\\|').replace('\n', ' ')

out = ['# Revisão do guia, Fases 1 a 5 e Rotina', '',
       f'Blocos cobertos: **{len(res)} de {len(por_id)}** (287 com texto + 2 células vazias da tabela de migrations).', '',
       '| Seção | Blocos | OK | Ajustar | Conflito |', '|---|---|---|---|---|']
for s in secoes:
    c = Counter(r['status'] for r in res if r['id'].startswith(s))
    out.append(f"| {nome[s]} | {sum(c.values())} | {c['OK']} | {c['ajustar']} | {c['conflito']} |")
out.append(f"| **Total** | **{len(res)}** | **{cont['OK']}** | **{cont['ajustar']}** | **{cont['conflito']}** |")
out += ['', '## Conflitos e decisão recomendada', '']
for r in res:
    if r['status'] == 'conflito':
        b = por_id[r['id']]
        out += [f"### {r['id']} ({nome[b['secao']]}{' / ' + b['subsecao'] if b['subsecao'] else ''})", '',
                f"- **Guia:** {b['texto']}", f"- **Problema:** {r['motivo']}",
                f"- **Conflita com:** {r.get('conflito_com') or '-'}",
                f"- **Decisão recomendada:** {r.get('decisao_recomendada') or r.get('ajuste') or '-'}"]
        if r.get('nota_revisao'): out.append(f"- **Segunda revisão:** {r['nota_revisao']}")
        out.append('')
out += ['## Ajustes propostos', '', '| Bloco | Motivo | Ajuste |', '|---|---|---|']
for r in res:
    if r['status'] == 'ajustar':
        nota = f" _(2ª revisão: {r['nota_revisao']})_" if r.get('nota_revisao') else ''
        out.append(f"| {r['id']} | {cel(r['motivo'])}{cel(nota)} | {cel(r.get('ajuste'))} |")
if rev:
    mudou = [r for r in res if r.get('status_lote') and r['status_lote'] != r['status']]
    out += ['', '## Segunda revisão (subagente revisor independente; o agy travou e foi parado)', '',
            f"Achados: {len(rev)}. Blocos com status alterado: {len(mudou)}"
            + (' (' + ', '.join(f"{r['id']}: {r['status_lote']} → {r['status']}" for r in mudou) + ')' if mudou else '') + '.', '',
            '| Bloco | Status final | Achado e correção |', '|---|---|---|']
    for i, a in rev.items():
        out.append(f"| {i} | {a.get('status_final') or 'mantido'} | {cel(a.get('nota'))} |")
out += ['', '## Todos os blocos', '', '| Bloco | Status | Motivo |', '|---|---|---|']
for r in res:
    out.append(f"| {r['id']} | {r['status']} | {cel(r['motivo'])} |")
open('relatorio.md', 'w', encoding='utf-8').write('\n'.join(out) + '\n')
print(dict(cont), len(res))
