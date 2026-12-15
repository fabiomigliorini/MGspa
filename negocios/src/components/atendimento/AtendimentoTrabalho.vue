<script setup>
import { formataNumero, formataReal } from '@components/formatters'
import PreviaArquivo from 'components/atendimento/PreviaArquivo.vue'

// Um trabalho do pedido de cópias (TASK-323/324): um arquivo, com a prévia ao lado, o que fazer
// em destaque e a conta do preço. O que foge do comum (colorido, frente e verso, mais de uma
// cópia, encadernação, plastificação) vem em cor; o comum, em contorno cinza. A conta é a do
// "Gerar negócio": os produtos, as quantidades e os preços de agora.
defineProps({
  arquivo: { type: Object, required: true },
  numero: { type: Number, required: true },
  total: { type: Number, required: true },
})
</script>

<template>
  <q-card flat bordered>
    <q-item-label header>Trabalho {{ numero }} de {{ total }}</q-item-label>
    <div class="row q-col-gutter-md q-px-md q-pb-md">
      <!-- a prévia: o clique abre o arquivo para imprimir -->
      <div class="col-12 col-sm-4">
        <PreviaArquivo
          v-if="!arquivo.apagado"
          :url="arquivo.url"
          :tipo="arquivo.tipo"
          :altura="300"
        />
        <div v-else class="column items-center justify-center text-grey-6 q-pa-lg">
          <q-icon name="delete_outline" size="40px" color="grey-5" />
          <div class="text-caption q-mt-sm">Arquivo apagado</div>
        </div>
      </div>

      <div class="col-12 col-sm-8">
        <!-- o arquivo -->
        <div class="row items-center no-wrap">
          <q-icon
            :name="arquivo.tipo == 'pdf' ? 'picture_as_pdf' : 'image'"
            color="grey-6"
            size="sm"
          />
          <div class="col q-ml-sm overflow-hidden">
            <a
              v-if="arquivo.url"
              :href="arquivo.url"
              target="_blank"
              class="text-subtitle1 text-primary ellipsis block"
              style="text-decoration: none"
            >
              {{ arquivo.nome }}
              <q-tooltip>Abrir o arquivo para imprimir</q-tooltip>
            </a>
            <div v-else class="text-subtitle1 text-grey-6 ellipsis">{{ arquivo.nome }}</div>
            <div class="text-caption text-grey-7">
              {{ arquivo.paginas }} {{ arquivo.paginas == 1 ? 'página' : 'páginas' }}
            </div>
          </div>
        </div>

        <!-- o que fazer -->
        <div class="row items-center q-mt-sm">
          <q-chip square outline color="grey-8" icon="description" size="md">
            {{ arquivo.instrucoes.papel }}
          </q-chip>
          <template v-if="arquivo.instrucoes.temcor">
            <q-chip
              v-if="arquivo.instrucoes.cor"
              square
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
              color="grey-8"
              icon="contrast"
            >
              As outras em preto e branco
            </q-chip>
            <q-chip v-else square outline color="grey-8" icon="contrast">Preto e branco</q-chip>
          </template>
          <q-chip
            v-if="arquivo.instrucoes.frenteverso"
            square
            color="indigo"
            text-color="white"
            icon="flip"
          >
            Frente e verso
          </q-chip>
          <q-chip v-else square outline color="grey-8" icon="crop_portrait">Só frente</q-chip>
          <q-chip
            v-if="arquivo.instrucoes.copias > 1"
            square
            color="red-6"
            text-color="white"
            icon="content_copy"
          >
            {{ arquivo.instrucoes.copias }} cópias
          </q-chip>
          <q-chip v-else square outline color="grey-8" icon="content_copy">1 cópia</q-chip>
          <q-chip
            v-for="acabamento in arquivo.instrucoes.acabamentos"
            :key="acabamento"
            square
            color="deep-orange"
            text-color="white"
            :icon="acabamento === 'Plastificação' ? 'layers' : 'menu_book'"
          >
            {{ acabamento }}
          </q-chip>
        </div>

        <!-- como chegou no preço -->
        <q-list v-if="arquivo.conta" class="q-mt-sm">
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
            <q-item-section side>
              <q-item-label class="text-grey-9">{{ formataReal(item.total) }}</q-item-label>
            </q-item-section>
          </q-item>
          <q-separator />
          <q-item class="q-px-none">
            <q-item-section>
              <q-item-label class="text-weight-medium">Total do trabalho</q-item-label>
            </q-item-section>
            <q-item-section side>
              <q-item-label class="text-subtitle1 text-primary text-weight-bold">
                {{ formataReal(arquivo.conta.valor) }}
              </q-item-label>
            </q-item-section>
          </q-item>
        </q-list>
        <div v-else class="row justify-end q-mt-sm">
          <div class="text-subtitle1 text-primary text-weight-bold">
            {{ formataReal(arquivo.valor) }}
          </div>
        </div>
        <div v-if="arquivo.conta?.erro" class="text-caption text-red-6">
          {{ arquivo.conta.erro }}
        </div>
      </div>
    </div>
  </q-card>
</template>
