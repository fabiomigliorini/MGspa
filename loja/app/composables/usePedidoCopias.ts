// O pedido de cópias em andamento na página do setor: os arquivos, as escolhas de cada um, o
// passo a passo, o upload, a conta e o envio. A página cria (criarPedidoCopias) e as etapas
// usam (usePedidoCopias). No balcão, é o mesmo passo a passo com o pedido de uma senha, aberto
// pelo PDV: sem os dados do cliente, e o fim salva o pedido da senha em vez de enviar um novo.
//
// Cada PDF passa pelas etapas dele na ordem em que entrou; depois as montagens de fotos; depois
// o resumo, que envia. O que o cliente escolhe vale na hora no arquivo: Voltar não desfaz.

export type Etapa = 'arquivos' | 'paginas' | 'como' | 'montagem' | 'resumo'

export interface Opcoes {
  papel: string | null
  cor: boolean | null
  // "2-4, 9": colorido só nessas; nulo = todas. Hoje vem só do balcão
  paginascor: string | null
  frenteverso: boolean | null
  copias: number
  encadernacao: boolean | null
  // na mesma encadernação do arquivo anterior
  encadernacaoanterior: boolean | null
  plastificacao: boolean | null
}

export interface Envio {
  token: string | null
  // Date.now() de quando subiu: o servidor apaga em 24 h o que não virou pedido
  enviado: number | null
  // 0 a 1 enquanto espera a vez ou sobe; nulo parado
  progresso: number | null
  erro: string | null
}

export interface FotoMontagem {
  chave: string
  arquivo: File
  envio: Envio
}

export interface ItemPedido {
  chave: string
  tipo: 'documento' | 'montagem'
  // o que vai para o pedido: o PDF (ou o cortado do Só algumas), o PDF das folhas montadas
  arquivo: File | null
  // documento: o PDF como veio; quando é outro que o arquivo, o cliente escolheu Só algumas
  original: File | null
  selecao: string | null
  paginasOriginal: number | null
  paginas: number | null
  formato: Tamanho | null
  contando: boolean
  opcoes: Opcoes
  // já recebeu as opções do anterior
  iniciado: boolean
  configurado: boolean
  envio: Envio
  envioOriginal: Envio
  // a tinta de cada página do PDF como veio (fração de branco), só na memória
  brancos: number[]
  tinta: 'medindo' | 'pronta' | 'falhou' | null
  coloridas: boolean[] | null
  // montagem
  folha: Tamanho
  fotos: FotoMontagem[]
  estado: ({ paginas?: unknown } & Record<string, unknown>) | null
  // o que estava montado quando o PDF saiu: as fotos, a folha e as páginas do estado
  montada: string | null
  // as folhas montadas antes que o balcão reabre sem as fotos: muda só as opções
  antiga: boolean
  // quantas fotos tinha a montagem antiga; nulo, uma foto avulsa
  fotosAntigas: number | null
}

export interface DadosCliente {
  nome: string
  celular: string
  cnpj: string
  observacoes: string
}

// a senha do papel (?senha=): o pedido vai para ela. Sem a consulta da senha (rede, senha
// cancelada), só o token: o pedido vai do mesmo jeito e o servidor recusa dizendo o motivo
export interface SenhaPapel {
  token: string
  senha: string | null
  fila: string | null
  situacao: string | null
}

// o pedido da senha como o balcão abre (GET v1/atendimento/balcao/{codatendimento})
export interface ArquivoBalcao {
  token: string
  nome: string
  tipo: 'pdf' | 'imagem'
  paginas: number | null
  url: string
  fotos: number | null
  opcoes: Opcoes
  original: { token: string, nome: string, paginas: number | null, url: string } | null
  selecao: string | null
  montagem: {
    versao: number | null
    folha: Tamanho | null
    estado: ItemPedido['estado']
    fotos: { token: string, chave: string | null, nome: string, url: string }[]
  } | null
}

export interface PedidoBalcao {
  setor: SetorCopias
  atendimento: { codatendimento: number, senha: string, fila: string, nome: string | null }
  // por que não dá para alterar; nulo, pode
  motivo: string | null
  // o que o pedido era quando abriu: o que mudou depois recusa ao salvar
  versao: string
  arquivos: ArquivoBalcao[]
}

// o login de quem usa o PDV e a chave do atendimento, que o PDV deu ao abrir a aba
export interface Balcao extends PedidoBalcao {
  login: string
  chave: string
}

export const LIMITE_COPIAS = 100

let contador = 0
export function novaChave(): string {
  return Date.now().toString(36) + (contador++).toString(36)
}

// o mais comum já marcado: só frente, 1 cópia, sem acabamento. Papel e cor o cliente escolhe
export function opcoesPadrao(): Opcoes {
  return {
    papel: null,
    cor: null,
    paginascor: null,
    frenteverso: false,
    copias: 1,
    encadernacao: false,
    encadernacaoanterior: false,
    plastificacao: false
  }
}

export function novoItem(tipo: ItemPedido['tipo'], arquivo: File | null, folha: Tamanho = 'A4'): ItemPedido {
  return {
    chave: novaChave(),
    tipo,
    arquivo,
    original: tipo === 'documento' ? arquivo : null,
    selecao: null,
    paginasOriginal: null,
    paginas: null,
    formato: null,
    contando: false,
    opcoes: opcoesPadrao(),
    iniciado: false,
    configurado: false,
    envio: novoEnvio(),
    envioOriginal: novoEnvio(),
    brancos: [],
    tinta: null,
    coloridas: null,
    folha,
    fotos: [],
    estado: null,
    montada: null,
    antiga: false,
    fotosAntigas: null
  }
}

export function copiasValidas(copias: unknown): boolean {
  return Number.isInteger(copias) && (copias as number) >= 1 && (copias as number) <= LIMITE_COPIAS
}

const TIPOS_FOTO = ['image/jpeg', 'image/png', 'image/webp']

const [criarPedidoCopias, usePedidoCopiasInjetado] = createInjectionState((
  setor: Ref<SetorCopias>,
  senha: Ref<SenhaPapel | null>,
  balcao: Balcao | null = null
) => {
  const toast = useToast()
  const confirmar = useConfirmar()
  const { $api } = useNuxtApp()
  const envios = useEnvioArquivos(setor)
  const envioFotos = useEnvioFotos(setor)
  const presencas = usePresencas()
  const cliente = useCliente()
  const { guardarPedido } = usePedidos()

  // o rascunho do balcão é da senha: dois pedidos do mesmo setor não se misturam
  const rascunho = computed(() => (balcao ? `b${balcao.atendimento.codatendimento}` : String(setor.value.codsetor)))
  const cabecalhosBalcao = balcao ? { 'Authorization': `Bearer ${balcao.login}`, 'X-Atendimento-Chave': balcao.chave } : undefined

  const itens = ref<ItemPedido[]>([])
  const etapa = ref<Etapa>('arquivos')
  const atual = ref<string | null>(null)
  const historico = ref<{ etapa: Etapa, atual: string | null }[]>([])
  const abrindo = ref(false)
  // balcão: baixando os arquivos do pedido
  const baixando = ref<{ atual: number, total: number } | null>(null)
  const erroAbertura = ref<string | null>(null)
  const enviando = ref(false)
  const salvo = ref(false)

  const preferencial = ref<boolean | null>(null)
  const naLoja = ref<boolean | null>(null)
  // o "Sim, vou buscar lá" de quem está longe do setor
  const setorConfirmado = ref(false)
  const dados = ref<DadosCliente>({ nome: '', celular: '', cnpj: '', observacoes: '' })

  const documentos = computed(() => itens.value.filter(i => i.tipo === 'documento'))
  const montagens = computed(() => itens.value.filter(i => i.tipo === 'montagem'))
  // os arquivos na ordem do pedido: os documentos e, no meio deles, as folhas de antes da montagem
  // que o balcão reabre, no lugar em que o cliente mandou (o "junto com o anterior" não muda de
  // par); depois as montagens
  const ordem = computed(() => [
    ...itens.value.filter(i => i.tipo === 'documento' || i.antiga),
    ...montagens.value.filter(m => m.arquivo && !m.antiga)
  ])
  const itemAtual = computed(() => itens.value.find(i => i.chave === atual.value) ?? null)

  // ---------------------------------------------------------------- o catálogo no arquivo

  function papelDo(item: ItemPedido): Papel | undefined {
    return acharPapel(setor.value, item.opcoes.papel)
  }

  function cortado(item: ItemPedido): boolean {
    return item.tipo === 'documento' && item.arquivo !== item.original
  }

  // O que o papel não tem sai das opções: sem a escolha, fica o único jeito que existe.
  function aplicarRestricoes(item: ItemPedido, tamanho: Tamanho | null) {
    const o = item.opcoes
    const papel = papelDo(item)
    if (papel && !papel.temcor) {
      o.cor = false
      o.paginascor = null
    }
    if ((papel && !papel.frenteverso) || item.paginas === 1) o.frenteverso = false
    const doTamanho = papelDoTamanho(setor.value, tamanho)
    if (doTamanho && !doTamanho.encadernacaofolhas) {
      o.encadernacao = false
      o.encadernacaoanterior = false
    }
    if (doTamanho && doTamanho.plastificacao === null) o.plastificacao = false
  }

  function completo(item: ItemPedido): boolean {
    const o = item.opcoes
    return !!papelDo(item)
      && o.cor !== null
      && o.frenteverso !== null
      && o.encadernacao !== null
      && o.plastificacao !== null
      && copiasValidas(o.copias)
  }

  // Do segundo documento em diante, as opções vêm do documento configurado mais próximo antes
  // dele; as páginas coloridas são as dele e não vêm. As fotos são outra coisa: não herdam.
  function iniciar(item: ItemPedido) {
    if (item.iniciado) return
    item.iniciado = true
    if (item.tipo !== 'documento') return
    const antes = documentos.value.slice(0, documentos.value.indexOf(item)).reverse()
    const anterior = antes.find(d => d.configurado)
    if (!anterior) return
    const o = anterior.opcoes
    item.opcoes = {
      ...o,
      cor: o.paginascor ? null : o.cor,
      paginascor: null
    }
  }

  // ---------------------------------------------------------------- tinta (sulfite)

  const filaTinta: ItemPedido[] = []
  const medicoes = new Map<string, AbortController>()
  let medindo = false

  function medir(item: ItemPedido) {
    item.tinta = 'medindo'
    item.brancos = []
    filaTinta.push(item)
    void rodarTinta()
  }

  // um PDF de cada vez
  async function rodarTinta() {
    if (medindo) return
    medindo = true
    try {
      while (filaTinta.length) {
        const item = filaTinta.shift()!
        if (!item.original || !itens.value.includes(item)) continue
        const controle = new AbortController()
        medicoes.set(item.chave, controle)
        const mediu = await medirTinta(item.original, (n, branco) => {
          item.brancos[n - 1] = branco
        }, controle.signal)
        medicoes.delete(item.chave)
        if (!controle.signal.aborted) item.tinta = mediu ? 'pronta' : 'falhou'
      }
    } finally {
      medindo = false
    }
  }

  // as páginas que contam: as escolhidas, com a numeração do PDF como veio
  function paginasQueContam(item: ItemPedido): number[] {
    const total = item.paginasOriginal ?? item.brancos.length
    if (item.selecao) return lerPaginas(item.selecao, total || Infinity).paginas ?? []
    return Array.from({ length: total }, (_, i) => i + 1)
  }

  // A jato de tinta (o A4 colorido e todo A3) encharca o sulfite: o papel enruga e enrosca. O
  // A4 preto e branco sai na laser e não tem limite; o cartão e o fotográfico aguentam.
  function motivoTinta(item: ItemPedido, tamanho: Tamanho, colorido: boolean): string | null {
    const limite = tamanho === 'A3' ? 0.8 : colorido ? 0.5 : null
    // o que não abre no celular fica liberado: o atendente confere no balcão
    if (limite === null || item.tipo !== 'documento' || !item.tinta || item.tinta === 'falhou') return null
    const contam = paginasQueContam(item)
    const muita = contam.filter(p => (item.brancos[p - 1] ?? 1) < limite)
    if (muita.length === 1) return `Indisponível: muita tinta na página ${muita[0]}`
    if (muita.length) {
      const lista = escreverPaginas(muita)
      return lista.length <= 12
        ? `Indisponível: muita tinta nas páginas ${lista}`
        : `Indisponível: muita tinta em ${muita.length} páginas`
    }
    if (item.tinta === 'medindo') {
      const medidas = contam.filter(p => item.brancos[p - 1] !== undefined).length
      return !medidas && !item.paginasOriginal
        ? 'Conferindo as páginas…'
        : `Conferindo as páginas (${medidas} de ${contam.length})`
    }
    return null
  }

  // ---------------------------------------------------------------- navegação

  function primeiraEtapa(item: ItemPedido): Etapa {
    if (item.antiga) return 'como'
    if (item.tipo === 'montagem') return 'montagem'
    return (item.paginasOriginal ?? 0) > 1 ? 'paginas' : 'como'
  }

  function desatualizada(item: ItemPedido): boolean {
    return item.tipo === 'montagem' && !item.antiga && !!item.arquivo && item.montada !== assinaturaMontagem(item)
  }

  // todos os PDFs primeiro, na ordem em que entraram; depois as montagens; depois o resumo
  function proximo(): { etapa: Etapa, atual: string | null } {
    const documento = documentos.value.find(d => !d.configurado)
    if (documento) return { etapa: primeiraEtapa(documento), atual: documento.chave }
    const aMontar = montagens.value.find(m => m.fotos.length && (!m.arquivo || desatualizada(m)))
    if (aMontar) return { etapa: 'montagem', atual: aMontar.chave }
    const aEscolher = montagens.value.find(m => m.arquivo && !m.configurado)
    if (aEscolher) return { etapa: 'como', atual: aEscolher.chave }
    return { etapa: 'resumo', atual: null }
  }

  function irPara(destino: Etapa, chave: string | null) {
    historico.value.push({ etapa: etapa.value, atual: atual.value })
    etapa.value = destino
    atual.value = chave
    const item = itemAtual.value
    if (item) iniciar(item)
    window.scrollTo({ top: 0 })
  }

  function seguir() {
    const p = proximo()
    irPara(p.etapa, p.atual)
  }

  function alterar(item: ItemPedido) {
    irPara(primeiraEtapa(item), item.chave)
  }

  const podeVoltar = computed(() => etapa.value !== 'resumo' && historico.value.length > 0)

  // O primeiro passo volta para o começo: os arquivos escolhidos saem.
  async function voltar() {
    const anterior = historico.value.at(-1)
    if (!anterior) return
    if (anterior.etapa === 'arquivos' && itens.value.length) {
      const escolheu = itens.value.some(i => i.configurado)
      if (escolheu && !await confirmar({
        titulo: 'Voltar ao começo?',
        mensagem: 'Os arquivos e as escolhas deste pedido saem do celular.'
      })) return
      limpar()
      return
    }
    historico.value.pop()
    etapa.value = anterior.etapa
    atual.value = anterior.atual
    window.scrollTo({ top: 0 })
  }

  // ---------------------------------------------------------------- arquivos

  function guardar(item: ItemPedido, sufixo = '') {
    const arquivo = sufixo ? item.arquivo : (item.original ?? item.arquivo)
    if (arquivo) void guardarArquivo(`${rascunho.value}:${item.chave}${sufixo}`, arquivo)
  }

  // conta as páginas, mede a tinta e sobe o que ainda não subiu
  async function preparar(item: ItemPedido) {
    if (item.tipo === 'montagem') {
      item.fotos.filter(f => !f.envio.token).forEach(envioFotos.enviar)
      if (item.arquivo && !item.envio.token) envios.enviar(item)
      return
    }
    item.contando = true
    const info = item.original ? await lerPdf(item.original) : null
    item.paginasOriginal ??= info?.paginas ?? null
    item.formato = info?.formato ?? null
    if (!cortado(item)) item.paginas ??= item.paginasOriginal
    item.contando = false
    medir(item)
    if (!item.envio.token) envios.enviar(item)
    if (cortado(item) && !item.envioOriginal.token) envios.enviar(item, 'envioOriginal')
  }

  // A folha das fotos começa no A4 se o setor tem papel de foto no A4; senão no primeiro
  // tamanho que tem.
  function folhaInicial(): Tamanho {
    const comFoto = setor.value.papeis.filter(p => p.foto).map(p => p.tamanho)
    return comFoto.includes('A4') ? 'A4' : (comFoto[0] ?? 'A4')
  }

  // O tipo de cada arquivo decide o destino: PDF vira documento, fotos vão juntas para uma
  // montagem nova (ou para a montagem aberta, pelo + de dentro dela).
  async function adicionar(arquivos: File[], montagem?: ItemPedido) {
    const pdfs = arquivos.filter(a => a.type === 'application/pdf')
    const fotos = arquivos.filter(a => TIPOS_FOTO.includes(a.type))
    const fora = arquivos.length - pdfs.length - fotos.length
    if (fora) {
      toast.add({
        title: fora === 1
          ? 'Um arquivo ficou de fora: mande PDF ou foto (JPG ou PNG).'
          : `${fora} arquivos ficaram de fora: mande PDF ou foto (JPG ou PNG).`,
        color: 'error'
      })
    }

    const novos = pdfs.map(pdf => novoItem('documento', pdf))
    itens.value.push(...novos)
    // pegar de volta pelo ref: a partir daqui as mudanças têm que aparecer na tela
    const reativos = novos.map(n => itens.value.find(i => i.chave === n.chave)!)
    reativos.forEach(item => guardar(item))
    const contagens = reativos.map(preparar)

    if (fotos.length) {
      const destino = montagem ?? (() => {
        const nova = novoItem('montagem', null, folhaInicial())
        itens.value.push(nova)
        return itens.value.at(-1)!
      })()
      adicionarFotos(destino, fotos)
    }

    // o PDF espera as páginas contadas, para saber se pergunta quais
    if (!montagem && (etapa.value === 'arquivos' || etapa.value === 'resumo') && (novos.length || fotos.length)) {
      abrindo.value = true
      await Promise.all(contagens)
      abrindo.value = false
      seguir()
    }
  }

  // as fotos da montagem: a montagem em si entra na etapa dela
  function adicionarFotos(montagem: ItemPedido, fotos: File[]) {
    for (const arquivo of fotos) {
      const foto: FotoMontagem = { chave: novaChave(), arquivo, envio: novoEnvio() }
      montagem.fotos.push(foto)
      void guardarArquivo(`${rascunho.value}:${foto.chave}`, arquivo)
      envioFotos.enviar(montagem.fotos.at(-1)!)
    }
  }

  function esquecer(item: ItemPedido) {
    envios.cancelar(item)
    item.fotos.forEach(envioFotos.cancelar)
    medicoes.get(item.chave)?.abort()
    void apagarArquivo(`${rascunho.value}:${item.chave}`)
    void apagarArquivo(`${rascunho.value}:${item.chave}:cortado`)
    for (const foto of item.fotos) void apagarArquivo(`${rascunho.value}:${foto.chave}`)
  }

  // o primeiro de um grupo "junto" passa a vez ao seguinte; sem arquivo nenhum, volta ao começo
  function tirar(item: ItemPedido) {
    const posicao = ordem.value.indexOf(item)
    const seguinte = posicao >= 0 ? ordem.value[posicao + 1] : undefined
    if (seguinte?.opcoes.encadernacaoanterior && !item.opcoes.encadernacaoanterior) {
      seguinte.opcoes.encadernacaoanterior = false
    }
    esquecer(item)
    itens.value = itens.value.filter(i => i !== item)
    historico.value = historico.value.filter(h => h.atual !== item.chave)
    if (!itens.value.length) {
      etapa.value = 'arquivos'
      atual.value = null
      historico.value = []
    }
  }

  // ---------------------------------------------------------------- quais páginas

  // as páginas mudaram: as coloridas marcadas (no balcão) não valem mais, e a cor é escolhida de
  // novo, em vez de virar o arquivo todo colorido
  function soltarColoridas(item: ItemPedido) {
    if (!item.opcoes.paginascor) return
    item.opcoes.cor = null
    item.opcoes.paginascor = null
  }

  // Só algumas: o PDF cortado no celular é o que vai para o pedido; o inteiro sobe à parte, só
  // para o balcão poder reabrir a escolha. Nulo = todas.
  async function escolherPaginas(item: ItemPedido, selecao: string | null, paginas: number[]) {
    if (!item.original) return
    if (!selecao || paginas.length === item.paginasOriginal) {
      if (!cortado(item)) return
      envios.cancelar(item)
      // o inteiro já subido vale de novo como o arquivo
      const inteiro = item.envioOriginal.token ? { ...item.envioOriginal } : null
      item.arquivo = item.original
      item.selecao = null
      item.paginas = item.paginasOriginal
      soltarColoridas(item)
      item.envioOriginal = novoEnvio()
      void apagarArquivo(`${rascunho.value}:${item.chave}:cortado`)
      if (inteiro) item.envio = inteiro
      else envios.enviar(item)
      return
    }
    if (selecao === item.selecao) return
    const novo = await cortarPdf(item.original, paginas, selecao)
    // o inteiro que já subiu como o arquivo serve como o original
    if (!cortado(item) && item.envio.token) item.envioOriginal = { ...item.envio }
    item.arquivo = novo
    item.selecao = selecao
    item.paginas = paginas.length
    soltarColoridas(item)
    guardar(item, ':cortado')
    envios.enviar(item)
    if (!item.envioOriginal.token && item.envioOriginal.progresso === null) envios.enviar(item, 'envioOriginal')
  }

  // ---------------------------------------------------------------- montagem

  // as fotos em ordem, a folha e as páginas do estado com as chaves dos objetos em ordem: a
  // montagem que volta do servidor (o jsonb reordena as chaves) é a mesma que foi montada
  function assinaturaMontagem(item: ItemPedido): string {
    return [
      item.fotos.map(f => f.chave).join('|'),
      item.folha,
      textoEstavel(item.estado?.paginas ?? null)
    ].join('#')
  }

  // O PDF das folhas vira o arquivo da montagem e segue para "Como vai sair?". As opções das
  // fotos não vêm dos documentos: a primeira montagem começa no padrão; a montada de novo fica
  // com as mesmas, no papel do mesmo tipo do tamanho da folha nova, se existir.
  function montagemPronta(item: ItemPedido, pronto: { arquivo: File, tamanho: Tamanho, folhas: number }) {
    const papelAntes = papelDo(item)
    const montadaAntes = !!item.arquivo
    envios.cancelar(item)
    item.arquivo = pronto.arquivo
    item.paginas = pronto.folhas
    item.folha = pronto.tamanho
    item.montada = assinaturaMontagem(item)
    item.configurado = false
    if (!montadaAntes) item.opcoes = opcoesPadrao()
    else item.opcoes.papel = papelDe(setor.value, pronto.tamanho, papelAntes ? tipoDoPapel(papelAntes.papel) : null)?.papel ?? null
    aplicarRestricoes(item, pronto.tamanho)
    guardar(item)
    envios.enviar(item)
    irPara('como', item.chave)
  }

  // a folha e o estado que a montagem devolve (v-model:folha, v-model:estado)
  function atualizarMontagem(item: ItemPedido, mudanca: Partial<Pick<ItemPedido, 'folha' | 'estado'>>) {
    Object.assign(item, mudanca)
  }

  // "Tentar de novo as fotos": só as que deram erro
  function enviarFotos(item: ItemPedido) {
    item.fotos.filter(f => f.envio.erro).forEach(envioFotos.enviar)
  }

  // o estado vai junto só quando todas as fotos subiram: é o que deixa o balcão reabrir as folhas
  function paraMontagem(item: ItemPedido): Record<string, unknown> {
    if (item.tipo !== 'montagem' || !item.estado || !item.fotos.every(f => f.envio.token)) return {}
    return {
      montagem: {
        versao: VERSAO_ESTADO,
        folha: item.folha,
        estado: item.estado,
        fotos: item.fotos.map(f => ({ token: f.envio.token, chave: f.chave }))
      }
    }
  }

  // ---------------------------------------------------------------- envio do pedido

  function paraServidor(item: ItemPedido): Record<string, unknown> {
    const o = item.opcoes
    return {
      token: item.envio.token,
      papel: o.papel,
      cor: o.cor,
      paginascor: o.paginascor,
      frenteverso: o.frenteverso,
      copias: o.copias,
      encadernacao: o.encadernacao,
      encadernacaoanterior: o.encadernacaoanterior,
      plastificacao: o.plastificacao,
      ...(item.antiga
        ? (item.fotosAntigas ? { fotos: item.fotosAntigas } : {})
        : item.tipo === 'montagem' ? { fotos: item.fotos.length } : {})
    }
  }

  // a conta do balcão é na fila da senha; a do cliente, na que ele escolheu
  const { orcamento, calculando, contaDo, cobreTudo } = useOrcamento(ordem, paraServidor, completo, arquivos => balcao
    ? {
        url: `v1/atendimento/balcao/${balcao.atendimento.codatendimento}/orcamento`,
        body: { arquivos },
        headers: cabecalhosBalcao
      }
    : {
        url: `v1/atendimento/publico/setor/${setor.value.codsetor}/orcamento`,
        body: { arquivos, preferencial: !!preferencial.value }
      })

  const subindo = computed(() => itens.value.some(i =>
    i.envio.progresso !== null
    || i.envioOriginal.progresso !== null
    || i.fotos.some(f => f.envio.progresso !== null)
  ))

  const podeEnviar = computed(() =>
    (!!balcao || !!senha.value || (naLoja.value !== null && preferencial.value !== null))
    && ordem.value.length > 0
    && ordem.value.every(i => i.configurado && completo(i))
    && !montagens.value.some(m => m.fotos.length && (!m.arquivo || desatualizada(m)))
    && !subindo.value
    && !itens.value.some(i => i.envio.erro)
    && cobreTudo.value
    && !orcamento.value?.erro
  )

  // os arquivos como vão no envio e no salvar do balcão: com o PDF inteiro do Só algumas e o
  // estado da montagem, para o balcão poder reabrir
  function arquivosDoPedido() {
    return ordem.value.map(item => ({
      ...paraServidor(item),
      ...(cortado(item) && item.envioOriginal.token
        ? { original: item.envioOriginal.token, selecao: item.selecao }
        : {}),
      ...paraMontagem(item)
    }))
  }

  // sem a senha do papel e com "Estou na loja", a prova do QR vai junto: o pedido entra na fila
  // com a espera contada da leitura. Quem vai buscar depois fica fora da fila.
  async function enviarPedido() {
    if (enviando.value || !podeEnviar.value) return
    if (balcao) return salvarBalcao(balcao)
    enviando.value = true
    const naloja = !senha.value && !!naLoja.value
    const presenca = naloja ? (presencas.valida(setor.value.codsetor)?.prova ?? null) : null
    try {
      const { data } = await $api<{ data: { token: string, atendimento: { codatendimento: number, criacao: string, situacao: string } } }>(
        `v1/atendimento/publico/setor/${setor.value.codsetor}/pedido`,
        {
          method: 'POST',
          body: {
            arquivos: arquivosDoPedido(),
            preferencial: !!preferencial.value,
            nome: dados.value.nome.trim(),
            celular: dados.value.celular,
            cnpj: dados.value.cnpj.trim().toUpperCase() || null,
            observacoes: dados.value.observacoes.trim() || null,
            senha: senha.value?.token ?? null,
            naloja,
            presenca
          }
        }
      )
      const { atendimento } = data
      guardarPedido({
        token: data.token,
        codsetor: setor.value.codsetor,
        codatendimento: atendimento.codatendimento,
        criacao: atendimento.criacao,
        situacao: atendimento.situacao
      })
      cliente.value = {
        nome: dados.value.nome.trim(),
        celular: dados.value.celular,
        cnpj: dados.value.cnpj.trim().toUpperCase(),
        // o da senha do papel é do papel, não do cliente
        preferencial: senha.value ? (cliente.value?.preferencial ?? null) : preferencial.value
      }
      // a prova usada sai: o próximo pedido lê o QR de novo. A que não foi (o pedido da senha do
      // papel, o "vou buscar depois") continua valendo
      if (presenca && atendimento.situacao !== 'aberto') presencas.apagar(setor.value.codsetor)
      descartarRascunho(true)
      await navigateTo(`/copias/atendimento/${data.token}`)
    } catch (erro) {
      toast.add({ title: mensagemErro(erro, 'Não consegui enviar o pedido. Tente de novo.'), color: 'error', duration: 6000 })
    } finally {
      enviando.value = false
    }
  }

  // O balcão salva o pedido da senha com a versão de quando abriu. Salvo, a aba tenta fechar
  // sozinha; quando o navegador não deixa, fica o aviso de que pode fechar.
  async function salvarBalcao(b: Balcao) {
    enviando.value = true
    try {
      await $api(`v1/atendimento/balcao/${b.atendimento.codatendimento}`, {
        method: 'PUT',
        headers: cabecalhosBalcao,
        body: { arquivos: arquivosDoPedido(), versao: b.versao }
      })
      descartarRascunho(true)
      salvo.value = true
      window.close()
    } catch (erro) {
      toast.add({ title: mensagemErro(erro, 'Não consegui salvar o pedido. Tente de novo.'), color: 'error', duration: 6000 })
    } finally {
      enviando.value = false
    }
  }

  // ---------------------------------------------------------------- recomeçar

  function naLojaInicial(): boolean {
    return !!presencas.valida(setor.value.codsetor)
  }

  // o começo de novo (o Voltar do primeiro passo e o Começar de novo): sem os arquivos, e o
  // "Estou na loja" e o preferencial como abrem
  function limpar() {
    itens.value.forEach(esquecer)
    itens.value = []
    etapa.value = 'arquivos'
    atual.value = null
    historico.value = []
    descartarRascunho()
    window.scrollTo({ top: 0 })
    if (balcao) return
    naLoja.value = naLojaInicial()
    preferencial.value = senha.value ? preferencial.value : (cliente.value?.preferencial ?? false)
  }

  async function recomecar() {
    if (!await confirmar({
      titulo: 'Começar de novo?',
      mensagem: balcao
        ? 'Os arquivos e as escolhas saem desta aba e o pedido recomeça do zero. O pedido da senha só muda quando você salvar.'
        : 'Tem certeza que deseja abandonar tudo e recomeçar do zero? Os arquivos e as escolhas deste pedido saem do celular.',
      cancelar: 'Continuar o pedido',
      confirmar: 'Começar de novo',
      cor: 'error'
    })) return
    limpar()
  }

  // ---------------------------------------------------------------- rascunho

  const { descartarRascunho, restaurarRascunho } = useRascunhoCopias({
    rascunho,
    itens,
    etapa,
    atual,
    historico,
    preferencial,
    naLoja,
    setorConfirmado,
    dados,
    senha,
    versao: balcao?.versao ?? null,
    preparar,
    proximo
  })

  // ---------------------------------------------------------------- o pedido da senha (balcão)

  // Cada arquivo do servidor volta já escolhido, com o token que tinha. A montagem que o balcão
  // conhece volta com as fotos e o estado, como o cliente deixou; a de antes (ou a que perdeu uma
  // foto) volta só com as folhas, para mudar as opções.
  async function itemDoServidor(a: ArquivoBalcao, baixar: (url: string, nome: string) => Promise<File>): Promise<ItemPedido> {
    const subiu = (token: string): Envio => ({ ...novoEnvio(), token, enviado: Date.now() })
    const arquivo = await baixar(a.url, a.nome)
    const m = a.montagem
    let item: ItemPedido
    if (m && m.versao === VERSAO_ESTADO && m.folha && m.estado) {
      item = novoItem('montagem', arquivo, m.folha)
      for (const f of m.fotos) {
        item.fotos.push({ chave: f.chave || novaChave(), arquivo: await baixar(f.url, f.nome), envio: subiu(f.token) })
      }
      item.estado = m.estado
      item.montada = assinaturaMontagem(item)
    } else if (a.fotos || a.tipo === 'imagem') {
      item = novoItem('montagem', arquivo, acharPapel(setor.value, a.opcoes.papel)?.tamanho ?? 'A4')
      item.antiga = true
      item.fotosAntigas = a.fotos
    } else {
      item = novoItem('documento', arquivo)
      if (a.original) {
        item.original = await baixar(a.original.url, a.original.nome)
        item.paginasOriginal = a.original.paginas
        item.selecao = a.selecao
        item.envioOriginal = subiu(a.original.token)
      } else {
        item.paginasOriginal = a.paginas
      }
    }
    item.paginas = a.paginas
    item.opcoes = { ...opcoesPadrao(), ...a.opcoes }
    item.envio = subiu(a.token)
    item.iniciado = true
    item.configurado = true
    return item
  }

  async function abrirDoServidor(b: Balcao) {
    // os arquivos de um rascunho que não vale mais saem antes de entrarem os do servidor
    await apagarRascunhoArquivos(rascunho.value)
    const total = b.arquivos.reduce((soma, a) => soma + 1 + (a.original ? 1 : 0) + (a.montagem?.fotos.length ?? 0), 0)
    baixando.value = { atual: 0, total }
    const baixar = async (url: string, nome: string) => {
      const blob = await $fetch<Blob>(url, { responseType: 'blob', timeout: 120000 })
      baixando.value!.atual++
      return new File([blob], nome, { type: blob.type })
    }
    const novos: ItemPedido[] = []
    for (const a of b.arquivos) novos.push(await itemDoServidor(a, baixar))
    itens.value = novos
    for (const item of itens.value) {
      guardar(item)
      if (cortado(item)) guardar(item, ':cortado')
      for (const foto of item.fotos) void guardarArquivo(`${rascunho.value}:${foto.chave}`, foto.arquivo)
    }
    // os PDFs: as páginas e a tinta, que o Como vai sair confere
    await Promise.all(itens.value.map(preparar))
    etapa.value = itens.value.length ? 'resumo' : 'arquivos'
  }

  // o rascunho da aba, se a versão é a do servidor; senão o pedido como está na senha
  async function abrirBalcao(b: Balcao) {
    preferencial.value = b.atendimento.fila === 'preferencial'
    abrindo.value = true
    try {
      if (!await restaurarRascunho()) await abrirDoServidor(b)
    } catch (erro) {
      erroAbertura.value = mensagemErro(erro, 'Não consegui abrir os arquivos do pedido. Feche a aba e abra de novo pelo PDV.')
    } finally {
      abrindo.value = false
      baixando.value = null
    }
  }

  // abre o pedido: o rascunho, se tem; senão do zero, com os dados do último pedido
  async function abrir(abriuPeloQr: boolean) {
    if (balcao) return abrirBalcao(balcao)
    const anterior = cliente.value
    dados.value = {
      nome: anterior?.nome ?? '',
      celular: anterior?.celular ?? '',
      cnpj: anterior?.cnpj ?? '',
      observacoes: ''
    }
    preferencial.value = senha.value ? senha.value.fila === 'preferencial' : (anterior?.preferencial ?? false)
    naLoja.value = naLojaInicial()
    abrindo.value = true
    try {
      await restaurarRascunho()
    } finally {
      abrindo.value = false
    }
    // quem acabou de ler o QR está na loja, diga o rascunho o que disser
    if (abriuPeloQr && naLojaInicial()) naLoja.value = true
  }

  return {
    setor,
    senha,
    balcao,
    itens,
    documentos,
    montagens,
    ordem,
    etapa,
    atual,
    itemAtual,
    historico,
    abrindo,
    baixando,
    erroAbertura,
    enviando,
    salvo,
    subindo,
    preferencial,
    naLoja,
    setorConfirmado,
    dados,
    orcamento,
    calculando,
    contaDo,
    podeEnviar,
    podeVoltar,
    papelDo,
    cortado,
    completo,
    aplicarRestricoes,
    motivoTinta,
    paginasQueContam,
    desatualizada,
    assinaturaMontagem,
    folhaInicial,
    irPara,
    seguir,
    voltar,
    alterar,
    adicionar,
    adicionarFotos,
    tirar,
    escolherPaginas,
    enviarArquivo: envios.enviar,
    enviarFotos,
    montagemPronta,
    atualizarMontagem,
    enviarPedido,
    recomecar,
    abrir
  }
})

export { criarPedidoCopias }

export function usePedidoCopias() {
  const pedido = usePedidoCopiasInjetado()
  if (!pedido) throw new Error('usePedidoCopias fora da página do setor')
  return pedido
}
