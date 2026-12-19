<script setup>
import { computed, ref, watch } from 'vue'
import { escalaStore } from 'stores/escala'
import {
  diasDeVinda,
  nomeCurto,
  textoDia,
  textoDiasGrupo,
  textoNosDias,
  textoSemana,
  textoVem,
} from 'src/utils/escala'
import DialogGrupo from 'components/escala/DialogGrupo.vue'

// Rodízio do colaborador (doc-10): os dias do grupo e quem folga em que dia na próxima
// semana. O extrato, as trocas e as configurações ficam na tela do grupo
// (/escalagrupo/{codescalagrupo}, TASK-314); daqui só se cria o grupo de quem não tem.

const props = defineProps({
  modelValue: { type: Boolean, default: false },
  codcolaborador: { type: Number, default: null },
})
const emit = defineEmits(['update:modelValue', 'alterou'])

const sEscala = escalaStore()

const rod = ref(null)
const carregando = ref(false)
const dialogGrupo = ref(false)

const aberto = computed({
  get: () => props.modelValue,
  set: (v) => emit('update:modelValue', v),
})

const carregar = async () => {
  carregando.value = true
  rod.value = await sEscala.rodizio(props.codcolaborador)
  carregando.value = false
}

watch(
  () => props.modelValue,
  (v) => {
    if (v && props.codcolaborador) {
      rod.value = null
      carregar()
    }
  },
)

// "vem no sábado" só no dia em que vêm poucos
const vemNaFila = (f) =>
  (f.vem || []).filter((d) =>
    diasDeVinda(rod.value?.grupo?.vem, rod.value?.fila.length ?? 0).includes(d),
  )
const textoFila = (f) => {
  if (vemNaFila(f).length) return `vem ${textoNosDias(vemNaFila(f))} · folga ${textoDia(f.data)}`
  if (f.data) return `folga ${textoDia(f.data)}`
  return f.afastamento || 'sem folga'
}

const salvouGrupo = () => {
  carregar()
  emit('alterou')
}
</script>

<template>
  <q-dialog v-model="aberto">
    <q-card flat class="column no-wrap" style="width: 400px; max-width: 95vw">
      <q-item-label header class="text-h6">
        Rodízio · {{ rod?.grupo?.grupo || nomeCurto(rod?.nome) || '' }}
      </q-item-label>
      <q-separator inset />

      <div v-if="carregando && !rod" class="q-pa-lg flex flex-center">
        <q-spinner color="primary" size="32px" />
      </div>

      <q-card-section v-else-if="rod && !rod.grupo">
        <div class="text-body2">
          {{ rod.nome }} não está em nenhum grupo de rodízio. Sem grupo, o rascunho não põe folga na
          semana dele: a folga é marcada à mão, dia a dia.
        </div>
      </q-card-section>

      <div v-else-if="rod" class="col scroll">
        <q-list>
          <q-item>
            <q-item-section avatar>
              <q-icon name="event" color="grey-6" />
            </q-item-section>
            <q-item-section>
              <q-item-label>{{ textoDiasGrupo(rod.grupo.dias) }}</q-item-label>
              <q-item-label caption>
                Dias de folga do grupo
                <template v-if="textoVem(rod.grupo.vem)">
                  · {{ textoVem(rod.grupo.vem, true) }}
                </template>
                · {{ rod.grupo.setor }}
              </q-item-label>
            </q-item-section>
          </q-item>
        </q-list>

        <q-item-label header>
          Fila da próxima semana · {{ textoSemana(rod.proxima) }}
        </q-item-label>
        <q-list>
          <q-item v-for="(f, i) in rod.fila" :key="f.codcolaborador">
            <q-item-section avatar>
              <q-avatar size="28px" color="grey-3" text-color="grey-8">{{ i + 1 }}</q-avatar>
            </q-item-section>
            <q-item-section>
              <q-item-label>{{ f.nome }}</q-item-label>
              <q-item-label caption :class="vemNaFila(f).length ? 'text-primary' : ''">
                {{ textoFila(f) }}
              </q-item-label>
            </q-item-section>
          </q-item>
        </q-list>
      </div>

      <q-separator inset />
      <q-card-actions align="right" class="text-primary">
        <q-btn flat label="Fechar" color="grey-8" v-close-popup />
        <q-btn
          v-if="rod?.grupo"
          flat
          label="Abrir o grupo"
          :to="{ name: 'escalaGrupo', params: { codescalagrupo: rod.grupo.codescalagrupo } }"
        />
        <q-btn
          v-else-if="rod?.podeeditar && rod?.codsetor"
          flat
          label="Criar grupo"
          @click="dialogGrupo = true"
        />
      </q-card-actions>
    </q-card>
  </q-dialog>

  <DialogGrupo
    v-model="dialogGrupo"
    :codsetor="rod?.codsetor"
    :setor="rod?.setor"
    :colaboradores="rod?.colaboradores || []"
    :codcolaborador="rod?.codcolaborador"
    @salvou="salvouGrupo"
  />
</template>
