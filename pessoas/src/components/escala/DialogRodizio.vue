<script setup>
import { computed, ref, watch } from 'vue'
import { escalaStore } from 'stores/escala'
import { formataData, formataTimestamp } from '@components/formatters'
import { DIAS_GRUPO, nomeCurto, textoDia, textoSemana } from 'src/utils/escala'
import DialogGrupo from 'components/escala/DialogGrupo.vue'

// Rodízio do colaborador (doc-10): os dias do grupo, quem folga em que dia na
// próxima semana, como girou nas últimas e as trocas autorizadas.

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

const textoDias = computed(() => {
  const nomes = (rod.value?.grupo?.dias || []).map(
    (d) => DIAS_GRUPO.find((x) => x.value === d)?.label.toLowerCase() ?? d,
  )
  if (nomes.length <= 1) return nomes.join('')
  const texto = nomes.slice(0, -1).join(', ') + ' e ' + nomes[nomes.length - 1]
  return texto.charAt(0).toUpperCase() + texto.slice(1)
})

const salvouGrupo = () => {
  carregar()
  emit('alterou')
}
</script>

<template>
  <q-dialog v-model="aberto">
    <q-card flat style="width: 600px; max-width: 95vw">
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

      <template v-else-if="rod">
        <q-list>
          <q-item>
            <q-item-section avatar>
              <q-icon name="event" color="grey-6" />
            </q-item-section>
            <q-item-section>
              <q-item-label>{{ textoDias }}</q-item-label>
              <q-item-label caption>Dias de folga do grupo · {{ rod.grupo.setor }}</q-item-label>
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
              <q-item-label caption>folga {{ textoDia(f.data) }}</q-item-label>
            </q-item-section>
          </q-item>
        </q-list>

        <q-item-label header>Como girou</q-item-label>
        <div class="q-px-md">
          <q-markup-table flat bordered dense separator="cell">
            <thead>
              <tr>
                <th class="text-left"></th>
                <th
                  v-for="s in rod.semanas"
                  :key="s.inicio"
                  class="text-left"
                  :class="s.situacao === 'R' ? 'text-grey-6' : ''"
                >
                  {{ formataData(s.inicio, 0) }}
                  <div v-if="s.situacao === 'R'" class="text-caption">rascunho</div>
                </th>
              </tr>
            </thead>
            <tbody>
              <tr v-for="l in rod.linhas" :key="l.codcolaborador">
                <td>{{ nomeCurto(l.nome) }}</td>
                <td
                  v-for="(folga, i) in l.folgas"
                  :key="i"
                  :class="rod.semanas[i]?.situacao === 'R' ? 'text-grey-6' : ''"
                >
                  {{ folga || '—' }}
                </td>
              </tr>
            </tbody>
          </q-markup-table>
        </div>

        <template v-if="rod.trocas.length">
          <q-item-label header>Trocas autorizadas</q-item-label>
          <q-list>
            <q-item v-for="(t, i) in rod.trocas" :key="i">
              <q-item-section avatar>
                <q-icon name="swap_horiz" color="grey-6" />
              </q-item-section>
              <q-item-section>
                <q-item-label>
                  {{ nomeCurto(t.nome) }} e {{ nomeCurto(t.troca) }} trocaram a folga na semana de
                  {{ textoSemana(t.semana) }}
                </q-item-label>
                <q-item-label caption>
                  {{ t.usuario }}, em {{ formataTimestamp(t.criacao) }}
                  <template v-if="t.motivo">· motivo: {{ t.motivo }}</template>
                </q-item-label>
              </q-item-section>
            </q-item>
          </q-list>
        </template>
      </template>

      <q-separator inset />
      <q-card-actions align="right" class="text-primary">
        <q-btn flat label="Fechar" color="grey-8" v-close-popup />
        <q-btn
          v-if="rod?.podeeditar && rod?.codsetor"
          flat
          :label="rod.grupo ? 'Alterar o grupo' : 'Criar grupo'"
          @click="dialogGrupo = true"
        />
      </q-card-actions>
    </q-card>
  </q-dialog>

  <DialogGrupo
    v-model="dialogGrupo"
    :grupo="rod?.grupo"
    :codsetor="rod?.codsetor"
    :setor="rod?.setor"
    :colaboradores="rod?.colaboradores || []"
    :codcolaborador="rod?.codcolaborador"
    @salvou="salvouGrupo"
  />
</template>
