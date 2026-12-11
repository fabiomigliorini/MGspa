<script setup>
import MgEmptyState from '@components/MgEmptyState.vue'
import { computed, ref, watch } from 'vue'
import { escalaStore } from 'stores/escala'
import { nomeCurto, textoHorarioPadrao } from 'src/utils/escala'

// Copiar o horário padrão do colaborador para colegas da mesma unidade (doc-10): marca quem
// recebe e copia; o horário padrão de cada um é trocado por este. A escala já montada não muda.

const props = defineProps({
  modelValue: { type: Boolean, default: false },
  codcolaborador: { type: Number, required: true },
  // O horário que vai ser copiado: { 1: [...], …, 6: [...] }
  dias: { type: Object, default: null },
})
const emit = defineEmits(['update:modelValue', 'copiou'])

const sEscala = escalaStore()

const aberto = computed({
  get: () => props.modelValue,
  set: (v) => emit('update:modelValue', v),
})

const dados = ref(null)
const marcados = ref([])

const carregar = async () => {
  dados.value = null
  marcados.value = []
  dados.value = await sEscala.colegasHorario(props.codcolaborador)
}

const titulo = computed(() =>
  dados.value?.nome ? `Copiar o horário de ${nomeCurto(dados.value.nome)}` : 'Copiar o horário',
)

// Os colegas por setor, na ordem que a API manda
const setores = computed(() => {
  const ret = []
  ;(dados.value?.colegas || []).forEach((c) => {
    let s = ret.find((x) => x.codsetor === c.codsetor)
    if (!s) {
      s = { codsetor: c.codsetor, setor: c.setor, colegas: [] }
      ret.push(s)
    }
    s.colegas.push(c)
  })
  return ret
})

const igual = (c) => JSON.stringify(c.dias) === JSON.stringify(props.dias)

const todosMarcados = (s) => s.colegas.every((c) => marcados.value.includes(c.codcolaborador))

const marcarSetor = (s) => {
  const cods = s.colegas.map((c) => c.codcolaborador)
  marcados.value = todosMarcados(s)
    ? marcados.value.filter((c) => !cods.includes(c))
    : [...new Set([...marcados.value, ...cods])]
}

const copiar = async () => {
  if (await sEscala.copiarHorario(props.codcolaborador, marcados.value)) {
    emit('copiou')
    aberto.value = false
  }
}

watch(
  () => props.modelValue,
  (v) => v && carregar(),
)
</script>

<template>
  <q-dialog v-model="aberto">
    <q-card flat style="width: 600px; max-width: 95vw">
      <q-form @submit.prevent="copiar()">
        <q-item-label header class="text-h6 ellipsis">{{ titulo }}</q-item-label>
        <q-separator inset />

        <q-item>
          <q-item-section avatar>
            <q-icon name="schedule" color="grey-6" />
          </q-item-section>
          <q-item-section>
            <q-item-label>{{ textoHorarioPadrao(dias) }}</q-item-label>
            <q-item-label caption>Horário que vai ser copiado</q-item-label>
          </q-item-section>
        </q-item>
        <q-separator inset />

        <div v-if="!dados" class="q-pa-lg flex flex-center">
          <q-spinner color="primary" size="32px" />
        </div>
        <MgEmptyState v-else-if="!setores.length" plain icon="groups">
          Ninguém mais trabalha na unidade.
        </MgEmptyState>
        <q-list v-else class="scroll" style="max-height: 50vh">
          <template v-for="s in setores" :key="s.codsetor">
            <q-item-label header class="row items-center no-wrap">
              {{ s.setor }}
              <q-space />
              <q-btn
                flat
                dense
                no-caps
                size="sm"
                color="primary"
                tabindex="-1"
                :label="todosMarcados(s) ? 'Desmarcar todos' : 'Marcar todos'"
                @click="marcarSetor(s)"
              />
            </q-item-label>
            <q-item v-for="c in s.colegas" :key="c.codcolaborador" v-ripple tag="label">
              <q-item-section side top>
                <q-checkbox v-model="marcados" :val="c.codcolaborador" />
              </q-item-section>
              <q-item-section>
                <q-item-label>{{ c.nome }}</q-item-label>
                <q-item-label caption>
                  {{ igual(c) ? 'Já tem o mesmo horário' : textoHorarioPadrao(c.dias) }}
                </q-item-label>
              </q-item-section>
            </q-item>
          </template>
        </q-list>

        <q-separator inset />
        <div class="text-caption text-grey-7 q-px-md q-pt-sm">
          O horário padrão de quem for marcado é trocado por este. A escala já montada não muda:
          vale a partir do próximo rascunho.
        </div>
        <q-card-actions align="right" class="text-primary">
          <q-btn flat label="Cancelar" color="grey-8" v-close-popup tabindex="-1" />
          <q-btn
            flat
            type="submit"
            :label="marcados.length ? `Copiar para ${marcados.length}` : 'Copiar'"
            :loading="sEscala.salvando"
            :disable="!marcados.length || sEscala.salvando"
          />
        </q-card-actions>
      </q-form>
    </q-card>
  </q-dialog>
</template>
