<script setup>
import { ref, reactive, computed, onMounted, onBeforeUnmount, watch, markRaw } from 'vue'
import { useRoute, useRouter } from 'vue-router'
import { useQuasar } from 'quasar'
import { formataCodigo, formataReal, formataTimestamp, linkMaps } from '@components/formatters'
import { extrairErro } from '@components/extrairErro'
import MgInput from '@components/MgInput.vue'
import AvisoPrazo from 'components/AvisoPrazo.vue'
import CardArquivo from 'components/CardArquivo.vue'
import MarcarPaginas from 'components/MarcarPaginas.vue'
import PreviaArquivo from 'components/PreviaArquivo.vue'
import MgMontagemFotos from '@components/montagem/MgMontagemFotos.vue'
import { lerMiniatura, reduzirFoto } from '@components/montagem/imagens'
import { VERSAO_ESTADO } from '@components/montagem/encaixe'
import { atendimentoStore } from 'stores/atendimento'
import { distancia, formataDistancia, pegarLocalizacao } from 'src/utils/localizacao'
import { abrirPdf, cortarPdf, escreverPaginas, lerPaginas } from 'src/utils/paginas'
import { acharColoridas } from 'src/utils/coloridas'
import { brancoMinimo, medirBranco } from 'src/utils/tinta'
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
// marcadas como as do anterior. As fotos para imprimir vêm depois: cada Fotos escolhido é uma
// montagem, com o tamanho da folha e as folhas, que vira um PDF. No fim, o resumo com os dados, se
// está na loja e se é preferencial: o Alterar refaz um arquivo e volta para o resumo, e o Enviar
// já envia. O pedido em andamento fica no celular (o rascunho, por 24 horas): recarregar a página
// continua de onde parou. Quem está na loja (diz no resumo, ou leu o QR do totem) entra na fila ao
// enviar; com o QR, a espera conta da leitura. Quem veio pelo "Adiantar meu pedido" da página da
// senha do papel (?senha=token) põe o pedido naquela senha, com a espera do papel: a fila é a do
// papel, então não tem a pergunta do preferencial, e a normal passa para a rápida quando o pedido
// cabe nela.
//
// O balcão (TASK-330) abre o mesmo passo a passo pelo PDV, numa aba nova (/balcao/{senha}), com o
// pedido da senha como está: a montagem volta como o cliente deixou e o Só algumas com as páginas
// marcadas. Sem os dados do cliente, a loja e o preferencial (a fila é a da senha): o nome e as
// observações se mudam no card do cliente, no PDV. O Salvar fecha a aba.

const $q = useQuasar()
const route = useRoute()
const router = useRouter()
const sAtendimento = atendimentoStore()

// ---- o balcão: o atendimento do PDV, com a chave que ele deu (TASK-330) ----
const codsenhaBalcao = route.params.codatendimento ? parseInt(route.params.codatendimento) : null
const balcao = !!codsenhaBalcao
const chaveBalcao = ref(null)
const erroBalcao = ref(null) // o que impede abrir: sem login, sem a chave, a senha não deixa
const senhaBalcao = ref(null) // { codatendimento, senha, fila, descricao, nome }
const versaoBalcao = ref(null) // os arquivos do pedido quando abriu: o servidor recusa se mudaram
const salvoBalcao = ref(false)
const abrindoBalcao = ref({ atual: 0, total: 0 })

const codsetor = computed(() =>
  balcao ? (sAtendimento.setor?.codsetor ?? null) : parseInt(route.params.codsetor),
)
const setor = computed(() => sAtendimento.setor)
// o rascunho e os arquivos guardados no aparelho: por setor; no balcão, por senha
const chaveRascunho = computed(() => (balcao ? `b${codsenhaBalcao}` : codsetor.value))
const naoEncontrada = ref(false)
const erroSetor = ref(false)
// o rascunho voltando do celular: a lista aparece já com os arquivos
const restaurando = ref(true)

const avisarErro = (e, padrao) => {
  $q.notify({ color: 'red-5', message: extrairErro(e, padrao), timeout: 6000 })
}

// os pedidos que este celular já fez neste setor e ainda não acabaram
const meusPedidos = computed(() =>
  balcao ? [] : sAtendimento.pedidosEmAberto.filter((p) => p.codsetor == codsetor.value),
)

// ---- a senha do papel: o pedido fica nela ----
const senhaToken = typeof route.query.senha === 'string' ? route.query.senha : null
const senhaPapel = ref(null) // { senha, fila, descricao, ... } da página do atendimento

// ---- o setor do link: longe dele, o cliente confirma que vai buscar lá ----
const longe = ref(null) // metros, quando está fora do raio
const setorConfirmado = ref(false)
const conferirSetor = async () => {
  // quem tem o papel da senha está na loja; quem já confirmou (o rascunho lembra) não vê de novo
  if (setorConfirmado.value || balcao) return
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
// o endereço da loja no mapa: o linkMaps escolhe o app (Mapas no iPhone, Google Maps nos outros)
const linkDoMapa = computed(() => {
  const s = setor.value
  return s?.endereco ? linkMaps(s.cidade, s.endereco, s.numero, s.cep) : null
})

// ---- as etapas ----
// arquivos → cada documento: [paginas] → como →
// as fotos para imprimir (o tamanho da folha se escolhe na lista): montagem → como →
// resumo (com os dados, a loja e o preferencial)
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
  const anterior = historico.value.at(-1)
  if (!anterior) return
  // o primeiro passo volta para o começo: os arquivos escolhidos saem
  if (anterior.etapa === 'arquivos' && lista.value.length) {
    desistir()
    return
  }
  historico.value.pop()
  etapa.value = anterior.etapa
  atual.value = anterior.atual
  window.scrollTo({ top: 0 })
}

// os botões no fim da página, que rolam com ela: o Voltar e a ação principal da etapa (a montagem
// tem os dela)
const podeVoltar = computed(() => historico.value.length > 0 && etapa.value !== 'resumo')
const temAcao = computed(() => ['paginas', 'como', 'resumo'].includes(etapa.value))

// ---- leu o QR do totem: o lugar na fila conta da leitura (a prova vale uma hora) ----
const leituraQr = computed(() => {
  // muda de etapa, confere de novo: a prova vence no meio do caminho
  void etapa.value
  if (balcao) return null
  const prova = sAtendimento.presenca(codsetor.value)
  if (!prova) return null
  const lida = new Date((parseInt(prova.split('.')[0]) - 3600) * 1000)
  return `${String(lida.getHours()).padStart(2, '0')}:${String(lida.getMinutes()).padStart(2, '0')}`
})

// ---- os arquivos ----
// a lista, na ordem em que o cliente pôs: { chave, nome, tamanho, tipo ('pdf' é documento,
//   'imagem' vai para a montagem), arquivo (o que sobe), original (o PDF como veio), miniatura,
//   token, enviado, paginas, paginasOriginal, paginasPrevia, selecao, progresso, erro, controle, deteccao, tinta, iniciado, configurado, opcoes: { papel, cor, paginascor,
//   frenteverso, copias, encadernacao, encadernacaoanterior, plastificacao } }; a foto tem também
//   o grupo, a chave da montagem dela
const lista = ref([])
// as montagens das fotos para imprimir: cada "Fotos" escolhido abre uma (o + de dentro da
// montagem põe a foto nela mesma). Montada, ela é um arquivo a mais no pedido, o PDF das folhas,
// com as mesmas opções dos outros. Além dos campos do arquivo: montagem (true), tamanhoFotos (a
// folha, A4 ou A3), estado (a montagem guardada, para abrir como estava) e, de quando ficou pronta,
// as fotos, a folha e as folhas (folhasMontadas)
const montagens = ref([])
const ehMontagem = (a) => !!a?.montagem
// a montagem que o balcão reabre sem as folhas (é de antes, ou perdeu uma foto) e a foto avulsa
// de antes da montagem: só as opções mudam (soOpcoes), e o papel é o de foto (TASK-330)
const deFotos = (a) => ehMontagem(a) || !!a?.soOpcoes

const documentos = computed(() => lista.value.filter((a) => a.tipo === 'pdf'))
const fotosDe = (m) => lista.value.filter((a) => a.tipo === 'imagem' && a.grupo === m?.chave)
// os arquivos do pedido, na ordem: os documentos, e as montagens prontas por último
const arquivos = computed(() => [
  ...documentos.value,
  ...montagens.value.filter((m) => m.arquivo && fotosDe(m).length),
])
// os cards do resumo: os arquivos, e a montagem que ainda falta montar (voltou dela sem concluir)
const noResumo = computed(() => [
  ...documentos.value,
  ...montagens.value.filter((m) => fotosDe(m).length),
])
// as fotos da montagem e o PDF inteiro do Só algumas também sobem: o balcão reabre com eles
const fotosSubindo = computed(() =>
  lista.value.filter((a) => a.tipo === 'imagem' && !a.token && !a.erro),
)
const subindo = computed(
  () =>
    arquivos.value.some((a) => (!a.token && !a.erro) || a.subindoOriginal) ||
    fotosSubindo.value.length > 0,
)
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
    // o PDF inteiro no servidor, quando o Só algumas cortou: o balcão reabre com as páginas
    tokenOriginal: null,
    enviadoOriginal: null,
    controleOriginal: null,
    subindoOriginal: false,
    paginas: null,
    paginasOriginal: null,
    paginasPrevia: null,
    selecao: null,
    progresso: 0,
    erro: null,
    controle: null,
    deteccao: null,
    tinta: null,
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
        if (item.arquivo === item.original) {
          Object.assign(item, {
            paginasOriginal: ret.paginas,
            tokenOriginal: ret.token,
            enviadoOriginal: item.enviado,
          })
        }
      }
    } catch (e) {
      if (!controle.signal.aborted) {
        item.erro = extrairErro(e, 'O arquivo não subiu. Tente de novo.')
      }
    }
  })
}

// cortou antes do PDF inteiro subir: ele sobe à parte, depois do cortado, só para o balcão reabrir
// as páginas (TASK-330). O que passa do limite não sobe: o pedido vai sem ele
const enviarOriginal = (item) => {
  const maximo = setor.value?.tamanhomaximo
  if (item.tokenOriginal || !item.original || (maximo && item.original.size > maximo)) return
  const controle = new AbortController()
  item.controleOriginal?.abort()
  item.controleOriginal = controle
  item.subindoOriginal = true
  filaEnvio = filaEnvio.then(async () => {
    try {
      if (controle.signal.aborted || !lista.value.includes(item)) return
      const ret = await sAtendimento.subirArquivo(
        codsetor.value,
        item.original,
        null,
        controle.signal,
      )
      if (!controle.signal.aborted) {
        Object.assign(item, { tokenOriginal: ret.token, enviadoOriginal: Date.now() })
      }
    } catch {
      // sem ele o pedido vai do mesmo jeito: só não reabre as páginas no balcão
    } finally {
      if (item.controleOriginal === controle) item.subindoOriginal = false
    }
  })
}

// as fotos da montagem sobem enquanto o cliente monta, uma de cada vez, numa fila delas (não
// seguram os PDFs): o balcão reabre a montagem com elas (TASK-330). A grande vai reduzida
let filaFotos = Promise.resolve()
const enviarFoto = (item) => {
  const controle = new AbortController()
  item.controle?.abort()
  Object.assign(item, { controle, token: null, enviado: null, erro: null, progresso: 0 })
  filaFotos = filaFotos.then(async () => {
    if (controle.signal.aborted || !lista.value.includes(item)) return
    try {
      const foto = await reduzirFoto(item.arquivo, setor.value?.tamanhomaximo)
      if (controle.signal.aborted) return
      const ret = await sAtendimento.subirFoto(
        codsetor.value,
        foto,
        (p) => {
          item.progresso = p
        },
        controle.signal,
      )
      if (!controle.signal.aborted) Object.assign(item, { token: ret.token, enviado: Date.now() })
    } catch (e) {
      if (!controle.signal.aborted) item.erro = extrairErro(e, 'A foto não subiu.')
    }
  })
}
const fotosComErro = (m) => fotosDe(m).filter((f) => f.erro)
const fotosEnviadas = (m) => fotosDe(m).filter((f) => f.token).length

// ---- a lista: os botões Fotos e PDFs, vários de uma vez ----
const inputFotos = ref(null)
const inputPdfs = ref(null)
// a montagem que recebe as fotos escolhidas; sem ela, as fotos abrem uma montagem nova
let destinoFotos = null
const escolherFotos = () => {
  destinoFotos = null
  inputFotos.value?.click()
}
// o + de dentro da montagem: as fotos vão para ela
const maisFotos = () => {
  destinoFotos = montagemAberta.value
  inputFotos.value?.click()
}
const escolherPdfs = () => inputPdfs.value?.click()
const TIPOS_FOTO = ['image/jpeg', 'image/png', 'image/webp']

const aoEscolher = (evento) => {
  const escolhidos = [...(evento.target.files || [])]
  evento.target.value = ''
  let recusados = 0
  const novos = []
  let grupo = null
  for (const f of escolhidos) {
    if (f.type === 'application/pdf') novos.push(adicionar(f))
    else if (TIPOS_FOTO.includes(f.type)) {
      grupo ??= destinoFotos?.chave ?? novaMontagem().chave
      novos.push(adicionar(f, grupo))
    } else recusados++
  }
  if (['arquivos', 'resumo'].includes(etapa.value) && novos.length) seguirComNovos(novos)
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

const adicionar = (f, grupo = null) => {
  const pdf = f.type === 'application/pdf'
  const item = novoItem({
    nome: f.name,
    tamanho: f.size,
    tipo: pdf ? 'pdf' : 'imagem',
    grupo,
    arquivo: f,
    original: f,
    paginasOriginal: pdf ? null : 1,
    paginasPrevia: pdf ? null : 1,
  })
  lista.value.push(item)
  guardarArquivo(chaveRascunho.value, item.chave, f)
  preparar(item)
  return item
}

// escolheu os arquivos (no começo ou no "Quero imprimir mais um" do resumo): eles já seguem para
// as etapas deles, sem lista. O PDF espera as páginas contadas, para saber se pergunta quais
const preparando = ref(false)
const seguirComNovos = async (novos) => {
  preparando.value = true
  try {
    await Promise.all(novos.filter((a) => a.tipo === 'pdf').map(contar))
  } finally {
    preparando.value = false
  }
  if (['arquivos', 'resumo'].includes(etapa.value)) seguir()
}

// o que o arquivo precisa ao entrar na lista (e ao voltar do rascunho): as páginas contadas no
// celular, para já saber se pergunta quais, e o envio; a foto, a miniatura (ela sobe na montagem)
const preparar = (item) => {
  if (item.tipo !== 'pdf') {
    miniatura(item)
    if (!item.token) enviarFoto(item)
    return
  }
  // a de antes que o balcão reabriu já está no servidor, e é de fotos: nada a contar nem medir
  if (item.soOpcoes) return
  contar(item)
  if (!ehMontagem(item)) medirTinta(item)
  if (!item.token) enviarArquivo(item)
  if (item.selecao) enviarOriginal(item)
}
const contar = async (item) => {
  if (item.paginasOriginal && item.formato) return
  const { paginas: n, formato } = await abrirPdf(item.original)
  if (formato) item.formato = formato
  if (!n) return
  if (!item.paginasOriginal) item.paginasOriginal = n
  if (!item.paginasPrevia && item.arquivo === item.original) item.paginasPrevia = n
}
// o branco de cada página, para o sulfite (as regras e a conta estão em src/utils/tinta.js). Mede
// o PDF inteiro, como veio, assim que ele entra: corre enquanto o cliente escolhe as páginas, e o
// Como vai sair? olha só as escolhidas. Um arquivo de cada vez; não vai para o rascunho (o F5
// mede de novo). tinta: { arquivo (o original medido), brancos (de 0 a 1, um por página, na
// ordem), total, falhou }
let filaTinta = Promise.resolve()
const medirTinta = (item) => {
  if (item.tinta?.arquivo === item.original) return
  item.tinta = { arquivo: item.original, brancos: [], total: null, falhou: false }
  const tinta = item.tinta
  filaTinta = filaTinta.then(async () => {
    const parou = () => !lista.value.includes(item) || item.tinta !== tinta
    if (parou()) return
    const abriu = await medirBranco(
      item.original,
      (pagina, branco, total) => {
        tinta.total = total
        tinta.brancos.push(branco)
      },
      parou,
    )
    if (!abriu) tinta.falhou = true
  })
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
  item.controleOriginal?.abort()
  historico.value = historico.value.filter((h) => h.atual !== item)
  if (atual.value === item) atual.value = null
  if (item.miniatura) URL.revokeObjectURL(item.miniatura)
  apagarArquivo(chaveRascunho.value, item.chave)
  apagarArquivo(chaveRascunho.value, `${item.chave}:cortado`)
}

const tirar = (item) => {
  consertarJunto(item)
  lista.value = lista.value.filter((a) => a !== item)
  esquecer(item)
  // sem arquivo nenhum, volta para o começo
  if (!lista.value.length && etapa.value !== 'arquivos') {
    historico.value = []
    etapa.value = 'arquivos'
  }
}

// tirar a montagem do resumo é tirar as fotos dela
const tirarMontagem = (m) => {
  const n = fotosDe(m).length
  $q.dialog({
    title: 'Tirar as fotos do pedido?',
    message: `${n == 1 ? 'A foto' : `As ${n} fotos`} para imprimir e as folhas montadas saem do pedido.`,
    cancel: true,
  }).onOk(() => {
    for (const f of fotosDe(m)) tirar(f)
  })
}

// o "Quero imprimir mais um" do resumo: pergunta se vêm fotos ou PDFs
const adicionando = ref(false)

// ---- o caminho: arquivo por arquivo, depois as fotos, depois os dados ----
// o PDF de mais de uma página começa pelas páginas; a página só e a foto, pelo papel; as fotos,
// pela montagem (o tamanho da folha já veio da lista)
const temPaginas = (a) => !deFotos(a) && a?.tipo === 'pdf' && (a.paginasOriginal ?? 0) > 1
const primeiraOpcao = (a) => (ehMontagem(a) ? 'montagem' : temPaginas(a) ? 'paginas' : 'como')

// o que falta: o documento sem opções, as fotos sem montagem (ou que mudaram depois dela), as
// opções da montagem; nada faltando, o resumo com os dados
const proximo = () => {
  const doc = documentos.value.find((a) => !a.configurado)
  if (doc) return [primeiraOpcao(doc), doc]
  for (const m of montagens.value) {
    if (!fotosDe(m).length) continue
    if (!m.arquivo || desatualizada(m)) return ['montagem', m]
    if (!m.configurado) return ['como', m]
  }
  return ['resumo', null]
}
const seguir = () => ir(...proximo())

// o Alterar do resumo: o arquivo passa pelas etapas dele e volta para o resumo
const alterar = (item) => ir(primeiraOpcao(item), item)

// o que aparece em cima de cada etapa do arquivo: qual é ele
const cabecalho = computed(() => {
  const e = etapa.value
  const a = atual.value
  if (e === 'montagem') return `Fotos para imprimir (${fotosDe(a).length})`
  if (!a || !['paginas', 'como'].includes(e)) return null
  // montada, as fotos viraram as páginas do PDF da montagem
  if (deFotos(a)) return `Páginas para imprimir (${paginasDe(a)})`
  return `Arquivo ${documentos.value.indexOf(a) + 1} de ${documentos.value.length}`
})

// a prévia acompanha o arquivo: grande o bastante para conferir sem empurrar as opções para longe
const alturaPrevia = computed(() =>
  Math.round(Math.max(180, Math.min(360, $q.screen.height * 0.32))),
)

// no resumo, a prévia de cada arquivo é menor: a lista inteira cabe rolando
const alturaResumo = computed(() =>
  Math.round(Math.max(140, Math.min(220, $q.screen.height * 0.22))),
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
// as miniaturas marcadas e o campo andam juntos: o toque reescreve o campo, e o campo, quando
// está certo, marca as miniaturas (errado, elas ficam como estavam; vazio, nenhuma)
const paginasMarcadas = ref([])
watch(textoPaginas, (t) => {
  if (!t?.trim()) {
    paginasMarcadas.value = []
    return
  }
  const lidas = lerPaginas(t, atual.value?.paginasOriginal)
  if (lidas.paginas) paginasMarcadas.value = lidas.paginas
})
const marcarPaginas = (lista) => {
  paginasMarcadas.value = lista
  textoPaginas.value = escreverPaginas(lista)
}

// os atalhos do Só algumas: marcar só as coloridas ou só as preto e branco. A busca é no arquivo
// inteiro e fica guardada nele; no PDF grande ela demora, e o botão tocado mostra a contagem. Sair
// da etapa ou voltar ao Todas para a busca no meio
const buscandoCor = ref(null) // 'cor' ou 'pb' enquanto procura
const progressoCor = ref({ feitas: 0, total: 0 })
let buscaAtalho = 0
watch([etapa, soAlgumas], () => {
  buscaAtalho++
  buscandoCor.value = null
})
const marcarPorCor = async (qual) => {
  const a = atual.value
  if (!a || buscandoCor.value) return
  const n = ++buscaAtalho
  if (a.deteccao?.arquivo !== a.original) {
    buscandoCor.value = qual
    progressoCor.value = { feitas: 0, total: a.paginasOriginal || 0 }
    try {
      const paginas = await acharColoridas(
        a.original,
        (feitas, total) => {
          if (n === buscaAtalho) progressoCor.value = { feitas, total }
        },
        () => n !== buscaAtalho,
      )
      if (!paginas) return
      a.deteccao = markRaw({ arquivo: a.original, paginas })
    } catch {
      if (n === buscaAtalho) {
        $q.notify({
          color: 'red-5',
          message: 'Não consegui procurar as cores deste PDF aqui. Marque tocando nas páginas.',
        })
      }
      return
    } finally {
      if (n === buscaAtalho) buscandoCor.value = null
    }
  }
  if (n !== buscaAtalho) return
  const lista = a.deteccao.paginas
    .filter((p) => p.colorida === (qual === 'cor'))
    .map((p) => p.pagina)
  if (!lista.length) {
    $q.notify({
      color: 'red-5',
      message:
        qual === 'cor'
          ? 'Não achei página colorida neste arquivo.'
          : 'Todas as páginas deste arquivo têm cor.',
    })
    return
  }
  marcarPaginas(lista)
}
watch(etapa, (e) => {
  if (e !== 'paginas') return
  soAlgumas.value = !!atual.value?.selecao
  textoPaginas.value = atual.value?.selecao || ''
  // o mesmo texto de outro arquivo não dispara o watch: as marcas saem deste
  paginasMarcadas.value = lerPaginas(textoPaginas.value, atual.value?.paginasOriginal).paginas || []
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
  if (selecao) guardarArquivo(chaveRascunho.value, `${item.chave}:cortado`, arquivo)
  else apagarArquivo(chaveRascunho.value, `${item.chave}:cortado`)
  // as páginas mudaram: as coloridas marcadas não valem mais
  if (item.opcoes.paginascor) Object.assign(item.opcoes, { cor: null, paginascor: null })
  enviarArquivo(item)
  // o PDF inteiro, que o cortado interrompeu, sobe depois dele
  if (selecao) enviarOriginal(item)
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

// o título do card no resumo: o que é, sem o nome do arquivo (a prévia mostra)
const tituloDoArquivo = (a, i) => {
  if (a.soOpcoes) {
    const n = paginasDe(a)
    const folhas = `${n} ${n == 1 ? 'folha' : 'folhas'}`
    return a.fotosAntigas ? `Fotos (${a.fotosAntigas}) · ${folhas}` : `Foto · ${folhas}`
  }
  if (ehMontagem(a)) {
    const n = a.paginasOriginal
    const fotos = `Fotos (${fotosDe(a).length})`
    return a.arquivo ? `${fotos} · ${n} ${n == 1 ? 'folha' : 'folhas'}` : fotos
  }
  const n = paginasDe(a)
  return `Arquivo ${i + 1}${n ? ` · ${n} ${n == 1 ? 'página' : 'páginas'}` : ''}`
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
  if (deFotos(atual.value) && !p.foto) return 'Indisponível para fotos'
  // nem o documento com página carregada de tinta, no A3 (o A4 trava só o colorido, na cor)
  if (!p.foto && tintaDoSulfite.value) return tintaDoSulfite.value.motivo
  return null
}
// o sulfite e o branco das páginas escolhidas (src/utils/tinta.js): a página com menos branco que o
// mínimo deixa a opção desabilitada, com os números dela no PDF como veio (os que o cliente usou
// no Quais páginas). Enquanto mede, a opção espera (conferindo); o PDF que não abre aqui não é
// medido e fica liberado: o atendente confere no balcão. null quando pode, ou { motivo, conferindo }
const tintaPesada = (minimo) => {
  const a = atual.value
  const t = a?.tinta
  if (!minimo || !t || t.falhou || deFotos(a)) return null
  const total = t.total ?? a.paginasOriginal
  if (!total) return { motivo: 'Conferindo as páginas…', conferindo: true }
  const escolhidas = a.selecao
    ? lerPaginas(a.selecao, a.paginasOriginal).paginas || []
    : Array.from({ length: total }, (_, i) => i + 1)
  const pesadas = escolhidas.filter((n) => t.brancos[n - 1] < minimo)
  if (pesadas.length) {
    const quais = escreverPaginas(pesadas)
    const onde =
      pesadas.length == 1
        ? `na página ${quais}`
        : quais.length <= 12
          ? `nas páginas ${quais}`
          : `em ${pesadas.length} páginas`
    return { motivo: `Indisponível: muita tinta ${onde}`, conferindo: false }
  }
  if (escolhidas.some((n) => t.brancos[n - 1] === undefined)) {
    return { motivo: `Conferindo as páginas (${t.brancos.length} de ${total})`, conferindo: true }
  }
  return null
}
// o sulfite no tamanho escolhido, em qualquer cor: só o A3, que vai todo para a jato de tinta
const tintaDoSulfite = computed(() => tintaPesada(brancoMinimo(tamanhoEscolhido.value, false)))
// o sulfite colorido: no A4 só ele vai para a jato de tinta; o preto e branco sai na laser
const tintaDoColorido = computed(() => tintaPesada(brancoMinimo(tamanhoEscolhido.value, true)))
// o sulfite que já vinha marcado (o do arquivo anterior, o Alterar do resumo, a troca para o A3,
// o F5) sai quando não pode, e o cliente escolhe outro. Enquanto as páginas são conferidas ele
// fica marcado, e o Continuar espera
watch(
  () =>
    etapa.value === 'como' &&
    !!tipoEscolhido.value &&
    !!motivoDoTipo(tipoEscolhido.value) &&
    !tintaDoSulfite.value?.conferindo,
  (naoPode) => {
    if (!naoPode) return
    tipoEscolhido.value = null
    aplicarPapel()
  },
)
const escolherTipo = (tipo) => {
  if (motivoDoTipo(tipo)) return
  tipoEscolhido.value = tipo
  aplicarPapel()
}
// o preço do tipo no tamanho escolhido; sem o tamanho, o menor deles. A montagem cobra a folha
const precoDoTipo = (tipo) => {
  const unidade = deFotos(atual.value) ? 'a folha' : 'a página'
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

// o colorido do sulfite com página carregada de tinta fica desabilitado, com o motivo
const motivoDaCor = (cor) => {
  if (!cor || !papel.value || papel.value.foto) return null
  return tintaDoColorido.value?.motivo ?? null
}
// o colorido que já vinha marcado sai quando não pode, como o sulfite acima
watch(
  () =>
    etapa.value === 'como' &&
    atual.value?.opcoes.cor === true &&
    !!motivoDaCor(true) &&
    !tintaDoColorido.value?.conferindo,
  (naoPode) => {
    if (naoPode) Object.assign(atual.value.opcoes, { cor: null, paginascor: null })
  },
)
const escolherCor = (cor) => {
  if (motivoDaCor(cor)) return
  Object.assign(atual.value.opcoes, { cor, paginascor: null })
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
  // as folhas montadas já têm o tamanho: a montagem, o dela; a de antes, o do papel que tinha
  tamanhoEscolhido.value = ehMontagem(a) ? a.folha : (p?.tamanho ?? null)
  tipoEscolhido.value = p ? tipoDoPapel(p) : null
  // o PDF ainda não escolhido começa no tamanho da página dele (o do anterior não vale)
  const formato = !ehMontagem(a) && !a.configurado ? a.formato : null
  if (formato && formato !== tamanhoEscolhido.value && tamanhosDePapel.value.includes(formato)) {
    escolherTamanho(formato)
  }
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
  // o sulfite (ou o colorido dele) que ficou marcado espera a tinta das páginas ser conferida
  const tinta = atual.value.opcoes.cor ? tintaDoColorido.value : tintaDoSulfite.value
  if (papel.value && !papel.value.foto && tinta?.conferindo) {
    $q.notify({ color: 'red-5', message: 'Aguarde: estamos conferindo as páginas do arquivo.' })
    return
  }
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

// ---- as fotos para imprimir: a montagem, com o tamanho da folha (A4 ou A3) em cima dos layouts;
// o tipo do papel fica para o como vai sair ----
// a montagem nova, das fotos escolhidas: começa no A4, e as opções vêm quando ficar pronta
const novaMontagem = () => {
  const m = novoItem({ montagem: true, iniciado: true, tamanhoFotos: tamanhoFotoPadrao() })
  montagens.value.push(m)
  return m
}
// a montagem da vez: o componente fica montado (escondido) depois de aberto, e o Voltar volta
// para as folhas como estavam; a de outro grupo abre pelo estado guardado
const montagemAberta = ref(null)
watch([etapa, atual], ([e, a]) => {
  if (e !== 'montagem' || !a) return
  if (!a.tamanhoFotos) a.tamanhoFotos = tamanhoFotoPadrao()
  montagemAberta.value = a
})
const fotosDaMontagem = computed(() =>
  fotosDe(montagemAberta.value).map((a) => ({ chave: a.chave, arquivo: a.arquivo })),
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
// as fotos começam no A4 (o tradicional), se a loja tem papel de foto nele
const tamanhoFotoPadrao = () =>
  tamanhosFoto.value.includes('A4') ? 'A4' : (tamanhosFoto.value[0] ?? 'A4')
// as folhas que a montagem oferece, em quadros em cima dos layouts
const folhasFoto = computed(() =>
  tamanhosFoto.value.map((t) => ({
    tamanho: t,
    titulo: TAMANHOS_FOLHA[t],
    detalhe: [MEDIDAS[t], precoFolhaFoto(t)].filter(Boolean),
  })),
)

// a montagem pronta deixa de valer quando as fotos, o tamanho ou as folhas mudam depois dela
const chavesDasFotos = (m) =>
  fotosDe(m)
    .map((a) => a.chave)
    .join('|')
// em texto com as chaves em ordem: a montagem que volta do servidor (o jsonb reordena as chaves)
// é a mesma que foi montada (TASK-330)
const estavel = (v) =>
  JSON.stringify(v, (_, x) =>
    x && typeof x === 'object' && !Array.isArray(x)
      ? Object.fromEntries(Object.entries(x).sort(([a], [b]) => (a < b ? -1 : a > b ? 1 : 0)))
      : x,
  )
const folhasDaMontagem = (m) => estavel(m.estado?.paginas ?? null)
const desatualizada = (m) =>
  !!m.arquivo &&
  (m.fotos !== chavesDasFotos(m) ||
    m.folha !== m.tamanhoFotos ||
    m.folhasMontadas !== folhasDaMontagem(m))

const aoMontar = ({ arquivo, folhas }) => {
  const m = montagemAberta.value
  if (!m) return
  // montada de novo: o papel que já estava escolhido fica, no tamanho da folha nova. As fotos são
  // outra coisa que os documentos: as opções não vêm do anterior
  const papelAntes = m.arquivo ? papelDe(m.opcoes.papel) : null
  const papelNovo = papelAntes ? papelDoTipo(tipoDoPapel(papelAntes), m.tamanhoFotos) : null
  Object.assign(m, {
    nome: arquivo.name,
    tamanho: arquivo.size,
    arquivo,
    original: arquivo,
    paginas: null,
    paginasOriginal: folhas,
    paginasPrevia: folhas,
    fotos: chavesDasFotos(m),
    folha: m.tamanhoFotos,
    folhasMontadas: folhasDaMontagem(m),
    configurado: false,
    opcoes: m.arquivo ? { ...m.opcoes, papel: papelNovo?.papel ?? null } : opcoesPadrao(),
  })
  ajustar(m)
  guardarArquivo(chaveRascunho.value, m.chave, arquivo)
  enviarArquivo(m)
  ir('como', m)
}

// as fotos da montagem acabaram: ela sai junto
const descartarMontagem = (m) => {
  if (arquivos.value.includes(m)) consertarJunto(m)
  esquecer(m)
  montagens.value = montagens.value.filter((x) => x !== m)
  if (montagemAberta.value === m) montagemAberta.value = null
}
watch(
  () => montagens.value.filter((m) => !fotosDe(m).length),
  (vazias) => vazias.forEach(descartarMontagem),
)

// ---- o preço: a conta é do servidor, com a faixa do total de cada papel no pedido ----
// começa no normal, ou no preferencial se foi o que o cliente escolheu no último pedido
const preferencial = ref(!!sAtendimento.cliente?.preferencial)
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
    // a montagem leva quantas fotos tem: a página do pedido mostra "Fotos (6)", como o resumo
    .map((a) => ({
      token: a.token,
      ...a.opcoes,
      ...(ehMontagem(a) ? { fotos: fotosDe(a).length } : {}),
      ...(a.fotosAntigas ? { fotos: a.fotosAntigas } : {}),
    })),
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
  if (item.tipo === 'plastificacao' || deFotos(atual.value)) {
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
      // no balcão os arquivos já são do pedido da senha, e a fila é a dela
      const ret = balcao
        ? await sAtendimento.orcamentoBalcao(codsenhaBalcao, chaveBalcao.value, payload.value)
        : await sAtendimento.orcamento(codsetor.value, payload.value, !!preferencial.value)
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
// o preferencial muda a fila: a conta é refeita quando ele muda
watch(() => JSON.stringify([payload.value, !!preferencial.value]), calcular)

const FILAS = {
  rapido: 'fila rápida',
  normal: 'fila normal',
  preferencial: 'fila preferencial',
}

// a senha normal do papel que ainda espera passa para a rápida quando o pedido cabe nela: quem
// troca é o servidor, no envio, com a espera do papel
const vaiParaRapida = computed(
  () =>
    !!senhaToken &&
    senhaPapel.value?.fila === 'normal' &&
    senhaPapel.value?.situacao === 'fila' &&
    orcamento.value?.fila === 'rapido',
)

// ---- os dados ----
// o celular que já fez pedido lembra os dados do último
const dados = ref({
  nome: sAtendimento.cliente?.nome ?? null,
  celular: sAtendimento.cliente?.celular ?? null,
  cnpj: sAtendimento.cliente?.cnpj ?? null,
  // o que ele escreve no Confira o pedido para o atendente; não fica lembrado para o próximo
  observacoes: null,
})
const regraNome = (v) => (!!v && v.trim().length >= 2) || 'Informe o seu nome'
const regraCelular = (v) =>
  (!!v && v.replace(/\D/g, '').length >= 10) || 'Celular com DDD: (66) 99999-9999'
const regraDocumento = (v) => {
  const n = (v || '').replace(/[^0-9A-Za-z]/g, '')
  return !n || n.length === 11 || n.length === 14 || 'CPF com 11 números ou CNPJ com 14'
}
// já está na loja: o pedido entra na fila ao enviar; vai buscar depois: entra no "Já estou na
// loja" da página do pedido. Quem leu o QR do totem vem no "Estou na loja"; quem veio pelo link,
// no "Vou buscar depois". A senha do papel já está na fila
const naLoja = ref(null)

// ---- enviar ----
const fotosPendentes = computed(() =>
  montagens.value.some((m) => fotosDe(m).length && (!m.arquivo || desatualizada(m))),
)
const podeEnviar = computed(
  () =>
    (!!senhaToken || balcao || (naLoja.value !== null && preferencial.value !== null)) &&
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

// os arquivos como vão no envio: as opções e, para o balcão reabrir (TASK-330), o PDF inteiro do
// Só algumas e a montagem com as fotos. A montagem com foto que não subiu vai sem: o pedido segue,
// e o balcão mexe só nas opções dela
const arquivosDoEnvio = () =>
  arquivos.value.map((a, i) => {
    const p = { ...payload.value[i] }
    if (a.selecao && a.tokenOriginal)
      Object.assign(p, { original: a.tokenOriginal, selecao: a.selecao })
    const fotos = ehMontagem(a) ? fotosDe(a) : []
    if (fotos.length && a.estado && fotos.every((f) => f.token)) {
      p.montagem = {
        versao: VERSAO_ESTADO,
        folha: a.folha,
        estado: a.estado,
        fotos: fotos.map((f) => ({ token: f.token, chave: f.chave })),
      }
    }
    return p
  })

const enviar = async () => {
  if (sAtendimento.salvando || !podeEnviar.value) return
  if (balcao) return salvarBalcao()
  try {
    const token = await sAtendimento.enviarPedido(codsetor.value, {
      arquivos: arquivosDoEnvio(),
      preferencial: !!preferencial.value,
      nome: dados.value.nome,
      celular: dados.value.celular,
      cnpj: dados.value.cnpj || null,
      observacoes: dados.value.observacoes?.trim() || null,
      senha: senhaToken,
      naloja: !senhaToken && naLoja.value === true,
    })
    // o pedido foi: o rascunho sai do celular
    limparRascunho()
    router.push(`/atendimento/${token}`)
  } catch (e) {
    avisarErro(e, 'Não consegui enviar o pedido. Tente de novo.')
  }
}

// o balcão salva o pedido da senha e fecha a aba: o PDV vê a mudança e atualiza o card
const salvarBalcao = async () => {
  try {
    await sAtendimento.salvarBalcao(codsenhaBalcao, chaveBalcao.value, {
      arquivos: arquivosDoEnvio(),
      versao: versaoBalcao.value,
    })
  } catch (e) {
    avisarErro(e, 'Não consegui salvar o pedido. Tente de novo.')
    return
  }
  limparRascunho()
  salvoBalcao.value = true
  window.close()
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
  'formato',
  'selecao',
  'iniciado',
  'configurado',
  'grupo',
  'tokenOriginal',
  'enviadoOriginal',
  'soOpcoes',
  'fotosAntigas',
]
const guardarItem = (a) => {
  const g = { opcoes: { ...a.opcoes }, cortado: a.arquivo !== a.original }
  for (const c of CAMPOS_GUARDADOS) g[c] = a[c]
  if (ehMontagem(a)) {
    Object.assign(g, {
      montagem: true,
      tamanhoFotos: a.tamanhoFotos,
      estado: a.estado,
      fotos: a.fotos,
      folha: a.folha,
      folhasMontadas: a.folhasMontadas,
    })
  }
  return g
}
const rascunho = computed(() => ({
  lista: lista.value.map(guardarItem),
  montagens: montagens.value.map(guardarItem),
  preferencial: preferencial.value,
  setorConfirmado: setorConfirmado.value,
  naLoja: naLoja.value,
  dados: { ...dados.value },
  etapa: etapa.value,
  atual: atual.value?.chave ?? null,
  historico: historico.value.map((h) => ({ etapa: h.etapa, atual: h.atual?.chave ?? null })),
  // no balcão, o rascunho só vale enquanto o pedido no servidor é o mesmo
  versao: versaoBalcao.value,
}))
// só guarda depois de ver se tinha rascunho; para de vez quando o pedido vai
let guardando = false
let timerRascunho = null
const guardarRascunho = () => {
  timerRascunho = null
  if (!guardando) return
  const r = rascunho.value
  if (r.lista.length) sAtendimento.guardarRascunho(chaveRascunho.value, r)
  else sAtendimento.apagarRascunho(chaveRascunho.value)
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
  sAtendimento.apagarRascunho(chaveRascunho.value)
  apagarArquivosDoSetor(chaveRascunho.value)
}

// o servidor apaga em 24 horas o arquivo que subiu e não virou pedido: o mais velho sobe de novo
const VALIDADE_ENVIO = 20 * 60 * 60 * 1000
const ETAPAS_DO_ARQUIVO = ['paginas', 'como', 'montagem']

const restaurar = async () => {
  const r = sAtendimento.rascunho(chaveRascunho.value)
  if (!r?.lista?.length) return false
  // o balcão: o pedido mudou no servidor depois do rascunho, ele não vale mais
  if (balcao && r.versao !== versaoBalcao.value) {
    limparRascunho()
    return false
  }
  const cod = chaveRascunho.value
  const ler = async (guardado) => {
    const { cortado, ...g } = guardado
    const original = await lerArquivo(cod, g.chave)
    if (!original) return null
    const arquivo = (cortado && (await lerArquivo(cod, `${g.chave}:cortado`))) || original
    const valido = !!g.token && Date.now() - (g.enviado || 0) < VALIDADE_ENVIO
    const validoOriginal =
      !!g.tokenOriginal && Date.now() - (g.enviadoOriginal || 0) < VALIDADE_ENVIO
    const item = novoItem({
      ...g,
      arquivo,
      original,
      token: valido ? g.token : null,
      enviado: valido ? g.enviado : null,
      tokenOriginal: validoOriginal ? g.tokenOriginal : null,
      enviadoOriginal: validoOriginal ? g.enviadoOriginal : null,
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
    return false
  }
  // a montagem que não foi montada, ou cujo PDF não voltou, abre de novo pelo estado guardado
  const lerMontagem = async (g) =>
    (g.fotos && (await ler(g))) ||
    novoItem({
      chave: g.chave,
      montagem: true,
      iniciado: true,
      tamanhoFotos: g.tamanhoFotos ?? null,
      estado: g.estado ?? null,
    })
  // o rascunho de antes tinha uma montagem só, com todas as fotos
  const guardadas =
    r.montagens ??
    (itens.some((a) => a.tipo === 'imagem')
      ? [
          {
            ...(r.montagem ?? { chave: 'montagem' }),
            montagem: true,
            tamanhoFotos: r.tamanhoFotos,
            estado: r.estadoMontagem,
          },
        ]
      : [])
  const lidas = []
  for (const g of guardadas) lidas.push(await lerMontagem(g))
  for (const a of itens) {
    if (a.tipo === 'imagem' && !a.grupo) a.grupo = lidas[0]?.chave ?? null
  }

  lista.value = itens
  montagens.value = lidas.filter((m) => fotosDe(m).length)
  for (const m of montagens.value) m.tamanhoFotos ??= tamanhoFotoPadrao()
  setorConfirmado.value = !!r.setorConfirmado
  naLoja.value = r.naLoja ?? null
  if (!senhaToken && !balcao && r.preferencial != null) preferencial.value = r.preferencial
  dados.value = { ...dados.value, ...r.dados }
  for (const a of [...itens, ...montagens.value.filter((m) => m.arquivo)]) preparar(a)

  // a etapa onde parou; as páginas coloridas, o papel e a cor, que eram etapas, voltam para o como
  // vai sair; o preferencial e os dados, que eram etapas, são o resumo
  // a montagem do rascunho de antes não tinha a chave: é a única
  const daChave = (chave, etapa) =>
    [...itens, ...montagens.value].find((a) => a.chave === chave) ||
    (etapa === 'montagem' && !chave ? montagens.value[0] : null) ||
    null
  const deVolta = (e) =>
    ['coloridas', 'cor', 'papel'].includes(e)
      ? 'como'
      : ['preferencial', 'dados'].includes(e)
        ? 'resumo'
        : e
  const e = deVolta(r.etapa)
  const a = daChave(r.atual, e)
  const valeEtapa = !!e && !(ETAPAS_DO_ARQUIVO.includes(e) && !a)
  if (perdidos || !valeEtapa || e === 'arquivos') {
    // sem a lista: com arquivos, segue para o que falta neles (o Voltar volta ao começo)
    historico.value = []
    atual.value = null
    etapa.value = 'arquivos'
    if (itens.length) seguir()
  } else {
    const volta = (r.historico || [])
      .map((h) => ({ etapa: deVolta(h.etapa), atual: daChave(h.atual, deVolta(h.etapa)) }))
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
  return true
}

// ---- o balcão abre o pedido da senha como está (TASK-330) ----
// cada arquivo vira o item do passo a passo, já escolhido: o documento com o PDF inteiro e as
// páginas do Só algumas; a montagem com as fotos e as folhas como o cliente deixou; a de antes (sem
// as folhas) e a foto avulsa, só nas opções. Tudo baixa para a aba e fica no rascunho dela
const abrirDoServidor = async (doServidor) => {
  const cod = chaveRascunho.value
  abrindoBalcao.value = {
    atual: 0,
    total: doServidor.reduce(
      (n, a) => n + 1 + (a.original ? 1 : 0) + (a.montagem?.fotos.length ?? 0),
      0,
    ),
  }
  const baixar = async (url, nome, tipo = null) => {
    const blob = await sAtendimento.baixar(url)
    abrindoBalcao.value.atual++
    return new File([blob], nome, { type: tipo || blob.type })
  }
  const agora = Date.now()
  const itens = []
  const lidas = []
  for (const a of doServidor) {
    const arquivo = await baixar(a.url, a.nome, a.tipo === 'pdf' ? 'application/pdf' : null)
    const base = {
      nome: a.nome,
      tamanho: arquivo.size,
      tipo: 'pdf',
      arquivo,
      original: arquivo,
      token: a.token,
      enviado: agora,
      paginas: a.paginas,
      paginasOriginal: a.paginas,
      paginasPrevia: a.paginas,
      tokenOriginal: a.token,
      enviadoOriginal: agora,
      iniciado: true,
      configurado: true,
      opcoes: { ...opcoesVazias(), ...a.opcoes },
    }
    if (a.montagem) {
      const m = novoItem({
        ...base,
        montagem: true,
        tamanhoFotos: a.montagem.folha,
        folha: a.montagem.folha,
        estado: a.montagem.estado,
      })
      for (const f of a.montagem.fotos) {
        const foto = await baixar(f.url, f.nome)
        const item = novoItem({
          ...(f.chave ? { chave: f.chave } : {}),
          nome: f.nome,
          tamanho: foto.size,
          tipo: 'imagem',
          grupo: m.chave,
          arquivo: foto,
          original: foto,
          paginasOriginal: 1,
          paginasPrevia: 1,
          token: f.token,
          enviado: agora,
        })
        itens.push(item)
        guardarArquivo(cod, item.chave, foto)
      }
      lidas.push(m)
      guardarArquivo(cod, m.chave, arquivo)
    } else if (a.fotos || a.tipo === 'imagem') {
      const item = novoItem({ ...base, soOpcoes: true, fotosAntigas: a.fotos })
      itens.push(item)
      guardarArquivo(cod, item.chave, arquivo)
    } else {
      const original = a.original
        ? await baixar(a.original.url, a.original.nome, 'application/pdf')
        : null
      const item = novoItem({
        ...base,
        ...(original
          ? {
              original,
              paginasOriginal: a.original.paginas,
              selecao: a.selecao,
              tokenOriginal: a.original.token,
            }
          : {}),
      })
      itens.push(item)
      guardarArquivo(cod, item.chave, item.original)
      if (original) guardarArquivo(cod, `${item.chave}:cortado`, arquivo)
    }
  }
  lista.value = itens
  montagens.value = lidas
  // montada como está: as fotos, a folha e as folhas de agora
  for (const m of montagens.value) {
    Object.assign(m, { fotos: chavesDasFotos(m), folhasMontadas: folhasDaMontagem(m) })
  }
  for (const a of [...itens, ...montagens.value]) preparar(a)
  historico.value = []
  atual.value = null
  // o pedido abre no Confira; a senha vazia, no começo
  etapa.value = arquivos.value.length ? 'resumo' : 'arquivos'
}

// a chave vem depois do # (não vai para o servidor) e fica na aba, para o F5; o login é o do PDV
const abrirBalcao = async () => {
  const guardada = `atendimento-balcao-${codsenhaBalcao}`
  const daUrl = new URLSearchParams(window.location.hash.slice(1)).get('chave')
  if (daUrl) {
    sessionStorage.setItem(guardada, daUrl)
    router.replace({ hash: '' })
  }
  chaveBalcao.value = sessionStorage.getItem(guardada)
  if (!chaveBalcao.value) {
    erroBalcao.value = 'Abra o pedido pelo PDV de cópias, no Alterar pedido da senha.'
  } else if (!sAtendimento.temLogin()) {
    erroBalcao.value = 'Entre no PDV com o seu usuário e abra o pedido de novo por lá.'
  }
  if (erroBalcao.value) return
  let dados
  try {
    dados = await sAtendimento.carregarBalcao(codsenhaBalcao, chaveBalcao.value)
  } catch (e) {
    const status = e.response?.status
    if (status === 401) {
      erroBalcao.value = 'O seu login venceu: entre de novo no PDV e abra o pedido por lá.'
    } else if (status === 403 || status === 404) {
      erroBalcao.value = extrairErro(e, 'Abra o pedido pelo PDV de cópias.')
    } else {
      erroSetor.value = true
    }
    return
  }
  sAtendimento.setor = dados.setor
  senhaBalcao.value = dados.atendimento
  versaoBalcao.value = dados.versao
  preferencial.value = dados.atendimento.fila === 'preferencial'
  if (dados.motivo) {
    erroBalcao.value = dados.motivo
    return
  }
  try {
    const voltou = await restaurar()
    if (!voltou) await abrirDoServidor(dados.arquivos)
  } catch (e) {
    erroBalcao.value = extrairErro(
      e,
      'Não consegui abrir os arquivos do pedido. Feche a aba e abra de novo pelo PDV.',
    )
    return
  }
  guardando = true
}

// começar de novo: tudo sai do celular, e volta para o começo
const limparTudo = () => {
  for (const a of [...lista.value, ...montagens.value]) {
    a?.controle?.abort()
    if (a?.miniatura) URL.revokeObjectURL(a.miniatura)
  }
  limparRascunho()
  lista.value = []
  montagens.value = []
  montagemAberta.value = null
  historico.value = []
  atual.value = null
  naLoja.value = !!leituraQr.value
  if (!senhaToken && !balcao) preferencial.value = !!sAtendimento.cliente?.preferencial
  etapa.value = 'arquivos'
  window.scrollTo({ top: 0 })
  guardando = true
}
// em todas as etapas, sempre perguntando antes
const comecarDeNovo = () => {
  $q.dialog({
    title: 'Começar de novo?',
    message: balcao
      ? 'Os arquivos e as escolhas saem desta aba e o pedido recomeça do zero. O pedido da senha ' +
        'só muda quando você salvar.'
      : 'Tem certeza que deseja abandonar tudo e recomeçar do zero? Os arquivos e as escolhas ' +
        'deste pedido saem do celular.',
    cancel: { label: 'Continuar o pedido', flat: true },
    ok: { label: 'Começar de novo', flat: true, color: 'red-6' },
  }).onOk(limparTudo)
}
// o Voltar do primeiro passo: volta para o começo sem os arquivos; com algum já escolhido, pergunta
const desistir = () => {
  if (!arquivos.value.some((a) => a.configurado)) {
    limparTudo()
    return
  }
  $q.dialog({
    title: 'Voltar ao começo?',
    message: 'Os arquivos e as escolhas deste pedido saem do celular.',
    cancel: true,
  }).onOk(limparTudo)
}

onMounted(async () => {
  if (balcao) {
    try {
      await abrirBalcao()
    } finally {
      restaurando.value = false
    }
    return
  }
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
      senhaPapel.value = await sAtendimento.buscarAtendimento(senhaToken)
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
  // leu o QR do totem agora: está na loja, mesmo que o rascunho dissesse que ia buscar depois
  if (codigo && leituraQr.value) naLoja.value = true
  else if (naLoja.value === null) naLoja.value = !!leituraQr.value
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
      <!-- o balcão salvou: a aba fecha sozinha; quando o navegador não deixa, avisa -->
      <q-card v-if="salvoBalcao" flat bordered class="q-pa-lg text-center">
        <q-icon name="check_circle" color="positive" size="72px" />
        <div class="text-h6 q-mt-md">Pedido salvo</div>
        <div class="text-body2 text-grey-7 q-mt-sm">
          Pode fechar esta aba: o PDV já mostra o pedido como ficou.
        </div>
      </q-card>

      <q-card v-else-if="erroBalcao" flat bordered class="q-pa-lg text-center">
        <q-icon name="block" color="grey-5" size="72px" />
        <div class="text-h6 q-mt-md">Não deu para abrir o pedido</div>
        <div class="text-body2 text-grey-7 q-mt-sm">{{ erroBalcao }}</div>
      </q-card>

      <q-card v-else-if="naoEncontrada" flat bordered class="q-pa-lg text-center">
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

        <div v-if="balcao" class="text-center text-caption text-grey-8 q-mb-md">
          <q-icon name="storefront" />
          Pedido da senha {{ senhaBalcao.senha }}
          <template v-if="senhaBalcao.nome">· {{ senhaBalcao.nome }}</template>
        </div>
        <div v-else-if="senhaPapel || leituraQr" class="text-center q-mb-md">
          <div v-if="senhaPapel" class="text-caption text-positive">
            <q-icon name="check_circle" />
            O pedido fica na sua senha {{ senhaPapel.senha }}, sem perder o tempo que você já
            esperou.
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

          <!-- a montagem das fotos da vez: fica montada (escondida) depois de aberta, e volta como
               estava; a de outro grupo abre pelo estado guardado dela -->
          <MgMontagemFotos
            v-if="montagemAberta && montagemAberta.tamanhoFotos && fotosDaMontagem.length"
            v-show="etapa === 'montagem'"
            :key="montagemAberta.chave"
            v-model:estado="montagemAberta.estado"
            v-model:folha="montagemAberta.tamanhoFotos"
            :folhas="folhasFoto"
            :fotos="fotosDaMontagem"
            :tamanho-maximo="setor.tamanhomaximo"
            @pronto="aoMontar"
            @cancelar="voltar"
            @adicionar="maisFotos"
          />

          <!-- 1. o começo: Fotos ou PDFs; escolhidos, eles já seguem para as etapas deles -->
          <template v-if="etapa === 'arquivos'">
            <!-- a loja do pedido, para conferir antes de começar -->
            <div class="text-center text-h6 q-mb-md">{{ setor.setor }}</div>

            <q-card v-if="meusPedidos.length && !lista.length" flat bordered class="q-mb-md">
              <q-item-label header>Seus pedidos em {{ setor.setor }}</q-item-label>
              <q-list separator>
                <q-item v-for="p in meusPedidos" :key="p.token" :to="`/atendimento/${p.token}`">
                  <q-item-section avatar>
                    <q-avatar icon="description" color="primary" text-color="white" />
                  </q-item-section>
                  <q-item-section>
                    <q-item-label>
                      Atendimento {{ formataCodigo(p.codatendimento ?? p.codatendimentopedido) }}
                    </q-item-label>
                    <q-item-label caption> Desde {{ formataTimestamp(p.criacao) }} </q-item-label>
                  </q-item-section>
                  <q-item-section side>
                    <q-icon name="chevron_right" />
                  </q-item-section>
                </q-item>
              </q-list>
            </q-card>

            <!-- abrindo os PDFs escolhidos (as páginas contadas no celular) -->
            <div v-if="preparando" class="column items-center q-py-xl text-grey-8">
              <q-spinner color="primary" size="40px" />
              <div class="text-body2 q-mt-sm">Abrindo os arquivos…</div>
            </div>
            <template v-else>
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
          </template>

          <!-- 2. quais páginas: todas ou só algumas (o PDF chega no balcão já cortado) -->
          <template v-else-if="etapa === 'paginas'">
            <!-- o arquivo inteiro, para conferir; no Só algumas, a grade das miniaturas mostra -->
            <q-card v-if="!soAlgumas" flat bordered class="q-pa-sm bg-grey-3 q-mb-md">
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
                  @click="soAlgumas = false"
                >
                  <q-icon
                    v-if="!soAlgumas"
                    name="check_circle"
                    color="primary"
                    size="20px"
                    class="absolute-top-right q-ma-xs"
                  />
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
                  <q-icon
                    v-if="soAlgumas"
                    name="check_circle"
                    color="primary"
                    size="20px"
                    class="absolute-top-right q-ma-xs"
                  />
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
                    :rules="[regraPaginas]"
                  />
                </q-card-section>
              </q-card>
              <div class="text-body2 text-grey-8 q-my-md">
                <template v-if="paginasMarcadas.length">
                  Marcadas: <b>{{ escreverPaginas(paginasMarcadas) }}</b> ({{
                    paginasMarcadas.length
                  }}
                  de {{ atual.paginasOriginal }} páginas).
                </template>
                <template v-else>Nenhuma página marcada.</template>
                Toque na página para marcar ou desmarcar, escreva no campo ou marque só as coloridas
                ou só as preto e branco.
              </div>
              <div class="row q-col-gutter-sm q-mb-md">
                <div class="col-6">
                  <q-btn
                    outline
                    no-caps
                    color="primary"
                    icon="palette"
                    label="Coloridas"
                    class="full-width"
                    :loading="buscandoCor === 'cor'"
                    :disable="!!buscandoCor"
                    @click="marcarPorCor('cor')"
                  >
                    <template #loading>
                      <q-spinner class="on-left" />
                      {{ progressoCor.feitas }} de {{ progressoCor.total }}
                    </template>
                  </q-btn>
                </div>
                <div class="col-6">
                  <q-btn
                    outline
                    no-caps
                    color="primary"
                    icon="contrast"
                    label="Preto e branco"
                    class="full-width"
                    :loading="buscandoCor === 'pb'"
                    :disable="!!buscandoCor"
                    @click="marcarPorCor('pb')"
                  >
                    <template #loading>
                      <q-spinner class="on-left" />
                      {{ progressoCor.feitas }} de {{ progressoCor.total }}
                    </template>
                  </q-btn>
                </div>
              </div>
              <MarcarPaginas
                :arquivo="atual.original"
                :model-value="paginasMarcadas"
                @update:model-value="marcarPaginas"
              />
            </q-form>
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
            <!-- a montagem de antes, que o balcão reabriu sem as folhas -->
            <div v-if="atual.soOpcoes" class="text-caption text-grey-7 q-mb-md">
              Estas folhas foram montadas antes: dá para mudar só as opções. Para mexer nas fotos,
              tire do pedido e monte de novo.
            </div>

            <!-- cada escolha é uma fileira de quadros; o marcado fica azul, com o check -->
            <!-- as cópias -->
            <div class="text-subtitle2 text-grey-8 q-mb-sm">
              {{ deFotos(atual) ? 'Cópias de todas as folhas' : 'Cópias' }}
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
            <div v-if="!deFotos(atual)" class="q-mb-md">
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
              <!-- a cor: só no papel que tem as duas -->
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
                      v-ripple="!motivoDaCor(true)"
                      flat
                      bordered
                      class="full-height q-pa-sm text-center"
                      :class="{
                        'cursor-pointer': !motivoDaCor(true),
                        'bg-blue-1': atual.opcoes.cor === true,
                      }"
                      @click="escolherCor(true)"
                    >
                      <q-icon
                        v-if="atual.opcoes.cor === true"
                        name="check_circle"
                        color="primary"
                        size="20px"
                        class="absolute-top-right q-ma-xs"
                      />
                      <q-icon
                        name="palette"
                        :color="motivoDaCor(true) ? 'grey-4' : 'orange-8'"
                        size="32px"
                      />
                      <div class="text-body2 text-weight-medium q-mt-xs">Colorido</div>
                      <div v-if="motivoDaCor(true)" class="text-caption text-grey-6">
                        {{ motivoDaCor(true) }}
                      </div>
                      <div v-else class="text-caption text-grey-7">
                        {{ formataReal(papel.preco.cor) }} a página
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

          <!-- 8. os dados e o resumo: o Enviar confere os dados e já envia; o Alterar refaz o
               arquivo e volta para cá -->
          <q-form v-else-if="etapa === 'resumo'" id="setor-resumo" @submit.prevent="enviar">
            <!-- no balcão, o nome e as observações se mudam no card do cliente, no PDV -->
            <div v-if="!balcao" class="text-h6 q-mb-md">Seus dados</div>
            <q-card v-if="!balcao" flat bordered>
              <q-card-section>
                <div class="row q-col-gutter-md">
                  <div class="col-12">
                    <MgInput
                      v-model="dados.nome"
                      label="Nome"
                      maxlength="100"
                      autocomplete="name"
                      :autofocus="!dados.nome"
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

            <!-- onde está e qual atendimento: a senha do papel já está na fila, e diz qual é -->
            <template v-if="!senhaToken && !balcao">
              <div class="row q-col-gutter-sm q-mt-md">
                <div class="col">
                  <q-card
                    v-ripple
                    flat
                    bordered
                    class="cursor-pointer full-height q-pa-sm text-center"
                    :class="{ 'bg-blue-1': naLoja === false }"
                    @click="naLoja = false"
                  >
                    <q-icon
                      v-if="naLoja === false"
                      name="check_circle"
                      color="primary"
                      size="20px"
                      class="absolute-top-right q-ma-xs"
                    />
                    <q-icon name="schedule" color="grey-7" size="32px" />
                    <div class="text-body2 text-weight-medium q-mt-xs">Vou buscar depois</div>
                    <div class="text-caption text-grey-7">Na loja, toque em "Já estou na loja"</div>
                  </q-card>
                </div>
                <div class="col">
                  <q-card
                    v-ripple
                    flat
                    bordered
                    class="cursor-pointer full-height q-pa-sm text-center"
                    :class="{ 'bg-blue-1': naLoja === true }"
                    @click="naLoja = true"
                  >
                    <q-icon
                      v-if="naLoja === true"
                      name="check_circle"
                      color="primary"
                      size="20px"
                      class="absolute-top-right q-ma-xs"
                    />
                    <q-icon name="storefront" color="grey-7" size="32px" />
                    <div class="text-body2 text-weight-medium q-mt-xs">Estou na loja</div>
                    <div class="text-caption text-grey-7">Entra na fila ao enviar</div>
                  </q-card>
                </div>
              </div>
              <div class="row q-col-gutter-sm q-mt-xs">
                <div class="col">
                  <q-card
                    v-ripple
                    flat
                    bordered
                    class="cursor-pointer full-height q-pa-sm text-center"
                    :class="{ 'bg-blue-1': preferencial === false }"
                    @click="preferencial = false"
                  >
                    <q-icon
                      v-if="preferencial === false"
                      name="check_circle"
                      color="primary"
                      size="20px"
                      class="absolute-top-right q-ma-xs"
                    />
                    <q-icon name="confirmation_number" color="grey-7" size="32px" />
                    <div class="text-body2 text-weight-medium q-mt-xs">Atendimento normal</div>
                    <div class="text-caption text-grey-7">Todos os outros atendimentos</div>
                  </q-card>
                </div>
                <div class="col">
                  <q-card
                    v-ripple
                    flat
                    bordered
                    class="cursor-pointer full-height q-pa-sm text-center"
                    :class="{ 'bg-blue-1': preferencial === true }"
                    @click="preferencial = true"
                  >
                    <q-icon
                      v-if="preferencial === true"
                      name="check_circle"
                      color="primary"
                      size="20px"
                      class="absolute-top-right q-ma-xs"
                    />
                    <q-icon name="accessibility_new" color="grey-7" size="32px" />
                    <div class="text-body2 text-weight-medium q-mt-xs">Sou preferencial</div>
                  </q-card>
                </div>
              </div>
              <div class="text-caption text-grey-7 q-mt-sm">
                O atendente pode conferir o preferencial no balcão.
              </div>
            </template>

            <!-- um card por arquivo: a prévia em cima, o que vai ser feito embaixo -->
            <div class="text-h6 q-mb-sm" :class="{ 'q-mt-lg': !balcao }">Confira o pedido</div>
            <CardArquivo
              v-for="(a, i) in noResumo"
              :key="a.chave"
              :arquivo="a.arquivo || false"
              :altura="alturaResumo"
              :titulo="tituloDoArquivo(a, i)"
              :descricao="a.configurado ? descricao(a.opcoes) : null"
              :valor="contaDe(a)?.valor ?? null"
            >
              <q-item-label
                v-if="ehMontagem(a) && !a.arquivo"
                class="text-body2 text-red-6 q-mt-xs"
              >
                Falta montar as folhas: toque em Alterar.
              </q-item-label>
              <q-item-label v-else-if="!a.configurado" class="text-body2 text-red-6 q-mt-xs">
                Falta escolher como vai sair: toque em Alterar.
              </q-item-label>
              <q-item-label v-if="ehMontagem(a) && desatualizada(a)" caption class="text-red-6">
                As fotos mudaram: toque em Alterar e conclua a montagem de novo.
              </q-item-label>
              <!-- as fotos sobem para o balcão reabrir a montagem: a que não subiu não segura o
                   pedido, só não reabre -->
              <template v-if="ehMontagem(a)">
                <q-item-label v-if="fotosComErro(a).length" caption class="text-red-6">
                  {{
                    fotosComErro(a).length == 1
                      ? 'Uma foto não subiu'
                      : `${fotosComErro(a).length} fotos não subiram`
                  }}: o pedido vai, mas sem elas o balcão não consegue mexer nas folhas. Toque em
                  Tentar de novo.
                </q-item-label>
                <q-item-label v-else-if="fotosEnviadas(a) < fotosDe(a).length" caption>
                  Enviando as fotos ({{ fotosEnviadas(a) }} de {{ fotosDe(a).length }})…
                </q-item-label>
              </template>
              <q-item-label v-if="a.erro" caption class="text-red-6">{{ a.erro }}</q-item-label>
              <q-item-label v-else-if="contaDe(a)?.erro" caption class="text-red-6">
                {{ contaDe(a).erro }}
              </q-item-label>
              <q-linear-progress
                v-if="a.arquivo && !a.token && !a.erro"
                :value="a.progresso"
                :indeterminate="a.progresso >= 1"
                color="primary"
                rounded
                class="q-mt-xs"
              />
              <template #acoes>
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
                    v-else-if="ehMontagem(a) && fotosComErro(a).length"
                    flat
                    dense
                    round
                    size="sm"
                    color="grey-7"
                    icon="refresh"
                    @click="fotosComErro(a).forEach(enviarFoto)"
                  >
                    <q-tooltip>Tentar de novo as fotos</q-tooltip>
                  </q-btn>
                  <q-btn
                    v-if="!a.erro"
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
                    @click="ehMontagem(a) ? tirarMontagem(a) : tirar(a)"
                  >
                    <q-tooltip>Tirar do pedido</q-tooltip>
                  </q-btn>
                </div>
              </template>
            </CardArquivo>

            <!-- mais um arquivo: pergunta se é foto ou PDF, e ele passa pelas etapas dele -->
            <q-btn
              outline
              no-caps
              color="primary"
              icon="add"
              label="Quero imprimir mais um"
              class="full-width"
              @click="adicionando = true"
            />

            <!-- o recado dele para o atendente: aparece no PDV e na página do pedido -->
            <MgInput
              v-if="!balcao"
              v-model="dados.observacoes"
              type="textarea"
              autogrow
              label="Observação para o atendente (opcional)"
              maxlength="500"
              class="q-mt-md"
            />

            <q-card flat bordered class="q-mt-md">
              <q-item>
                <q-item-section class="text-weight-bold">Total estimado</q-item-section>
                <q-item-section side class="text-weight-bold text-grey-10">
                  <q-spinner v-if="calculando || subindo" color="primary" size="20px" />
                  <template v-else-if="orcamento">{{ formataReal(orcamento.valor) }}</template>
                </q-item-section>
              </q-item>
            </q-card>

            <div v-if="orcamento?.erro" class="text-body2 text-red-6 q-mt-sm">
              {{ orcamento.erro }}
            </div>
            <div
              v-else-if="balcao && orcamento && !calculando"
              class="text-body2 text-grey-8 q-mt-sm"
            >
              O pedido fica na senha {{ senhaBalcao.senha }}: o lugar na fila não muda.
            </div>
            <div v-else-if="orcamento && !calculando" class="text-body2 text-grey-8 q-mt-sm">
              <!-- a senha normal passa para a rápida quando o pedido cabe nela (o servidor troca) -->
              <template v-if="vaiParaRapida">
                Você passa para a {{ FILAS.rapido }}, sem perder o tempo que já esperou.
              </template>
              <template v-else-if="senhaToken">
                O pedido fica na sua senha {{ senhaPapel?.senha }}: a sua vez continua a mesma.
              </template>
              <template v-else-if="naLoja === false">
                Quando chegar na loja, toque em "Já estou na loja" na página do pedido para entrar
                na {{ FILAS[orcamento.fila] }}.
              </template>
              <template v-else>
                Você entra na {{ FILAS[orcamento.fila] }}.
                <template v-if="naLoja && leituraQr">
                  Como você já está na loja, o pedido entra na fila assim que enviar, com a espera
                  contada desde as {{ leituraQr }}.
                </template>
                <template v-else-if="naLoja">
                  Como você já está na loja, o pedido entra na fila assim que enviar.
                </template>
              </template>
              O atendente confere o valor no balcão.
            </div>
            <!-- o prazo é a equipe que decide (TASK-333): o cliente lê antes de enviar e pagar -->
            <AvisoPrazo v-if="!balcao" class="q-mt-sm" />
            <div v-if="subindo" class="text-caption text-grey-7 q-mt-sm">
              Aguarde, enviando os arquivos…
            </div>
          </q-form>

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
              v-if="etapa === 'paginas' && soAlgumas"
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
              v-else-if="etapa === 'paginas'"
              unelevated
              color="primary"
              size="lg"
              label="Continuar"
              class="col q-ml-sm"
              @click="escolherTodas"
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
              v-else-if="etapa === 'resumo'"
              unelevated
              color="primary"
              size="lg"
              :label="balcao ? 'Salvar pedido' : 'Enviar pedido'"
              type="submit"
              form="setor-resumo"
              class="col"
              :disable="!podeEnviar"
              :loading="sAtendimento.salvando"
            />
          </div>

          <!-- começar de novo, discreto, no fim de todas as etapas (embaixo do Enviar no resumo, e
               dos botões da montagem); o começo não tem o que abandonar -->
          <div v-if="etapa !== 'arquivos'" class="text-center q-mt-md">
            <q-btn flat no-caps color="grey-7" label="Começar de novo" @click="comecarDeNovo" />
          </div>

          <!-- o "Quero imprimir mais um" do resumo: fotos ou PDFs -->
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
                      computador: Arquivo › Salvar como › PDF; no celular: Compartilhar › Imprimir ›
                      salvar em PDF).
                    </q-item-label>
                  </q-item-section>
                </q-item>
              </q-list>
            </q-card>
          </q-dialog>
        </template>
      </template>

      <div v-else class="column items-center q-pa-xl">
        <q-spinner color="primary" size="40px" />
        <div v-if="abrindoBalcao.total" class="text-body2 text-grey-8 q-mt-sm">
          Abrindo o pedido ({{ abrindoBalcao.atual }} de {{ abrindoBalcao.total }})…
        </div>
      </div>
    </div>
  </q-page>
</template>
