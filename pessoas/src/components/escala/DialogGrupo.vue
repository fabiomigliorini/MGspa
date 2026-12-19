<script setup>
import MgInput from '@components/MgInput.vue'
import MgSelect from '@components/MgSelect.vue'
import { computed, ref, watch } from 'vue'
import { useQuasar } from 'quasar'
import { escalaStore } from 'stores/escala'
import { DIAS_GRUPO, textoNosDias } from 'src/utils/escala'

// Grupo de rodízio (doc-10): quem reveza entre si os dias de folga. O grupo é do
// setor de quem o criou, mas pode ter gente de outro setor ou de outra unidade:
// a lista traz os colegas do setor e a busca inclui os demais.
// Quem entra num grupo sai do grupo em que estava.
// Vêm (TASK-314): quantos do grupo trabalham num dia de folga do grupo; nesse dia folgam os
// outros, e os dias sem número dividem por igual quem sobra (um dia ao menos fica sem número).
// Quem está no grupo fica na ordem do rodízio (setas), que desempata a fila; quem é marcado
// entra no fim.

const props = defineProps({
  modelValue: { type: Boolean, default: false },
  // { codescalagrupo, grupo, dias, vem {dia: quantos}, codsetor, membros (na ordem) } ou null para criar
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

const model = ref({ grupo: '', dias: [], vem: {}, colaboradores: [] })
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
          vem: { ...(props.grupo.vem || {}) },
          colaboradores: [...props.grupo.membros],
        }
      : {
          grupo: '',
          dias: [],
          vem: {},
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

// quem está no grupo, na ordem do rodízio; embaixo, quem pode entrar
const noGrupo = computed(() =>
  model.value.colaboradores
    .map((cod) => props.colaboradores.find((c) => c.codcolaborador === cod))
    .filter(Boolean),
)
const foraDoGrupo = computed(() =>
  lista.value.filter((c) => !model.value.colaboradores.includes(c.codcolaborador)),
)

const mover = (i, passo) => {
  const cods = model.value.colaboradores
  const a = cods.indexOf(noGrupo.value[i].codcolaborador)
  const b = cods.indexOf(noGrupo.value[i + passo].codcolaborador)
  ;[cods[a], cods[b]] = [cods[b], cods[a]]
}

// quantos vêm, só dos dias marcados: {6: 1}
const vemMarcados = computed(() =>
  Object.fromEntries(
    model.value.dias.filter((d) => model.value.vem[d]).map((d) => [d, Number(model.value.vem[d])]),
  ),
)
const comNumero = computed(() => Object.keys(vemMarcados.value).length > 0)

// Os números fecham com quem está no grupo: cada dia com número deixa alguém de folga, e sobra
// ao menos um para os dias sem número. Devolve o motivo da recusa, ou null.
const numerosNaoFecham = () => {
  const n = model.value.colaboradores.length
  const vem = vemMarcados.value
  const contados = Object.keys(vem).map(Number)
  if (!contados.length || !n) return null
  const cheio = contados.find((d) => vem[d] >= n)
  if (cheio && n === 1)
    return `Com 1 no grupo não cabe número: ele nunca folgaria ${textoNosDias([cheio])}`
  if (cheio)
    return `Com ${n} no grupo, ${n === 2 ? 'vem' : 'vêm'} no máximo ${n - 1} ${textoNosDias([cheio])}`
  const folgas = contados.reduce((soma, d) => soma + n - vem[d], 0)
  if (folgas > n - 1) {
    const livres = model.value.dias.filter((d) => !contados.includes(d))
    return `Com ${n} no grupo, com esses números todos já folgam ${textoNosDias(contados)}: ninguém folga ${textoNosDias(livres)}`
  }
  return null
}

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
  if (comNumero.value && Object.keys(vemMarcados.value).length >= model.value.dias.length) {
    $q.notify({
      color: 'red-5',
      message: 'Deixe ao menos um dia sem número: é nele que folga quem vem nos outros dias',
    })
    return
  }
  const naoFecham = numerosNaoFecham()
  if (naoFecham) {
    $q.notify({ color: 'red-5', message: naoFecham })
    return
  }
  const ret = await sEscala.salvarGrupo(props.grupo?.codescalagrupo, {
    codsetor: props.grupo?.codsetor ?? props.codsetor,
    grupo: model.value.grupo,
    dias: [...model.value.dias].sort(),
    vem: vemMarcados.value,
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
const regrasVem = [(v) => !v || (Number.isInteger(Number(v)) && Number(v) >= 1) || 'De 1 para cima']
</script>

<template>
  <q-dialog v-model="aberto">
    <q-card flat class="column no-wrap" style="width: 400px; max-width: 95vw">
      <q-form class="col column no-wrap" @submit.prevent="salvar()">
        <q-item-label header class="text-h6">
          {{ grupo ? 'Alterar o grupo' : 'Novo grupo de rodízio' }}
          <span v-if="setor || grupo?.setor" class="text-caption text-grey-7">
            · {{ grupo?.setor || setor }}
          </span>
        </q-item-label>
        <q-separator inset />
        <div class="col scroll">
          <q-card-section>
            <MgInput
              v-model="model.grupo"
              label="Nome do grupo"
              hint="Ex.: Caixa Júnior"
              maxlength="100"
              autofocus
              :rules="[obrigatorio]"
            />
            <div class="text-caption text-grey-7 q-mt-md">
              Dias de folga do grupo. Vêm: quantos do grupo trabalham no dia, e os outros folgam;
              nos dias sem número, quem sobra folga dividido por igual.
            </div>
            <div
              v-for="d in DIAS_GRUPO"
              :key="d.value"
              class="row items-center no-wrap q-mb-xs"
              style="min-height: 56px"
            >
              <q-checkbox v-model="model.dias" :val="d.value" :label="d.label" class="col" />
              <MgInput
                v-if="model.dias.includes(d.value)"
                v-model="model.vem[d.value]"
                type="number"
                min="1"
                label="Vêm"
                hide-bottom-space
                style="width: 100px"
                :rules="regrasVem"
              />
            </div>
          </q-card-section>

          <q-item-label header class="q-pb-sm">
            No grupo, na ordem do rodízio
            <div class="text-caption q-mt-xs">
              <template v-if="comNumero">
                No dia com número, vem quem veio há mais tempo; no empate, como no começo do grupo,
                vale esta ordem.
              </template>
              <template v-else>Quem ainda não tem folga no rodízio entra nesta ordem.</template>
              Quem é marcado entra no fim.
            </div>
          </q-item-label>
          <q-list>
            <q-item v-for="(c, i) in noGrupo" :key="c.codcolaborador">
              <q-item-section side top>
                <q-checkbox v-model="model.colaboradores" :val="c.codcolaborador" />
              </q-item-section>
              <q-item-section avatar>
                <q-avatar size="24px" color="grey-3" text-color="grey-8">{{ i + 1 }}</q-avatar>
              </q-item-section>
              <q-item-section>
                <q-item-label>{{ c.nome }}</q-item-label>
                <q-item-label v-if="legenda(c)" caption>{{ legenda(c) }}</q-item-label>
              </q-item-section>
              <q-item-section side>
                <div class="row items-center no-wrap">
                  <q-btn
                    flat
                    dense
                    round
                    size="sm"
                    color="grey-7"
                    icon="arrow_upward"
                    :disable="i === 0"
                    tabindex="-1"
                    @click="mover(i, -1)"
                  >
                    <q-tooltip>Subir</q-tooltip>
                  </q-btn>
                  <q-btn
                    flat
                    dense
                    round
                    size="sm"
                    color="grey-7"
                    icon="arrow_downward"
                    :disable="i === noGrupo.length - 1"
                    tabindex="-1"
                    @click="mover(i, 1)"
                  >
                    <q-tooltip>Descer</q-tooltip>
                  </q-btn>
                </div>
              </q-item-section>
            </q-item>
            <q-item v-if="!noGrupo.length">
              <q-item-section class="text-grey-7">Ninguém marcado</q-item-section>
            </q-item>
          </q-list>

          <template v-if="foraDoGrupo.length">
            <q-item-label header class="q-pb-sm">Colegas do setor</q-item-label>
            <q-list>
              <q-item v-for="c in foraDoGrupo" :key="c.codcolaborador" v-ripple tag="label">
                <q-item-section side top>
                  <q-checkbox v-model="model.colaboradores" :val="c.codcolaborador" />
                </q-item-section>
                <q-item-section>
                  <q-item-label>{{ c.nome }}</q-item-label>
                  <q-item-label v-if="legenda(c)" caption>{{ legenda(c) }}</q-item-label>
                </q-item-section>
              </q-item>
            </q-list>
          </template>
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
        </div>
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
