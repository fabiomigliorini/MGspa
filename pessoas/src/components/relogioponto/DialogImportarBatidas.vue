<script setup>
import { ref, watch } from 'vue'
import MgInputData from '@components/MgInputData.vue'
import { formataTimestamp } from '@components/formatters'
import { lerDataBr } from '@components/utils/datas'
import { relogioPontoStore } from 'stores/relogioPonto'

// Importa as batidas de um relógio (TASK-307): do dia escolhido até agora.
// Importar de novo o mesmo período não duplica.

const props = defineProps({
  relogio: { type: Object, default: null },
})
const emit = defineEmits(['importado'])
const dialog = defineModel({ type: Boolean, default: false })

const sRelogio = relogioPontoStore()

const desde = ref(null)

// Começa no dia da última importação; na primeira, em branco
watch(dialog, (aberto) => {
  if (!aberto) return
  desde.value = props.relogio?.ultimaleitura ? props.relogio.ultimaleitura.slice(0, 10) : null
})

const obrigatorio = (v) => !!v || 'Preenchimento obrigatório'

// Sem buraco: depois da primeira importação, começa no dia da última ou antes
const semBuraco = (v) => {
  const ultima = props.relogio?.ultimaleitura?.slice(0, 10)
  const dia = lerDataBr(v)
  return !ultima || !dia || dia <= ultima || 'Comece no dia da última importação ou antes'
}

const importar = async () => {
  const ret = await sRelogio.importar(props.relogio.codrelogioponto, desde.value)
  if (!ret) return
  dialog.value = false
  emit('importado', ret)
}
</script>

<template>
  <q-dialog v-model="dialog">
    <q-card flat style="width: 400px; max-width: 95vw">
      <q-form @submit.prevent="importar()">
        <q-item-label header class="text-h6">Importar batidas</q-item-label>
        <q-separator inset />
        <q-card-section>
          <div class="text-body2 q-mb-md">
            {{ relogio?.relogioponto }} · {{ relogio?.unidade }}
            <div class="text-caption text-grey-7">
              <template v-if="relogio?.ultimaleitura">
                Última importação em {{ formataTimestamp(relogio.ultimaleitura) }}
              </template>
              <template v-else>Nunca importado</template>
            </div>
          </div>
          <MgInputData
            v-model="desde"
            type="date"
            label="Importar a partir de"
            hint="Do início deste dia até agora"
            autofocus
            :rules="[obrigatorio, semBuraco]"
          />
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
