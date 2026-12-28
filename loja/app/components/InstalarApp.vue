<script setup lang="ts">
// O convite para instalar o app (TASK-382): um cartão no rodapé, 3 segundos depois de abrir as
// cópias. Onde o navegador deixa instalar (Chrome no Android e no computador), o Instalar abre a
// janela de instalação dele; no iPhone, que não deixa, o cartão ensina o caminho pelo
// Compartilhar. O Agora não, o Entendi do iPhone e o cancelar da janela do navegador escondem o
// cartão por 7 dias neste navegador. Quem abriu pelo app instalado não vê.
const SETE_DIAS = 7 * 24 * 60 * 60 * 1000

const { aviso } = useInstalarApp()
const adiado = useLocalStorage('instalar:adiado', 0)
const passou = useTimeout(3000)

const noApp = window.matchMedia('(display-mode: standalone)').matches
  || (navigator as Navigator & { standalone?: boolean }).standalone === true
// o iPad se apresenta como Mac: o que o separa do Mac é a tela de toque
const iphone = /iPhone|iPad|iPod/.test(navigator.userAgent)
  || (navigator.userAgent.includes('Macintosh') && navigator.maxTouchPoints > 1)

const visivel = computed(() => passou.value
  && !noApp
  && Date.now() - adiado.value >= SETE_DIAS
  && (aviso.value !== null || iphone))

function adiar() {
  adiado.value = Date.now()
}

async function instalar() {
  const evento = aviso.value
  if (!evento) {
    return
  }
  aviso.value = null
  await evento.prompt()
  const { outcome } = await evento.userChoice
  if (outcome === 'dismissed') {
    adiar()
  }
}
</script>

<template>
  <Transition
    enter-active-class="transition duration-300 ease-out"
    enter-from-class="translate-y-4 opacity-0"
    leave-active-class="transition duration-200 ease-in"
    leave-to-class="translate-y-4 opacity-0"
  >
    <div
      v-if="visivel"
      class="fixed inset-x-3 bottom-3 z-50 mx-auto max-w-md rounded-lg bg-elevated p-4 pb-3 shadow-lg ring ring-default"
    >
      <div class="flex items-center gap-3">
        <img
          src="/icons/icon-192x192.png"
          alt=""
          class="size-11 shrink-0 rounded-lg"
        >
        <div>
          <p class="font-semibold text-highlighted">
            Instale o app da MG Papelaria
          </p>
          <p
            v-if="iphone"
            class="text-sm text-muted"
          >
            Toque em Compartilhar
            <UIcon
              name="i-lucide-share"
              class="size-4 align-text-bottom"
            />
            e depois em Adicionar à Tela de Início.
          </p>
          <p
            v-else
            class="text-sm text-muted"
          >
            Peça cópias e acompanhe a sua vez com um toque, direto da tela inicial.
          </p>
        </div>
      </div>

      <div class="mt-3 flex justify-end gap-2">
        <UButton
          v-if="iphone"
          label="Entendi"
          @click="adiar"
        />
        <template v-else>
          <UButton
            label="Agora não"
            color="neutral"
            variant="ghost"
            @click="adiar"
          />
          <UButton
            label="Instalar"
            @click="instalar"
          />
        </template>
      </div>
    </div>
  </Transition>
</template>
