<script setup>
import { ref, computed, watch, onMounted } from 'vue'
import { useRouter } from 'vue-router'
import { useQuasar } from 'quasar'
import { storeToRefs } from 'pinia'
import { formataData } from '@components/formatters'
import { documentoStore, COR_SITUACAO, ICONE_SITUACAO } from 'src/stores/documento'

// Os documentos que a pessoa assina (TASK-337, doc-11) e o termo de adesão: quem não assinou
// ganha o aviso e o botão de emitir o termo, pela FDF, com o modelo das integrações.

const props = defineProps({
  codpessoa: { type: Number, required: true },
})

const $q = useQuasar()
const router = useRouter()
const sDocumento = documentoStore()
const { salvando } = storeToRefs(sDocumento)

const documentos = ref([])

const termos = computed(() =>
  documentos.value.filter((d) => d.integracao === 'termo-adesao' && d.situacao !== 'cancelado'),
)
const assinouTermo = computed(() => termos.value.some((d) => d.situacao === 'concluido'))

const legenda = (d) => {
  if (d.situacao === 'concluido') {
    return (d.papel ? 'Assinou à mão em ' : 'Concluído em ') + formataData(d.concluido)
  }
  const rotulo = d.situacao === 'cancelado' ? 'Cancelado' : 'Pendente'
  return rotulo + ' · emitido em ' + formataData(d.criacao)
}

const emitirTermo = () => {
  $q.dialog({
    title: 'Emitir o termo de adesão',
    message: 'O termo sai pela FDF, para a pessoa assinar à mão, no papel.',
    cancel: true,
  }).onOk(async () => {
    const documento = await sDocumento.emitirTermo(props.codpessoa)
    if (documento) {
      router.push({ name: 'documento', params: { coddocumento: documento.coddocumento } })
    }
  })
}

const carregar = async () => {
  documentos.value = (await sDocumento.documentosDaPessoa(props.codpessoa)) || []
}

watch(() => props.codpessoa, carregar)
onMounted(carregar)
</script>

<template>
  <q-card flat bordered>
    <q-item-label header class="row items-center no-wrap">
      Documentos
      <q-space />
      <q-btn
        v-if="!termos.length"
        flat
        dense
        round
        size="sm"
        color="grey-7"
        icon="history_edu"
        :loading="salvando"
        @click="emitirTermo()"
      >
        <q-tooltip>Emitir o termo de adesão</q-tooltip>
      </q-btn>
    </q-item-label>
    <q-list separator>
      <q-item v-if="!assinouTermo">
        <q-item-section avatar>
          <q-icon name="error_outline" color="red-8" />
        </q-item-section>
        <q-item-section>
          <q-item-label class="text-red-8">Não assinou o termo de adesão</q-item-label>
          <q-item-label caption>Sem ele, a assinatura no celular vale menos</q-item-label>
        </q-item-section>
      </q-item>
      <q-item
        v-for="d in documentos"
        :key="d.coddocumento"
        clickable
        :to="{ name: 'documento', params: { coddocumento: d.coddocumento } }"
      >
        <q-item-section avatar>
          <q-icon :name="ICONE_SITUACAO[d.situacao]" :color="COR_SITUACAO[d.situacao]" />
        </q-item-section>
        <q-item-section>
          <q-item-label>{{ d.titulo }}</q-item-label>
          <q-item-label caption>{{ legenda(d) }} · {{ d.filial }}</q-item-label>
        </q-item-section>
        <q-item-section side>
          <q-icon name="chevron_right" color="grey-7" />
        </q-item-section>
      </q-item>
    </q-list>
  </q-card>
</template>
