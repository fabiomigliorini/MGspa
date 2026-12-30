// O desafio da selfie, na câmera da frente: olhar de frente, os gestos que o servidor sorteou
// (um de cada vez, na ordem) e olhar de frente de novo. Quem confere é o servidor (TASK-396): a
// cada passo a tela manda uma foto, e o servidor lê o rosto, a prova de vida e o gesto e diz o
// próximo passo (ou o que faltou). A Human daqui só guia a pessoa (o rosto no tamanho e no lugar
// certos, o gesto feito) para mandar a foto na hora certa. A foto do fim vai para o PDF como
// prova. É o mesmo desafio do ponto e do PDV (components/midia/MgDesafioRosto.vue).
import type { Ref } from 'vue'

export type EstadoDesafio = 'carregando' | 'lendo' | 'enviando' | 'confirmado' | 'erro'

const TEMPO_GESTO = 20000
// a foto que o servidor recusou: espera um pouco antes da próxima, para a pessoa ler a dica
const PAUSA_RECUSA = 1000

interface Opcoes {
  video: Readonly<Ref<HTMLVideoElement | null>>
  codigo: () => string
  gestos: () => string[]
  aoConfirmar: () => void
  // o código de 2 minutos venceu: quem chamou pede outro
  aoVencer: () => void
}

// o que o servidor responde a cada foto
interface RespostaQuadro {
  confirmado?: boolean
  passo?: string | null
  mensagem?: string | null
  situacao?: string
  message?: string
}

const espera = (ms: number) => new Promise(resolve => setTimeout(resolve, ms))

export function useDesafioRosto(o: Opcoes) {
  const { $api } = useNuxtApp()

  const estado = ref<EstadoDesafio>('carregando')
  // o passo de agora em passos: 0 é a frente, depois os gestos, e o último é a frente de novo
  const indice = ref(0)
  const dica = ref('')
  const mensagem = ref('')
  // recusado, vencido ou sem câmera: não adianta tentar de novo com este código
  const semVolta = ref(false)

  let stream: MediaStream | null = null
  let rodando = false
  // as medidas da foto de frente que o servidor aceitou: os gestos se medem contra ela
  let base: MedidasRosto | null = null
  let inicioPasso = 0
  let pausaAte = 0

  const passos = computed(() => ['frente', ...o.gestos(), 'final'])
  const passoAtual = computed(() => passos.value[indice.value] ?? 'frente')

  function falhar(texto: string, final = false) {
    estado.value = 'erro'
    mensagem.value = texto
    semVolta.value = final
  }

  function irPara(i: number) {
    indice.value = i
    inicioPasso = Date.now()
    estado.value = 'lendo'
  }

  function recomecar() {
    base = null
    dica.value = ''
    mensagem.value = ''
    semVolta.value = false
    pausaAte = 0
    irPara(0)
  }

  async function ligarCamera(): Promise<boolean> {
    try {
      stream = await navigator.mediaDevices.getUserMedia({
        audio: false,
        video: { facingMode: { ideal: 'user' }, width: { ideal: 640 }, height: { ideal: 480 } }
      })
      const video = o.video.value
      if (!rodando || !video) {
        desligarCamera()
        return false
      }
      video.srcObject = stream
      await video.play()
      return true
    } catch (erro) {
      falhar(
        (erro as { name?: string } | null)?.name === 'NotAllowedError'
          ? 'O navegador não deixou usar a câmera. Libere no cadeado da barra de endereço.'
          : 'Não consegui abrir a câmera.',
        true
      )
      return false
    }
  }

  function desligarCamera() {
    stream?.getTracks().forEach(t => t.stop())
    stream = null
  }

  // o que o servidor disse da foto: confirmado, o próximo passo, ou o que faltou nela
  async function responder(dados: RespostaQuadro, passo: string, medidas: MedidasRosto | null) {
    if (dados.confirmado) {
      estado.value = 'confirmado'
      dica.value = ''
      await espera(700)
      o.aoConfirmar()
      return
    }
    if (dados.situacao === 'recusado') {
      falhar(dados.mensagem || 'O rosto não conferiu.', true)
      return
    }
    if (dados.mensagem) {
      // o servidor manda começar de novo (o rosto mudou, a prova de vida não passou) ou repetir
      // o passo (o gesto ainda pequeno, o rosto perto demais)
      dica.value = dados.mensagem
      pausaAte = Date.now() + PAUSA_RECUSA
      if (dados.passo === 'frente') {
        base = null
        irPara(0)
      } else {
        estado.value = 'lendo'
      }
      return
    }
    if (passo === 'frente') base = medidas
    dica.value = ''
    irPara(Math.max(0, passos.value.indexOf(dados.passo ?? '')))
  }

  // a foto do passo vai para o servidor conferir
  async function enviar(video: HTMLVideoElement, passo: string, medidas: MedidasRosto | null) {
    estado.value = 'enviando'
    const foto = await fotografar(video)
    if (!foto) {
      estado.value = 'lendo'
      return
    }
    const corpo = new FormData()
    corpo.append('passo', passo)
    corpo.append('foto', foto, 'selfie.jpg')
    try {
      const dados = await $api<RespostaQuadro>(`v1/rosto/confirmacao/${o.codigo()}/quadro`, {
        method: 'POST',
        body: corpo
      })
      await responder(dados, passo, medidas)
    } catch (erro) {
      const e = erro as { statusCode?: number, data?: RespostaQuadro } | null
      const dados = e?.data ?? {}
      switch (e?.statusCode) {
        case 422:
          if ('confirmado' in dados) {
            // a foto que não deu: a mensagem e o que fazer
            await responder(dados, passo, medidas)
          } else {
            // recusado pelas tentativas, fotos demais para o código, aplicativo antigo
            falhar(dados.message || 'O rosto não conferiu.', true)
          }
          break
        case 409:
          // já conferida (o mesmo pedido duas vezes): vale
          estado.value = 'confirmado'
          o.aoConfirmar()
          break
        case 410:
          falhar(dados.message || 'O código venceu.', true)
          o.aoVencer()
          break
        case 404:
          falhar(dados.message || 'Este código não existe.', true)
          break
        default:
          falhar(dados.message || 'Não consegui falar com o servidor. Tente de novo.')
      }
    }
  }

  // um quadro da câmera: a foto vai quando o rosto está bom e o passo, feito
  async function ler() {
    const video = o.video.value
    if (!video || estado.value !== 'lendo' || Date.now() < pausaAte) return
    const passo = passoAtual.value
    const gesto = passo !== 'frente' && passo !== 'final'
    if (gesto && Date.now() - inicioPasso > TEMPO_GESTO) {
      falhar('Não percebi o gesto. Vamos de novo.')
      return
    }
    const r = await medirRosto(video)
    if (estado.value !== 'lendo' || passoAtual.value !== passo) return
    if (r.rostos === 0) {
      // virando, a Human pode perder o rosto por um instante: no gesto, espera o próximo quadro
      if (!gesto) dica.value = 'Não estou vendo o rosto'
      return
    }
    if (r.rostos > 1) {
      dica.value = 'Só você na frente da câmera'
      return
    }
    if (r.enquadramento) {
      dica.value = r.enquadramento
      return
    }
    if (!r.medidas) return
    if (!gesto && !deFrente(r.medidas)) {
      dica.value = 'Olhe bem de frente'
      return
    }
    if (gesto && !cumpriuGesto(passo, base, r.medidas)) return
    await enviar(video, passo, r.medidas)
  }

  async function rodar() {
    while (rodando) {
      try {
        await ler()
      } catch (erro) {
        console.error(erro)
      }
      await espera(estado.value === 'lendo' && indice.value > 0 ? 30 : 150)
    }
  }

  // o gesto i (0 é o primeiro) já passou; é o de agora
  const feito = (i: number) => estado.value === 'confirmado' || indice.value > i + 1
  const agora = (i: number) => estado.value !== 'confirmado' && indice.value === i + 1

  onMounted(async () => {
    rodando = true
    try {
      await carregarHuman()
    } catch {
      falhar('Não consegui carregar o reconhecimento do rosto. Confira a internet.', true)
      return
    }
    if (!rodando || !(await ligarCamera())) return
    recomecar()
    void rodar()
  })

  onBeforeUnmount(() => {
    rodando = false
    desligarCamera()
  })

  // outro desafio (o código venceu e quem chamou pediu outro): começa de novo
  watch(o.codigo, () => {
    if (stream) recomecar()
  })

  return { estado, passoAtual, dica, mensagem, semVolta, feito, agora, recomecar }
}
