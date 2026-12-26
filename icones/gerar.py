#!/usr/bin/env python3
"""Gera o ícone de cada app (aba, app instalado, iPhone, Windows, Safari e splash).

O padrão está no doc-18 (backlog/docs). Ícone: o quadrado amarelo com o MG vermelho reto
e o nome do app embaixo, no azul do "Papelaria"; o loja fica com o MG inclinado do logotipo,
sem nome. Splash: o fundo azul do login da API, o Selo e o nome do app em branco embaixo (o
loja sem nome). Tudo sai do MGPapelariaQuadrado.svg e do MGPapelariaSelo.svg desta pasta e do
nome do app: nenhum arquivo é desenhado à mão.

Precisa de Inkscape 1.x, ImageMagick 7 (magick) e das fontes Roboto Condensed Bold e Roboto
Bold instaladas (o nome vira curva no SVG, então quem abre o arquivo não precisa da fonte).

    python3 icones/gerar.py            # todos os apps
    python3 icones/gerar.py contas     # só um
"""

import os
import re
import subprocess
import sys
import tempfile
import xml.etree.ElementTree as ET

RAIZ = os.path.dirname(os.path.dirname(os.path.abspath(__file__)))
LOGOTIPO = os.path.join(RAIZ, 'icones', 'MGPapelariaQuadrado.svg')
SELO = os.path.join(RAIZ, 'icones', 'MGPapelariaSelo.svg')

AMARELO = '#FFEC00'
VERMELHO = '#FF0000'
AZUL = '#0053E2'
SVG_NS = 'http://www.w3.org/2000/svg'

# pasta do app, nome embaixo do MG (None = MG inclinado, sem nome) e o que gerar:
# 'completo' = aba, app instalado, iPhone, Windows, Safari e splash; 'aba' = só o favicon.ico
APPS = [
    ('pessoas', 'Pessoas', 'completo'),
    ('notas', 'Notas', 'completo'),
    ('negocios', 'Negócios', 'completo'),
    ('contas', 'Contas', 'completo'),
    ('estoque', 'Estoque', 'completo'),
    ('agro', 'Agro', 'completo'),
    ('loja', None, 'completo'),
    ('api', 'API', 'aba'),
]

# Splash do iPhone e do iPad, em pé (o manifest dos apps é portrait):
# pixels da imagem, largura e altura em pontos e a densidade da tela.
SPLASHES = [
    (1320, 2868, 440, 956, 3),  # iPhone 16 Pro Max, 17 Pro Max
    (1206, 2622, 402, 874, 3),  # iPhone 16 Pro, 17, 17 Pro
    (1260, 2736, 420, 912, 3),  # iPhone Air
    (1290, 2796, 430, 932, 3),  # iPhone 16 Plus, 15 Plus, 15 Pro Max, 14 Pro Max
    (1179, 2556, 393, 852, 3),  # iPhone 16, 15, 15 Pro, 14 Pro
    (1284, 2778, 428, 926, 3),  # iPhone 14 Plus, 13 Pro Max, 12 Pro Max
    (1170, 2532, 390, 844, 3),  # iPhone 16e, 14, 13, 13 Pro, 12, 12 Pro
    (1125, 2436, 375, 812, 3),  # iPhone 13 mini, 12 mini, 11 Pro, XS, X
    (1242, 2688, 414, 896, 3),  # iPhone 11 Pro Max, XS Max
    (828, 1792, 414, 896, 2),  # iPhone 11, XR
    (1242, 2208, 414, 736, 3),  # iPhone 8 Plus
    (750, 1334, 375, 667, 2),  # iPhone SE, 8
    (2064, 2752, 1032, 1376, 2),  # iPad Pro 13"
    (2048, 2732, 1024, 1366, 2),  # iPad Pro 12,9", iPad Air 13"
    (1668, 2420, 834, 1210, 2),  # iPad Pro 11" (M4)
    (1668, 2388, 834, 1194, 2),  # iPad Pro 11", iPad Air 11"
    (1640, 2360, 820, 1180, 2),  # iPad Air 10,9", iPad 10ª geração
    (1620, 2160, 810, 1080, 2),  # iPad 10,2"
    (1488, 2266, 744, 1133, 2),  # iPad mini
]

# O MG do logotipo é desenhado inclinado 16,6°; o centro da caixa dele é (252,7; 243,6).
# Reto, a caixa tem 372 x 183 e o centro sai 5,2 para a direita e 4,4 para cima.
MG_CENTRO = (252.7, 243.6)
MG_INCLINACAO = 16.6
MG_RETO_DESLOCAMENTO = (5.2, -4.4)

# desenho com nome: MG reto em cima, nome embaixo, no quadrado de 500
MG_ESCALA = 1.1
MG_Y = 164
NOME_BASE = 406
NOME_FONTE = 150
NOME_LARGURA_MAX = 440

# Splash, em pontos da tela (os px do CSS), igual à tela do index.html (o #mg-splash): o fundo
# do login (linear-gradient(-45deg, ...) com 400% de tamanho, parado no começo da volta), o Selo
# de 190 de largura com os cantos de 10 e a sombra do login, e 26 abaixo o nome com 40 de altura.
SPLASH_CORES = ['#1976d2', '#1565c0', '#0d47a1', '#3490dc']
SELO_AZUL_ANTIGO = '#3f3fc4'
SELO_LARGURA = 190
SELO_ALTURA = SELO_LARGURA * 390 / 500
SELO_CANTO = 10
NOME_ESPACO = 26
NOME_ALTURA = 40
# o nome em Roboto Bold de 100 numa caixa de 117,6 (a fonte de 34 px dentro dos 40 de altura)
NOME_SPLASH_FONTE = 100
NOME_SPLASH_CAIXA = NOME_SPLASH_FONTE * NOME_ALTURA / 34
NOME_SPLASH_BASE = 93


def roda(*args):
    subprocess.run(args, check=True, stdout=subprocess.DEVNULL, stderr=subprocess.DEVNULL)


def caminho_mg():
    arvore = ET.parse(LOGOTIPO)
    for el in arvore.iter('{%s}path' % SVG_NS):
        if el.get('id') == 'path4':
            return el.get('d')
    raise SystemExit('MG não encontrado em ' + LOGOTIPO)


def mg_reto(d):
    cx, cy = MG_CENTRO
    dx, dy = MG_RETO_DESLOCAMENTO
    return (
        f'<path id="mg" fill="{VERMELHO}" fill-rule="evenodd" '
        f'transform="translate(250 {MG_Y}) scale({MG_ESCALA}) translate({-dx} {-dy}) '
        f'rotate({MG_INCLINACAO}) translate({-cx} {-cy})" d="{d}"/>'
    )


def mg_inclinado(d):
    return f'<path id="mg" fill="{VERMELHO}" fill-rule="evenodd" d="{d}"/>'


def svg(conteudo, largura=500, altura=500, caixa='0 0 500 500', titulo=None):
    t = f'<title>{titulo}</title>' if titulo else ''
    return (
        f'<svg xmlns="{SVG_NS}" viewBox="{caixa}" width="{largura}" height="{altura}">'
        f'{t}{conteudo}</svg>\n'
    )


def fundo(largura=500, altura=500):
    return f'<rect id="fundo" width="{largura}" height="{altura}" fill="{AMARELO}"/>'


def desenho(d, nome, tmp):
    """Monta o desenho do app e devolve (conteúdo sem o fundo, caixa do conteúdo)."""
    if nome is None:
        conteudo = mg_inclinado(d)
        base = os.path.join(tmp, 'base.svg')
        with open(base, 'w') as f:
            f.write(svg(fundo() + conteudo))
        return conteudo, caixa(base)

    texto = (
        f'<text id="nome" x="250" y="{NOME_BASE}" text-anchor="middle" '
        f'font-family="Roboto Condensed" font-weight="bold" font-size="{NOME_FONTE}" '
        f'fill="{AZUL}">{nome}</text>'
    )
    base = os.path.join(tmp, 'base.svg')
    with open(base, 'w') as f:
        f.write(svg(fundo() + mg_reto(d) + texto))

    # nome comprido (Negócios) estreita na horizontal até caber
    largura = float(subprocess.check_output(
        ['inkscape', '--query-id=nome', '--query-width', base], stderr=subprocess.DEVNULL))
    if largura > NOME_LARGURA_MAX:
        k = NOME_LARGURA_MAX / largura
        texto = texto.replace(
            '<text id="nome"',
            f'<text id="nome" transform="translate(250 0) scale({k:.4f} 1) translate(-250 0)"')
        with open(base, 'w') as f:
            f.write(svg(fundo() + mg_reto(d) + texto))

    curvas = os.path.join(tmp, 'curvas.svg')
    roda('inkscape', base, '--export-text-to-path', '--export-plain-svg',
         '--export-filename=' + curvas)

    ET.register_namespace('', SVG_NS)
    raiz = ET.parse(curvas).getroot()
    partes = []
    for el in raiz:
        if el.get('id') in ('mg', 'nome'):
            partes.append(ET.tostring(el, encoding='unicode').replace(f' xmlns="{SVG_NS}"', ''))
    conteudo = ''.join(partes)
    return conteudo, caixa(curvas)


def caixa(arquivo):
    """Caixa (x0, y0, x1, y1) do MG e do nome juntos."""
    saida = subprocess.check_output(['inkscape', '--query-all', arquivo],
                                    stderr=subprocess.DEVNULL, text=True)
    x0 = y0 = 1e9
    x1 = y1 = -1e9
    for linha in saida.splitlines():
        ident, x, y, w, h = linha.split(',')
        if ident in ('mg', 'nome'):
            x, y, w, h = float(x), float(y), float(w), float(h)
            x0, y0, x1, y1 = min(x0, x), min(y0, y), max(x1, x + w), max(y1, y + h)
    return x0, y0, x1, y1


def centralizado(conteudo, cx_cy, escala, destino):
    cx, cy = cx_cy
    dx, dy = destino
    return f'<g transform="translate({dx} {dy}) scale({escala:.4f}) translate({-cx:.2f} {-cy:.2f})">{conteudo}</g>'


def png(svg_texto, saida, largura, altura, tmp, opaco=False):
    fonte = os.path.join(tmp, 'png.svg')
    with open(fonte, 'w') as f:
        f.write(svg_texto)
    roda('inkscape', fonte, '--export-type=png', '--export-filename=' + saida,
         '-w', str(largura), '-h', str(altura))
    args = ['magick', saida, '-strip']
    if opaco:
        args += ['-background', AMARELO, '-alpha', 'remove', '-alpha', 'off']
    roda(*args, saida)


def jpg(svg_texto, saida, largura, altura, tmp):
    """A splash do iPhone vai em JPEG: em PNG o degradê não comprime (1,8 MB cada, contra 130 KB)."""
    intermediario = os.path.join(tmp, 'splash.png')
    png(svg_texto, intermediario, largura, altura, tmp, opaco=True)
    roda('magick', intermediario, '-strip', '-quality', '92', saida)


def selo_limpo(tmp):
    """O Selo do login com o "Papelaria" no azul novo, sem os metadados do Inkscape."""
    with open(SELO) as f:
        texto = re.sub(SELO_AZUL_ANTIGO, AZUL, f.read(), flags=re.I)
    fonte = os.path.join(tmp, 'selo.svg')
    with open(fonte, 'w') as f:
        f.write(texto)
    limpo = os.path.join(tmp, 'selo-limpo.svg')
    roda('inkscape', fonte, '--export-plain-svg', '--export-filename=' + limpo)
    with open(limpo) as f:
        texto = f.read()
    texto = texto[texto.find('<svg'):]
    texto = re.sub(r'<metadata.*?</metadata>', '', texto, flags=re.S)
    return texto


def nome_splash(nome, tmp):
    """O nome do app em branco, em curva, numa caixa da altura da letra; devolve (svg, largura)."""
    texto = (
        f'<text id="nome" x="{{x}}" y="{NOME_SPLASH_BASE}" text-anchor="middle" '
        f'font-family="Roboto" font-weight="bold" font-size="{NOME_SPLASH_FONTE}" '
        f'fill="#FFFFFF">{nome}</text>'
    )
    base = os.path.join(tmp, 'nome.svg')
    with open(base, 'w') as f:
        f.write(svg(texto.format(x=1000), 2000, NOME_SPLASH_CAIXA, f'0 0 2000 {NOME_SPLASH_CAIXA}'))
    largura = float(subprocess.check_output(
        ['inkscape', '--query-id=nome', '--query-width', base], stderr=subprocess.DEVNULL)) + 8
    with open(base, 'w') as f:
        f.write(svg(texto.format(x=largura / 2), largura, NOME_SPLASH_CAIXA,
                    f'0 0 {largura:.2f} {NOME_SPLASH_CAIXA:.2f}'))
    curvas = os.path.join(tmp, 'nome-curvas.svg')
    roda('inkscape', base, '--export-text-to-path', '--export-plain-svg',
         '--export-filename=' + curvas)
    with open(curvas) as f:
        texto = f.read()
    texto = texto[texto.find('<svg'):]
    texto = re.sub(r'<metadata.*?</metadata>', '', texto, flags=re.S)
    return texto, largura


def aninhado(svg_texto, x, y, largura, altura, extra=''):
    """Põe um SVG dentro de outro, na posição e no tamanho dados."""
    caixa = re.search(r'viewBox="([^"]+)"', svg_texto).group(1)
    miolo = svg_texto[svg_texto.find('>', svg_texto.find('<svg')) + 1:svg_texto.rfind('</svg>')]
    return (f'<svg x="{x:.2f}" y="{y:.2f}" width="{largura:.2f}" height="{altura:.2f}" '
            f'viewBox="{caixa}" {extra}>{miolo}</svg>')


def sombra(ident, dy, desfoque, opacidade, x, y, largura, altura):
    """O box-shadow / drop-shadow do CSS (o desfoque do CSS é o dobro do stdDeviation), na área
    dada com folga para o desfoque. Sem feDropShadow, que o Inkscape não desenha, e com a área em
    coordenadas da tela: a caixa de um grupo com SVG aninhado o Inkscape calcula errado."""
    folga = 3 * desfoque + dy
    return (
        f'<filter id="{ident}" filterUnits="userSpaceOnUse" x="{x - folga:.2f}" y="{y - folga:.2f}" '
        f'width="{largura + 2 * folga:.2f}" height="{altura + 2 * folga:.2f}" '
        'color-interpolation-filters="sRGB">'
        f'<feGaussianBlur in="SourceAlpha" stdDeviation="{desfoque}"/>'
        f'<feOffset dy="{dy}" result="desfoque"/>'
        f'<feFlood flood-color="#000" flood-opacity="{opacidade}"/>'
        '<feComposite in2="desfoque" operator="in"/>'
        '<feMerge><feMergeNode/><feMergeNode in="SourceGraphic"/></feMerge></filter>'
    )


def tela_splash(wpt, hpt, selo, nome):
    """A splash em pontos: o fundo do login no começo da volta, o Selo e o nome."""
    # o fundo do CSS tem 400% de tamanho na posição 0% 50%: a caixa de 4w x 4h começa em
    # (0, -1,5h). A linha do degradê de -45° passa pelo centro dela, apontando para cima e à
    # esquerda, com o comprimento |4w sen| + |4h cos|.
    cx, cy = 2 * wpt, 0.5 * hpt
    meio = 0.70711 * 4 * (wpt + hpt) / 2
    ux = uy = 0.70711
    x1, y1, x2, y2 = cx + ux * meio, cy + uy * meio, cx - ux * meio, cy - uy * meio
    paradas = ''.join(
        f'<stop offset="{i / (len(SPLASH_CORES) - 1):.4f}" stop-color="{c}"/>'
        for i, c in enumerate(SPLASH_CORES))
    bloco = SELO_ALTURA + (NOME_ESPACO + NOME_ALTURA if nome else 0)
    topo = (hpt - bloco) / 2
    sx = (wpt - SELO_LARGURA) / 2
    ny = topo + SELO_ALTURA + NOME_ESPACO
    nl = NOME_ALTURA * nome[1] / NOME_SPLASH_CAIXA if nome else 0
    defs = (
        f'<defs><linearGradient id="fundo" gradientUnits="userSpaceOnUse" x1="{x1:.2f}" '
        f'y1="{y1:.2f}" x2="{x2:.2f}" y2="{y2:.2f}">{paradas}</linearGradient>'
        f'{sombra("sombra-selo", 15, 17.5, 0.3, sx, topo, SELO_LARGURA, SELO_ALTURA)}'
        f'{sombra("sombra-nome", 2, 4, 0.25, (wpt - nl) / 2, ny, nl, NOME_ALTURA)}'
        f'<clipPath id="canto"><rect x="{sx:.2f}" y="{topo:.2f}" width="{SELO_LARGURA}" '
        f'height="{SELO_ALTURA:.2f}" rx="{SELO_CANTO}"/></clipPath></defs>'
    )
    corpo = (
        f'<rect width="{wpt}" height="{hpt}" fill="url(#fundo)"/>'
        f'<g filter="url(#sombra-selo)"><g clip-path="url(#canto)">'
        f'{aninhado(selo, sx, topo, SELO_LARGURA, SELO_ALTURA)}</g></g>'
    )
    if nome:
        corpo += (f'<g filter="url(#sombra-nome)">'
                  f'{aninhado(nome[0], (wpt - nl) / 2, ny, nl, NOME_ALTURA)}</g>')
    return defs + corpo


def gera(pasta, nome, perfil, d):
    publico = os.path.join(RAIZ, pasta, 'public')
    icons = os.path.join(publico, 'icons')
    titulo = 'MG Papelaria' + (f' · {nome}' if nome else '')

    with tempfile.TemporaryDirectory() as tmp:
        conteudo, (x0, y0, x1, y1) = desenho(d, nome, tmp)
        centro = ((x0 + x1) / 2, (y0 + y1) / 2)
        diagonal = ((x1 - x0) ** 2 + (y1 - y0) ** 2) ** 0.5
        normal = svg(fundo() + conteudo, titulo=titulo)

        # favicon.ico: 16, 32 e 48 desenhados um a um a partir do SVG
        tamanhos_ico = []
        for n in (16, 32, 48):
            p = os.path.join(tmp, f'ico-{n}.png')
            png(normal, p, n, n, tmp)
            tamanhos_ico.append(p)
        roda('magick', *tamanhos_ico, os.path.join(publico, 'favicon.ico'))
        print(f'{pasta}: favicon.ico')
        if perfil == 'aba':
            return

        os.makedirs(icons, exist_ok=True)
        with open(os.path.join(publico, 'favicon.svg'), 'w') as f:
            f.write(normal)

        for n in (16, 32, 96, 128):
            png(normal, os.path.join(icons, f'favicon-{n}x{n}.png'), n, n, tmp)
        for n in (128, 192, 256, 384, 512):
            png(normal, os.path.join(icons, f'icon-{n}x{n}.png'), n, n, tmp)
        for n in (120, 152, 167, 180):
            png(normal, os.path.join(icons, f'apple-icon-{n}x{n}.png'), n, n, tmp, opaco=True)
        png(normal, os.path.join(icons, 'ms-icon-144x144.png'), 144, 144, tmp, opaco=True)

        # Android: o desenho inteiro dentro do círculo de 80% que o celular nunca recorta
        mascara = svg(fundo() + centralizado(conteudo, centro, 0.78 * 500 / diagonal, (250, 250)))
        png(mascara, os.path.join(icons, 'icon-maskable-512x512.png'), 512, 512, tmp, opaco=True)

        # Safari (aba fixada): uma cor só, sem fundo; o Safari pinta na cor do theme-color
        mono = re.sub(r'fill(:|=")#[0-9a-fA-F]{3,6}', r'fill\g<1>#000000', conteudo)
        with open(os.path.join(icons, 'safari-pinned-tab.svg'), 'w') as f:
            f.write(svg(mono, titulo=titulo))

        # splash: o Selo e o nome (a tela animada do index.html usa os dois arquivos) e a imagem
        # do iPhone e do iPad, que é essa tela parada no começo da volta do fundo
        selo = selo_limpo(tmp)
        with open(os.path.join(icons, 'splash-selo.svg'), 'w') as f:
            f.write(selo)
        nome_svg = None
        if nome:
            nome_svg = nome_splash(nome, tmp)
            with open(os.path.join(icons, 'splash-nome.svg'), 'w') as f:
                f.write(nome_svg[0])
        for w, h, wpt, hpt, dpr in SPLASHES:
            tela = svg(tela_splash(wpt, hpt, selo, nome_svg), w, h, f'0 0 {wpt} {hpt}')
            jpg(tela, os.path.join(icons, f'apple-splash-{w}x{h}.jpg'), w, h, tmp)
        print(f'{pasta}: favicon.svg, icons/ ({len(SPLASHES)} splashes)')


def main():
    escolhidos = sys.argv[1:]
    pastas = [pasta for pasta, _, _ in APPS]
    desconhecidos = [e for e in escolhidos if e not in pastas]
    if desconhecidos:
        sys.exit(f'app desconhecido: {", ".join(desconhecidos)} (os apps são: {", ".join(pastas)})')
    d = caminho_mg()
    for pasta, nome, perfil in APPS:
        if not escolhidos or pasta in escolhidos:
            gera(pasta, nome, perfil, d)


if __name__ == '__main__':
    main()
