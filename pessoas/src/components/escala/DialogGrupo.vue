<script setup>
import MgInput from '@components/MgInput.vue'
import { computed, ref, watch } from 'vue'
import { useQuasar } from 'quasar'
import { escalaStore } from 'stores/escala'
import { DIAS_GRUPO } from 'src/utils/escala'

// Grupo de rodízio (doc-10): quem reveza entre si os dias de folga do setor.
// Quem entra num grupo sai do grupo em que estava.

const props = defineProps({
  modelValue: { type: Boolean, default: false },
  // { codescalagrupo, grupo, dias, codsetor, membros } ou null para criar
  grupo: { type: Object, default: null },
  codsetor: { type: Number, default: null },
  setor: { type: String, default: null },
  // colegas do setor: [{ codcolaborador, nome, cargo, grupo, codescalagrupo }]
  colegas: { type: Array, default: () => [] },
  // quem abriu o rodízio, já marcado no grupo novo
  codcolaborador: { type: Number, default: null },
})
const emit = defineEmits(['update:modelValue', 'salvou'])

const $q = useQuasar()
const sEscala = escalaStore()

const model = ref({ grupo: '', dias: [], colaboradores: [] })

const aberto = computed({
  get: () => props.modelValue,
  set: (v) => emit('update:modelValue', v),
})

watch(
  () => props.modelValue,
  (v) => {
    if (!v) return
    model.value = props.grupo
      ? {
          grupo: props.grupo.grupo,
          dias: [...props.grupo.dias],
          colaboradores: [...props.grupo.membros],
        }
      : {
          grupo: '',
          dias: [],
          colaboradores: props.codcolaborador ? [props.codcolaborador] : [],
        }
  },
)

const opcoesColegas = computed(() =>
  props.colegas.map((c) => ({
    value: c.codcolaborador,
    label:
      c.nome +
      (c.codescalagrupo && c.codescalagrupo !== props.grupo?.codescalagrupo
        ? ` (hoje no ${c.grupo})`
        : ''),
  })),
)

const salvar = async () => {
  if (!model.value.dias.length) {
    $q.notify({ color: 'red-5', message: 'Marque ao menos um dia de folga do grupo' })
    return
  }
  const ret = await sEscala.salvarGrupo(props.grupo?.codescalagrupo, {
    codsetor: props.grupo?.codsetor ?? props.codsetor,
    grupo: model.value.grupo,
    dias: [...model.value.dias].sort(),
    colaboradores: model.value.colaboradores,
  })
  if (ret) {
    aberto.value = false
    emit('salvou', ret)
  }
}

const inativar = () => {
  $q.dialog({
    title: 'Inativar grupo',
    message: `Inativar o grupo ${props.grupo.grupo}? Os colaboradores ficam sem rodízio.`,
    cancel: { label: 'Cancelar', color: 'grey-8', flat: true },
    ok: { label: 'Inativar', color: 'red-5', flat: true },
  }).onOk(async () => {
    if (await sEscala.inativarGrupo(props.grupo.codescalagrupo)) {
      aberto.value = false
      emit('salvou', null)
    }
  })
}

const obrigatorio = (v) => !!v || 'Preenchimento obrigatório'
</script>

<template>
  <q-dialog v-model="aberto">
    <q-card flat style="width: 400px; max-width: 95vw">
      <q-form @submit.prevent="salvar()">
        <q-item-label header class="text-h6">
          {{ grupo ? 'Alterar o grupo' : 'Novo grupo de rodízio' }}
          <span v-if="setor || grupo?.setor" class="text-caption text-grey-7">
            · {{ grupo?.setor || setor }}
          </span>
        </q-item-label>
        <q-separator inset />
        <q-card-section>
          <MgInput
            v-model="model.grupo"
            label="Nome do grupo"
            hint="Ex.: Caixa Júnior"
            maxlength="100"
            autofocus
            :rules="[obrigatorio]"
          />
          <div class="text-caption text-grey-7 q-mt-md">Dias de folga do grupo</div>
          <q-option-group v-model="model.dias" :options="DIAS_GRUPO" type="checkbox" inline />
          <div class="text-caption text-grey-7 q-mt-md">Quem revezam</div>
          <q-option-group v-model="model.colaboradores" :options="opcoesColegas" type="checkbox" />
        </q-card-section>
        <q-separator inset />
        <q-card-actions class="text-primary">
          <q-btn
            v-if="grupo"
            flat
            label="Inativar"
            color="red-5"
            tabindex="-1"
            @click="inativar()"
          />
          <q-space />
          <q-btn flat label="Cancelar" color="grey-8" v-close-popup tabindex="-1" />
          <q-btn
            flat
            label="Salvar"
            type="submit"
            :loading="sEscala.salvando"
            :disable="sEscala.salvando"
          />
        </q-card-actions>
      </q-form>
    </q-card>
  </q-dialog>
</template>
