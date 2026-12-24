// O desafio da selfie, na câmera da frente: olhar de frente, os gestos que o servidor sorteou
// (um de cada vez, na ordem) e olhar de frente de novo. A Human confere cada passo aqui; no fim,
// a assinatura do rosto vai para o servidor, que compara com o rosto da galeria da pessoa. Quem
// assina documento manda junto a foto do fim, que vai para o PDF como prova, com ou sem rosto
// marcado na galeria. Os limites são os do ponto e do PDV (components/midia/MgDesafioRosto.vue).
import type { Ref } from 'vue'

export type Gesto = 'piscar' | 'esquerda' | 'direita' | 'cima'
export type EstadoDesafio = 'carregando' | 'frente' | 'gesto' | 'final' | 'conferindo' | 'confirmado' | 'erro'

const REAL_MIN = 0.5 // antispoof: rosto de verdade, não foto de foto
const VIVO_MIN = 0.5 // prova de vida
const FRENTE_MAX = 0.12 // de frente: o nariz quase no meio dos olhos
const VIRADA_MIN = 0.15 // virar o rosto: uns 25 graus
const LEVANTAR_MIN = 0.1 // levantar a cabeça: uns 15 graus
const FECHADO = 0.7 // piscar: os olhos abaixo de 70% da maior abertura vista no passo…
const ABERTO = 0.8 // …e abertos de novo
const MESMO_ROSTO = 0.55 // o rosto do fim é o mesmo do começo (a régua do servidor)
const TEMPO_GESTO = 20000

export const PASSOS: Record<Gesto, { icone: string, texto: string, curto: string }> = {
  piscar: { icone: 'i-lucide-eye-off', texto: 'Pisque os olhos devagar', curto: 'Piscar' },
  esquerda: { icone: 'i-lucide-arrow-left', texto: 'Vire o rosto para a sua esquerda', curto: 'Esquerda' },
  direita: { icone: 'i-lucide-arrow-right', texto: 'Vire o rosto para a sua direita', curto: 'Direita' },
  cima: { icone: 'i-lucide-arrow-up', texto: 'Levante a cabeça', curto: 'Levantar' }
}

interface Opcoes {
  video: Readonly<Ref<HTMLVideoElement | null>>
  codigo: () => string
  gestos: () => string[]
  foto: boolean
  aoConfirmar: () => void
  // o código de 2 minutos venceu: quem chamou pede outro
  aoVencer: () => void
}

const espera = (ms: number) => new Promise(resolve => setTimeout(resolve, ms))

export function useDesafioRosto(o: Opcoes) {
  const { $api } = useNuxtApp()

  const estado = ref<EstadoDesafio>('carregando')
  const indice = ref(0)
  const dica = ref('')
  const mensagem = ref('')
  // recusado, vencido ou sem câmera: não adianta tentar de novo com este código
  const semVolta = ref(false)

  let stream: MediaStream | null = null
  let rodando = false
  let base: MedidasRosto | null = null
  let assinaturaInicio: number[] | null = null
  let inicioGesto = 0
  let fechou = false
  // a maior abertura dos olhos no passo do piscar: a régua dele, medida com o modelo dos olhos
  let aberto = 0

  const gestoAtual = computed(() => o.gestos()[indice.value])

  function falhar(texto: string, final = false) {
    estado.value = 'erro'
    mensagem.value = texto
    semVolta.value = final
  }

  function recomecar() {
    base = null
    assinaturaInicio = null
    fechou = false
    aberto = 0
    indice.value = 0
    dica.value = ''
    mensagem.value = ''
    semVolta.value = false
    estado.value = 'frente'
  }

  function comecarGesto() {
    fechou = false
    aberto = 0
    dica.value = ''
    inicioGesto = Date.now()
    estado.value = 'gesto'
  }

  function cumpriu(gesto: string | undefined, m: MedidasRosto): boolean {
    if (!base) return false
    switch (gesto) {
      case 'piscar':
        aberto = Math.max(aberto, m.olhos)
        if (m.olhos < aberto * FECHADO) fechou = true
        return fechou && m.olhos > aberto * ABERTO
      case 'esquerda':
        return m.virada - base.virada >= VIRADA_MIN
      case 'direita':
        return base.virada - m.virada >= VIRADA_MIN
      case 'cima':
        return base.inclinacao - m.inclinacao >= LEVANTAR_MIN
      default:
        return false
    }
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

  // o quadro da câmera como JPEG, sem o espelho da tela
  function fotografar(video: HTMLVideoElement): string | undefined {
    const canvas = document.createElement('canvas')
    canvas.width = video.videoWidth
    canvas.height = video.videoHeight
    canvas.getContext('2d')?.drawImage(video, 0, 0)
    return canvas.toDataURL('image/jpeg', 0.85)
  }

  async function conferir(assinatura: number[], video: HTMLVideoElement) {
    const foto = o.foto ? fotografar(video) : undefined
    estado.value = 'conferindo'
    try {
      await $api(`v1/rosto/confirmacao/${o.codigo()}/desafio`, {
        method: 'POST',
        body: { assinatura, modelo: MODELO_ROSTO, foto }
      })
      estado.value = 'confirmado'
      await espera(700)
      o.aoConfirmar()
    } catch (erro) {
      const e = erro as { statusCode?: number, data?: { message?: string, mensagem?: string, situacao?: string } } | null
      const dados = e?.data ?? {}
      switch (e?.statusCode) {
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
        case 422:
          falhar(dados.mensagem || dados.message || 'O rosto não conferiu.', dados.situacao === 'recusado')
          break
        default:
          falhar('Não consegui falar com o servidor. Tente de novo.')
      }
    }
  }

  // um quadro da câmera, conforme o passo
  async function ler() {
    const video = o.video.value
    if (!video) return
    if (estado.value === 'frente' || estado.value === 'final') {
      const r = await assinaturaDoRosto(video)
      if (estado.value !== 'frente' && estado.value !== 'final') return
      if (r.rostos === 0) {
        dica.value = 'Não estou vendo o rosto'
        return
      }
      if (r.rostos > 1) {
        dica.value = 'Só você na frente da câmera'
        return
      }
      if (!r.assinatura || !r.medidas || r.real < REAL_MIN || r.vivo < VIVO_MIN) {
        dica.value = 'Aproxime o rosto e procure um lugar com luz'
        return
      }
      if (Math.abs(r.medidas.virada) > FRENTE_MAX) {
        dica.value = 'Olhe bem de frente'
        return
      }
      if (estado.value === 'frente') {
        base = r.medidas
        assinaturaInicio = r.assinatura
        indice.value = 0
        comecarGesto()
        return
      }
      if (semelhancaRosto(assinaturaInicio, r.assinatura) < MESMO_ROSTO) {
        falhar('O rosto mudou no meio. Vamos de novo.')
        return
      }
      await conferir(r.assinatura, video)
      return
    }
    if (estado.value === 'gesto') {
      if (Date.now() - inicioGesto > TEMPO_GESTO) {
        falhar('Não percebi o gesto. Vamos de novo.')
        return
      }
      const r = await medirRosto(video, { olhos: gestoAtual.value === 'piscar' })
      if (estado.value !== 'gesto') return
      if (r.rostos > 1) {
        falhar('Apareceu outro rosto. Vamos de novo.')
        return
      }
      // virando, a Human pode perder o rosto por um instante: espera o próximo quadro
      if (!r.medidas) return
      if (cumpriu(gestoAtual.value, r.medidas)) {
        if (indice.value + 1 < o.gestos().length) {
          indice.value++
          comecarGesto()
        } else {
          dica.value = ''
          estado.value = 'final'
        }
      }
    }
  }

  async function rodar() {
    while (rodando) {
      try {
        await ler()
      } catch (erro) {
        console.error(erro)
      }
      await espera(estado.value === 'gesto' ? 30 : 150)
    }
  }

  // o passo i já passou
  function feito(i: number): boolean {
    return ['final', 'conferindo', 'confirmado'].includes(estado.value)
      || (estado.value === 'gesto' && i < indice.value)
  }

  onMounted(async () => {
    rodando = true
    try {
      await carregarHuman()
      await carregarOlhos()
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

  return { estado, indice, dica, mensagem, semVolta, gestoAtual, feito, recomecar }
}
