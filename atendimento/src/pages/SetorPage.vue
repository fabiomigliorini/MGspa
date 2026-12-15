<script setup>
import { ref, reactive, computed, onMounted, watch } from 'vue'
import { useRoute, useRouter } from 'vue-router'
import { useQuasar } from 'quasar'
import { formataCodigo, formataReal, formataTimestamp } from '@components/formatters'
import { extrairErro } from '@components/extrairErro'
import MgInput from '@components/MgInput.vue'
import PreviaArquivo from 'components/PreviaArquivo.vue'
import MgMontagemFotos from '@components/montagem/MgMontagemFotos.vue'
import { atendimentoStore } from 'stores/atendimento'
import { distancia, formataDistancia, pegarLocalizacao } from 'src/utils/localizacao'

// O pedido de cópias pelo celular (TASK-324): o link do setor (o QR da tela do totem, o link
// que o setor divulga ou a lista da página inicial) abre este passo a passo. Um arquivo por vez:
// a prévia, depois uma opção por tela (papel, cor, frente e verso, cópias, encadernação e
// plastificação, as duas podem vir juntas), e tocar na opção já passa para a próxima. Do segundo
// arquivo em diante as opções vêm marcadas como as do anterior. No fim, o preferencial, os
// dados e o resumo com o preço. Quem leu o QR do totem já está na loja: o pedido entra na fila
// ao enviar, com a espera contada da leitura. Quem veio pelo "Mandar os arquivos" da página da
// senha do papel (?senha=token) põe o pedido naquela senha: o lugar e a fila continuam os do
// papel, então não tem a pergunta do preferencial.

const $q = useQuasar()
const route = useRoute()
const router = useRouter()
const sAtendimento = atendimentoStore()

const codsetor = computed(() => parseInt(route.params.codsetor))
const setor = computed(() => sAtendimento.setor)
const naoEncontrada = ref(false)
const erroSetor = ref(false)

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
  // quem tem o papel da senha está na loja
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

// ---- as etapas ----
// arquivo → papel → cor → lados → copias → encadernacao → plastificacao → pronto → (outro
// arquivo ou)
// preferencial → dados → resumo
const etapa = ref('arquivo')
const historico = ref([]) // [{ etapa, atual }]
const ir = (proxima) => {
  historico.value.push({ etapa: etapa.value, atual: atual.value })
  etapa.value = proxima
  window.scrollTo({ top: 0 })
}
const voltar = () => {
  const anterior = historico.value.pop()
  if (!anterior) return
  // o arquivo escolhido e não confirmado fica para trás
  if (atual.value && atual.value !== anterior.atual && !arquivos.value.includes(atual.value)) {
    atual.value.controle?.abort()
  }
  etapa.value = anterior.etapa
  atual.value = anterior.atual
  window.scrollTo({ top: 0 })
}

// o rodapé fixo, que não some no scroll: o Voltar e a ação principal da etapa (as etapas de
// quadro avançam no toque e levam só o Voltar)
const podeVoltar = computed(() => historico.value.length > 0 && etapa.value !== 'resumo')
const temAcao = computed(
  () =>
    (etapa.value === 'arquivo' && !!atual.value) ||
    ['copias', 'pronto', 'dados', 'resumo'].includes(etapa.value),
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
// { chave, nome, tamanho, tipo, arquivo, token, paginas, paginasPrevia, progresso, erro,
//   controle, opcoes: { papel, cor, frenteverso, copias, encadernacao, plastificacao } }
const arquivos = ref([]) // os confirmados, na ordem do pedido
const atual = ref(null) // o arquivo da vez
const inputArquivo = ref(null)
const ultimo = computed(() => arquivos.value[arquivos.value.length - 1] || null)
const subindo = computed(() => arquivos.value.some((a) => !a.token && !a.erro))
const comErro = computed(() => arquivos.value.filter((a) => a.erro))

const opcoesVazias = () => ({
  papel: null,
  cor: null,
  frenteverso: null,
  copias: null,
  encadernacao: null,
  plastificacao: null,
})
const paginasDe = (a) => a?.paginas ?? a?.paginasPrevia ?? null

// um envio de cada vez: o 4G não aguenta vários e o dedup do axios juntaria os POSTs
let filaEnvio = Promise.resolve()
const enviarArquivo = (item) => {
  const controle = new AbortController()
  item.controle = controle
  item.token = null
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
        Object.assign(item, { token: ret.token, paginas: ret.paginas, tipo: ret.tipo })
      }
    } catch (e) {
      if (!controle.signal.aborted) {
        item.erro = extrairErro(e, 'O arquivo não subiu. Tente de novo.')
      }
    }
  })
}

const escolherArquivo = () => inputArquivo.value?.click()

const aoEscolher = (evento) => {
  const f = evento.target.files?.[0]
  evento.target.value = ''
  if (!f) return
  // só PDF: a foto vai pela montagem, que acerta o tamanho e o papel
  if (f.type !== 'application/pdf') {
    $q.notify({
      color: 'red-5',
      message: 'Escolha um PDF. Para imprimir fotos, use Montar folha de fotos.',
    })
    return
  }
  const dados = {
    nome: f.name,
    tamanho: f.size,
    tipo: f.type === 'application/pdf' ? 'pdf' : 'imagem',
    arquivo: f,
    paginas: null,
    paginasPrevia: null,
    // trocar a montagem de fotos por um arquivo: deixa de ser montagem
    montagem: null,
  }
  if (atual.value) {
    // trocar: o mesmo lugar no pedido, com as opções que já tinha
    atual.value.controle?.abort()
    Object.assign(atual.value, dados)
  } else {
    // as opções do anterior já vêm marcadas
    atual.value = reactive({
      chave: `${f.name}-${f.size}-${Math.random()}`,
      ...dados,
      token: null,
      progresso: 0,
      erro: null,
      controle: null,
      opcoes: ultimo.value ? { ...ultimo.value.opcoes } : opcoesVazias(),
    })
  }
  enviarArquivo(atual.value)
}

const aoContarPaginas = (n) => {
  if (atual.value) atual.value.paginasPrevia = n
}

// ---- a montagem de fotos: várias fotos numa folha A4 ou A3, que vira um PDF do pedido ----
// O componente fica montado (escondido) enquanto o cliente escolhe as opções do PDF: o Voltar
// volta para as folhas como estavam. Cada montagem nova é um componente novo (a chave).
const montagem = ref(0)
// o ícone do quadro: uma folha com duas fotos (não existe pronto); as fotos são vazadas
const ICONE_MONTAGEM =
  'M5.5,1.5H18.5A1.5,1.5 0 0 1 20,3V21A1.5,1.5 0 0 1 18.5,22.5H5.5A1.5,1.5 0 0 1 4,21V3A1.5,1.5 0 0 1 5.5,1.5ZM5.7,3.2V20.8H18.3V3.2ZM7.2,5H16.8V11.4H7.2ZM8.16,10.5L10.66,7.43L12.58,9.48L13.92,8.33L15.84,10.5ZM13.47,6.92a0.83,0.83 0 1 0 1.66,0a0.83,0.83 0 1 0 -1.66,0ZM7.2,12.6H16.8V19H7.2ZM8.16,18.1L10.66,15.03L12.58,17.08L13.92,15.93L15.84,18.1ZM13.47,14.52a0.83,0.83 0 1 0 1.66,0a0.83,0.83 0 1 0 -1.66,0Z@@fill-rule:evenodd|0 0 24 24'
const abrirMontagem = () => {
  montagem.value++
  ir('montagem')
}
const aoMontar = ({ arquivo, tamanho, folhas }) => {
  // o papel do anterior só vem marcado se for do tamanho da montagem e levar foto
  const anterior = ultimo.value ? { ...ultimo.value.opcoes } : opcoesVazias()
  const p = papelDe(anterior.papel)
  if (!p || p.tamanho !== tamanho || !p.foto) anterior.papel = null
  atual.value = reactive({
    chave: `${arquivo.name}-${arquivo.size}-${Math.random()}`,
    nome: arquivo.name,
    tamanho: arquivo.size,
    tipo: 'pdf',
    arquivo,
    paginas: null,
    paginasPrevia: folhas,
    montagem: tamanho,
    token: null,
    progresso: 0,
    erro: null,
    controle: null,
    opcoes: { ...anterior, frenteverso: false },
  })
  enviarArquivo(atual.value)
  ir('papel')
}

const adicionarOutro = () => {
  historico.value.push({ etapa: etapa.value, atual: atual.value })
  atual.value = null
  etapa.value = 'arquivo'
  window.scrollTo({ top: 0 })
  // o toque no botão abre a escolha do arquivo direto
  escolherArquivo()
}

// "É este": as opções; o que voltou do resumo para trocar o arquivo volta direto ao resumo dele
const esteArquivo = () => {
  ir(editando.value && arquivos.value.includes(atual.value) ? 'pronto' : 'papel')
}

const confirmar = () => {
  if (!arquivos.value.includes(atual.value)) arquivos.value.push(atual.value)
}

const tirar = (item) => {
  item.controle?.abort()
  arquivos.value = arquivos.value.filter((a) => a !== item)
  // o voltar não passa mais pelo arquivo que saiu
  historico.value = historico.value.filter((h) => h.atual !== item)
  if (!arquivos.value.length) {
    historico.value = []
    atual.value = null
    etapa.value = 'arquivo'
  } else if (atual.value === item) {
    atual.value = arquivos.value[arquivos.value.length - 1]
  }
}

// voltar a um arquivo do resumo: a prévia (para trocar) ou as opções
const editando = ref(false)
const alterar = (item, proxima) => {
  editando.value = true
  historico.value.push({ etapa: etapa.value, atual: atual.value })
  atual.value = item
  etapa.value = proxima
  window.scrollTo({ top: 0 })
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
  if (p.temcor) partes.push(opcoes.cor ? 'colorido' : 'preto e branco')
  if (opcoes.frenteverso) partes.push('frente e verso')
  partes.push(opcoes.copias == 1 ? '1 cópia' : `${opcoes.copias} cópias`)
  // o A3 só encaderna na borda menor
  if (opcoes.encadernacao) {
    partes.push(p.tamanho === 'A3' ? 'encadernação na borda menor' : 'encadernação')
  }
  if (opcoes.plastificacao) partes.push('plastificação')
  return partes.join(' · ')
}

const proximaDepoisDaCor = () => (temLados.value ? 'lados' : 'copias')

// a montagem de fotos só mostra os papéis do tamanho dela, e o que não leva foto fica desabilitado
const papeisDaVez = computed(() => {
  const tamanho = atual.value?.montagem
  if (!tamanho) return setor.value.papeis
  return setor.value.papeis
    .filter((p) => p.tamanho === tamanho)
    .map((p) =>
      p.foto
        ? p
        : { ...p, desabilitado: true, motivo: 'Foto encharca o sulfite e enrosca na copiadora' },
    )
})

// o desenho de cada papel (não existem prontos): a folha comum com texto, o cartão com a
// espessura aparecendo e o fotográfico com a foto e o brilho; pela chave do papel no catálogo
const ICONES_PAPEL = {
  comum:
    'M5,2H19V22H5Z M6.4,3.4V20.6H17.6V3.4Z M8,6.5H16V7.9H8Z M8,9.7H16V11.1H8Z M8,12.9H16V14.3H8Z M8,16.1H13V17.5H8Z@@fill-rule:evenodd|0 0 24 24',
  cartao:
    'M3.7,4.5H17.7V22H3.7Z M5.1,5.9V20.6H16.3V5.9Z M3.7,3.9L5.7,1.9H19.7L17.7,3.9Z M18.3,4.5L20.3,2.5V20L18.3,22Z@@fill-rule:evenodd|0 0 24 24',
  foto: 'M5,2H19V22H5Z M6.8,19.6L10.2,11.2L12.8,15.6L14.6,13L17.2,19.6Z M14.2,6.8a1.5,1.5 0 1 0 3,0a1.5,1.5 0 1 0 -3,0Z M6.2,8.6L11.6,3.2H13L6.2,10Z@@fill-rule:evenodd|0 0 24 24',
}
const iconeDoPapel = (p) =>
  p.papel.endsWith('-foto')
    ? ICONES_PAPEL.foto
    : p.papel.endsWith('-cartao')
      ? ICONES_PAPEL.cartao
      : ICONES_PAPEL.comum

const escolherPapel = (p) => {
  if (p.desabilitado) return
  const o = atual.value.opcoes
  o.papel = p.papel
  if (!p.temcor) o.cor = false
  if (!p.frenteverso || paginasDe(atual.value) === 1) o.frenteverso = false
  if (!p.encadernacaofolhas && o.encadernacao) o.encadernacao = null
  if (!p.plastificacao && o.plastificacao) o.plastificacao = null
  ir(p.temcor ? 'cor' : proximaDepoisDaCor())
}

const escolherCor = (cor) => {
  atual.value.opcoes.cor = cor
  ir(proximaDepoisDaCor())
}

const escolherLados = (frenteverso) => {
  atual.value.opcoes.frenteverso = frenteverso
  ir('copias')
}

const MAXIMO_COPIAS = 100
const quantidade = ref(1)
const regraCopias = (v) =>
  (v >= 1 && v <= MAXIMO_COPIAS && Number.isInteger(+v)) || `De 1 a ${MAXIMO_COPIAS} cópias`
// começa na quantidade que o arquivo já tem (a do anterior, no arquivo novo)
watch(etapa, (e) => {
  if (e === 'copias') quantidade.value = atual.value?.opcoes.copias || 1
})
const somarCopias = (n) => {
  const agora = parseInt(quantidade.value) || 0
  quantidade.value = Math.min(MAXIMO_COPIAS, Math.max(1, agora + n))
}
const confirmarQuantidade = () => {
  if (regraCopias(quantidade.value) !== true) return
  atual.value.opcoes.copias = parseInt(quantidade.value)
  ir('encadernacao')
}
// a prévia em cima das cópias, grande o bastante para conferir sem empurrar o campo para longe
const alturaPrevia = computed(() =>
  Math.round(Math.max(180, Math.min(360, $q.screen.height * 0.32))),
)

// a encadernação e a plastificação, cada uma na sua etapa (as duas podem vir juntas). O que não
// cabe fica desabilitado, com o motivo; o que cabe mostra o preço da unidade e quanto soma neste
// arquivo com as cópias (a plastificação na faixa mais cara: no pedido grande sai por menos)
const motivoEncadernacao = computed(() => {
  const max = papel.value?.encadernacaofolhas
  const f = atual.value ? folhas(atual.value) : null
  if (!max) return `Não existe no papel ${papel.value?.descricao}`
  if (f && f > max)
    return `No ${papel.value.tamanho}, até ${max} folhas por cópia; este arquivo tem ${f}`
  return null
})
// o A3 só encaderna na borda menor
const detalheEncadernacao = computed(() => {
  const borda = papel.value?.tamanho === 'A3' ? ' na borda menor' : ''
  return `Espiral com capa${borda}, até ${papel.value?.encadernacaofolhas} folhas por cópia`
})
const custoEncadernacao = computed(() => {
  const kits = papel.value?.encadernacao || []
  const f = atual.value ? folhas(atual.value) : null
  // sem as páginas contadas ainda, o kit menor
  if (!f) return kits[0]?.preco ? `a partir de ${formataReal(kits[0].preco)} a cópia` : null
  const kit = kits.find((k) => f <= k.folhas)
  if (!kit?.preco) return null
  const copias = atual.value.opcoes.copias || 1
  return `${formataReal(kit.preco)} a cópia · + ${formataReal(kit.preco * copias)} neste arquivo`
})
const escolherEncadernacao = (sim) => {
  if (sim && motivoEncadernacao.value) return
  atual.value.opcoes.encadernacao = sim
  ir('plastificacao')
}

const motivoPlastificacao = computed(() =>
  papel.value?.plastificacao ? null : `Não existe no papel ${papel.value?.descricao}`,
)
const custoPlastificacao = computed(() => {
  const preco = papel.value?.plastificacao
  if (!preco) return null
  const n = (folhas(atual.value) || 0) * (atual.value.opcoes.copias || 1)
  if (!n) return `${formataReal(preco)} a folha`
  return `${formataReal(preco)} a folha · + ${formataReal(preco * n)} neste arquivo`
})
const escolherPlastificacao = (sim) => {
  if (sim && motivoPlastificacao.value) return
  atual.value.opcoes.plastificacao = sim
  confirmar()
  ir('pronto')
}

// o atalho do segundo arquivo em diante: as opções do anterior, direto para o resumo do arquivo
const mesmasOpcoes = () => {
  const o = atual.value.opcoes
  Object.assign(o, ultimo.value.opcoes)
  if (!papel.value?.frenteverso || paginasDe(atual.value) === 1) o.frenteverso = false
  confirmar()
  ir('pronto')
}
const podeRepetir = computed(
  () => !!ultimo.value && !!atual.value && !arquivos.value.includes(atual.value),
)

// quem já chegou ao resumo e voltou para pôr outro arquivo volta direto para ele
const viuResumo = ref(false)
watch(etapa, (e) => {
  if (e === 'resumo') viuResumo.value = true
})
// a senha do papel já diz se é preferencial: dos arquivos vai direto aos dados
const etapaDepoisDosArquivos = () => (senhaToken ? 'dados' : 'preferencial')
const terminei = () => {
  editando.value = false
  ir(viuResumo.value ? 'resumo' : etapaDepoisDosArquivos())
}
const voltarAoResumo = () => {
  editando.value = false
  ir('resumo')
}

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
const contaDe = (a) => {
  const i = payload.value.findIndex((p) => p.token === a.token)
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
const podeEnviar = computed(
  () =>
    arquivos.value.length > 0 &&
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
    router.push(`/pedido/${token}`)
  } catch (e) {
    avisarErro(e, 'Não consegui enviar o pedido. Tente de novo.')
  }
}

onMounted(async () => {
  const codigo = route.query.presenca
  try {
    await sAtendimento.carregarSetor(codsetor.value, typeof codigo === 'string' ? codigo : null)
  } catch (e) {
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
  conferirSetor()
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

      <template v-else-if="setor">
        <input
          ref="inputArquivo"
          type="file"
          accept="application/pdf"
          class="hidden"
          @change="aoEscolher"
        />

        <!-- o setor -->
        <div class="text-center q-mb-md">
          <div class="text-h6">{{ setor.setor }}</div>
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
        </q-card>

        <template v-else>
          <!-- o arquivo da vez, em cima de cada opção -->
          <q-item
            v-if="
              atual &&
              ['papel', 'cor', 'lados', 'copias', 'encadernacao', 'plastificacao'].includes(etapa)
            "
            class="q-px-none q-mb-sm"
          >
            <q-item-section avatar>
              <q-icon
                :name="atual.tipo === 'pdf' ? 'picture_as_pdf' : 'image'"
                color="grey-6"
                size="md"
              />
            </q-item-section>
            <q-item-section>
              <q-item-label class="ellipsis">{{ atual.nome }}</q-item-label>
              <q-item-label caption>
                Arquivo
                {{ arquivos.includes(atual) ? arquivos.indexOf(atual) + 1 : arquivos.length + 1 }}
                <template v-if="paginasDe(atual)">
                  · {{ paginasDe(atual) }} {{ paginasDe(atual) == 1 ? 'página' : 'páginas' }}
                </template>
              </q-item-label>
            </q-item-section>
          </q-item>

          <!-- a montagem de fotos: fica montada enquanto o PDF dela escolhe as opções -->
          <MgMontagemFotos
            v-if="montagem"
            v-show="etapa === 'montagem'"
            :key="montagem"
            :tamanho-maximo="setor.tamanhomaximo"
            @pronto="aoMontar"
            @cancelar="voltar"
          />

          <!-- 1. o arquivo: escolher e conferir na prévia -->
          <template v-if="etapa === 'arquivo'">
            <template v-if="!atual">
              <q-card v-if="meusPedidos.length && !arquivos.length" flat bordered class="q-mb-md">
                <q-item-label header>Seus pedidos em {{ setor.setor }}</q-item-label>
                <q-list separator>
                  <q-item v-for="p in meusPedidos" :key="p.token" :to="`/pedido/${p.token}`">
                    <q-item-section avatar>
                      <q-avatar icon="description" color="primary" text-color="white" />
                    </q-item-section>
                    <q-item-section>
                      <q-item-label
                        >Pedido {{ formataCodigo(p.codatendimentopedido) }}</q-item-label
                      >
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

              <div class="text-h6 q-mb-md">
                {{ arquivos.length ? 'Qual o próximo arquivo?' : 'Qual arquivo vai imprimir?' }}
              </div>
              <!-- um quadro por caminho, como o preferencial -->
              <div class="row q-col-gutter-md">
                <div class="col-12 col-sm-6">
                  <q-card
                    v-ripple
                    flat
                    bordered
                    class="cursor-pointer full-height q-pa-lg text-center"
                    @click="escolherArquivo"
                  >
                    <q-icon name="picture_as_pdf" color="primary" size="64px" />
                    <div class="text-h5 text-weight-bold text-primary q-mt-sm">Escolher PDF</div>
                    <div class="text-body2 text-grey-8 q-mt-sm">
                      Word, PowerPoint ou Excel: salve como PDF antes (no computador: Arquivo ›
                      Salvar como › PDF; no celular: Compartilhar › Imprimir › salvar em PDF).
                    </div>
                  </q-card>
                </div>
                <div class="col-12 col-sm-6">
                  <q-card
                    v-ripple
                    flat
                    bordered
                    class="cursor-pointer full-height q-pa-lg text-center"
                    @click="abrirMontagem"
                  >
                    <q-icon :name="ICONE_MONTAGEM" color="primary" size="64px" />
                    <div class="text-h5 text-weight-bold text-primary q-mt-sm">
                      Montar folha de fotos
                    </div>
                    <div class="text-body2 text-grey-8 q-mt-sm">
                      Várias fotos na mesma folha A4 ou A3, no tamanho que você escolher
                    </div>
                  </q-card>
                </div>
              </div>
            </template>

            <template v-else>
              <div class="text-h6 q-mb-sm">É este o arquivo?</div>
              <q-card flat bordered class="q-pa-md bg-grey-3">
                <PreviaArquivo
                  :arquivo="atual.arquivo"
                  :altura="Math.round($q.screen.height * 0.5)"
                  @paginas="aoContarPaginas"
                />
              </q-card>
              <div class="q-mt-sm">
                <div class="text-body2 ellipsis">{{ atual.nome }}</div>
                <div v-if="atual.erro" class="text-body2 text-red-6">{{ atual.erro }}</div>
                <div v-else-if="atual.token" class="text-caption text-grey-7">
                  <q-icon name="cloud_done" color="positive" />
                  Enviado · {{ atual.paginas }} {{ atual.paginas == 1 ? 'página' : 'páginas' }}
                </div>
                <div v-else class="text-caption text-grey-7">
                  Enviando enquanto você escolhe as opções…
                  <q-linear-progress
                    :value="atual.progresso"
                    :indeterminate="atual.progresso >= 1"
                    color="primary"
                    rounded
                    class="q-mt-xs"
                  />
                </div>
              </div>

              <q-btn
                outline
                color="primary"
                size="lg"
                label="Trocar"
                class="full-width q-mt-md"
                @click="escolherArquivo"
              />

              <q-btn
                v-if="podeRepetir && !atual.erro"
                outline
                no-caps
                color="primary"
                class="full-width q-mt-md q-py-sm"
                @click="mesmasOpcoes"
              >
                <div>
                  <div>Mesmas opções do anterior</div>
                  <div class="text-caption text-grey-7">{{ descricao(ultimo.opcoes) }}</div>
                </div>
              </q-btn>
            </template>
          </template>

          <!-- 2. o papel -->
          <template v-else-if="etapa === 'papel'">
            <div class="text-h6 q-mb-sm">Qual papel?</div>
            <!-- um quadro por papel, com o desenho dele -->
            <div class="row q-col-gutter-md">
              <div v-for="p in papeisDaVez" :key="p.papel" class="col-6 col-sm-4">
                <q-card
                  v-ripple="!p.desabilitado"
                  flat
                  bordered
                  class="full-height q-pa-md text-center"
                  :class="{
                    'cursor-pointer': !p.desabilitado,
                    'disabled no-pointer-events': p.desabilitado,
                    'bg-blue-1': atual.opcoes.papel === p.papel,
                  }"
                  @click="escolherPapel(p)"
                >
                  <q-icon :name="iconeDoPapel(p)" color="primary" size="64px" />
                  <div class="text-h6 text-weight-bold text-primary q-mt-sm">
                    {{ p.descricao }}
                  </div>
                  <div class="text-body2 text-grey-8 q-mt-xs">
                    <template v-if="p.motivo">{{ p.motivo }}</template>
                    <template v-else-if="p.temcor">
                      {{ formataReal(p.preco.pb) }} preto e branco ·
                      {{ formataReal(p.preco.cor) }} colorido
                    </template>
                    <template v-else>{{ formataReal(p.preco.unico) }} a página</template>
                  </div>
                </q-card>
              </div>
            </div>
            <div class="text-caption text-grey-7 q-mt-sm">
              A partir de {{ setor.faixas.B }} páginas do mesmo papel no pedido, a página sai mais
              barata.
            </div>
          </template>

          <!-- 3. a cor -->
          <template v-else-if="etapa === 'cor'">
            <div class="text-h6 q-mb-sm">Preto e branco ou colorido?</div>
            <q-list bordered separator class="rounded-borders bg-white">
              <q-item
                v-for="c in [
                  { cor: false, descricao: 'Preto e branco', preco: papel.preco.pb },
                  { cor: true, descricao: 'Colorido', preco: papel.preco.cor },
                ]"
                :key="String(c.cor)"
                v-ripple
                clickable
                :active="atual.opcoes.cor === c.cor"
                active-class="bg-blue-1 text-primary"
                class="q-py-md"
                @click="escolherCor(c.cor)"
              >
                <q-item-section avatar>
                  <q-icon
                    :name="c.cor ? 'palette' : 'contrast'"
                    :color="c.cor ? 'orange-8' : 'grey-8'"
                  />
                </q-item-section>
                <q-item-section>
                  <q-item-label class="text-body1">{{ c.descricao }}</q-item-label>
                  <q-item-label caption>{{ formataReal(c.preco) }} a página</q-item-label>
                </q-item-section>
                <q-item-section side>
                  <q-icon
                    :name="atual.opcoes.cor === c.cor ? 'check_circle' : 'chevron_right'"
                    :color="atual.opcoes.cor === c.cor ? 'primary' : 'grey-5'"
                  />
                </q-item-section>
              </q-item>
            </q-list>
          </template>

          <!-- 4. frente e verso -->
          <template v-else-if="etapa === 'lados'">
            <div class="text-h6 q-mb-sm">Só frente ou frente e verso?</div>
            <q-list bordered separator class="rounded-borders bg-white">
              <q-item
                v-for="l in [
                  { frenteverso: false, descricao: 'Só frente', icone: 'note' },
                  { frenteverso: true, descricao: 'Frente e verso', icone: 'flip' },
                ]"
                :key="String(l.frenteverso)"
                v-ripple
                clickable
                :active="atual.opcoes.frenteverso === l.frenteverso"
                active-class="bg-blue-1 text-primary"
                class="q-py-md"
                @click="escolherLados(l.frenteverso)"
              >
                <q-item-section avatar>
                  <q-icon :name="l.icone" color="grey-7" />
                </q-item-section>
                <q-item-section>
                  <q-item-label class="text-body1">{{ l.descricao }}</q-item-label>
                  <q-item-label v-if="paginasDe(atual)" caption>
                    {{ l.frenteverso ? Math.ceil(paginasDe(atual) / 2) : paginasDe(atual) }}
                    {{
                      (l.frenteverso ? Math.ceil(paginasDe(atual) / 2) : paginasDe(atual)) == 1
                        ? 'folha'
                        : 'folhas'
                    }}
                    por cópia
                  </q-item-label>
                </q-item-section>
                <q-item-section side>
                  <q-icon
                    :name="
                      atual.opcoes.frenteverso === l.frenteverso ? 'check_circle' : 'chevron_right'
                    "
                    :color="atual.opcoes.frenteverso === l.frenteverso ? 'primary' : 'grey-5'"
                  />
                </q-item-section>
              </q-item>
            </q-list>
          </template>

          <!-- 5. as cópias: o arquivo em cima, para conferir o que vai sair -->
          <template v-else-if="etapa === 'copias'">
            <q-card flat bordered class="q-pa-sm bg-grey-3 q-mb-md">
              <PreviaArquivo :arquivo="atual.arquivo" :altura="alturaPrevia" />
            </q-card>
            <q-form id="setor-copias" @submit.prevent="confirmarQuantidade">
              <div class="text-h6 q-mb-sm">Quantas cópias?</div>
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
                </q-card-section>
              </q-card>
            </q-form>
          </template>

          <!-- 6. a encadernação: um quadro por opção, como o preferencial -->
          <template v-else-if="etapa === 'encadernacao'">
            <div class="text-h6 q-mb-md">Encadernar?</div>
            <div class="row q-col-gutter-md">
              <div class="col-12 col-sm-6">
                <q-card
                  v-ripple
                  flat
                  bordered
                  class="cursor-pointer full-height q-pa-lg text-center"
                  :class="{ 'bg-blue-1': atual.opcoes.encadernacao === false }"
                  @click="escolherEncadernacao(false)"
                >
                  <q-icon name="description" color="primary" size="64px" />
                  <div class="text-h5 text-weight-bold text-primary q-mt-sm">Sem encadernação</div>
                </q-card>
              </div>
              <div class="col-12 col-sm-6">
                <q-card
                  v-ripple="!motivoEncadernacao"
                  flat
                  bordered
                  class="full-height q-pa-lg text-center"
                  :class="{
                    'cursor-pointer': !motivoEncadernacao,
                    'disabled no-pointer-events': motivoEncadernacao,
                    'bg-blue-1': atual.opcoes.encadernacao === true,
                  }"
                  @click="escolherEncadernacao(true)"
                >
                  <q-icon name="menu_book" color="primary" size="64px" />
                  <div class="text-h5 text-weight-bold text-primary q-mt-sm">Encadernação</div>
                  <div class="text-body2 text-grey-8 q-mt-sm">
                    {{ motivoEncadernacao || detalheEncadernacao }}
                  </div>
                  <div
                    v-if="!motivoEncadernacao && custoEncadernacao"
                    class="text-body1 text-weight-medium text-grey-10 q-mt-sm"
                  >
                    {{ custoEncadernacao }}
                  </div>
                </q-card>
              </div>
            </div>
          </template>

          <!-- 7. a plastificação: depois da encadernação, as duas podem vir juntas -->
          <template v-else-if="etapa === 'plastificacao'">
            <div class="text-h6 q-mb-md">Plastificar?</div>
            <div class="row q-col-gutter-md">
              <div class="col-12 col-sm-6">
                <q-card
                  v-ripple
                  flat
                  bordered
                  class="cursor-pointer full-height q-pa-lg text-center"
                  :class="{ 'bg-blue-1': atual.opcoes.plastificacao === false }"
                  @click="escolherPlastificacao(false)"
                >
                  <q-icon name="description" color="primary" size="64px" />
                  <div class="text-h5 text-weight-bold text-primary q-mt-sm">Sem plastificação</div>
                </q-card>
              </div>
              <div class="col-12 col-sm-6">
                <q-card
                  v-ripple="!motivoPlastificacao"
                  flat
                  bordered
                  class="full-height q-pa-lg text-center"
                  :class="{
                    'cursor-pointer': !motivoPlastificacao,
                    'disabled no-pointer-events': motivoPlastificacao,
                    'bg-blue-1': atual.opcoes.plastificacao === true,
                  }"
                  @click="escolherPlastificacao(true)"
                >
                  <q-icon name="layers" color="primary" size="64px" />
                  <div class="text-h5 text-weight-bold text-primary q-mt-sm">Plastificação</div>
                  <div class="text-body2 text-grey-8 q-mt-sm">
                    {{ motivoPlastificacao || 'Cada folha plastificada' }}
                  </div>
                  <div
                    v-if="!motivoPlastificacao && custoPlastificacao"
                    class="text-body1 text-weight-medium text-grey-10 q-mt-sm"
                  >
                    {{ custoPlastificacao }}
                  </div>
                </q-card>
              </div>
            </div>
            <div class="text-caption text-grey-7 q-mt-sm">
              Acima de {{ setor.plastificacaob }} folhas plastificadas no pedido, a folha sai mais
              barata.
            </div>
          </template>

          <!-- 7. o arquivo pronto -->
          <template v-else-if="etapa === 'pronto'">
            <div class="text-h6 q-mb-sm">Arquivo {{ arquivos.indexOf(atual) + 1 }} pronto</div>
            <!-- todos os arquivos do pedido, o da vez em destaque -->
            <q-card flat bordered>
              <q-list separator>
                <q-item
                  v-for="(a, i) in arquivos"
                  :key="a.chave"
                  :active="a === atual"
                  active-class="bg-blue-1"
                  class="q-py-md"
                >
                  <q-item-section avatar>
                    <q-icon
                      :name="a.erro ? 'error' : a.tipo === 'pdf' ? 'picture_as_pdf' : 'image'"
                      :color="a.erro ? 'red-5' : a === atual ? 'primary' : 'grey-6'"
                      size="md"
                    />
                  </q-item-section>
                  <q-item-section>
                    <q-item-label class="ellipsis text-grey-10"
                      >{{ i + 1 }}. {{ a.nome }}</q-item-label
                    >
                    <q-item-label caption>{{ descricao(a.opcoes) }}</q-item-label>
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
                  <q-item-section side class="text-body1 text-grey-10">
                    <q-spinner v-if="!contaDe(a) && !a.erro" color="primary" size="20px" />
                    <template v-else-if="contaDe(a)">{{ formataReal(contaDe(a).valor) }}</template>
                  </q-item-section>
                  <q-item-section side>
                    <q-btn
                      flat
                      dense
                      round
                      size="sm"
                      color="grey-7"
                      icon="close"
                      :aria-label="`Tirar o arquivo ${i + 1} do pedido`"
                      @click="tirar(a)"
                    >
                      <q-tooltip>Tirar do pedido</q-tooltip>
                    </q-btn>
                  </q-item-section>
                </q-item>
                <q-item v-if="arquivos.length > 1">
                  <q-item-section class="text-weight-bold">Total estimado</q-item-section>
                  <q-item-section side class="text-weight-bold text-grey-10">
                    <q-spinner v-if="calculando || subindo" color="primary" size="20px" />
                    <template v-else-if="orcamento">{{ formataReal(orcamento.valor) }}</template>
                  </q-item-section>
                </q-item>
              </q-list>
            </q-card>
            <div class="row justify-end q-mt-xs">
              <q-btn
                flat
                no-caps
                color="primary"
                icon="tune"
                :label="`Alterar opções do arquivo ${arquivos.indexOf(atual) + 1}`"
                @click="ir('papel')"
              />
            </div>

            <q-btn
              v-if="!editando"
              outline
              color="primary"
              size="lg"
              icon="add"
              label="Adicionar outro arquivo"
              class="full-width q-mt-md"
              @click="adicionarOutro"
            />
          </template>

          <!-- 8. preferencial: os mesmos dois botões do totem -->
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

          <!-- 9. os dados -->
          <template v-else-if="etapa === 'dados'">
            <div class="text-h6 q-mb-md">Seus dados</div>
            <q-form id="setor-dados" @submit.prevent="ir('resumo')">
              <q-card flat bordered class="q-mb-md">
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

          <!-- 10. o resumo -->
          <template v-else-if="etapa === 'resumo'">
            <div class="text-h6 q-mb-sm">Confira o pedido</div>
            <q-card flat bordered>
              <q-list separator>
                <q-item v-for="(a, i) in arquivos" :key="a.chave">
                  <q-item-section avatar>
                    <q-icon
                      :name="a.erro ? 'error' : a.tipo === 'pdf' ? 'picture_as_pdf' : 'image'"
                      :color="a.erro ? 'red-5' : 'grey-6'"
                    />
                  </q-item-section>
                  <q-item-section>
                    <q-item-label class="ellipsis">{{ i + 1 }}. {{ a.nome }}</q-item-label>
                    <q-item-label caption>{{ descricao(a.opcoes) }}</q-item-label>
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
                        flat
                        dense
                        round
                        size="sm"
                        color="grey-7"
                        :icon="a.erro ? 'swap_horiz' : 'tune'"
                        @click="alterar(a, a.erro ? 'arquivo' : 'papel')"
                      >
                        <q-tooltip>{{
                          a.erro ? 'Trocar o arquivo' : 'Alterar as opções'
                        }}</q-tooltip>
                      </q-btn>
                      <q-btn
                        flat
                        dense
                        round
                        size="sm"
                        color="grey-7"
                        icon="close"
                        @click="tirar(a)"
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
            <q-btn
              flat
              no-caps
              color="primary"
              icon="add"
              label="Adicionar outro arquivo"
              class="q-mt-xs"
              @click="adicionarOutro"
            />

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
                    @click="ir(etapaDepoisDosArquivos())"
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

          <!-- o rodapé fixo (a montagem tem o dela) -->
          <template v-if="etapa !== 'montagem' && (podeVoltar || temAcao)">
            <div class="q-py-xl" />
            <q-page-sticky position="bottom" expand>
              <div class="full-width bg-white shadow-up-2">
                <div
                  class="row items-center no-wrap q-pa-sm"
                  style="max-width: 600px; margin: auto"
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
                    v-if="etapa === 'arquivo' && atual"
                    unelevated
                    color="primary"
                    size="lg"
                    label="É este"
                    class="col q-ml-sm"
                    :disable="!!atual.erro"
                    @click="esteArquivo"
                  />
                  <q-btn
                    v-else-if="etapa === 'copias'"
                    unelevated
                    color="primary"
                    size="lg"
                    label="Continuar"
                    type="submit"
                    form="setor-copias"
                    class="col q-ml-sm"
                  />
                  <q-btn
                    v-else-if="etapa === 'pronto' && editando"
                    unelevated
                    color="primary"
                    size="lg"
                    label="Voltar ao resumo"
                    class="col q-ml-sm"
                    @click="voltarAoResumo"
                  />
                  <q-btn
                    v-else-if="etapa === 'pronto'"
                    unelevated
                    color="primary"
                    size="lg"
                    label="Terminei"
                    class="col q-ml-sm"
                    @click="terminei"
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
              </div>
            </q-page-sticky>
          </template>
        </template>
      </template>

      <div v-else class="row justify-center q-pa-xl">
        <q-spinner color="primary" size="40px" />
      </div>
    </div>
  </q-page>
</template>
