<script setup>
import { ref, computed } from 'vue'
import { formataNumero, formataReal } from '@components/formatters'
import PreviaArquivo from 'components/atendimento/PreviaArquivo.vue'

// Um trabalho do pedido de cópias (TASK-323/324): um arquivo por card, no estilo do card do Quasar
// (TASK-331). No topo, a prévia de ponta a ponta; o botão redondo, metade sobre ela, diz quantas
// cópias (azul uma, vermelho mais de uma) e abre o arquivo para imprimir. Embaixo, o nome, o que
// fazer em destaque e a conta do preço; no rodapé, a troca de página e o total. O que foge do
// comum (colorido, frente e verso, encadernação, plastificação) vem em cor; o comum, em contorno
// cinza. A conta é a do "Gerar negócio": os produtos, as quantidades e os preços de agora.
const props = defineProps({
  arquivo: { type: Object, required: true },
  numero: { type: Number, required: true },
  total: { type: Number, required: true },
})

const pagina = ref(1)
const paginas = ref(0)

const copias = computed(() => props.arquivo.instrucoes.copias || 1)
const motivoImprimir = computed(() => {
  if (props.arquivo.apagado) return 'Arquivo apagado'
  if (!props.arquivo.url) return 'Sem o arquivo'
  return null
})
</script>

<template>
  <q-card flat bordered class="column no-wrap overflow-hidden">
    <!-- a prévia: o clique abre o arquivo para imprimir -->
    <div class="bg-grey-3 row justify-center items-center q-pa-md" style="min-height: 232px">
      <PreviaArquivo
        v-if="!arquivo.apagado"
        v-model:pagina="pagina"
        :url="arquivo.url"
        :tipo="arquivo.tipo"
        :altura="200"
        @total="paginas = $event"
      />
      <div v-else class="column items-center justify-center text-grey-6">
        <q-icon name="delete_outline" size="40px" color="grey-5" />
        <div class="text-caption q-mt-sm">Arquivo apagado</div>
      </div>
    </div>

    <q-card-section class="relative-position col">
      <!-- quantas cópias; o toque abre o arquivo para imprimir -->
      <div class="absolute" style="top: 0; right: 12px; transform: translateY(-50%)">
        <q-btn
          fab
          no-caps
          :color="copias > 1 ? 'red-6' : 'primary'"
          :href="arquivo.url || undefined"
          target="_blank"
          :disable="!!motivoImprimir"
        >
          <div class="column items-center" style="line-height: 1">
            <span class="text-h6 text-weight-bold" style="line-height: 1">{{ copias }}</span>
            <span class="text-caption" style="line-height: 1.2">
              {{ copias > 1 ? 'cópias' : 'cópia' }}
            </span>
          </div>
        </q-btn>
        <q-tooltip>{{ motivoImprimir || 'Abrir o arquivo para imprimir' }}</q-tooltip>
      </div>

      <!-- o arquivo -->
      <div class="text-subtitle1 ellipsis" style="padding-right: 64px">
        {{ arquivo.nome }}
        <q-tooltip>{{ arquivo.nome }}</q-tooltip>
      </div>
      <div class="text-caption text-grey-7">
        {{ arquivo.paginas }} {{ arquivo.paginas == 1 ? 'página' : 'páginas' }} · Trabalho
        {{ numero }} de {{ total }}
      </div>

      <!-- o que fazer (as cópias estão no botão redondo) -->
      <div class="row items-center q-mt-xs">
        <q-chip square outline size="sm" color="grey-8" icon="description">
          {{ arquivo.instrucoes.papel }}
        </q-chip>
        <template v-if="arquivo.instrucoes.temcor">
          <q-chip
            v-if="arquivo.instrucoes.cor"
            square
            size="sm"
            color="orange-8"
            text-color="white"
            icon="palette"
          >
            <template v-if="arquivo.instrucoes.paginascor">
              Colorido só nas páginas {{ arquivo.instrucoes.paginascor }}
            </template>
            <template v-else>Colorido</template>
          </q-chip>
          <q-chip
            v-if="arquivo.instrucoes.paginascor"
            square
            outline
            size="sm"
            color="grey-8"
            icon="contrast"
          >
            As outras em preto e branco
          </q-chip>
          <q-chip v-else square outline size="sm" color="grey-8" icon="contrast">
            Preto e branco
          </q-chip>
        </template>
        <q-chip
          v-if="arquivo.instrucoes.frenteverso"
          square
          size="sm"
          color="indigo"
          text-color="white"
          icon="flip"
        >
          Frente e verso
        </q-chip>
        <q-chip v-else square outline size="sm" color="grey-8" icon="crop_portrait">
          Só frente
        </q-chip>
        <q-chip
          v-for="acabamento in arquivo.instrucoes.acabamentos"
          :key="acabamento"
          square
          size="sm"
          color="deep-orange"
          text-color="white"
          :icon="acabamento === 'Plastificação' ? 'layers' : 'menu_book'"
        >
          {{ acabamento }}
        </q-chip>
      </div>

      <!-- como chegou no preço -->
      <q-list v-if="arquivo.conta" class="q-mt-xs">
        <q-item v-for="(item, i) in arquivo.conta.itens" :key="i" class="q-px-none">
          <q-item-section>
            <q-item-label>{{ item.produto }}</q-item-label>
            <q-item-label caption>
              {{ formataNumero(item.quantidade, 0) }} × {{ formataReal(item.preco) }}
              <template v-if="i === 0 && arquivo.conta.copias > 1">
                ({{ arquivo.conta.paginas }}
                {{ arquivo.conta.paginas == 1 ? 'página' : 'páginas' }} ×
                {{ arquivo.conta.copias }} cópias)
              </template>
            </q-item-label>
          </q-item-section>
          <q-item-section v-if="arquivo.conta.itens.length > 1" side>
            <q-item-label class="text-grey-9">{{ formataReal(item.total) }}</q-item-label>
          </q-item-section>
        </q-item>
      </q-list>
      <div v-if="arquivo.conta?.erro" class="text-caption text-red-6">
        {{ arquivo.conta.erro }}
      </div>
    </q-card-section>

    <!-- a troca de página e o total do trabalho -->
    <q-separator />
    <q-card-actions class="q-px-md no-wrap">
      <template v-if="paginas > 1">
        <q-btn
          flat
          dense
          round
          size="sm"
          color="grey-7"
          icon="chevron_left"
          :disable="pagina <= 1"
          @click="pagina--"
        />
        <span class="text-caption text-grey-7">{{ pagina }}/{{ paginas }}</span>
        <q-btn
          flat
          dense
          round
          size="sm"
          color="grey-7"
          icon="chevron_right"
          :disable="pagina >= paginas"
          @click="pagina++"
        />
      </template>
      <q-space />
      <span class="text-subtitle1 text-primary text-weight-bold">
        {{ formataReal(arquivo.conta ? arquivo.conta.valor : arquivo.valor) }}
        <q-tooltip>Total do trabalho</q-tooltip>
      </span>
    </q-card-actions>
  </q-card>
</template>
