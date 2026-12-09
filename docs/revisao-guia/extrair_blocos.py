"""Extrai os blocos de texto das Fases 1-5 e Rotina do guia (leitura da revisão 79) para blocos.json e blocos.md.
Uso: python extrair_blocos.py <arquivo da leitura atRev 79> <pasta de saída>"""
import json, re, sys, html
import xml.etree.ElementTree as ET

raw = open(sys.argv[1], encoding='utf-8').read().split('\n')[0]
root = ET.fromstring(json.loads(raw)['data']['xml'])
PREFIX = {'Fase 1': 'F1', 'Fase 2': 'F2', 'Fase 3': 'F3', 'Fase 4': 'F4', 'Fase 5': 'F5', 'Rotina': 'RT'}

def texto(el):
    out = []
    for t in el.iter():
        if t.tag == 'text':
            s = ''.join(t.itertext())
            inner = list(t)
            if any(c.tag == 'code' for c in t.iter()): s = '`' + s + '`'
            if any(c.tag == 'bold' for c in t.iter()): s = '**' + s + '**'
            out.append(s)
    # Trechos de código/negrito partidos em várias runs saem colados: junta `a``b` em `ab`.
    return ''.join(out).replace('``', '').replace('****', '')

blocos, sec, sub, cont = [], None, None, {}
def walk(el, ctx):
    global sec, sub
    for ch in el:
        if ch.tag == 'paragraph':
            t = texto(ch); h = ch.get('heading')
            if h == '2':
                sec = next((v for k, v in PREFIX.items() if t.startswith(k)), None); sub = None
            elif h == '3': sub = t
            if sec:
                cont[sec] = cont.get(sec, 0) + 1
                blocos.append({'id': f'{sec}-{cont[sec]:03d}', 'secao': sec, 'subsecao': sub,
                               'tipo': 'titulo' if h else ctx, 'texto': t})
        elif ch.tag == 'table':
            for ri, row in enumerate([r for r in ch if r.tag == 'row']):
                for ci, cell in enumerate([c for c in row if c.tag == 'cell']):
                    walk(cell, f'tabela linha {ri} coluna {ci}' + (' (cabeçalho)' if cell.get('header') == 'true' else ''))
        elif ch.tag == 'list':
            for ii, item in enumerate([i for i in ch if i.tag == 'listItem'], 1):
                walk(item, f"{ctx} > item {ii}" if ctx.startswith('lista') else f"lista {ch.get('kind')} item {ii}")
        else:
            walk(ch, ctx)
walk(root, 'parágrafo')
from collections import Counter
print(Counter(b['secao'] for b in blocos), len(blocos))
json.dump(blocos, open(sys.argv[2] + '/blocos.json', 'w', encoding='utf-8'), ensure_ascii=False, indent=1)
with open(sys.argv[2] + '/blocos.md', 'w', encoding='utf-8') as f:
    f.write('# Blocos do guia (Fases 1 a 5 e Rotina), revisão 79\n\n')
    for b in blocos:
        f.write(f"- **{b['id']}** [{b['subsecao'] or '-'} | {b['tipo']}] {b['texto']}\n")
