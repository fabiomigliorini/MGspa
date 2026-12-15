"""Cruza a "Agenda de Vendas" da Safra (xlsx) com o PDF da tela Maquineta do contas.

Uso: python3 -I cruza_safra.py <agenda.xlsx> <maquineta.pdf> [--terminal 10824090]

So' biblioteca padrao (nao ha' openpyxl) e o pdftotext do poppler.
A Safra usa o horario de Brasilia; aqui tudo sai em Cuiaba (uma hora a menos).
"""

import argparse
import re
import subprocess
import sys
import zipfile
import xml.etree.ElementTree as ET
from collections import Counter
from datetime import datetime, timedelta

NS = '{http://schemas.openxmlformats.org/spreadsheetml/2006/main}'
VALOR = r'(\d{1,3}(?:\.\d{3})*,\d\d)'


def valor(texto):
    return float(texto.replace('R$', '').replace('.', '').replace(',', '.').strip())


def brl(v):
    return f'{v:,.2f}'.replace(',', 'X').replace('.', ',').replace('X', '.')


def sem_zeros(nsu):
    return (nsu or '').strip().lstrip('0')


def ler_safra(caminho):
    z = zipfile.ZipFile(caminho)
    sst = []
    if 'xl/sharedStrings.xml' in z.namelist():
        for si in ET.fromstring(z.read('xl/sharedStrings.xml')).iter(NS + 'si'):
            sst.append(''.join(t.text or '' for t in si.iter(NS + 't')))
    planilha = sorted(n for n in z.namelist() if re.match(r'xl/worksheets/sheet\d+\.xml$', n))[0]
    linhas = []
    for row in ET.fromstring(z.read(planilha)).iter(NS + 'row'):
        d = {}
        for c in row.findall(NS + 'c'):
            col = re.match(r'[A-Z]+', c.get('r')).group()
            v = c.find(NS + 'v')
            if v is None:
                inline = c.find(NS + 'is')
                d[col] = ''.join(t.text or '' for t in inline.iter(NS + 't')) if inline is not None else ''
            elif c.get('t') == 's':
                d[col] = sst[int(v.text)]
            else:
                d[col] = v.text or ''
        linhas.append(d)
    # cabecalho pelo nome, nao pela letra da coluna
    for i, d in enumerate(linhas):
        if 'Número Sequencial Único' in d.values():
            cab = {nome.strip(): col for col, nome in d.items() if nome}
            break
    else:
        sys.exit('Cabeçalho "Número Sequencial Único" não encontrado no xlsx.')
    campos = {
        'data': 'Data da Venda', 'hora': 'Horário', 'bandeira': 'Bandeira / Arranjo',
        'cartao': 'Número do Cartão', 'modalidade': 'Modalidade', 'captura': 'Tipo de Captura',
        'terminal': 'Número do Terminal', 'bruto': 'Valor Bruto da Venda',
        'liquido': 'Valor Líquido da Venda', 'nsu': 'Número Sequencial Único',
        'aut': 'Número de Autorização', 'parcela': 'Parcela',
    }
    vendas = []
    for d in linhas[i + 1:]:
        r = {k: (d.get(cab.get(nome, ''), '') or '').strip() for k, nome in campos.items()}
        if not r['nsu'] or not r['bruto']:
            continue
        r['valor'] = valor(r['bruto'])
        try:
            r['cuiaba'] = (datetime.strptime(f"{r['data']} {r['hora']}", '%d/%m/%Y %H:%M:%S')
                           - timedelta(hours=1)).strftime('%d/%m %H:%M:%S')
        except ValueError:
            r['cuiaba'] = f"{r['data']} {r['hora']} (Brasília)"
        vendas.append(r)
    return vendas


def ler_pdf(caminho):
    txt = subprocess.run(['pdftotext', '-layout', caminho, '-'], capture_output=True, text=True,
                         check=True).stdout
    # na virada de pagina o rodape da tela cola na linha: "arrow_back  16:14 Debito ... apps",
    # as vezes sem espaco ("arrow_back11:03 Debito"), e o valor cai sozinho numa linha abaixo
    linhas = [re.sub(r'\s+(apps|fact_check)\s*$', '', re.sub(r'^\s*arrow_back\s*', '', l))
              for l in txt.splitlines()]
    resumo = {}
    for nome in ('Total', 'Informado', 'Diferença'):
        for l in linhas:
            m = re.match(rf'\s*{nome}\s+(-?\d+)\s+(-?{VALOR})\s*$', l)
            if m:
                resumo[nome] = (int(m.group(1)), m.group(2))
    sistema = []
    # o parcelado vem como "Credito 6x"
    lancamento = r'\s*(\d\d:\d\d) ([^\d·|]+?(?: \d+x)?)(?:\s{2,}|$)'
    for i, l in enumerate(linhas):
        m = re.match(lancamento, l)
        if not m:
            continue
        hora, tipo = m.group(1), m.group(2).strip()
        v, det = None, None
        for j in range(i, min(i + 10, len(linhas))):
            if j > i and re.match(lancamento, linhas[j]):
                break
            if v is None:
                mv = (re.search(VALOR + r'\s+event', linhas[j])
                      or re.fullmatch(r'\s*' + VALOR + r'\s*', linhas[j]))
                if mv:
                    v = mv.group(1)
            if det is None and j > i and '·' in linhas[j] and 'App Contas' not in linhas[j]:
                det = linhas[j].strip()
            if v is not None and det is not None:
                break
        if det is None:
            continue
        partes = [p.strip() for p in det.split('·')]
        nsu, aut = None, None
        for k, p in enumerate(partes):
            if p.startswith('NSU '):
                nsu = p[4:].strip()
                aut = partes[k + 1] if k + 1 < len(partes) else None
        if nsu is None and len(partes) > 1:
            aut = partes[1]
        venda = next((p for p in partes if p.startswith('Venda')), '')
        sistema.append({'hora': hora, 'tipo': tipo, 'valor': valor(v) if v else None,
                        'bandeira': partes[0], 'nsu': nsu, 'aut': aut, 'venda': venda,
                        'linha': det})
    return resumo, sistema


def tipo_safra(modalidade):
    return 'Débito' if 'débito' in modalidade.lower() else 'Crédito'


def main():
    ap = argparse.ArgumentParser()
    ap.add_argument('xlsx')
    ap.add_argument('pdf')
    ap.add_argument('--terminal')
    a = ap.parse_args()

    safra = ler_safra(a.xlsx)
    resumo, sistema = ler_pdf(a.pdf)

    print('== Tela da maquineta (PDF)')
    for nome, (qtd, v) in resumo.items():
        print(f'   {nome:<10} {qtd:>4}  {v:>12}')
    soma = sum(s['valor'] or 0 for s in sistema)
    print(f'   Lidas no detalhe: {len(sistema)} lançamentos, {brl(soma)}')
    if 'Total' in resumo and (len(sistema) != resumo['Total'][0]
                              or brl(soma) != resumo['Total'][1]):
        print(f"   ATENÇÃO: o detalhe não bate com o Total ({resumo['Total'][0]}, "
              f"{resumo['Total'][1]}): algum lançamento não foi lido no PDF")
    sem_valor = [s for s in sistema if s['valor'] is None]
    if sem_valor:
        print(f'   ATENÇÃO: {len(sem_valor)} lançamento(s) sem valor lido no PDF')

    if a.terminal:
        terminais = [a.terminal]
    else:
        por_nsu = {sem_zeros(r['nsu']): r['terminal'] for r in safra}
        achados = Counter(por_nsu[sem_zeros(s['nsu'])] for s in sistema
                          if s['nsu'] and sem_zeros(s['nsu']) in por_nsu)
        if not achados:
            sys.exit('Nenhum NSU do PDF está no xlsx: é o dia certo? Passe --terminal.')
        terminais = [t for t, _ in achados.most_common()]
        if len(terminais) > 1:
            print(f'\nATENÇÃO: NSUs do PDF em mais de um terminal: {dict(achados)}')
    doterm = [r for r in safra if r['terminal'] in terminais]
    print(f"\n== Safra, terminal {', '.join(terminais)}: {len(doterm)} vendas, "
          f"{brl(sum(r['valor'] for r in doterm))}")

    def minutos(hora):
        m = re.search(r'(\d\d):(\d\d)(?::\d\d)?$', hora or '')
        return int(m.group(1)) * 60 + int(m.group(2)) if m else None

    # 1o passe pelo NSU, 2o pela autorizacao (sem diferenciar maiuscula), 3o pelo valor e
    # tipo ate' 5 minutos de distancia: a autorizacao digitada errada (dfpjh3 x DFPJM3)
    par, usados = {}, set()
    for passe in ('nsu', 'aut', 'valor'):
        for ri, r in enumerate(doterm):
            if ri in par:
                continue
            for si, s in enumerate(sistema):
                if si in usados:
                    continue
                if passe == 'nsu':
                    ok = s['nsu'] and sem_zeros(s['nsu']) == sem_zeros(r['nsu'])
                elif passe == 'aut':
                    ok = s['aut'] and s['aut'].lower() == r['aut'].lower()
                else:
                    ms, mr = minutos(s['hora']), minutos(r['cuiaba'])
                    ok = (s['valor'] is not None and abs(s['valor'] - r['valor']) < 0.005
                          and s['tipo'].startswith(tipo_safra(r['modalidade']))
                          and ms is not None and mr is not None and abs(ms - mr) <= 5)
                if ok:
                    par[ri] = si
                    usados.add(si)
                    break

    def mostra_safra(r):
        return (f"{r['cuiaba']} (Cuiabá)  {brl(r['valor']):>9}  {r['bandeira']} {r['modalidade']}  "
                f"NSU {r['nsu']}  aut {r['aut']}  cartão {r['cartao']}  {r['captura']}  "
                f"líquido {r['liquido'].replace('R$', '').strip()}")

    so_safra = [r for ri, r in enumerate(doterm) if ri not in par]
    so_sistema = [s for si, s in enumerate(sistema) if si not in usados]
    print(f'\n== Só na Safra ({len(so_safra)}): passou na maquininha e não está na tela')
    for r in so_safra:
        print('   ' + mostra_safra(r))
    print(f'\n== Só no sistema ({len(so_sistema)}): está na tela e não está nesse xlsx')
    for s in so_sistema:
        print(f"   {s['hora']}  {brl(s['valor']) if s['valor'] else '?':>9}  {s['tipo']}  {s['linha']}")

    print('\n== Casadas com divergência')
    nada = True
    for ri, si in par.items():
        r, s = doterm[ri], sistema[si]
        if (s['nsu'] is None or sem_zeros(s['nsu']) != sem_zeros(r['nsu'])) and \
                (s['aut'] or '').lower() != r['aut'].lower():
            print(f"   AUTORIZAÇÃO: Safra {r['aut']} x sistema {s['aut']}  {brl(r['valor'])}  "
                  f"{r['cuiaba']} (Cuiabá)  {s['venda']}")
            nada = False
        if s['valor'] is not None and abs(s['valor'] - r['valor']) > 0.005:
            print(f"   VALOR: Safra {brl(r['valor'])} x sistema {brl(s['valor'])}  {s['linha']}")
            nada = False
        if not s['tipo'].startswith(tipo_safra(r['modalidade'])) or \
                s['bandeira'].upper() != r['bandeira'].upper():
            print(f"   TIPO/BANDEIRA: Safra {r['bandeira']} {r['modalidade']} x sistema "
                  f"{s['bandeira']} {s['tipo']}  {s['venda']}")
            nada = False
    if nada:
        print('   nenhuma')

    total_safra = sum(r['valor'] for r in doterm)
    print('\n== Conta')
    print(f"   sistema {brl(soma)} + só na Safra {brl(sum(r['valor'] for r in so_safra))} "
          f"- só no sistema {brl(sum(s['valor'] or 0 for s in so_sistema))} "
          f"= {brl(soma + sum(r['valor'] for r in so_safra) - sum(s['valor'] or 0 for s in so_sistema))}"
          f"  (Safra {brl(total_safra)})")
    if 'Informado' in resumo:
        print(f"   informado (borderô) {resumo['Informado'][1]}: quem fecha a conta é o borderô")


if __name__ == '__main__':
    main()
