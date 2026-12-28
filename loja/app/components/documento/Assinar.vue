<script setup lang="ts">
// O Assinar da página do documento: o quadro em tela cheia no celular (de lado com o celular em
// pé, para assinar com ele deitado) e numa janela no computador, depois a selfie e, conferida, a
// assinatura gravada.
const props = defineProps<{
  nome: string
  titulo: string
  pedirSelfie: () => Promise<DesafioSelfie>
  assinar: (assinatura: string, codigo: string) => Promise<void>
}>()

const toast = useToast()

// no computador (mouse), o quadro abre numa janela e nunca gira
const mouse = useMediaQuery('(pointer: fine)')

const quadro = ref(false)
useTravaZoom(quadro)
const girado = ref(false)
const vazio = ref(true)
const quadroRef = useTemplateRef<{ svg: () => string }>('quadroRef')
let desenho = ''

function abrirQuadro() {
  girado.value = !mouse.value && window.innerHeight > window.innerWidth
  vazio.value = true
  quadro.value = true
}

function confirmarQuadro() {
  desenho = quadroRef.value?.svg() ?? ''
  quadro.value = false
  void novaSelfie()
}

const selfie = ref<DesafioSelfie | null>(null)
const assinando = ref(false)

async function novaSelfie() {
  try {
    selfie.value = await props.pedirSelfie()
  } catch (erro) {
    toast.add({ title: mensagemErro(erro, 'Não consegui preparar a selfie. Tente de novo.'), color: 'error', duration: 6000 })
  }
}

async function gravar() {
  if (!selfie.value || assinando.value) return
  assinando.value = true
  try {
    await props.assinar(desenho, selfie.value.codigo)
    toast.add({ title: 'Pronto, você assinou.', color: 'success' })
  } catch (erro) {
    toast.add({ title: mensagemErro(erro, 'Não consegui gravar a assinatura. Tente de novo.'), color: 'error', duration: 6000 })
  } finally {
    selfie.value = null
    assinando.value = false
  }
}

function fecharSelfie(aberta: boolean) {
  if (!aberta && !assinando.value) selfie.value = null
}
</script>

<template>
  <div class="space-y-3">
    <p class="text-sm text-center text-muted">
      {{ mouse
        ? 'Ao clicar em Assinar, abre o quadro para assinar com o mouse.'
        : 'Ao tocar em Assinar, abre o quadro para assinar com o celular deitado.' }}
    </p>
    <UButton
      label="Assinar"
      icon="i-lucide-pen-line"
      size="xl"
      block
      @click="abrirQuadro"
    />

    <Teleport to="body">
      <div
        v-if="quadro && !mouse"
        class="fixed z-50 flex flex-col gap-2 p-4 bg-default"
        :class="girado
          ? 'top-0 left-0 w-dvh h-[100vw] origin-top-left [transform:rotate(90deg)_translateY(-100%)]'
          : 'inset-0'"
      >
        <div class="min-w-0">
          <p class="text-lg font-semibold text-highlighted truncate">
            {{ nome }}
          </p>
          <p class="text-sm text-muted truncate">
            {{ titulo }}
          </p>
        </div>
        <DocumentoQuadro
          ref="quadroRef"
          v-model:vazio="vazio"
          :girado="girado"
          class="flex-1 min-h-0"
        />
        <div class="flex items-center gap-2">
          <p class="flex-1 text-sm text-muted">
            Em seguida, o celular pede uma selfie para confirmar que é você.
          </p>
          <UButton
            label="Cancelar"
            color="neutral"
            variant="ghost"
            @click="quadro = false"
          />
          <UButton
            label="Confirmar"
            icon="i-lucide-pen-line"
            :disabled="vazio"
            @click="confirmarQuadro"
          />
        </div>
      </div>
    </Teleport>

    <UModal
      :open="quadro && mouse"
      :title="nome"
      :description="titulo"
      :ui="{ content: 'sm:max-w-2xl' }"
      @update:open="quadro = $event"
    >
      <template #body>
        <DocumentoQuadro
          ref="quadroRef"
          v-model:vazio="vazio"
          mouse
        />
      </template>
      <template #footer>
        <p class="flex-1 text-sm text-muted">
          Em seguida, o computador pede uma selfie pela câmera para confirmar que é você.
        </p>
        <UButton
          label="Cancelar"
          color="neutral"
          variant="ghost"
          @click="quadro = false"
        />
        <UButton
          label="Confirmar"
          icon="i-lucide-pen-line"
          :disabled="vazio"
          @click="confirmarQuadro"
        />
      </template>
    </UModal>

    <UModal
      :open="!!selfie"
      title="Confirme que é você"
      :dismissible="!assinando"
      @update:open="fecharSelfie"
    >
      <template #body>
        <div
          v-if="assinando"
          class="flex flex-col items-center gap-3 py-8"
        >
          <UIcon
            name="i-lucide-loader-circle"
            class="size-12 animate-spin text-primary"
          />
          <p class="text-sm text-muted">
            Gravando a assinatura…
          </p>
        </div>
        <DocumentoSelfie
          v-else-if="selfie"
          :codigo="selfie.codigo"
          :gestos="selfie.gestos"
          @confirmou="gravar"
          @vencido="novaSelfie"
        />
      </template>
      <template #footer>
        <UButton
          label="Cancelar"
          color="neutral"
          variant="ghost"
          :disabled="assinando"
          class="ms-auto"
          @click="selfie = null"
        />
      </template>
    </UModal>
  </div>
</template>
