<script setup>
import MgInput from '@components/MgInput.vue'
import MgSelect from '@components/MgSelect.vue'
import { computed, ref, watch } from 'vue'
import { useQuasar } from 'quasar'
import { escalaStore } from 'stores/escala'
import { DIAS_GRUPO } from 'src/utils/escala'

// Grupo de rodízio (doc-10): quem reveza entre si os dias de folga. O grupo é do
// setor de quem o criou, mas pode ter gente de outro setor ou de outra unidade:
// a lista traz os colegas do setor e a busca inclui os demais.
// Quem entra num grupo sai do grupo em que estava.

const props = defineProps({
  modelValue: { type: Boolean, default: false },
  // { codescalagrupo, grupo, dias, codsetor, membros } ou null para criar
  grupo: { type: Object, default: null },
  codsetor: { type: Number, default: null },
  setor: { type: String, default: null },
  // todos os colaboradores:
  // [{ codcolaborador, nome, cargo, codsetor, setor, unidade, grupo, codescalagrupo }]
  colaboradores: { type: Array, default: () => [] },
  // quem abriu o rodízio, já marcado no grupo novo
  codcolaborador: { type: Number, default: null },
})
const emit = defineEmits(['update:modelValue', 'salvou'])

const $q = useQuasar()
const sEscala = escalaStore()

const model = ref({ grupo: '', dias: [], colaboradores: [] })
// quem aparece na lista sem ser do setor do grupo: os membros de fora e os incluídos pela busca
const deFora = ref([])
const termo = ref('')

const aberto = computed({
  get: () => props.modelValue,
  set: (v) => emit('update:modelValue', v),
})

const codsetorGrupo = computed(() => props.grupo?.codsetor ?? props.codsetor)

const doSetor = (c) => c.codsetor === codsetorGrupo.value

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
    deFora.value = props.colaboradores
      .filter((c) => !doSetor(c) && model.value.colaboradores.includes(c.codcolaborador))
      .map((c) => c.codcolaborador)
    termo.value = ''
  },
)

// os do setor do grupo primeiro, depois os de fora na ordem em que entraram
const lista = computed(() => [
  ...props.colaboradores.filter(doSetor),
  ...deFora.value
    .map((cod) => props.colaboradores.find((c) => c.codcolaborador === cod))
    .filter(Boolean),
])

// "Repositor" existe em mais de uma unidade; "Vendas Imperial" já diz a unidade
const setorUnidade = (c) =>
  !c.unidade || c.setor.includes(c.unidade) ? c.setor : `${c.setor} · ${c.unidade}`

const legenda = (c) =>
  [
    doSetor(c) ? null : setorUnidade(c),
    c.codescalagrupo && c.codescalagrupo !== props.grupo?.codescalagrupo
      ? `hoje no ${c.grupo}`
      : null,
  ]
    .filter(Boolean)
    .join(' · ')

const semAcento = (t) => (t || '').normalize('NFD').replace(/[̀-ͯ]/g, '').toLowerCase()

// todas as palavras digitadas no nome, no setor ou na unidade
const opcoesBusca = computed(() => {
  const naLista = new Set(lista.value.map((c) => c.codcolaborador))
  const palavras = semAcento(termo.value).split(/\s+/).filter(Boolean)
  return props.colaboradores
    .filter((c) => !naLista.has(c.codcolaborador))
    .filter((c) => {
      const texto = semAcento(`${c.nome} ${c.setor} ${c.unidade}`)
      return palavras.every((p) => texto.includes(p))
    })
    .map((c) => ({ value: c.codcolaborador, label: c.nome, colaborador: c }))
})

const filtrarBusca = (val, update) => {
  update(() => {
    termo.value = val || ''
  })
}

const incluir = (cod) => {
  if (!cod) return
  deFora.value.push(cod)
  model.value.colaboradores.push(cod)
  termo.value = ''
}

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
        </q-card-section>
        <q-list>
          <q-item v-for="c in lista" :key="c.codcolaborador" v-ripple tag="label">
            <q-item-section side top>
              <q-checkbox v-model="model.colaboradores" :val="c.codcolaborador" />
            </q-item-section>
            <q-item-section>
              <q-item-label>{{ c.nome }}</q-item-label>
              <q-item-label v-if="legenda(c)" caption>{{ legenda(c) }}</q-item-label>
            </q-item-section>
          </q-item>
        </q-list>
        <q-card-section class="q-pt-sm">
          <MgSelect
            :model-value="null"
            :options="opcoesBusca"
            label="Incluir de outro setor ou unidade"
            emit-value
            map-options
            use-input
            hide-selected
            input-debounce="0"
            @filter="filtrarBusca"
            @update:model-value="incluir"
          >
            <template #prepend>
              <q-icon name="search" />
            </template>
            <template #option="scope">
              <q-item v-bind="scope.itemProps">
                <q-item-section>
                  <q-item-label>{{ scope.opt.label }}</q-item-label>
                  <q-item-label caption>{{ setorUnidade(scope.opt.colaborador) }}</q-item-label>
                </q-item-section>
              </q-item>
            </template>
            <template #no-option>
              <q-item>
                <q-item-section class="text-grey-7">Ninguém encontrado</q-item-section>
              </q-item>
            </template>
          </MgSelect>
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
