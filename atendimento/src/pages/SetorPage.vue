<script setup>
import { ref, reactive, computed, onMounted, onBeforeUnmount, watch, markRaw } from 'vue'
import { useRoute, useRouter } from 'vue-router'
import { useQuasar } from 'quasar'
import { formataCodigo, formataReal, formataTimestamp, linkMaps } from '@components/formatters'
import { extrairErro } from '@components/extrairErro'
import MgInput from '@components/MgInput.vue'
import PreviaArquivo from 'components/PreviaArquivo.vue'
import MgMontagemFotos from '@components/montagem/MgMontagemFotos.vue'
import { lerMiniatura } from '@components/montagem/imagens'
import { atendimentoStore } from 'stores/atendimento'
import { distancia, formataDistancia, pegarLocalizacao } from 'src/utils/localizacao'
import { contarPaginas, cortarPdf, escreverPaginas, lerPaginas } from 'src/utils/paginas'
import { acharColoridas } from 'src/utils/coloridas'
import {
  apagarArquivo,
  apagarArquivosDoSetor,
  guardarArquivo,
  lerArquivo,
} from 'src/utils/rascunho'

// O pedido de cópias pelo celular (TASK-324): o link do setor (o QR da tela do totem, o link
// que o setor divulga ou a lista da página inicial) abre este passo a passo. Primeiro o cliente
// põe os arquivos numa lista só, pelos botões Fotos e PDFs, vários de uma vez; a foto vai para a
// montagem (várias por folha) e o PDF é documento. Depois passa PDF por PDF ("Arquivo 2 de 3"): as
// páginas e o "Como vai sair?", com as cópias, o papel, a cor, os lados, a encadernação e a
// plastificação numa tela só e o preço de cada uma; do segundo arquivo em diante as opções vêm
// marcadas como as do anterior. As fotos para imprimir vêm depois: o tamanho da folha, e a montagem
// das folhas, que vira um PDF só. No fim, o preferencial, os dados e o resumo, onde o Alterar refaz um
// arquivo e volta para o resumo. O pedido em andamento fica no celular (o rascunho, por 24 horas):
// recarregar a página continua de onde parou. Quem leu o QR do totem já está na loja: o pedido
// entra na fila ao enviar, com a espera contada da leitura. Quem veio pelo "Mandar os arquivos"
// da página da senha do papel (?senha=token) põe o pedido naquela senha: o lugar e a fila continuam
// os do papel, então não tem a pergunta do preferencial.

const $q = useQuasar()
const route = useRoute()
const router = useRouter()
const sAtendimento = atendimentoStore()

const codsetor = computed(() => parseInt(route.params.codsetor))
const setor = computed(() => sAtendimento.setor)
const naoEncontrada = ref(false)
const erroSetor = ref(false)
// o rascunho voltando do celular: a lista aparece já com os arquivos
const restaurando = ref(true)

const avisarErro = (e, padrao) => {
  $q.notify({ color: 'red-5', message: extrairErro(e, padrao), timeout: 6000 })
}

// os pedidos que este celular já fez neste setor e ainda não acabaram
const meusPedidos = computed(() =>
  sAtendimento.pedidosEmAberto.filter((p) => p.codsetor == codsetor.value),
)

// ---- a senha do papel: o pedido fica nela ----
const senhaToken = typeof route.query.senha === 'string' ? route.query.senha : null
const senhaPapel = ref(null) // { senha, fila, descricao, ... } da página pública da senha

// ---- o setor do link: longe dele, o cliente confirma que vai buscar lá ----
const longe = ref(null) // metros, quando está fora do raio
const setorConfirmado = ref(false)
const conferirSetor = async () => {
  // quem tem o papel da senha está na loja; quem já confirmou (o rascunho lembra) não vê de novo
  if (setorConfirmado.value) return
  if (!setor.value?.latitude || senhaToken || sAtendimento.presenca(codsetor.value)) return
  try {
    // para conferir o setor, a posição de meio minuto atrás serve
    const local = await pegarLocalizacao(10000, 30000)
    const metros = distancia(
      local.latitude,
      local.longitude,
      setor.value.latitude,
      setor.value.longitude,
    )
    if (metros > setor.value.raio) longe.value = metros
  } catch {
    // sem localização: segue sem conferir
  }
}
// o endereço da loja no mapa: o linkMaps escolhe o app (o Mapas no iPhone, o Google Maps nos outros)
const linkDoMapa = computed(() => {
  const s = setor.value
  return s?.endereco ? linkMaps(s.cidade, s.endereco, s.numero, s.cep) : null
})

// ---- as etapas ----
// arquivos → cada documento: [paginas] → como [→ coloridas, e volta] →
// as fotos para imprimir (o tamanho da folha se escolhe na lista): montagem → como →
// preferencial → dados → resumo
const etapa = ref('arquivos')
const historico = ref([]) // [{ etapa, atual }]
const atual = ref(null) // o arquivo da vez
const ir = (proxima, item = atual.value) => {
  historico.value.push({ etapa: etapa.value, atual: atual.value })
  if (item && !item.iniciado) iniciar(item)
  atual.value = item
  etapa.value = proxima
  window.scrollTo({ top: 0 })
}
const voltar = () => {
  const anterior = historico.value.pop()
  if (!anterior) return
  etapa.value = anterior.etapa
  atual.value = anterior.atual
  window.scrollTo({ top: 0 })
}

// os botões no fim da página, que rolam com ela: o Voltar e a ação principal da etapa (as etapas
// de quadro avançam no toque e levam só o Voltar; a montagem tem os dela)
const podeVoltar = computed(() => historico.value.length > 0 && etapa.value !== 'resumo')
const temAcao = computed(
  () =>
    (etapa.value === 'arquivos' && lista.value.length > 0 && !fotosRevelar.value.length) ||
    (etapa.value === 'paginas' && soAlgumas.value) ||
    (etapa.value === 'coloridas' && !procurando.value) ||
    ['como', 'dados', 'resumo'].includes(etapa.value),
)

// ---- leu o QR do totem: o lugar na fila conta da leitura (a prova vale uma hora) ----
const leituraQr = computed(() => {
  // muda de etapa, confere de novo: a prova vence no meio do caminho
  void etapa.value
  const prova = sAtendimento.presenca(codsetor.value)
  if (!prova) return null
  const lida = new Date((parseInt(prova.split('.')[0]) - 3600) * 1000)
  return `${String(lida.getHours()).padStart(2, '0')}:${String(lida.getMinutes()).padStart(2, '0')}`
})

// ---- os arquivos ----
// a lista, na ordem em que o cliente pôs: { chave, nome, tamanho, tipo ('pdf' é documento,
//   'imagem' vai para a montagem), arquivo (o que sobe), original (o PDF como veio), miniatura,
//   token, enviado, paginas, paginasOriginal, paginasPrevia, selecao, progresso, erro, controle, deteccao, iniciado, configurado, opcoes: { papel, cor, paginascor,
//   frenteverso, copias, encadernacao, encadernacaoanterior, plastificacao } }
const lista = ref([])
// a montagem das fotos para imprimir: um arquivo a mais no pedido, o PDF das folhas, com as
// mesmas opções dos outros, e a lista das fotos e das folhas de quando ficou pronto
const CHAVE_MONTAGEM = 'montagem'
const montagem = ref(null)
const ehMontagem = (a) => a?.chave === CHAVE_MONTAGEM

const documentos = computed(() => lista.value.filter((a) => a.tipo === 'pdf'))
const fotosRevelar = computed(() => lista.value.filter((a) => a.tipo === 'imagem'))
// os arquivos do pedido, na ordem: os documentos, e a montagem por último
const arquivos = computed(() =>
  montagem.value && fotosRevelar.value.length
    ? [...documentos.value, montagem.value]
    : documentos.value,
)
const subindo = computed(() => arquivos.value.some((a) => !a.token && !a.erro))
const comErro = computed(() => arquivos.value.filter((a) => a.erro))

const opcoesVazias = () => ({
  papel: null,
  cor: null,
  // com cor, só estas páginas saem coloridas ("2-4, 9"); null = todas
  paginascor: null,
  frenteverso: null,
  copias: null,
  encadernacao: null,
  // na mesma encadernação do arquivo anterior
  encadernacaoanterior: false,
  plastificacao: null,
})
// o primeiro arquivo (e a montagem) já vem com o mais comum: só frente, 1 cópia, sem encadernação
// e sem plastificação; o papel e a cor o cliente escolhe
const opcoesPadrao = () => ({
  ...opcoesVazias(),
  frenteverso: false,
  copias: 1,
  encadernacao: false,
  plastificacao: false,
})
const paginasDe = (a) => a?.paginas ?? a?.paginasPrevia ?? null

let sequencia = 0
const novoItem = (dados) =>
  reactive({
    chave: `${Date.now().toString(36)}${(sequencia++).toString(36)}`,
    nome: null,
    tamanho: 0,
    tipo: 'pdf',
    arquivo: null,
    original: null,
    miniatura: null,
    token: null,
    enviado: null,
    paginas: null,
    paginasOriginal: null,
    paginasPrevia: null,
    selecao: null,
    progresso: 0,
    erro: null,
    controle: null,
    deteccao: null,
    iniciado: false,
    configurado: false,
    opcoes: opcoesVazias(),
    ...dados,
  })

// as opções do documento anterior já vêm marcadas no novo, menos as páginas coloridas: são as dele.
// No primeiro, as de sempre
const opcoesDoAnterior = (item) => {
  const i = documentos.value.indexOf(item)
  const anterior = documentos.value
    .slice(0, Math.max(0, i))
    .filter((a) => a.configurado)
    .pop()
  if (!anterior) return opcoesPadrao()
  const o = { ...anterior.opcoes }
  if (o.paginascor) Object.assign(o, { cor: null, paginascor: null })
  return o
}
const iniciar = (item) => {
  item.opcoes = opcoesDoAnterior(item)
  item.iniciado = true
}

// um envio de cada vez: o 4G não aguenta vários e o dedup do axios juntaria os POSTs
let filaEnvio = Promise.resolve()
const enviarArquivo = (item) => {
  const controle = new AbortController()
  item.controle?.abort()
  item.controle = controle
  item.token = null
  item.enviado = null
  item.erro = null
  item.progresso = 0
  // o grande demais nem sobe: gastaria o 4G e o servidor recusaria sem resposta legível
  const maximo = setor.value?.tamanhomaximo
  if (maximo && item.tamanho > maximo) {
    item.erro = `O arquivo passa de ${Math.floor(maximo / 1048576)} MB. Divida em partes menores.`
    return
  }
  filaEnvio = filaEnvio.then(async () => {
    if (controle.signal.aborted) return
    try {
      const ret = await sAtendimento.subirArquivo(
        codsetor.value,
        item.arquivo,
        (p) => {
          item.progresso = p
        },
        controle.signal,
      )
      if (!controle.signal.aborted) {
        Object.assign(item, {
          token: ret.token,
          enviado: Date.now(),
          paginas: ret.paginas,
          tipo: ret.tipo,
        })
        if (item.arquivo === item.original) item.paginasOriginal = ret.paginas
      }
    } catch (e) {
      if (!controle.signal.aborted) {
        item.erro = extrairErro(e, 'O arquivo não subiu. Tente de novo.')
      }
    }
  })
}

// ---- a lista: os botões Fotos e PDFs, vários de uma vez ----
const inputFotos = ref(null)
const inputPdfs = ref(null)
const escolherFotos = () => inputFotos.value?.click()
const escolherPdfs = () => inputPdfs.value?.click()
const TIPOS_FOTO = ['image/jpeg', 'image/png', 'image/webp']

const aoEscolher = (evento) => {
  const escolhidos = [...(evento.target.files || [])]
  evento.target.value = ''
  let recusados = 0
  for (const f of escolhidos) {
    if (f.type === 'application/pdf' || TIPOS_FOTO.includes(f.type)) adicionar(f)
    else recusados++
  }
  if (recusados) {
    $q.notify({
      color: 'red-5',
      message:
        recusados == 1
          ? 'Um arquivo ficou de fora: mande PDF ou foto (JPG ou PNG).'
          : `${recusados} arquivos ficaram de fora: mande PDF ou foto (JPG ou PNG).`,
    })
  }
}

const adicionar = (f) => {
  const pdf = f.type === 'application/pdf'
  const item = novoItem({
    nome: f.name,
    tamanho: f.size,
    tipo: pdf ? 'pdf' : 'imagem',
    arquivo: f,
    original: f,
    paginasOriginal: pdf ? null : 1,
    paginasPrevia: pdf ? null : 1,
  })
  lista.value.push(item)
  guardarArquivo(codsetor.value, item.chave, f)
  preparar(item)
}

// o que o arquivo precisa ao entrar na lista (e ao voltar do rascunho): as páginas contadas no
// celular, para já saber se pergunta quais, e o envio; a foto, a miniatura (ela sobe na montagem)
const preparar = (item) => {
  if (item.tipo !== 'pdf') return miniatura(item)
  contar(item)
  if (!item.token) enviarArquivo(item)
}
const contar = async (item) => {
  if (item.paginasOriginal) return
  const n = await contarPaginas(item.original)
  if (!n) return
  if (!item.paginasOriginal) item.paginasOriginal = n
  if (!item.paginasPrevia && item.arquivo === item.original) item.paginasPrevia = n
}
// uma de cada vez: muitas fotos abertas juntas pesam no celular
let filaMiniatura = Promise.resolve()
const miniatura = (item) => {
  filaMiniatura = filaMiniatura.then(async () => {
    if (!lista.value.includes(item)) return
    try {
      item.miniatura = await lerMiniatura(item.arquivo)
    } catch {
      // fica o ícone
    }
  })
}

// saiu o primeiro de uma encadernação junta: o seguinte passa a ser o primeiro dela
const consertarJunto = (item) => {
  const i = arquivos.value.indexOf(item)
  const seguinte = i >= 0 ? arquivos.value[i + 1] : null
  if (item.opcoes.encadernacao && !item.opcoes.encadernacaoanterior) {
    if (seguinte?.opcoes.encadernacaoanterior) seguinte.opcoes.encadernacaoanterior = false
  }
}

// o arquivo que sai: o voltar não passa mais por ele, e o celular esquece
const esquecer = (item) => {
  item.controle?.abort()
  historico.value = historico.value.filter((h) => h.atual !== item)
  if (atual.value === item) atual.value = null
  if (item.miniatura) URL.revokeObjectURL(item.miniatura)
  apagarArquivo(codsetor.value, item.chave)
  apagarArquivo(codsetor.value, `${item.chave}:cortado`)
}

const tirar = (item) => {
  consertarJunto(item)
  lista.value = lista.value.filter((a) => a !== item)
  esquecer(item)
  // sem arquivo nenhum, volta para a lista
  if (!lista.value.length && etapa.value !== 'arquivos') {
    historico.value = []
    etapa.value = 'arquivos'
  }
}

// tirar a montagem do resumo é tirar as fotos para imprimir
const tirarMontagem = () => {
  const n = fotosRevelar.value.length
  $q.dialog({
    title: 'Tirar as fotos do pedido?',
    message: `${n == 1 ? 'A foto' : `As ${n} fotos`} para imprimir e as folhas montadas saem do pedido.`,
    cancel: true,
  }).onOk(() => {
    for (const f of [...fotosRevelar.value]) tirar(f)
  })
}

// a prévia do arquivo tocado na lista
const vendo = ref(null)
const vendoPrevia = computed({
  get: () => !!vendo.value,
  set: (v) => {
    if (!v) vendo.value = null
  },
})

// a lista só segue com os documentos sem erro: o que não subiu, tenta de novo ou sai
const podeContinuar = computed(
  () => lista.value.length > 0 && !documentos.value.some((a) => a.erro),
)
// com fotos, a lista acaba no tamanho da folha delas: o quadro tocado já segue, sem o Continuar
const escolherTamanhoFotos = (tamanho) => {
  tamanhoFotos.value = tamanho
  if (!podeContinuar.value) {
    $q.notify({
      color: 'red-5',
      message: 'Algum arquivo não subiu: tente de novo ou tire da lista para continuar.',
    })
    return
  }
  seguir()
}

// o + da lista: pergunta se vêm fotos ou PDFs
const adicionando = ref(false)

// ---- o caminho: arquivo por arquivo, depois as fotos, depois os dados ----
// o PDF de mais de uma página começa pelas páginas; a página só e a foto, pelo papel; as fotos,
// pela montagem (o tamanho da folha já veio da lista)
const temPaginas = (a) => !ehMontagem(a) && a?.tipo === 'pdf' && (a.paginasOriginal ?? 0) > 1
const primeiraOpcao = (a) => (ehMontagem(a) ? 'montagem' : temPaginas(a) ? 'paginas' : 'como')

// o que falta: o documento sem opções, as fotos sem montagem (ou que mudaram depois dela), as
// opções da montagem; nada faltando, o resumo (ou, na primeira vez, o preferencial e os dados)
const proximo = () => {
  const doc = documentos.value.find((a) => !a.configurado)
  if (doc) return [primeiraOpcao(doc), doc]
  if (fotosRevelar.value.length) {
    if (!montagem.value || montagemDesatualizada.value) return ['montagem', null]
    if (!montagem.value.configurado) return ['como', montagem.value]
  }
  return [viuResumo.value ? 'resumo' : etapaDepoisDosArquivos(), null]
}
const seguir = () => ir(...proximo())

// o Alterar do resumo: o arquivo passa pelas etapas dele e volta para o resumo
const alterar = (item) => ir(primeiraOpcao(item), ehMontagem(item) ? null : item)
const adicionarArquivos = () => ir('arquivos', null)

// o que aparece em cima de cada etapa do arquivo: qual é ele
const cabecalho = computed(() => {
  const e = etapa.value
  const a = atual.value
  const fotos = `Fotos para imprimir (${fotosRevelar.value.length})`
  if (e === 'montagem') return fotos
  if (!a || !['paginas', 'coloridas', 'como'].includes(e)) return null
  // montada, as fotos viraram as páginas do PDF da montagem
  if (ehMontagem(a)) return `Páginas para imprimir (${paginasDe(a)})`
  return `Arquivo ${documentos.value.indexOf(a) + 1} de ${documentos.value.length} · ${a.nome}`
})

// a prévia acompanha o arquivo: grande o bastante para conferir sem empurrar as opções para longe
const alturaPrevia = computed(() =>
  Math.round(Math.max(180, Math.min(360, $q.screen.height * 0.32))),
)

const aoContarPaginas = (n) => {
  const a = atual.value
  if (!a) return
  if (a.arquivo === a.original) a.paginasOriginal = n
  a.paginasPrevia = n
}

// ---- quais páginas: todas, ou só algumas, e aí o PDF chega no balcão já cortado ----
const soAlgumas = ref(false)
const textoPaginas = ref('')
const cortando = ref(false)
watch(etapa, (e) => {
  if (e !== 'paginas') return
  soAlgumas.value = !!atual.value?.selecao
  textoPaginas.value = atual.value?.selecao || ''
})
const regraPaginas = (v) => lerPaginas(v, atual.value?.paginasOriginal).erro || true

// troca o arquivo que sobe (o cortado ou o original de volta) e manda de novo
const trocarEnvio = (item, arquivo, selecao, paginas) => {
  Object.assign(item, {
    arquivo,
    nome: arquivo.name,
    tamanho: arquivo.size,
    paginas: null,
    paginasPrevia: paginas,
    selecao,
  })
  if (selecao) guardarArquivo(codsetor.value, `${item.chave}:cortado`, arquivo)
  else apagarArquivo(codsetor.value, `${item.chave}:cortado`)
  // as páginas mudaram: as coloridas marcadas não valem mais
  if (item.opcoes.paginascor) Object.assign(item.opcoes, { cor: null, paginascor: null })
  enviarArquivo(item)
}

const escolherTodas = () => {
  const a = atual.value
  if (a.selecao) trocarEnvio(a, a.original, null, a.paginasOriginal)
  soAlgumas.value = false
  ir('como')
}

const confirmarPaginas = async () => {
  const a = atual.value
  const lidas = lerPaginas(textoPaginas.value, a.paginasOriginal)
  if (lidas.erro) return
  // todas as páginas é o mesmo que Todas
  if (lidas.paginas.length === a.paginasOriginal) {
    escolherTodas()
    return
  }
  const selecao = escreverPaginas(lidas.paginas)
  if (selecao !== a.selecao) {
    cortando.value = true
    try {
      const cortado = await cortarPdf(a.original, lidas.paginas)
      trocarEnvio(a, cortado, selecao, lidas.paginas.length)
    } catch (e) {
      $q.notify({
        color: 'red-5',
        message: e.aviso ? e.message : 'Não deu para separar as páginas deste PDF. Tente de novo.',
      })
      return
    } finally {
      cortando.value = false
    }
  }
  ir('como')
}

// ---- as opções do arquivo da vez ----
const papelDe = (chave) => setor.value?.papeis.find((p) => p.papel === chave)
const papel = computed(() => papelDe(atual.value?.opcoes.papel))
const temLados = computed(() => !!papel.value?.frenteverso && paginasDe(atual.value) !== 1)
const folhas = (a) => {
  const n = paginasDe(a)
  if (!n) return null
  return a.opcoes.frenteverso ? Math.ceil(n / 2) : n
}

const descricao = (opcoes) => {
  const p = papelDe(opcoes.papel)
  if (!p) return ''
  const partes = [p.descricao]
  if (p.temcor) {
    partes.push(
      !opcoes.cor
        ? 'preto e branco'
        : opcoes.paginascor
          ? `colorido só nas páginas ${opcoes.paginascor}`
          : 'colorido',
    )
  }
  if (opcoes.frenteverso) partes.push('frente e verso')
  partes.push(opcoes.copias == 1 ? '1 cópia' : `${opcoes.copias} cópias`)
  // o A3 só encaderna na borda menor
  if (opcoes.encadernacaoanterior) partes.push('encadernação junto com o arquivo anterior')
  else if (opcoes.encadernacao) {
    partes.push(p.tamanho === 'A3' ? 'encadernação na borda menor' : 'encadernação')
  }
  if (opcoes.plastificacao) partes.push('plastificação')
  return partes.join(' · ')
}

// o que o papel não tem sai das opções: sem a escolha, fica o único jeito que existe
const ajustar = (a) => {
  const o = a.opcoes
  const p = papelDe(o.papel)
  if (!p) return
  if (!p.temcor) Object.assign(o, { cor: false, paginascor: null })
  if (!p.frenteverso || paginasDe(a) === 1) o.frenteverso = false
  if (!p.encadernacaofolhas) Object.assign(o, { encadernacao: false, encadernacaoanterior: false })
  if (!p.plastificacao) o.plastificacao = false
}

// os desenhos das páginas (não existem prontos): as quatro cheias, ou só duas, e as outras apagadas
const ICONE_TODAS =
  'M2.5,1.5h8v9.7h-8ZM3.94,3.92h5.12v0.87h-5.12ZM3.94,5.87h5.12v0.87h-5.12ZM3.94,7.8h3.2v0.87h-3.2ZM13.5,1.5h8v9.7h-8ZM14.94,3.92h5.12v0.87h-5.12ZM14.94,5.87h5.12v0.87h-5.12ZM14.94,7.8h3.2v0.87h-3.2ZM2.5,12.8h8v9.7h-8ZM3.94,15.23h5.12v0.87h-5.12ZM3.94,17.16h5.12v0.87h-5.12ZM3.94,19.11h3.2v0.87h-3.2ZM13.5,12.8h8v9.7h-8ZM14.94,15.23h5.12v0.87h-5.12ZM14.94,17.16h5.12v0.87h-5.12ZM14.94,19.11h3.2v0.87h-3.2Z@@fill-rule:evenodd|0 0 24 24'
const ICONE_ALGUMAS =
  'M13.5,1.5h8v9.7h-8ZM14.94,3.92h5.12v0.87h-5.12ZM14.94,5.87h5.12v0.87h-5.12ZM14.94,7.8h3.2v0.87h-3.2ZM2.5,12.8h8v9.7h-8ZM3.94,15.23h5.12v0.87h-5.12ZM3.94,17.16h5.12v0.87h-5.12ZM3.94,19.11h3.2v0.87h-3.2Z@@fill-rule:evenodd&&M2.5,1.5h8v9.7h-8ZM3.94,3.92h5.12v0.87h-5.12ZM3.94,5.87h5.12v0.87h-5.12ZM3.94,7.8h3.2v0.87h-3.2ZM13.5,12.8h8v9.7h-8ZM14.94,15.23h5.12v0.87h-5.12ZM14.94,17.16h5.12v0.87h-5.12ZM14.94,19.11h3.2v0.87h-3.2Z@@fill-rule:evenodd;opacity:0.3|0 0 24 24'
// o ícone das fotos: uma folha com duas fotos (não existe pronto); as fotos são vazadas
const ICONE_MONTAGEM =
  'M5.5,1.5H18.5A1.5,1.5 0 0 1 20,3V21A1.5,1.5 0 0 1 18.5,22.5H5.5A1.5,1.5 0 0 1 4,21V3A1.5,1.5 0 0 1 5.5,1.5ZM5.7,3.2V20.8H18.3V3.2ZM7.2,5H16.8V11.4H7.2ZM8.16,10.5L10.66,7.43L12.58,9.48L13.92,8.33L15.84,10.5ZM13.47,6.92a0.83,0.83 0 1 0 1.66,0a0.83,0.83 0 1 0 -1.66,0ZM7.2,12.6H16.8V19H7.2ZM8.16,18.1L10.66,15.03L12.58,17.08L13.92,15.93L15.84,18.1ZM13.47,14.52a0.83,0.83 0 1 0 1.66,0a0.83,0.83 0 1 0 -1.66,0Z@@fill-rule:evenodd|0 0 24 24'

// o desenho de cada papel (não existem prontos): o sulfite com texto, o cartão com a
// espessura aparecendo e o fotográfico com a foto e o brilho; pelo tipo do papel
const ICONES_PAPEL = {
  sulfite:
    'M5,2H19V22H5Z M6.4,3.4V20.6H17.6V3.4Z M8,6.5H16V7.9H8Z M8,9.7H16V11.1H8Z M8,12.9H16V14.3H8Z M8,16.1H13V17.5H8Z@@fill-rule:evenodd|0 0 24 24',
  cartao:
    'M3.7,4.5H17.7V22H3.7Z M5.1,5.9V20.6H16.3V5.9Z M3.7,3.9L5.7,1.9H19.7L17.7,3.9Z M18.3,4.5L20.3,2.5V20L18.3,22Z@@fill-rule:evenodd|0 0 24 24',
  foto: 'M5,2H19V22H5Z M6.8,19.6L10.2,11.2L12.8,15.6L14.6,13L17.2,19.6Z M14.2,6.8a1.5,1.5 0 1 0 3,0a1.5,1.5 0 1 0 -3,0Z M6.2,8.6L11.6,3.2H13L6.2,10Z@@fill-rule:evenodd|0 0 24 24',
}
// o tipo sai da chave do papel no catálogo (a4, a4-cartao, a4-foto…)
const tipoDoPapel = (p) =>
  p.papel.endsWith('-foto') ? 'foto' : p.papel.endsWith('-cartao') ? 'cartao' : 'sulfite'

// o papel no como vai sair: o tamanho (A4 ou A3) e o tipo (sulfite, cartão ou fotográfico),
// escolhidos à parte; os dois juntos dizem o papel do catálogo. Na montagem o tamanho é o da folha
// das fotos, e só o tipo se escolhe aqui
const TIPOS_PAPEL = { sulfite: 'Sulfite', cartao: 'Cartão', foto: 'Fotográfico' }
const MEDIDAS = { A4: '21 × 29,7 cm', A3: '29,7 × 42 cm' }
// o que o cliente entende do tamanho, sem saber o que é A4 e A3
const TAMANHOS_FOLHA = { A4: 'Tamanho tradicional', A3: 'O dobro do tamanho' }
const tamanhoEscolhido = ref(null)
const tipoEscolhido = ref(null)
const tamanhosDePapel = computed(() => [...new Set(setor.value.papeis.map((p) => p.tamanho))])
const tiposDePapel = computed(() =>
  Object.keys(TIPOS_PAPEL).filter((t) => setor.value.papeis.some((p) => tipoDoPapel(p) === t)),
)
const papelDoTipo = (tipo, tamanho) =>
  setor.value.papeis.find((p) => tipoDoPapel(p) === tipo && p.tamanho === tamanho)
const aplicarPapel = () => {
  const p =
    tamanhoEscolhido.value && tipoEscolhido.value
      ? papelDoTipo(tipoEscolhido.value, tamanhoEscolhido.value)
      : null
  atual.value.opcoes.papel = p?.papel ?? null
  if (p) ajustar(atual.value)
}
const escolherTamanho = (tamanho) => {
  tamanhoEscolhido.value = tamanho
  // o tipo que não existe no tamanho novo sai
  if (tipoEscolhido.value && !papelDoTipo(tipoEscolhido.value, tamanho)) tipoEscolhido.value = null
  aplicarPapel()
}
// o tipo que não dá no tamanho escolhido fica desabilitado, com o motivo
const motivoDoTipo = (tipo) => {
  if (!tamanhoEscolhido.value) return null
  const p = papelDoTipo(tipo, tamanhoEscolhido.value)
  if (!p) return `Não tem no ${tamanhoEscolhido.value}`
  // o sulfite não leva foto: encharca e enrosca na copiadora
  if (ehMontagem(atual.value) && !p.foto) return 'Indisponível para fotos'
  return null
}
const escolherTipo = (tipo) => {
  if (motivoDoTipo(tipo)) return
  tipoEscolhido.value = tipo
  aplicarPapel()
}
// o preço do tipo no tamanho escolhido; sem o tamanho, o menor deles. A montagem cobra a folha
const precoDoTipo = (tipo) => {
  const unidade = ehMontagem(atual.value) ? 'a folha' : 'a página'
  const p = tamanhoEscolhido.value ? papelDoTipo(tipo, tamanhoEscolhido.value) : null
  if (p?.temcor) {
    return [`${formataReal(p.preco.pb)} preto e branco`, `${formataReal(p.preco.cor)} colorido`]
  }
  if (p) return [`${formataReal(p.preco.unico)} ${unidade}`]
  const precos = setor.value.papeis
    .filter((x) => tipoDoPapel(x) === tipo)
    .map((x) => x.preco.pb ?? x.preco.unico)
  return precos.length ? [`a partir de ${formataReal(Math.min(...precos))} ${unidade}`] : []
}

const escolherCor = (cor) => {
  Object.assign(atual.value.opcoes, { cor, paginascor: null })
}

// ---- colorido só nas páginas coloridas: o celular acha, o cliente confere nas miniaturas ----
const soColoridas = computed(() => !!atual.value?.opcoes.cor && !!atual.value.opcoes.paginascor)
const procurando = ref(false)
const progresso = ref({ feitas: 0, total: 0 })
const miniaturas = ref([]) // as páginas do arquivo da vez: { pagina, miniatura, miniaturaPb, colorida }
const marcadas = ref([]) // as que o cliente quer coloridas
// a busca de um arquivo que ficou para trás para no meio
let buscaCor = 0
watch(etapa, (e) => {
  if (e !== 'coloridas') buscaCor++
})

const abrirColoridas = async () => {
  const a = atual.value
  const n = ++buscaCor
  ir('coloridas')
  // a busca fica guardada no arquivo: voltar e avançar não procura de novo
  if (a.deteccao?.arquivo !== a.arquivo) {
    procurando.value = true
    progresso.value = { feitas: 0, total: paginasDe(a) || 0 }
    miniaturas.value = []
    try {
      const paginas = await acharColoridas(
        a.arquivo,
        (feitas, total) => {
          if (n === buscaCor) progresso.value = { feitas, total }
        },
        () => n !== buscaCor,
      )
      if (!paginas) return
      a.deteccao = markRaw({ arquivo: a.arquivo, paginas })
    } catch {
      if (n !== buscaCor) return
      $q.notify({
        color: 'red-5',
        message:
          'Não consegui abrir as páginas deste PDF aqui. Escolha Colorido ou Preto e branco.',
      })
      voltar()
      return
    } finally {
      if (n === buscaCor) procurando.value = false
    }
  }
  if (n !== buscaCor) return
  miniaturas.value = a.deteccao.paginas
  const lidas = a.opcoes.paginascor
    ? lerPaginas(a.opcoes.paginascor, a.deteccao.paginas.length)
    : {}
  marcadas.value =
    lidas.paginas || a.deteccao.paginas.filter((p) => p.colorida).map((p) => p.pagina)
}

const alternarColorida = (pagina) => {
  const i = marcadas.value.indexOf(pagina)
  if (i >= 0) marcadas.value.splice(i, 1)
  else marcadas.value = [...marcadas.value, pagina].sort((x, y) => x - y)
}

const confirmarColoridas = () => {
  if (!marcadas.value.length) {
    $q.notify({
      color: 'red-5',
      message: 'Marque as páginas coloridas, ou volte e escolha Preto e branco.',
    })
    return
  }
  // todas marcadas é o colorido inteiro
  const todas = marcadas.value.length === miniaturas.value.length
  Object.assign(atual.value.opcoes, {
    cor: true,
    paginascor: todas ? null : escreverPaginas(marcadas.value),
  })
  voltar()
}

// ---- como vai sair: as cópias, o papel, a cor, os lados, o acabamento numa tela só ----
const MAXIMO_COPIAS = 100
const quantidade = ref(1)
const regraCopias = (v) =>
  (v >= 1 && v <= MAXIMO_COPIAS && Number.isInteger(+v)) || `De 1 a ${MAXIMO_COPIAS} cópias`
const somarCopias = (n) => {
  const agora = parseInt(quantidade.value) || 0
  quantidade.value = Math.min(MAXIMO_COPIAS, Math.max(1, agora + n))
}
// a quantidade certa já vale para o preço; a errada espera o cliente acertar
watch(quantidade, (v) => {
  if (etapa.value === 'como' && atual.value && regraCopias(v) === true) {
    atual.value.opcoes.copias = parseInt(v)
  }
})
// ao chegar: começa nas cópias que o arquivo já tem (a do anterior, no arquivo novo)
const tentouComo = ref(false)
watch([etapa, atual], ([e, a]) => {
  if (e !== 'como' || !a) return
  tentouComo.value = false
  const p = papelDe(a.opcoes.papel)
  tamanhoEscolhido.value = ehMontagem(a) ? a.folha : (p?.tamanho ?? null)
  tipoEscolhido.value = p ? tipoDoPapel(p) : null
  ajustar(a)
  quantidade.value = a.opcoes.copias || 1
  a.opcoes.copias = quantidade.value
})

// a encadernação e a plastificação: o que não cabe fica desabilitado, com o motivo; o que cabe
// mostra o preço da unidade e quanto soma neste arquivo com as cópias (a plastificação na faixa
// mais cara: no pedido grande sai por menos). As duas são do tamanho, não do tipo do papel (o
// catálogo manda as mesmas em todos os papéis do tamanho): aparecem assim que o tamanho está
// escolhido, antes do tipo
const papelDoTamanho = computed(
  () =>
    papel.value || setor.value?.papeis.find((p) => p.tamanho === tamanhoEscolhido.value) || null,
)
const motivoEncadernacao = computed(() => {
  const max = papelDoTamanho.value?.encadernacaofolhas
  const f = atual.value ? folhas(atual.value) : null
  if (!max) return `Não existe no ${papelDoTamanho.value?.tamanho}`
  if (f && f > max)
    return `No ${papelDoTamanho.value.tamanho}, até ${max} folhas por cópia; este arquivo tem ${f}`
  return null
})
// o A3 só encaderna na borda menor
const detalheEncadernacao = computed(() => {
  const borda = papelDoTamanho.value?.tamanho === 'A3' ? ' na borda menor' : ''
  return `Espiral com capa${borda}, até ${papelDoTamanho.value?.encadernacaofolhas} folhas por cópia`
})
const custoEncadernacao = computed(() => {
  const kits = papelDoTamanho.value?.encadernacao || []
  const f = atual.value ? folhas(atual.value) : null
  // sem as páginas contadas ainda, o kit menor
  if (!f) return kits[0]?.preco ? [`a partir de ${formataReal(kits[0].preco)} a cópia`] : []
  const kit = kits.find((k) => f <= k.folhas)
  if (!kit?.preco) return []
  const copias = atual.value.opcoes.copias || 1
  return [`${formataReal(kit.preco)} a cópia`, `+ ${formataReal(kit.preco * copias)} neste arquivo`]
})
const escolherEncadernacao = (sim) => {
  if (sim && motivoEncadernacao.value) return
  Object.assign(atual.value.opcoes, { encadernacao: sim, encadernacaoanterior: false })
}

// vários arquivos numa encadernação só: o arquivo vai junto com o anterior, e o kit sai uma vez,
// pela soma das folhas. A encadernação de que o anterior faz parte, do arquivo que começou até ele
const grupoAnterior = computed(() => {
  const lista = arquivos.value
  const grupo = []
  for (let i = lista.indexOf(atual.value) - 1; i >= 0; i--) {
    grupo.unshift(lista[i])
    if (!lista[i].opcoes.encadernacaoanterior) break
  }
  return grupo
})
const arquivoAnterior = computed(() => grupoAnterior.value[grupoAnterior.value.length - 1] || null)
const numeroAnterior = computed(() => arquivos.value.indexOf(arquivoAnterior.value) + 1)
const folhasJuntas = computed(() =>
  [...grupoAnterior.value, atual.value].reduce((soma, a) => soma + (folhas(a) || 0), 0),
)
const motivoJunto = computed(() => {
  const a = arquivoAnterior.value
  if (!a) return null
  if (!papelDoTamanho.value?.encadernacaofolhas) return motivoEncadernacao.value
  if (!a.opcoes.encadernacao) return `O arquivo ${numeroAnterior.value} não tem encadernação`
  const tamanho = papelDe(a.opcoes.papel)?.tamanho
  if (tamanho !== papelDoTamanho.value?.tamanho)
    return `O arquivo ${numeroAnterior.value} é ${tamanho}`
  if (a.opcoes.copias !== atual.value.opcoes.copias) {
    return `As cópias têm que ser as do arquivo ${numeroAnterior.value} (${a.opcoes.copias})`
  }
  const max = papelDoTamanho.value.encadernacaofolhas
  if (folhasJuntas.value > max) {
    return `No ${papelDoTamanho.value.tamanho}, até ${max} folhas por cópia; juntos são ${folhasJuntas.value}`
  }
  return null
})
// o kit das folhas juntas, e quanto este arquivo soma: a diferença para o kit que já ia
const custoJunto = computed(() => {
  const kits = papelDoTamanho.value?.encadernacao || []
  const kit = kits.find((k) => folhasJuntas.value <= k.folhas)
  if (!kit?.preco) return []
  const antes = grupoAnterior.value.reduce((soma, a) => soma + (folhas(a) || 0), 0)
  const kitAntes = kits.find((k) => antes <= k.folhas)
  const copias = atual.value.opcoes.copias || 1
  const soma = (kit.preco - (kitAntes?.preco || 0)) * copias
  if (soma <= 0) return [`${formataReal(kit.preco)} a cópia`, 'sem custo a mais neste arquivo']
  return [`${formataReal(kit.preco)} a cópia`, `+ ${formataReal(soma)} neste arquivo`]
})
const escolherJunto = () => {
  if (motivoJunto.value) return
  Object.assign(atual.value.opcoes, { encadernacao: true, encadernacaoanterior: true })
}
// a encadernação marcada (a do anterior, ou antes de mudar os lados e as cópias) que não cabe
// mais: fica marcada, com o motivo, até o cliente escolher outra
const encadernacaoNaoCabe = computed(() => {
  const o = atual.value?.opcoes
  if (!o) return false
  if (o.encadernacaoanterior) return !!motivoJunto.value
  return o.encadernacao === true && !!motivoEncadernacao.value
})

const motivoPlastificacao = computed(() =>
  papelDoTamanho.value?.plastificacao ? null : `Não existe no ${papelDoTamanho.value?.tamanho}`,
)
const custoPlastificacao = computed(() => {
  const preco = papelDoTamanho.value?.plastificacao
  if (!preco) return []
  const n = (folhas(atual.value) || 0) * (atual.value.opcoes.copias || 1)
  if (!n) return [`${formataReal(preco)} a folha`]
  return [`${formataReal(preco)} a folha`, `+ ${formataReal(preco * n)} neste arquivo`]
})
const escolherPlastificacao = (sim) => {
  if (sim && motivoPlastificacao.value) return
  atual.value.opcoes.plastificacao = sim
}

// as cópias e as páginas de cada uma, e quantas páginas saem: "2 cópias de 3 páginas = total de
// 6 páginas"
const textoCopias = computed(() => {
  const a = atual.value
  const n = paginasDe(a)
  if (!a || !n) return null
  const copias = parseInt(quantidade.value) || 1
  const paginas = (x) => (x == 1 ? '1 página' : `${x} páginas`)
  const texto = `${copias == 1 ? '1 cópia' : `${copias} cópias`} de ${paginas(n)}`
  return copias > 1 ? `${texto} = total de ${paginas(n * copias)}` : texto
})

const faltaComo = computed(() => {
  const o = atual.value?.opcoes
  if (!o) return []
  const falta = []
  if (!tamanhoEscolhido.value) falta.push('o tamanho')
  if (!tipoEscolhido.value) falta.push('o papel')
  if (!o.papel) return falta
  if (papel.value.temcor && o.cor === null) falta.push('a cor')
  if (temLados.value && o.frenteverso === null) falta.push('os lados')
  if (o.encadernacao === null || encadernacaoNaoCabe.value) falta.push('a encadernação')
  if (o.plastificacao === null) falta.push('a plastificação')
  return falta
})
const confirmarComo = () => {
  if (regraCopias(quantidade.value) !== true) return
  atual.value.opcoes.copias = parseInt(quantidade.value)
  const falta = faltaComo.value
  if (falta.length) {
    tentouComo.value = true
    const texto = falta.length > 1 ? `${falta.slice(0, -1).join(', ')} e ${falta.at(-1)}` : falta[0]
    $q.notify({ color: 'red-5', message: `Escolha ${texto}.` })
    return
  }
  atual.value.configurado = true
  seguir()
}

// ---- as fotos para imprimir: o tamanho da folha (A4 ou A3) na lista, depois a montagem; o tipo
// do papel fica para o como vai sair ----
const tamanhoFotos = ref(null)
// a montagem guardada (as folhas, o layout): voltar para ela, ou recarregar a página, abre como estava
const estadoMontagem = ref(null)
// o componente fica montado (escondido) depois de aberto: o Voltar volta para as folhas como estavam
const montagemAberta = ref(false)
watch(etapa, (e) => {
  if (e === 'montagem') montagemAberta.value = true
})
const fotosDaMontagem = computed(() =>
  fotosRevelar.value.map((a) => ({ chave: a.chave, arquivo: a.arquivo })),
)
// os tamanhos que têm papel para foto, e a partir de quanto sai a folha em cada um
const tamanhosFoto = computed(() => [
  ...new Set(setor.value.papeis.filter((p) => p.foto).map((p) => p.tamanho)),
])
const precoFolhaFoto = (tamanho) => {
  const precos = setor.value.papeis
    .filter((p) => p.foto && p.tamanho === tamanho)
    .map((p) => p.preco.unico ?? p.preco.pb)
  return precos.length ? `a partir de ${formataReal(Math.min(...precos))} a folha` : null
}

// a montagem pronta deixa de valer quando as fotos, o tamanho ou as folhas mudam depois dela
const chavesDasFotos = computed(() => fotosRevelar.value.map((a) => a.chave).join('|'))
const folhasDaMontagem = () => JSON.stringify(estadoMontagem.value?.paginas ?? null)
const montagemDesatualizada = computed(() => {
  const m = montagem.value
  if (!m) return false
  return (
    m.fotos !== chavesDasFotos.value ||
    m.folha !== tamanhoFotos.value ||
    m.folhasMontadas !== folhasDaMontagem()
  )
})

const aoMontar = ({ arquivo, folhas }) => {
  const antes = montagem.value
  antes?.controle?.abort()
  // montada de novo: o papel que já estava escolhido fica, no tamanho da folha nova
  const papelAntes = papelDe(antes?.opcoes.papel)
  const papelNovo = papelAntes ? papelDoTipo(tipoDoPapel(papelAntes), tamanhoFotos.value) : null
  const item = novoItem({
    chave: CHAVE_MONTAGEM,
    nome: arquivo.name,
    tamanho: arquivo.size,
    arquivo,
    original: arquivo,
    paginasOriginal: folhas,
    paginasPrevia: folhas,
    fotos: chavesDasFotos.value,
    folha: tamanhoFotos.value,
    folhasMontadas: folhasDaMontagem(),
    // as fotos são outra coisa que os documentos: as opções não vêm do anterior
    iniciado: true,
    opcoes: antes ? { ...antes.opcoes, papel: papelNovo?.papel ?? null } : opcoesPadrao(),
  })
  ajustar(item)
  montagem.value = item
  guardarArquivo(codsetor.value, CHAVE_MONTAGEM, arquivo)
  enviarArquivo(item)
  ir('como', item)
}

// as fotos para imprimir acabaram: a montagem sai junto
const descartarMontagem = () => {
  if (montagem.value) {
    consertarJunto(montagem.value)
    esquecer(montagem.value)
    montagem.value = null
  }
  estadoMontagem.value = null
  montagemAberta.value = false
}
watch(
  () => fotosRevelar.value.length,
  (n) => {
    if (!n && (montagem.value || estadoMontagem.value || montagemAberta.value)) {
      descartarMontagem()
    }
  },
)

// quem já chegou ao resumo e voltou para pôr outro arquivo volta direto para ele
const viuResumo = ref(false)
watch(etapa, (e) => {
  if (e === 'resumo') viuResumo.value = true
})
// a senha do papel já diz se é preferencial: dos arquivos vai direto aos dados
const etapaDepoisDosArquivos = () => (senhaToken ? 'dados' : 'preferencial')

// ---- o preço: a conta é do servidor, com a faixa do total de cada papel no pedido ----
const preferencial = ref(null)
const orcamento = ref(null)
const calculando = ref(false)
const completas = (o) =>
  !!o.papel &&
  o.cor !== null &&
  o.frenteverso !== null &&
  !!o.copias &&
  o.encadernacao !== null &&
  o.plastificacao !== null
const payload = computed(() =>
  arquivos.value
    .filter((a) => a.token && completas(a.opcoes))
    .map((a) => ({ token: a.token, ...a.opcoes })),
)
// as linhas da conta do arquivo: o que é cada item e quanto vai dele
const nomeDoItem = (item) =>
  item.tipo === 'encadernacao'
    ? 'Encadernação'
    : item.tipo === 'plastificacao'
      ? 'Plastificação'
      : item.cor === 'pb'
        ? 'Impressão preto e branco'
        : item.cor === 'cor'
          ? 'Impressão colorida'
          : 'Impressão'
const quantidadeDoItem = (item) => {
  const n = item.quantidade
  if (item.tipo === 'encadernacao') return n == 1 ? '1 kit' : `${n} kits`
  if (item.tipo === 'plastificacao' || ehMontagem(atual.value)) {
    return n == 1 ? '1 folha' : `${n} folhas`
  }
  return n == 1 ? '1 página' : `${n} páginas`
}
const contaDe = (a) => {
  const i = payload.value.findIndex((p) => p.token === a?.token)
  return i >= 0 && orcamento.value?.arquivos.length === payload.value.length
    ? orcamento.value.arquivos[i]
    : null
}

let timerOrcamento = null
// a resposta de uma conta velha que demorou não cobre a da opção que o cliente marcou depois
let contaOrcamento = 0
const calcular = () => {
  clearTimeout(timerOrcamento)
  const n = ++contaOrcamento
  if (!payload.value.length) {
    orcamento.value = null
    calculando.value = false
    return
  }
  calculando.value = true
  timerOrcamento = setTimeout(async () => {
    try {
      const ret = await sAtendimento.orcamento(codsetor.value, payload.value, !!preferencial.value)
      if (n === contaOrcamento) orcamento.value = ret
    } catch (e) {
      if (n === contaOrcamento) {
        orcamento.value = null
        avisarErro(e, 'Não consegui calcular o preço.')
      }
    } finally {
      if (n === contaOrcamento) calculando.value = false
    }
  }, 300)
}
watch(() => JSON.stringify([payload.value, preferencial.value]), calcular)

const FILAS = {
  rapido: 'Você entra na fila do rápido.',
  normal: 'Você entra na fila normal.',
  preferencial: 'Você entra na fila preferencial.',
}

const escolherPreferencial = (sim) => {
  preferencial.value = sim
  ir('dados')
}

// ---- os dados ----
// o celular que já fez pedido lembra os dados do último
const dados = ref({ nome: null, celular: null, cnpj: null, ...sAtendimento.cliente })
const regraNome = (v) => (!!v && v.trim().length >= 2) || 'Informe o seu nome'
const regraCelular = (v) =>
  (!!v && v.replace(/\D/g, '').length >= 10) || 'Celular com DDD: (66) 99999-9999'
const regraDocumento = (v) => {
  const n = (v || '').replace(/[^0-9A-Za-z]/g, '')
  return !n || n.length === 11 || n.length === 14 || 'CPF com 11 números ou CNPJ com 14'
}

// ---- enviar ----
const fotosPendentes = computed(
  () => fotosRevelar.value.length > 0 && (!montagem.value || montagemDesatualizada.value),
)
const podeEnviar = computed(
  () =>
    arquivos.value.length > 0 &&
    arquivos.value.every((a) => a.configurado) &&
    !fotosPendentes.value &&
    !subindo.value &&
    !comErro.value.length &&
    !calculando.value &&
    !!orcamento.value &&
    !orcamento.value.erro &&
    payload.value.length === arquivos.value.length,
)

const enviar = async () => {
  if (sAtendimento.salvando || !podeEnviar.value) return
  try {
    const token = await sAtendimento.enviarPedido(codsetor.value, {
      arquivos: payload.value,
      preferencial: !!preferencial.value,
      nome: dados.value.nome,
      celular: dados.value.celular,
      cnpj: dados.value.cnpj || null,
      senha: senhaToken,
    })
    // o pedido foi: o rascunho sai do celular
    limparRascunho()
    router.push(`/pedido/${token}`)
  } catch (e) {
    avisarErro(e, 'Não consegui enviar o pedido. Tente de novo.')
  }
}

// ---- o rascunho: o pedido em andamento fica no celular, por 24 horas ----
// As opções, a ordem e a montagem vão para a store (pinia persisted state); os arquivos, para o
// IndexedDB (src/utils/rascunho.js), cada um pela chave dele.
const CAMPOS_GUARDADOS = [
  'chave',
  'nome',
  'tamanho',
  'tipo',
  'token',
  'enviado',
  'paginas',
  'paginasOriginal',
  'paginasPrevia',
  'selecao',
  'iniciado',
  'configurado',
]
const guardarItem = (a) => {
  const g = { opcoes: { ...a.opcoes }, cortado: a.arquivo !== a.original }
  for (const c of CAMPOS_GUARDADOS) g[c] = a[c]
  if (ehMontagem(a)) {
    Object.assign(g, { fotos: a.fotos, folha: a.folha, folhasMontadas: a.folhasMontadas })
  }
  return g
}
const rascunho = computed(() => ({
  lista: lista.value.map(guardarItem),
  montagem: montagem.value ? guardarItem(montagem.value) : null,
  tamanhoFotos: tamanhoFotos.value,
  estadoMontagem: estadoMontagem.value,
  preferencial: preferencial.value,
  viuResumo: viuResumo.value,
  setorConfirmado: setorConfirmado.value,
  dados: { ...dados.value },
  etapa: etapa.value,
  atual: atual.value?.chave ?? null,
  historico: historico.value.map((h) => ({ etapa: h.etapa, atual: h.atual?.chave ?? null })),
}))
// só guarda depois de ver se tinha rascunho; para de vez quando o pedido vai
let guardando = false
let timerRascunho = null
const guardarRascunho = () => {
  timerRascunho = null
  if (!guardando) return
  const r = rascunho.value
  if (r.lista.length) sAtendimento.guardarRascunho(codsetor.value, r)
  else sAtendimento.apagarRascunho(codsetor.value)
}
watch(rascunho, () => {
  if (!guardando) return
  clearTimeout(timerRascunho)
  timerRascunho = setTimeout(guardarRascunho, 400)
})
const limparRascunho = () => {
  guardando = false
  clearTimeout(timerRascunho)
  timerRascunho = null
  sAtendimento.apagarRascunho(codsetor.value)
  apagarArquivosDoSetor(codsetor.value)
}

// o servidor apaga em 24 horas o arquivo que subiu e não virou pedido: o mais velho sobe de novo
const VALIDADE_ENVIO = 20 * 60 * 60 * 1000
const ETAPAS_DO_ARQUIVO = ['paginas', 'coloridas', 'como']

const restaurar = async () => {
  const r = sAtendimento.rascunho(codsetor.value)
  if (!r?.lista?.length) return
  const cod = codsetor.value
  const ler = async (guardado) => {
    const { cortado, ...g } = guardado
    const original = await lerArquivo(cod, g.chave)
    if (!original) return null
    const arquivo = (cortado && (await lerArquivo(cod, `${g.chave}:cortado`))) || original
    const valido = !!g.token && Date.now() - (g.enviado || 0) < VALIDADE_ENVIO
    const item = novoItem({
      ...g,
      arquivo,
      original,
      token: valido ? g.token : null,
      enviado: valido ? g.enviado : null,
      opcoes: { ...opcoesVazias(), ...g.opcoes },
    })
    // o cortado não voltou: fica o PDF inteiro
    if (cortado && arquivo === original) {
      Object.assign(item, { selecao: null, paginasPrevia: item.paginasOriginal })
    }
    return item
  }
  const itens = []
  let perdidos = 0
  for (const g of r.lista) {
    const item = await ler(g)
    if (item) itens.push(item)
    else perdidos++
  }
  if (!itens.length) {
    limparRascunho()
    return
  }
  const daMontagem =
    r.montagem && itens.some((a) => a.tipo === 'imagem') ? await ler(r.montagem) : null

  lista.value = itens
  montagem.value = daMontagem
  tamanhoFotos.value = r.tamanhoFotos ?? null
  estadoMontagem.value = r.estadoMontagem ?? null
  viuResumo.value = !!r.viuResumo
  setorConfirmado.value = !!r.setorConfirmado
  if (!senhaToken && r.preferencial !== undefined) preferencial.value = r.preferencial
  dados.value = { ...dados.value, ...r.dados }
  for (const a of [...itens, ...(daMontagem ? [daMontagem] : [])]) preparar(a)

  // a etapa onde parou; as páginas coloridas voltam para o como vai sair (a busca não fica
  // guardada), e o papel e a cor, que eram etapas, também
  const daChave = (chave) =>
    chave === CHAVE_MONTAGEM ? daMontagem : itens.find((a) => a.chave === chave) || null
  const deVolta = (e) => (['coloridas', 'cor', 'papel'].includes(e) ? 'como' : e)
  const e = deVolta(r.etapa)
  const a = daChave(r.atual)
  const valeEtapa =
    !!e &&
    !(ETAPAS_DO_ARQUIVO.includes(e) && !a) &&
    !(e === 'montagem' && !(tamanhoFotos.value && fotosRevelar.value.length))
  if (perdidos || !valeEtapa || e === 'arquivos') {
    historico.value = []
    atual.value = null
    etapa.value = 'arquivos'
  } else {
    const volta = (r.historico || [])
      .map((h) => ({ etapa: deVolta(h.etapa), atual: daChave(h.atual) }))
      .filter((h) => !ETAPAS_DO_ARQUIVO.includes(h.etapa) || h.atual)
    const ultima = volta[volta.length - 1]
    if (ultima && ultima.etapa === e && ultima.atual === a) volta.pop()
    historico.value = volta
    atual.value = a
    etapa.value = e
  }
  $q.notify({
    message: perdidos
      ? `Voltamos ao pedido que você estava fazendo, mas ${perdidos == 1 ? 'um arquivo não voltou' : `${perdidos} arquivos não voltaram`}: adicione de novo.`
      : 'Voltamos ao pedido que você estava fazendo.',
    timeout: perdidos ? 8000 : 4000,
  })
}

// começar de novo: tudo sai do celular, e a lista volta vazia
const comecarDeNovo = () => {
  $q.dialog({
    title: 'Começar de novo?',
    message: 'Os arquivos e as escolhas deste pedido saem do celular.',
    cancel: true,
  }).onOk(() => {
    for (const a of [...lista.value, montagem.value]) {
      a?.controle?.abort()
      if (a?.miniatura) URL.revokeObjectURL(a.miniatura)
    }
    limparRascunho()
    lista.value = []
    montagem.value = null
    estadoMontagem.value = null
    tamanhoFotos.value = null
    montagemAberta.value = false
    historico.value = []
    atual.value = null
    viuResumo.value = false
    if (!senhaToken) preferencial.value = null
    etapa.value = 'arquivos'
    window.scrollTo({ top: 0 })
    guardando = true
  })
}

onMounted(async () => {
  const codigo = route.query.presenca
  try {
    await sAtendimento.carregarSetor(codsetor.value, typeof codigo === 'string' ? codigo : null)
  } catch (e) {
    restaurando.value = false
    // sem conexão o código fica no endereço: recarregar a página ainda prova a presença
    if (e.response?.status === 404) {
      naoEncontrada.value = true
    } else {
      erroSetor.value = true
    }
    return
  }
  // o código do QR vale um minuto: não fica no endereço (nem no histórico)
  if (codigo) router.replace({ query: senhaToken ? { senha: senhaToken } : {} })
  if (senhaToken) {
    try {
      senhaPapel.value = await sAtendimento.carregarSenha(senhaToken)
      preferencial.value = senhaPapel.value.fila === 'preferencial'
    } catch {
      // sem a senha, o servidor recusa no envio e diz o motivo
    }
  }
  try {
    await restaurar()
  } catch {
    // o rascunho que não volta não impede o pedido novo
  }
  restaurando.value = false
  guardando = true
  conferirSetor()
})

onBeforeUnmount(() => {
  // a mudança dos últimos instantes ainda vai para o rascunho
  if (timerRascunho) {
    clearTimeout(timerRascunho)
    guardarRascunho()
  }
  for (const a of lista.value) if (a.miniatura) URL.revokeObjectURL(a.miniatura)
})
</script>

<template>
  <q-page>
    <div class="q-pa-md" style="max-width: 600px; margin: auto">
      <q-card v-if="naoEncontrada" flat bordered class="q-pa-lg text-center">
        <q-icon name="search_off" color="grey-5" size="72px" />
        <div class="text-h6 q-mt-md">Setor não encontrado</div>
        <div class="text-body2 text-grey-7 q-mt-sm">
          Confira o link ou leia de novo o QR do totem.
        </div>
      </q-card>

      <div v-else-if="erroSetor" class="text-center q-pa-xl">
        <q-icon name="wifi_off" color="grey-5" size="48px" />
        <div class="text-body1 text-grey-7 q-mt-sm">Sem conexão. Recarregue a página.</div>
      </div>

      <template v-else-if="setor && !restaurando">
        <!-- os dois botões da lista: a galeria (fotos) e os arquivos (PDFs), vários de uma vez -->
        <input
          ref="inputFotos"
          type="file"
          accept="image/jpeg,image/png,image/webp"
          multiple
          class="hidden"
          @change="aoEscolher"
        />
        <input
          ref="inputPdfs"
          type="file"
          accept="application/pdf"
          multiple
          class="hidden"
          @change="aoEscolher"
        />

        <div v-if="senhaPapel || leituraQr" class="text-center q-mb-md">
          <div v-if="senhaPapel" class="text-caption text-positive">
            <q-icon name="check_circle" />
            O pedido fica na sua senha {{ senhaPapel.senha }}: o seu lugar na fila não muda.
          </div>
          <div v-else-if="leituraQr" class="text-caption text-positive">
            <q-icon name="check_circle" />
            Você já está na loja: o seu lugar na fila conta desde as {{ leituraQr }}.
          </div>
        </div>

        <!-- longe do setor do link -->
        <q-card v-if="longe && !setorConfirmado" flat bordered class="q-pa-lg text-center q-mb-md">
          <q-icon name="place" color="orange-8" size="48px" />
          <div class="text-h6 q-mt-sm">
            Você está a {{ formataDistancia(longe) }} de {{ setor.setor }}
          </div>
          <div class="text-body2 text-grey-7 q-mt-sm">
            O pedido fica pronto para retirar lá. É lá que você vai buscar?
          </div>
          <q-btn
            unelevated
            color="primary"
            class="q-mt-md"
            label="Sim, vou buscar lá"
            @click="setorConfirmado = true"
          />
          <div v-if="linkDoMapa" class="q-mt-sm">
            <!-- numa aba nova: o pedido fica aqui -->
            <q-btn
              flat
              no-caps
              color="primary"
              icon="map"
              label="Ver no mapa"
              :href="linkDoMapa"
              target="_blank"
            />
          </div>
        </q-card>

        <template v-else>
          <!-- qual arquivo é o da vez -->
          <div v-if="cabecalho" class="text-subtitle2 text-grey-7 ellipsis q-mb-sm">
            {{ cabecalho }}
          </div>

          <!-- a montagem das fotos: fica montada (escondida) depois de aberta, e volta como estava -->
          <MgMontagemFotos
            v-if="montagemAberta && tamanhoFotos && fotosRevelar.length"
            v-show="etapa === 'montagem'"
            v-model:estado="estadoMontagem"
            :folha="tamanhoFotos"
            :fotos="fotosDaMontagem"
            :tamanho-maximo="setor.tamanhomaximo"
            @pronto="aoMontar"
            @cancelar="voltar"
            @adicionar="escolherFotos"
          />

          <!-- 1. os arquivos: todos numa lista só, pelos botões Fotos e PDFs -->
          <template v-if="etapa === 'arquivos'">
            <q-card v-if="meusPedidos.length && !lista.length" flat bordered class="q-mb-md">
              <q-item-label header>Seus pedidos em {{ setor.setor }}</q-item-label>
              <q-list separator>
                <q-item v-for="p in meusPedidos" :key="p.token" :to="`/pedido/${p.token}`">
                  <q-item-section avatar>
                    <q-avatar icon="description" color="primary" text-color="white" />
                  </q-item-section>
                  <q-item-section>
                    <q-item-label>Pedido {{ formataCodigo(p.codatendimentopedido) }}</q-item-label>
                    <q-item-label caption>
                      Enviado em {{ formataTimestamp(p.criacao) }}
                    </q-item-label>
                  </q-item-section>
                  <q-item-section side>
                    <q-icon name="chevron_right" />
                  </q-item-section>
                </q-item>
              </q-list>
            </q-card>

            <template v-if="!lista.length">
              <div class="text-h6 q-mb-md">O que vai imprimir?</div>
              <!-- um quadro por botão, como o preferencial -->
              <div class="row q-col-gutter-md">
                <div class="col-12 col-sm-6">
                  <q-card
                    v-ripple
                    flat
                    bordered
                    class="cursor-pointer full-height q-pa-lg text-center"
                    @click="escolherFotos"
                  >
                    <q-icon :name="ICONE_MONTAGEM" color="primary" size="64px" />
                    <div class="text-h5 text-weight-bold text-primary q-mt-sm">Fotos</div>
                    <div class="text-body2 text-grey-8 q-mt-sm">
                      Da galeria, várias de uma vez, montadas em folhas de fotos
                    </div>
                  </q-card>
                </div>
                <div class="col-12 col-sm-6">
                  <q-card
                    v-ripple
                    flat
                    bordered
                    class="cursor-pointer full-height q-pa-lg text-center"
                    @click="escolherPdfs"
                  >
                    <q-icon name="picture_as_pdf" color="primary" size="64px" />
                    <div class="text-h5 text-weight-bold text-primary q-mt-sm">PDFs</div>
                    <div class="text-body2 text-grey-8 q-mt-sm">
                      Vários de uma vez. Word, PowerPoint ou Excel: salve como PDF antes (no
                      computador: Arquivo › Salvar como › PDF; no celular: Compartilhar › Imprimir ›
                      salvar em PDF).
                    </div>
                  </q-card>
                </div>
              </div>
            </template>

            <template v-else>
              <div class="text-h6">Seus arquivos</div>
              <div class="text-body2 text-grey-7 q-mb-sm">Toque no arquivo para ver.</div>
              <!-- um quadrado por arquivo: a foto inteira; o PDF, o nome e as páginas -->
              <div class="row q-col-gutter-sm">
                <div v-for="a in lista" :key="a.chave" class="col-4 col-sm-3">
                  <q-card
                    v-ripple
                    flat
                    bordered
                    class="cursor-pointer relative-position overflow-hidden"
                    @click="vendo = a"
                  >
                    <q-img v-if="a.miniatura" :src="a.miniatura" :alt="a.nome" :ratio="1" />
                    <q-responsive v-else :ratio="1">
                      <div class="column flex-center text-center q-pa-xs">
                        <q-icon
                          :name="a.tipo === 'pdf' ? 'picture_as_pdf' : 'image'"
                          :color="a.erro ? 'red-6' : 'grey-7'"
                          size="40px"
                        />
                        <template v-if="a.tipo === 'pdf'">
                          <div class="text-caption full-width ellipsis q-mt-xs">{{ a.nome }}</div>
                          <div v-if="a.erro" class="text-caption text-red-6 ellipsis-2-lines">
                            {{ a.erro }}
                          </div>
                          <div v-else class="text-caption text-grey-7">
                            <template v-if="paginasDe(a)">
                              {{ paginasDe(a) }} {{ paginasDe(a) == 1 ? 'página' : 'páginas' }}
                            </template>
                            <template v-else>Enviando…</template>
                          </div>
                        </template>
                      </div>
                    </q-responsive>
                    <!-- o PDF subindo: a barra no pé do quadrado -->
                    <q-linear-progress
                      v-if="a.tipo === 'pdf' && !a.token && !a.erro"
                      :value="a.progresso"
                      :indeterminate="a.progresso >= 1"
                      color="primary"
                      class="absolute-bottom"
                    />
                    <q-btn
                      v-if="a.erro"
                      unelevated
                      dense
                      round
                      size="sm"
                      color="grey-9"
                      icon="refresh"
                      class="absolute-top-left q-ma-xs"
                      :aria-label="`Mandar de novo ${a.nome}`"
                      @click.stop="enviarArquivo(a)"
                    />
                    <q-btn
                      unelevated
                      dense
                      round
                      size="sm"
                      color="grey-9"
                      icon="close"
                      class="absolute-top-right q-ma-xs"
                      :aria-label="`Tirar ${a.nome} da lista`"
                      @click.stop="tirar(a)"
                    />
                  </q-card>
                </div>
                <!-- o último quadrado: mais arquivos, fotos ou PDFs -->
                <div class="col-4 col-sm-3">
                  <q-card
                    v-ripple
                    flat
                    bordered
                    class="cursor-pointer text-primary"
                    @click="adicionando = true"
                  >
                    <q-responsive :ratio="1">
                      <div class="column flex-center">
                        <q-icon name="add" size="40px" />
                        <div class="text-weight-medium">Adicionar</div>
                      </div>
                    </q-responsive>
                  </q-card>
                </div>
              </div>
              <div v-if="documentos.some((a) => a.erro)" class="text-body2 text-red-6 q-mt-sm">
                Algum arquivo não subiu: tente de novo ou tire da lista para continuar.
              </div>

              <!-- as fotos: o tamanho da folha; o papel fica para o como vai sair -->
              <template v-if="fotosRevelar.length">
                <div class="text-subtitle1 text-weight-medium q-mt-lg q-mb-sm">
                  As fotos, em qual tamanho de folha?
                </div>
                <div class="row q-col-gutter-md">
                  <div v-for="t in tamanhosFoto" :key="t" class="col-6">
                    <q-card
                      v-ripple
                      flat
                      bordered
                      class="cursor-pointer full-height q-pa-md text-center"
                      :class="{ 'bg-blue-1': tamanhoFotos === t }"
                      @click="escolherTamanhoFotos(t)"
                    >
                      <div class="text-h4 text-weight-bold text-primary">{{ t }}</div>
                      <div class="text-body1 text-weight-medium text-grey-9 q-mt-xs">
                        {{ TAMANHOS_FOLHA[t] }}
                      </div>
                      <div class="text-caption text-grey-6 q-mt-sm">{{ MEDIDAS[t] }}</div>
                      <div v-if="precoFolhaFoto(t)" class="text-caption text-grey-6">
                        {{ precoFolhaFoto(t) }}
                      </div>
                    </q-card>
                  </div>
                </div>
              </template>

              <!-- o + da lista: fotos ou PDFs -->
              <q-dialog v-model="adicionando" position="bottom">
                <q-card flat style="width: 600px; max-width: 100vw">
                  <q-item-label header class="text-h6">Adicionar o quê?</q-item-label>
                  <q-list separator class="q-pb-md">
                    <q-item v-close-popup clickable @click="escolherFotos">
                      <q-item-section avatar>
                        <q-icon :name="ICONE_MONTAGEM" color="primary" size="40px" />
                      </q-item-section>
                      <q-item-section>
                        <q-item-label class="text-subtitle1 text-weight-medium">Fotos</q-item-label>
                        <q-item-label caption>
                          Da galeria, várias de uma vez, montadas em folhas de fotos
                        </q-item-label>
                      </q-item-section>
                    </q-item>
                    <q-item v-close-popup clickable @click="escolherPdfs">
                      <q-item-section avatar>
                        <q-icon name="picture_as_pdf" color="primary" size="40px" />
                      </q-item-section>
                      <q-item-section>
                        <q-item-label class="text-subtitle1 text-weight-medium">PDFs</q-item-label>
                        <q-item-label caption>
                          Vários de uma vez. Word, PowerPoint ou Excel: salve como PDF antes (no
                          computador: Arquivo › Salvar como › PDF; no celular: Compartilhar ›
                          Imprimir › salvar em PDF).
                        </q-item-label>
                      </q-item-section>
                    </q-item>
                  </q-list>
                </q-card>
              </q-dialog>
            </template>
          </template>

          <!-- 2. quais páginas: todas ou só algumas (o PDF chega no balcão já cortado) -->
          <template v-else-if="etapa === 'paginas'">
            <!-- o arquivo inteiro, para conferir e achar os números das páginas -->
            <q-card flat bordered class="q-pa-sm bg-grey-3 q-mb-md">
              <PreviaArquivo :arquivo="atual.original" :altura="alturaPrevia" />
            </q-card>
            <div class="text-h6 q-mb-sm">Quais páginas vai imprimir?</div>
            <div class="row q-col-gutter-md">
              <div class="col-6">
                <q-card
                  v-ripple
                  flat
                  bordered
                  class="cursor-pointer full-height q-pa-md text-center"
                  :class="{ 'bg-blue-1': !soAlgumas }"
                  @click="escolherTodas"
                >
                  <q-icon :name="ICONE_TODAS" color="primary" size="72px" />
                  <div class="text-h6 text-weight-bold text-primary q-mt-sm">Todas</div>
                  <div class="text-body2 text-grey-8 q-mt-xs">
                    As {{ atual.paginasOriginal }} páginas do arquivo
                  </div>
                </q-card>
              </div>
              <div class="col-6">
                <q-card
                  v-ripple
                  flat
                  bordered
                  class="cursor-pointer full-height q-pa-md text-center"
                  :class="{ 'bg-blue-1': soAlgumas }"
                  @click="soAlgumas = true"
                >
                  <q-icon :name="ICONE_ALGUMAS" color="primary" size="72px" />
                  <div class="text-h6 text-weight-bold text-primary q-mt-sm">Só algumas</div>
                  <div class="text-body2 text-grey-8 q-mt-xs">
                    Você diz quais, como 10-20, 30-35
                  </div>
                </q-card>
              </div>
            </div>
            <q-form
              v-if="soAlgumas"
              id="setor-paginas"
              class="q-mt-md"
              @submit.prevent="confirmarPaginas"
            >
              <q-card flat bordered>
                <q-card-section>
                  <MgInput
                    v-model="textoPaginas"
                    label="Quais páginas?"
                    hint="Ex.: 10-20, 30-35"
                    autofocus
                    :rules="[regraPaginas]"
                  />
                </q-card-section>
              </q-card>
            </q-form>
          </template>

          <!-- 4a. as páginas coloridas: o celular sugere, o cliente toca para marcar ou desmarcar -->
          <template v-else-if="etapa === 'coloridas'">
            <div class="text-h6 q-mb-sm">Quais páginas saem coloridas?</div>
            <div v-if="procurando" class="column items-center q-py-xl text-grey-8">
              <q-spinner color="primary" size="40px" />
              <div class="text-body2 q-mt-md">Procurando as páginas com cor…</div>
              <div v-if="progresso.total" class="text-caption text-grey-7">
                Página {{ progresso.feitas }} de {{ progresso.total }}
              </div>
            </div>
            <template v-else>
              <div class="text-body2 text-grey-8 q-mb-md">
                <template v-if="marcadas.length">
                  Coloridas: <b>{{ escreverPaginas(marcadas) }}</b> ({{ marcadas.length }} de
                  {{ miniaturas.length }}).
                </template>
                <template v-else>Nenhuma página com cor marcada.</template>
                Toque na página para marcar ou desmarcar; as outras saem em preto e branco.
              </div>
              <div class="row q-col-gutter-sm">
                <div v-for="p in miniaturas" :key="p.pagina" class="col-4 col-sm-3">
                  <q-card
                    v-ripple
                    flat
                    bordered
                    class="cursor-pointer q-pa-xs"
                    :class="marcadas.includes(p.pagina) ? 'bg-blue-1' : 'bg-white'"
                    @click="alternarColorida(p.pagina)"
                  >
                    <img
                      :src="marcadas.includes(p.pagina) ? p.miniatura : p.miniaturaPb"
                      :alt="`Página ${p.pagina}`"
                      class="full-width block shadow-1"
                    />
                    <div class="row items-center no-wrap q-mt-xs">
                      <q-icon
                        :name="marcadas.includes(p.pagina) ? 'palette' : 'contrast'"
                        :color="marcadas.includes(p.pagina) ? 'orange-8' : 'grey-6'"
                        size="xs"
                      />
                      <div class="text-caption q-ml-xs ellipsis">Página {{ p.pagina }}</div>
                    </div>
                  </q-card>
                </div>
              </div>
            </template>
          </template>

          <!-- 5. como vai sair: cópias, papel, cor, lados e acabamento, com o preço -->
          <q-form v-else-if="etapa === 'como'" id="setor-como" @submit.prevent="confirmarComo">
            <q-card flat bordered class="q-pa-sm bg-grey-3 q-mb-md">
              <PreviaArquivo
                :arquivo="atual.arquivo"
                :altura="alturaPrevia"
                @paginas="aoContarPaginas"
              />
            </q-card>
            <div class="text-h6 q-mb-sm">Como vai sair?</div>

            <!-- cada escolha é uma fileira de quadros; o marcado fica azul, com o check -->
            <!-- as cópias -->
            <div class="text-subtitle2 text-grey-8 q-mb-sm">
              {{ ehMontagem(atual) ? 'Cópias de todas as folhas' : 'Cópias' }}
            </div>
            <q-card flat bordered class="q-mb-md">
              <q-card-section>
                <MgInput
                  v-model.number="quantidade"
                  type="number"
                  inputmode="numeric"
                  input-class="text-center text-h6"
                  hide-bottom-space
                  :rules="[regraCopias]"
                >
                  <template #before>
                    <q-btn
                      round
                      outline
                      color="primary"
                      icon="remove"
                      tabindex="-1"
                      aria-label="Uma cópia a menos"
                      :disable="quantidade <= 1"
                      @click="somarCopias(-1)"
                    />
                  </template>
                  <template #after>
                    <q-btn
                      round
                      outline
                      color="primary"
                      icon="add"
                      tabindex="-1"
                      aria-label="Uma cópia a mais"
                      :disable="quantidade >= MAXIMO_COPIAS"
                      @click="somarCopias(1)"
                    />
                  </template>
                </MgInput>
                <div v-if="textoCopias" class="text-caption text-grey-7 text-center q-mt-sm">
                  {{ textoCopias }}
                </div>
              </q-card-section>
            </q-card>

            <!-- o papel: o tamanho e o tipo, cada um na sua fileira (o tamanho da montagem é o da
                 folha das fotos, escolhido antes de montar) -->
            <div v-if="!ehMontagem(atual)" class="q-mb-md">
              <div class="text-subtitle2 text-grey-8 q-mb-sm">Tamanho</div>
              <div class="row q-col-gutter-sm">
                <div v-for="t in tamanhosDePapel" :key="t" class="col">
                  <q-card
                    v-ripple
                    flat
                    bordered
                    class="cursor-pointer full-height q-pa-sm text-center"
                    :class="{ 'bg-blue-1': tamanhoEscolhido === t }"
                    @click="escolherTamanho(t)"
                  >
                    <q-icon
                      v-if="tamanhoEscolhido === t"
                      name="check_circle"
                      color="primary"
                      size="20px"
                      class="absolute-top-right q-ma-xs"
                    />
                    <div class="text-h5 text-weight-bold text-primary">{{ t }}</div>
                    <div class="text-caption text-grey-7">{{ MEDIDAS[t] }}</div>
                  </q-card>
                </div>
              </div>
              <div v-if="tentouComo && !tamanhoEscolhido" class="text-caption text-red-6 q-mt-sm">
                Escolha o tamanho
              </div>
            </div>

            <div class="q-mb-md">
              <div class="text-subtitle2 text-grey-8 q-mb-sm">Escolha o Tipo de Papel</div>
              <div class="row q-col-gutter-sm">
                <div v-for="t in tiposDePapel" :key="t" class="col">
                  <q-card
                    v-ripple="!motivoDoTipo(t)"
                    flat
                    bordered
                    class="full-height q-pa-sm text-center"
                    :class="{
                      'cursor-pointer': !motivoDoTipo(t),
                      'bg-blue-1': tipoEscolhido === t,
                    }"
                    @click="escolherTipo(t)"
                  >
                    <q-icon
                      v-if="tipoEscolhido === t"
                      name="check_circle"
                      color="primary"
                      size="20px"
                      class="absolute-top-right q-ma-xs"
                    />
                    <q-icon
                      :name="ICONES_PAPEL[t]"
                      :color="motivoDoTipo(t) ? 'grey-4' : 'primary'"
                      size="32px"
                    />
                    <div class="text-body2 text-weight-medium q-mt-xs">{{ TIPOS_PAPEL[t] }}</div>
                    <div v-if="motivoDoTipo(t)" class="text-caption text-grey-6">
                      {{ motivoDoTipo(t) }}
                    </div>
                    <template v-else>
                      <div v-for="l in precoDoTipo(t)" :key="l" class="text-caption text-grey-7">
                        {{ l }}
                      </div>
                    </template>
                  </q-card>
                </div>
              </div>
              <div v-if="tentouComo && !tipoEscolhido" class="text-caption text-red-6 q-mt-sm">
                Escolha o papel
              </div>
              <div v-else class="text-caption text-grey-7 q-mt-sm">
                A partir de {{ setor.faixas.B }} páginas do mesmo papel no pedido, a página sai mais
                barata.
              </div>
            </div>

            <!-- a cor e os lados dependem do tipo do papel: aparecem quando ele está escolhido -->
            <template v-if="papel">
              <!-- a cor: só no papel que tem as duas; o colorido só nas páginas coloridas abre as
                 miniaturas e volta para cá -->
              <div v-if="papel.temcor" class="q-mb-md">
                <div class="text-subtitle2 text-grey-8 q-mb-sm">Cor</div>
                <div class="row q-col-gutter-sm">
                  <div class="col">
                    <q-card
                      v-ripple
                      flat
                      bordered
                      class="cursor-pointer full-height q-pa-sm text-center"
                      :class="{ 'bg-blue-1': atual.opcoes.cor === false }"
                      @click="escolherCor(false)"
                    >
                      <q-icon
                        v-if="atual.opcoes.cor === false"
                        name="check_circle"
                        color="primary"
                        size="20px"
                        class="absolute-top-right q-ma-xs"
                      />
                      <q-icon name="contrast" color="grey-8" size="32px" />
                      <div class="text-body2 text-weight-medium q-mt-xs">Preto e branco</div>
                      <div class="text-caption text-grey-7">
                        {{ formataReal(papel.preco.pb) }} a página
                      </div>
                    </q-card>
                  </div>
                  <div class="col">
                    <q-card
                      v-ripple
                      flat
                      bordered
                      class="cursor-pointer full-height q-pa-sm text-center"
                      :class="{ 'bg-blue-1': atual.opcoes.cor === true && !soColoridas }"
                      @click="escolherCor(true)"
                    >
                      <q-icon
                        v-if="atual.opcoes.cor === true && !soColoridas"
                        name="check_circle"
                        color="primary"
                        size="20px"
                        class="absolute-top-right q-ma-xs"
                      />
                      <q-icon name="palette" color="orange-8" size="32px" />
                      <div class="text-body2 text-weight-medium q-mt-xs">Colorido</div>
                      <div class="text-caption text-grey-7">
                        {{ formataReal(papel.preco.cor) }} a página
                      </div>
                    </q-card>
                  </div>
                  <!-- o PDF de várias páginas: colorido só onde tem cor, o resto preto e branco -->
                  <div v-if="atual.tipo === 'pdf' && paginasDe(atual) > 1" class="col">
                    <q-card
                      v-ripple
                      flat
                      bordered
                      class="cursor-pointer full-height q-pa-sm text-center"
                      :class="{ 'bg-blue-1': soColoridas }"
                      @click="abrirColoridas"
                    >
                      <q-icon
                        v-if="soColoridas"
                        name="check_circle"
                        color="primary"
                        size="20px"
                        class="absolute-top-right q-ma-xs"
                      />
                      <q-icon name="auto_awesome_mosaic" color="orange-8" size="32px" />
                      <div class="text-body2 text-weight-medium q-mt-xs">Só as coloridas</div>
                      <div v-if="soColoridas" class="text-caption text-primary">
                        Páginas {{ atual.opcoes.paginascor }}
                      </div>
                      <div class="text-caption text-grey-7">
                        {{ formataReal(papel.preco.cor) }} a colorida
                      </div>
                      <div class="text-caption text-grey-7">
                        {{ formataReal(papel.preco.pb) }} a preto e branco
                      </div>
                    </q-card>
                  </div>
                </div>
                <div
                  v-if="tentouComo && atual.opcoes.cor === null"
                  class="text-caption text-red-6 q-mt-sm"
                >
                  Escolha preto e branco ou colorido
                </div>
              </div>

              <!-- os lados -->
              <div v-if="temLados" class="q-mb-md">
                <div class="text-subtitle2 text-grey-8 q-mb-sm">Lados</div>
                <div class="row q-col-gutter-sm">
                  <div class="col">
                    <q-card
                      v-ripple
                      flat
                      bordered
                      class="cursor-pointer full-height q-pa-sm text-center"
                      :class="{ 'bg-blue-1': atual.opcoes.frenteverso === false }"
                      @click="atual.opcoes.frenteverso = false"
                    >
                      <q-icon
                        v-if="atual.opcoes.frenteverso === false"
                        name="check_circle"
                        color="primary"
                        size="20px"
                        class="absolute-top-right q-ma-xs"
                      />
                      <q-icon name="note" color="grey-7" size="32px" />
                      <div class="text-body2 text-weight-medium q-mt-xs">Só frente</div>
                      <div v-if="paginasDe(atual)" class="text-caption text-grey-7">
                        {{ paginasDe(atual) }} {{ paginasDe(atual) == 1 ? 'folha' : 'folhas' }} por
                        cópia
                      </div>
                    </q-card>
                  </div>
                  <div class="col">
                    <q-card
                      v-ripple
                      flat
                      bordered
                      class="cursor-pointer full-height q-pa-sm text-center"
                      :class="{ 'bg-blue-1': atual.opcoes.frenteverso === true }"
                      @click="atual.opcoes.frenteverso = true"
                    >
                      <q-icon
                        v-if="atual.opcoes.frenteverso === true"
                        name="check_circle"
                        color="primary"
                        size="20px"
                        class="absolute-top-right q-ma-xs"
                      />
                      <q-icon name="flip" color="grey-7" size="32px" />
                      <div class="text-body2 text-weight-medium q-mt-xs">Frente e verso</div>
                      <div v-if="paginasDe(atual)" class="text-caption text-grey-7">
                        {{ Math.ceil(paginasDe(atual) / 2) }}
                        {{ Math.ceil(paginasDe(atual) / 2) == 1 ? 'folha' : 'folhas' }} por cópia
                      </div>
                    </q-card>
                  </div>
                </div>
                <div
                  v-if="tentouComo && atual.opcoes.frenteverso === null"
                  class="text-caption text-red-6 q-mt-sm"
                >
                  Escolha só frente ou frente e verso
                </div>
              </div>
            </template>

            <!-- a encadernação e a plastificação são do tamanho: aparecem assim que ele está escolhido -->
            <template v-if="papelDoTamanho">
              <!-- a encadernação: sem, sozinha ou junto com o anterior; o que não cabe fica apagado,
                 com o motivo -->
              <div class="q-mb-md">
                <div class="text-subtitle2 text-grey-8 q-mb-sm">Encadernar</div>
                <div class="row q-col-gutter-sm">
                  <div class="col">
                    <q-card
                      v-ripple
                      flat
                      bordered
                      class="cursor-pointer full-height q-pa-sm text-center"
                      :class="{ 'bg-blue-1': atual.opcoes.encadernacao === false }"
                      @click="escolherEncadernacao(false)"
                    >
                      <q-icon
                        v-if="atual.opcoes.encadernacao === false"
                        name="check_circle"
                        color="primary"
                        size="20px"
                        class="absolute-top-right q-ma-xs"
                      />
                      <q-icon name="description" color="grey-7" size="32px" />
                      <div class="text-body2 text-weight-medium q-mt-xs">Sem encadernação</div>
                    </q-card>
                  </div>
                  <div class="col">
                    <q-card
                      v-ripple="!motivoEncadernacao"
                      flat
                      bordered
                      class="full-height q-pa-sm text-center"
                      :class="{
                        'cursor-pointer': !motivoEncadernacao,
                        'bg-blue-1':
                          atual.opcoes.encadernacao === true && !atual.opcoes.encadernacaoanterior,
                      }"
                      @click="escolherEncadernacao(true)"
                    >
                      <q-icon
                        v-if="
                          atual.opcoes.encadernacao === true && !atual.opcoes.encadernacaoanterior
                        "
                        name="check_circle"
                        color="primary"
                        size="20px"
                        class="absolute-top-right q-ma-xs"
                      />
                      <q-icon
                        name="menu_book"
                        :color="motivoEncadernacao ? 'grey-4' : 'grey-7'"
                        size="32px"
                      />
                      <div
                        class="text-body2 text-weight-medium q-mt-xs"
                        :class="{ 'text-grey-5': motivoEncadernacao }"
                      >
                        Encadernação
                      </div>
                      <div
                        v-if="motivoEncadernacao"
                        class="text-caption"
                        :class="
                          atual.opcoes.encadernacao === true && !atual.opcoes.encadernacaoanterior
                            ? 'text-red-6'
                            : 'text-grey-6'
                        "
                      >
                        {{ motivoEncadernacao }}
                      </div>
                      <template v-else>
                        <div
                          v-for="l in custoEncadernacao"
                          :key="l"
                          class="text-caption text-grey-7"
                        >
                          {{ l }}
                        </div>
                      </template>
                    </q-card>
                  </div>
                  <!-- a partir do segundo arquivo: na mesma encadernação do anterior -->
                  <div v-if="arquivoAnterior" class="col">
                    <q-card
                      v-ripple="!motivoJunto"
                      flat
                      bordered
                      class="full-height q-pa-sm text-center"
                      :class="{
                        'cursor-pointer': !motivoJunto,
                        'bg-blue-1': atual.opcoes.encadernacaoanterior,
                      }"
                      @click="escolherJunto"
                    >
                      <q-icon
                        v-if="atual.opcoes.encadernacaoanterior"
                        name="check_circle"
                        color="primary"
                        size="20px"
                        class="absolute-top-right q-ma-xs"
                      />
                      <q-icon
                        name="library_books"
                        :color="motivoJunto ? 'grey-4' : 'grey-7'"
                        size="32px"
                      />
                      <div
                        class="text-body2 text-weight-medium q-mt-xs"
                        :class="{ 'text-grey-5': motivoJunto }"
                      >
                        Junto com o arquivo {{ numeroAnterior }}
                      </div>
                      <div
                        v-if="motivoJunto"
                        class="text-caption"
                        :class="atual.opcoes.encadernacaoanterior ? 'text-red-6' : 'text-grey-6'"
                      >
                        {{ motivoJunto }}
                      </div>
                      <template v-else>
                        <div class="text-caption text-grey-7">
                          Uma encadernação só, com {{ folhasJuntas }} folhas por cópia
                        </div>
                        <div v-for="l in custoJunto" :key="l" class="text-caption text-grey-7">
                          {{ l }}
                        </div>
                      </template>
                    </q-card>
                  </div>
                </div>
                <div
                  v-if="tentouComo && atual.opcoes.encadernacao === null"
                  class="text-caption text-red-6 q-mt-sm"
                >
                  Escolha se vai encadernar
                </div>
                <div v-else-if="!motivoEncadernacao" class="text-caption text-grey-7 q-mt-sm">
                  {{ detalheEncadernacao }}
                </div>
              </div>

              <!-- a plastificação: as duas podem vir juntas -->
              <div class="q-mb-md">
                <div class="text-subtitle2 text-grey-8 q-mb-sm">Plastificar</div>
                <div class="row q-col-gutter-sm">
                  <div class="col">
                    <q-card
                      v-ripple
                      flat
                      bordered
                      class="cursor-pointer full-height q-pa-sm text-center"
                      :class="{ 'bg-blue-1': atual.opcoes.plastificacao === false }"
                      @click="escolherPlastificacao(false)"
                    >
                      <q-icon
                        v-if="atual.opcoes.plastificacao === false"
                        name="check_circle"
                        color="primary"
                        size="20px"
                        class="absolute-top-right q-ma-xs"
                      />
                      <q-icon name="description" color="grey-7" size="32px" />
                      <div class="text-body2 text-weight-medium q-mt-xs">Sem plastificação</div>
                    </q-card>
                  </div>
                  <div class="col">
                    <q-card
                      v-ripple="!motivoPlastificacao"
                      flat
                      bordered
                      class="full-height q-pa-sm text-center"
                      :class="{
                        'cursor-pointer': !motivoPlastificacao,
                        'bg-blue-1': atual.opcoes.plastificacao === true,
                      }"
                      @click="escolherPlastificacao(true)"
                    >
                      <q-icon
                        v-if="atual.opcoes.plastificacao === true"
                        name="check_circle"
                        color="primary"
                        size="20px"
                        class="absolute-top-right q-ma-xs"
                      />
                      <q-icon
                        name="layers"
                        :color="motivoPlastificacao ? 'grey-4' : 'grey-7'"
                        size="32px"
                      />
                      <div
                        class="text-body2 text-weight-medium q-mt-xs"
                        :class="{ 'text-grey-5': motivoPlastificacao }"
                      >
                        Plastificação
                      </div>
                      <div v-if="motivoPlastificacao" class="text-caption text-grey-6">
                        {{ motivoPlastificacao }}
                      </div>
                      <template v-else>
                        <div class="text-caption text-grey-7">Cada folha plastificada</div>
                        <div
                          v-for="l in custoPlastificacao"
                          :key="l"
                          class="text-caption text-grey-7"
                        >
                          {{ l }}
                        </div>
                      </template>
                    </q-card>
                  </div>
                </div>
                <div
                  v-if="tentouComo && atual.opcoes.plastificacao === null"
                  class="text-caption text-red-6 q-mt-sm"
                >
                  Escolha se vai plastificar
                </div>
                <div v-else class="text-caption text-grey-7 q-mt-sm">
                  Acima de {{ setor.plastificacaob }} folhas plastificadas no pedido, a folha sai
                  mais barata.
                </div>
              </div>
            </template>

            <!-- a conta deste arquivo, item por item, e o total: é do servidor, com a faixa do pedido -->
            <q-card flat bordered>
              <q-list
                v-if="completas(atual.opcoes) && !calculando && contaDe(atual)?.itens?.length"
              >
                <q-item v-for="(item, i) in contaDe(atual).itens" :key="i">
                  <q-item-section>
                    <q-item-label>{{ nomeDoItem(item) }}</q-item-label>
                    <q-item-label caption>
                      {{ quantidadeDoItem(item) }} × {{ formataReal(item.preco) }}
                    </q-item-label>
                  </q-item-section>
                  <q-item-section side class="text-grey-9">
                    {{ formataReal(item.total) }}
                  </q-item-section>
                </q-item>
                <q-separator />
              </q-list>
              <q-item>
                <q-item-section>
                  <q-item-label class="text-weight-bold">Total deste arquivo</q-item-label>
                  <q-item-label v-if="!completas(atual.opcoes)" caption>
                    Escolha as opções para ver o total
                  </q-item-label>
                  <q-item-label v-else-if="!atual.token && !atual.erro" caption>
                    Calcula quando o arquivo terminar de subir
                  </q-item-label>
                  <q-item-label v-if="atual.erro" caption class="text-red-6">
                    {{ atual.erro }}
                  </q-item-label>
                  <q-item-label v-else-if="contaDe(atual)?.erro" caption class="text-red-6">
                    {{ contaDe(atual).erro }}
                  </q-item-label>
                </q-item-section>
                <q-item-section side class="text-body1 text-weight-bold text-grey-10">
                  <template v-if="completas(atual.opcoes) && atual.token">
                    <q-spinner v-if="calculando || !contaDe(atual)" color="primary" size="20px" />
                    <template v-else>{{ formataReal(contaDe(atual).valor) }}</template>
                  </template>
                </q-item-section>
              </q-item>
            </q-card>
          </q-form>

          <!-- 7. preferencial: os mesmos dois botões do totem -->
          <template v-else-if="etapa === 'preferencial'">
            <div class="text-h6 q-mb-md">Qual o seu atendimento?</div>
            <div class="row q-col-gutter-md">
              <div class="col-12 col-sm-6">
                <q-card
                  v-ripple
                  flat
                  bordered
                  class="cursor-pointer full-height q-pa-lg text-center"
                  :class="{ 'bg-blue-1': preferencial === true }"
                  @click="escolherPreferencial(true)"
                >
                  <q-icon name="accessible" color="deep-purple" size="64px" />
                  <div class="text-h5 text-weight-bold text-deep-purple q-mt-sm">Preferencial</div>
                  <div class="text-body2 text-grey-8 q-mt-sm">
                    Idosos (60 anos ou mais), gestantes, lactantes, pessoas com criança de colo e
                    pessoas com deficiência
                  </div>
                </q-card>
              </div>
              <div class="col-12 col-sm-6">
                <q-card
                  v-ripple
                  flat
                  bordered
                  class="cursor-pointer full-height q-pa-lg text-center"
                  :class="{ 'bg-blue-1': preferencial === false }"
                  @click="escolherPreferencial(false)"
                >
                  <q-icon name="confirmation_number" color="primary" size="64px" />
                  <div class="text-h5 text-weight-bold text-primary q-mt-sm">Normal</div>
                  <div class="text-body2 text-grey-8 q-mt-sm">Todos os outros atendimentos</div>
                </q-card>
              </div>
            </div>
            <div class="text-caption text-grey-7 q-mt-sm">
              O atendente pode conferir o preferencial no balcão.
            </div>
          </template>

          <!-- 8. os dados -->
          <template v-else-if="etapa === 'dados'">
            <div class="text-h6 q-mb-md">Seus dados</div>
            <q-form id="setor-dados" @submit.prevent="ir('resumo', null)">
              <q-card flat bordered>
                <q-card-section>
                  <div class="row q-col-gutter-md">
                    <div class="col-12">
                      <MgInput
                        v-model="dados.nome"
                        label="Nome"
                        maxlength="100"
                        autocomplete="name"
                        autofocus
                        :rules="[regraNome]"
                      />
                    </div>
                    <div class="col-12">
                      <MgInput
                        v-model="dados.celular"
                        label="Celular"
                        type="tel"
                        mask="(##) #####-####"
                        autocomplete="tel"
                        :rules="[regraCelular]"
                      />
                    </div>
                    <div class="col-12">
                      <MgInput
                        v-model="dados.cnpj"
                        label="CPF ou CNPJ (opcional, para a nota)"
                        inputmode="numeric"
                        maxlength="18"
                        :rules="[regraDocumento]"
                      />
                    </div>
                  </div>
                </q-card-section>
              </q-card>
            </q-form>
          </template>

          <!-- 9. o resumo: o Alterar refaz o arquivo e volta para cá -->
          <template v-else-if="etapa === 'resumo'">
            <div class="text-h6 q-mb-sm">Confira o pedido</div>
            <q-card flat bordered>
              <q-list separator>
                <q-item v-for="(a, i) in arquivos" :key="a.chave">
                  <q-item-section avatar>
                    <q-icon
                      :name="
                        a.erro
                          ? 'error'
                          : ehMontagem(a)
                            ? ICONE_MONTAGEM
                            : a.tipo === 'pdf'
                              ? 'picture_as_pdf'
                              : 'image'
                      "
                      :color="a.erro ? 'red-5' : 'grey-6'"
                    />
                  </q-item-section>
                  <q-item-section>
                    <q-item-label class="ellipsis">
                      <template v-if="ehMontagem(a)">
                        {{ i + 1 }}. Fotos ({{ fotosRevelar.length }}) · {{ a.paginasOriginal }}
                        {{ a.paginasOriginal == 1 ? 'folha' : 'folhas' }}
                      </template>
                      <template v-else>{{ i + 1 }}. {{ a.nome }}</template>
                    </q-item-label>
                    <q-item-label caption>{{ descricao(a.opcoes) }}</q-item-label>
                    <q-item-label
                      v-if="ehMontagem(a) && montagemDesatualizada"
                      caption
                      class="text-red-6"
                    >
                      As fotos mudaram: toque em Alterar e conclua a montagem de novo.
                    </q-item-label>
                    <q-item-label v-if="a.erro" caption class="text-red-6">{{
                      a.erro
                    }}</q-item-label>
                    <q-item-label v-else-if="contaDe(a)?.erro" caption class="text-red-6">
                      {{ contaDe(a).erro }}
                    </q-item-label>
                    <q-linear-progress
                      v-if="!a.token && !a.erro"
                      :value="a.progresso"
                      :indeterminate="a.progresso >= 1"
                      color="primary"
                      rounded
                      class="q-mt-xs"
                    />
                  </q-item-section>
                  <q-item-section side>
                    <div class="text-grey-10">
                      <template v-if="contaDe(a)">{{ formataReal(contaDe(a).valor) }}</template>
                    </div>
                    <div class="row no-wrap">
                      <q-btn
                        v-if="a.erro"
                        flat
                        dense
                        round
                        size="sm"
                        color="grey-7"
                        icon="refresh"
                        @click="enviarArquivo(a)"
                      >
                        <q-tooltip>Tentar de novo</q-tooltip>
                      </q-btn>
                      <q-btn
                        v-else
                        flat
                        dense
                        round
                        size="sm"
                        color="grey-7"
                        icon="tune"
                        @click="alterar(a)"
                      >
                        <q-tooltip>Alterar</q-tooltip>
                      </q-btn>
                      <q-btn
                        flat
                        dense
                        round
                        size="sm"
                        color="grey-7"
                        icon="close"
                        @click="ehMontagem(a) ? tirarMontagem() : tirar(a)"
                      >
                        <q-tooltip>Tirar do pedido</q-tooltip>
                      </q-btn>
                    </div>
                  </q-item-section>
                </q-item>
                <q-item>
                  <q-item-section class="text-weight-bold">Total estimado</q-item-section>
                  <q-item-section side class="text-weight-bold text-grey-10">
                    <q-spinner v-if="calculando || subindo" color="primary" size="20px" />
                    <template v-else-if="orcamento">{{ formataReal(orcamento.valor) }}</template>
                  </q-item-section>
                </q-item>
              </q-list>
            </q-card>
            <div class="row justify-between q-mt-xs">
              <q-btn
                flat
                no-caps
                color="primary"
                icon="add"
                label="Adicionar arquivos"
                @click="adicionarArquivos"
              />
              <q-btn flat no-caps color="grey-7" label="Começar de novo" @click="comecarDeNovo" />
            </div>

            <q-list class="q-mt-sm">
              <q-item class="q-px-none">
                <q-item-section avatar>
                  <q-icon name="person" color="grey-6" />
                </q-item-section>
                <q-item-section>
                  <q-item-label>{{ dados.nome }}</q-item-label>
                  <q-item-label caption>
                    {{ dados.celular }}{{ dados.cnpj ? ` · ${dados.cnpj}` : '' }}
                    {{ preferencial ? '· preferencial' : '' }}
                  </q-item-label>
                </q-item-section>
                <q-item-section side>
                  <q-btn
                    flat
                    dense
                    round
                    size="sm"
                    color="grey-7"
                    icon="edit"
                    @click="ir(etapaDepoisDosArquivos(), null)"
                  >
                    <q-tooltip>Alterar</q-tooltip>
                  </q-btn>
                </q-item-section>
              </q-item>
            </q-list>

            <div v-if="orcamento?.erro" class="text-body2 text-red-6 q-mt-sm">
              {{ orcamento.erro }}
            </div>
            <div v-else-if="orcamento && !calculando" class="text-body2 text-grey-8 q-mt-sm">
              <template v-if="senhaToken">
                O pedido fica na sua senha {{ senhaPapel?.senha }}: a sua vez continua a mesma.
              </template>
              <template v-else>
                {{ FILAS[orcamento.fila] }}
                <template v-if="leituraQr">
                  Como você já está na loja, o pedido entra na fila assim que enviar, com a espera
                  contada desde as {{ leituraQr }}.
                </template>
                <template v-else>
                  Quando chegar na loja, toque em "Já estou na loja" na página do pedido.
                </template>
              </template>
              O atendente confere o valor no balcão.
            </div>
            <div v-if="subindo" class="text-caption text-grey-7 q-mt-sm">
              Aguarde, enviando os arquivos…
            </div>
          </template>

          <!-- os botões no fim da página: o Voltar e a ação da etapa (a montagem tem os dela) -->
          <div
            v-if="etapa !== 'montagem' && (podeVoltar || temAcao)"
            class="row items-center no-wrap q-mt-lg"
          >
            <q-btn
              v-if="podeVoltar"
              flat
              no-caps
              color="grey-7"
              icon="arrow_back"
              label="Voltar"
              @click="voltar"
            />
            <q-btn
              v-if="etapa === 'arquivos' && lista.length && !fotosRevelar.length"
              unelevated
              color="primary"
              size="lg"
              label="Continuar"
              class="col q-ml-sm"
              :disable="!podeContinuar"
              @click="seguir"
            />
            <q-btn
              v-else-if="etapa === 'paginas' && soAlgumas"
              unelevated
              color="primary"
              size="lg"
              label="Continuar"
              type="submit"
              form="setor-paginas"
              class="col q-ml-sm"
              :loading="cortando"
            />
            <q-btn
              v-else-if="etapa === 'coloridas' && !procurando"
              unelevated
              color="primary"
              size="lg"
              label="Continuar"
              class="col q-ml-sm"
              @click="confirmarColoridas"
            />
            <q-btn
              v-else-if="etapa === 'como'"
              unelevated
              color="primary"
              size="lg"
              label="Continuar"
              type="submit"
              form="setor-como"
              class="col q-ml-sm"
              :disable="!tipoEscolhido"
            />
            <q-btn
              v-else-if="etapa === 'dados'"
              unelevated
              color="primary"
              size="lg"
              label="Continuar"
              type="submit"
              form="setor-dados"
              class="col q-ml-sm"
            />
            <q-btn
              v-else-if="etapa === 'resumo'"
              unelevated
              color="primary"
              size="lg"
              label="Enviar pedido"
              class="col"
              :disable="!podeEnviar"
              :loading="sAtendimento.salvando"
              @click="enviar"
            />
          </div>

          <!-- começar de novo, discreto, embaixo da lista -->
          <div v-if="etapa === 'arquivos' && lista.length" class="text-center q-mt-md">
            <q-btn flat no-caps color="grey-7" label="Começar de novo" @click="comecarDeNovo" />
          </div>

          <!-- a prévia do arquivo tocado na lista -->
          <q-dialog v-model="vendoPrevia">
            <q-card flat style="width: 600px; max-width: 100vw">
              <q-item-label header class="text-h6 ellipsis">{{ vendo?.nome }}</q-item-label>
              <q-card-section class="q-pt-none">
                <q-card flat bordered class="q-pa-sm bg-grey-3">
                  <PreviaArquivo
                    v-if="vendo"
                    :arquivo="vendo.arquivo"
                    :altura="Math.round($q.screen.height * 0.55)"
                  />
                </q-card>
              </q-card-section>
              <q-card-actions align="right">
                <q-btn v-close-popup flat label="Fechar" color="grey-8" />
              </q-card-actions>
            </q-card>
          </q-dialog>
        </template>
      </template>

      <div v-else class="row justify-center q-pa-xl">
        <q-spinner color="primary" size="40px" />
      </div>
    </div>
  </q-page>
</template>
