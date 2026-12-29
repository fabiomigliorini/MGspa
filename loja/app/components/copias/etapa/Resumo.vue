<script setup lang="ts">
// O fim do pedido: os dados do cliente, se está na loja e se é preferencial, o pedido inteiro
// para conferir, o total e o Enviar. No balcão, só o pedido, o total e o Salvar: o nome e as
// observações mudam pelo card do cliente, no PDV, e a fila é a da senha.
import type { FormError } from '@nuxt/ui'
import type { OpcaoEscolha } from '../Escolha.vue'

const pedido = usePedidoCopias()
const {
  setor, senha, balcao, ordem, montagens, preferencial, naLoja, dados,
  orcamento, calculando, subindo, podeEnviar, enviando, enviarPedido, adicionar
} = pedido
const presencas = usePresencas()
const { escolherFotos, escolherPdfs } = useSeletorArquivos(arquivos => void adicionar(arquivos))

// os arquivos na ordem do pedido, e no fim a montagem que ainda falta montar
const arquivos = computed(() => [...ordem.value, ...montagens.value.filter(m => !m.arquivo)])

// ---- seus dados
// a máscara devolve o mesmo texto quando o que entrou não vale (letra, o 12º número): sem mudar o
// valor, o campo não redesenha, e o que foi digitado sai à mão
const campoCelular = useTemplateRef('campoCelular')
const celular = computed({
  get: () => dados.value.celular,
  set: (v: string) => {
    const texto = mascaraCelular(v)
    dados.value.celular = texto
    const el = campoCelular.value?.inputRef
    if (el && el.value !== texto) el.value = texto
  }
})

// O CNPJ novo tem letras. O teclado de números é o de quase todos (CPF e CNPJ antigo); o botão
// do campo troca para o de letras e volta. O celular só troca o teclado quando o campo foca de
// novo: o toque no botão não tira o foco, e o campo sai e volta na hora. As letras aparecem em
// maiúscula pela classe do campo e vão em maiúscula no envio: trocar o valor enquanto digita leva o
// cursor para o fim e, no teclado do Android, repete letras
const tecladoLetras = ref(false)
const campoDocumento = useTemplateRef('campoDocumento')
function trocarTeclado() {
  tecladoLetras.value = !tecladoLetras.value
  const el = campoDocumento.value?.inputRef
  if (!el) return
  void nextTick(() => {
    el.blur()
    el.focus()
  })
}

function validar(d: DadosCliente): FormError[] {
  const erros: FormError[] = []
  if (balcao) return erros
  if (d.nome.trim().length < 2) erros.push({ name: 'nome', message: 'Informe o seu nome' })
  if (digitos(d.celular).length < 10) erros.push({ name: 'celular', message: 'Celular com DDD: (66) 99999-9999' })
  if (!documentoValido(d.cnpj)) erros.push({ name: 'cnpj', message: 'CPF com 11 números ou CNPJ com 14' })
  return erros
}

// ---- onde está e a fila
const ondeEsta: OpcaoEscolha[] = [
  { value: 'depois', label: 'Vou buscar depois', icon: 'i-lucide-clock', linhas: ['Na loja, toque em "Já estou na loja"'] },
  { value: 'loja', label: 'Estou na loja', icon: 'i-lucide-store', linhas: ['Entra na fila ao enviar'] }
]
const modeloOndeEsta = computed({
  get: () => (naLoja.value === null ? undefined : naLoja.value ? 'loja' : 'depois'),
  set: (v) => {
    naLoja.value = v === 'loja'
  }
})

const filas: OpcaoEscolha[] = [
  { value: 'normal', label: 'Atendimento normal', icon: 'i-lucide-ticket', linhas: ['Todos os outros atendimentos'] },
  { value: 'preferencial', label: 'Sou preferencial', icon: 'i-lucide-accessibility' }
]
const modeloFila = computed({
  get: () => (preferencial.value === null ? undefined : preferencial.value ? 'preferencial' : 'normal'),
  set: (v) => {
    preferencial.value = v === 'preferencial'
  }
})

// ---- adicionar mais um
const adicionando = ref(false)
function escolher(qual: 'fotos' | 'pdfs') {
  adicionando.value = false
  if (qual === 'fotos') escolherFotos()
  else escolherPdfs()
}

// ---- a mensagem do total
const NOMES_FILA = { rapido: 'fila rápida', normal: 'fila normal', preferencial: 'fila preferencial' }

const mensagem = computed(() => {
  const o = orcamento.value
  if (o?.erro) return { texto: o.erro, erro: true }
  if (!o || calculando.value) return null
  const fila = NOMES_FILA[o.fila]
  if (balcao) return { texto: `O pedido fica na senha ${balcao.atendimento.senha}: o lugar na fila não muda.`, erro: false }
  let texto: string
  if (senha.value) {
    texto = senha.value.situacao === 'fila' && senha.value.fila === 'normal' && o.fila === 'rapido'
      ? `Você passa para a fila rápida com a mesma senha${senha.value.senha ? ` ${senha.value.senha}` : ''}, sem perder o tempo que já esperou.`
      : `O pedido fica na sua senha${senha.value.senha ? ` ${senha.value.senha}` : ''}: a sua vez continua a mesma.`
  } else if (!naLoja.value) {
    texto = `Quando chegar na loja, toque em "Já estou na loja" na página do pedido para entrar na ${fila}.`
  } else {
    const presenca = presencas.valida(setor.value.codsetor)
    texto = `Você entra na ${fila}.` + (presenca
      ? ` Como você já está na loja, o pedido entra na fila assim que enviar, com a espera contada desde as ${formataHora(presenca.expira - 3600)}.`
      : ' Como você já está na loja, o pedido entra na fila assim que enviar.')
  }
  return { texto: `${texto} O atendente confere o valor no balcão.`, erro: false }
})
</script>

<template>
  <UForm
    :state="dados"
    :validate="validar"
    :validate-on="['input', 'change']"
    class="space-y-5"
    @submit="enviarPedido"
  >
    <UCard v-if="!balcao">
      <template #header>
        <h2 class="font-semibold text-highlighted">
          Seus dados
        </h2>
      </template>
      <div class="space-y-4">
        <UFormField
          label="Nome"
          name="nome"
        >
          <UInput
            v-model="dados.nome"
            autocomplete="name"
            :maxlength="100"
            :autofocus="!dados.nome"
            size="lg"
            class="w-full"
          />
        </UFormField>
        <UFormField
          label="Celular"
          name="celular"
        >
          <UInput
            ref="campoCelular"
            v-model="celular"
            type="tel"
            inputmode="tel"
            autocomplete="tel"
            size="lg"
            class="w-full"
          />
        </UFormField>
        <UFormField
          label="CPF ou CNPJ (opcional, para a nota)"
          name="cnpj"
        >
          <UInput
            ref="campoDocumento"
            v-model="dados.cnpj"
            :inputmode="tecladoLetras ? 'text' : 'numeric'"
            autocapitalize="characters"
            :maxlength="18"
            size="lg"
            class="w-full"
            :ui="{ base: 'uppercase', trailing: 'pe-1.5' }"
          >
            <template #trailing>
              <UButton
                :label="tecladoLetras ? '123' : 'ABC'"
                :aria-label="tecladoLetras ? 'Teclado de números' : 'Teclado com letras'"
                color="primary"
                variant="soft"
                tabindex="-1"
                @pointerdown.prevent
                @click="trocarTeclado"
              />
            </template>
          </UInput>
        </UFormField>
      </div>
    </UCard>

    <template v-if="!senha && !balcao">
      <CopiasEscolha
        v-model="modeloOndeEsta"
        :opcoes="ondeEsta"
      />
      <CopiasEscolha
        v-model="modeloFila"
        :opcoes="filas"
        dica="O atendente pode conferir o preferencial no balcão."
      />
    </template>

    <div class="space-y-3">
      <h2 class="text-lg font-semibold text-highlighted">
        Confira o pedido
      </h2>
      <CopiasCardArquivo
        v-for="(item, i) in arquivos"
        :key="item.chave"
        :item="item"
        :numero="i + 1"
      />
      <UButton
        label="Quero imprimir mais um"
        icon="i-lucide-plus"
        color="neutral"
        variant="outline"
        size="lg"
        block
        @click="adicionando = true"
      />
    </div>

    <UFormField
      v-if="!balcao"
      label="Observação para o atendente (opcional)"
      name="observacoes"
    >
      <UTextarea
        v-model="dados.observacoes"
        :maxlength="500"
        :rows="2"
        autoresize
        class="w-full"
      />
    </UFormField>

    <div class="space-y-2">
      <UCard :ui="{ body: 'flex items-center justify-between' }">
        <span class="font-semibold text-highlighted">Total estimado</span>
        <UIcon
          v-if="calculando || subindo"
          name="i-lucide-loader-circle"
          class="size-5 animate-spin text-muted"
        />
        <span
          v-else
          class="text-lg font-semibold text-highlighted"
        >{{ formataMoeda(orcamento?.valor) }}</span>
      </UCard>
      <p
        v-if="mensagem"
        class="text-sm"
        :class="mensagem.erro ? 'text-error' : 'text-muted'"
      >
        {{ mensagem.texto }}
      </p>
    </div>

    <UAlert
      v-if="!balcao"
      icon="i-lucide-clock"
      color="neutral"
      variant="subtle"
      description="O prazo de entrega é definido pela equipe. Pedidos enviados perto do horário de fechamento podem ficar para o próximo turno, e trabalhos grandes podem não ficar prontos nem no dia seguinte."
    />

    <p
      v-if="subindo"
      class="text-sm text-center text-muted"
    >
      Aguarde, enviando os arquivos…
    </p>

    <UButton
      type="submit"
      :label="balcao ? 'Salvar pedido' : 'Enviar pedido'"
      size="xl"
      block
      :loading="enviando"
      :disabled="!podeEnviar"
    />

    <UDrawer
      v-model:open="adicionando"
      title="Adicionar o quê?"
    >
      <template #body>
        <div class="grid gap-3 sm:grid-cols-2">
          <CopiasQuadro
            icone="i-copias-fotos"
            titulo="Fotos"
            descricao="Da galeria, várias de uma vez, montadas em folhas de fotos"
            @click="escolher('fotos')"
          />
          <CopiasQuadro
            icone="i-lucide-file-text"
            titulo="PDFs"
            descricao="Vários de uma vez. Word, PowerPoint ou Excel: salve como PDF antes (no computador: Arquivo › Salvar como › PDF; no celular: Compartilhar › Imprimir › salvar em PDF)."
            @click="escolher('pdfs')"
          />
        </div>
      </template>
    </UDrawer>
  </UForm>
</template>
