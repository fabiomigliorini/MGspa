// O convite para instalar o app (TASK-382). O Chrome avisa uma vez por carga de página, logo no
// começo, que dá para instalar (o evento beforeinstallprompt): o plugin instalar.client.ts guarda
// o aviso aqui, e o cartão InstalarApp abre com ele a janela de instalação do navegador. O aviso
// abre a janela uma vez só; depois de usado, sai.
export interface AvisoInstalar extends Event {
  prompt: () => Promise<void>
  userChoice: Promise<{ outcome: 'accepted' | 'dismissed' }>
}

const aviso = shallowRef<AvisoInstalar | null>(null)

export function useInstalarApp() {
  return { aviso }
}
