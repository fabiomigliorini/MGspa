<script setup>
import { ref, watch } from 'vue'
import { formataData, formataTimestamp } from '@components/formatters'
import { relogioPontoStore } from 'stores/relogioPonto'

// Importa os arquivos gerados no Secullum (TASK-86), no relógio lido por arquivo: o AFD
// de cada equipamento virtual (Centro e André Maggi), juntos e do mesmo período, que
// começa no dia da última importação ou antes, e o arquivo do celular, se tiver, no mesmo
// período. Os mesmos arquivos de novo não duplicam.

const props = defineProps({
  relogio: { type: Object, default: null },
})
const emit = defineEmits(['importado'])
const dialog = defineModel({ type: Boolean, default: false })

const sRelogio = relogioPontoStore()

const arquivos = ref(null)

watch(dialog, (aberto) => {
  if (aberto) arquivos.value = null
})

const obrigatorio = (v) => !!v?.length || 'Escolha os arquivos'

const importar = async () => {
  const ret = await sRelogio.importarArquivos(props.relogio.codrelogioponto, arquivos.value)
  if (!ret) return
  dialog.value = false
  emit('importado', ret)
}
</script>

<template>
  <q-dialog v-model="dialog">
    <q-card flat style="width: 400px; max-width: 95vw">
      <q-form @submit.prevent="importar()">
        <q-item-label header class="text-h6">Importar arquivos do Secullum</q-item-label>
        <q-separator inset />
        <q-card-section>
          <div class="text-body2 q-mb-md">
            {{ relogio?.relogioponto }} · {{ relogio?.unidade }}
            <div class="text-caption text-grey-7">
              <template v-if="relogio?.ultimaleitura">
                Importado até {{ formataTimestamp(relogio.ultimaleitura) }}: gere os arquivos a
                partir de {{ formataData(relogio.ultimaleitura) }}
              </template>
              <template v-else>Nunca importado</template>
            </div>
          </div>
          <q-file
            v-model="arquivos"
            outlined
            multiple
            label="Arquivos"
            accept=".txt"
            hint="O AFD do Centro e do André Maggi e o do celular, do mesmo período"
            autofocus
            :rules="[obrigatorio]"
          >
            <template #prepend>
              <q-icon name="attach_file" />
            </template>
          </q-file>
        </q-card-section>
        <q-separator inset />
        <q-card-actions align="right" class="text-primary">
          <q-btn flat label="Cancelar" color="grey-8" v-close-popup tabindex="-1" />
          <q-btn
            flat
            label="Importar"
            type="submit"
            :loading="sRelogio.salvando"
            :disable="sRelogio.salvando"
          />
        </q-card-actions>
      </q-form>
    </q-card>
  </q-dialog>
</template>
