<script setup>
import { computed, ref, watch } from 'vue'
import { useQuasar } from 'quasar'
import MgInput from '@components/MgInput.vue'
import { formataData, formataDiaSemana } from '@components/formatters'
import { somaDias } from '@components/utils/datas'
import { pontoStore } from 'stores/ponto'
import { classeBatida, nomeBatida, textoBatida, textoDiaPonto, tipoAtestado } from 'src/utils/ponto'

// O dia do ponto (TASK-312): o gerente ou o RH inclui a batida que faltou,
// desconsidera a que não vale e abona a falta ou o atraso, sempre com o motivo.
// A batida do relógio nunca muda nem some (Portaria 671, art. 74): só fica de
// fora da conta. O abono vai para a tabela de atestados, com o tipo abono.

const props = defineProps({
  ponto: { type: Object, required: true },
  data: { type: String, default: null },
})
const emit = defineEmits(['alterado'])
const dialog = defineModel({ type: Boolean, default: false })

const $q = useQuasar()
const sPonto = pontoStore()

// O dia vem do ponto carregado: depois de cada ajuste a página recarrega e a janela acompanha
const dia = computed(() => props.ponto.dias.find((d) => d.data === props.data) || null)

const titulo = computed(() => {
  if (!props.data) return ''
  const s = formataDiaSemana(props.data, false)
  return `${s.charAt(0).toUpperCase()}${s.slice(1)}, ${formataData(props.data)}`
})

// O que está aberto embaixo da lista: incluir batida (padrão), desconsiderar ou abonar
const hora = ref(null)
const motivo = ref(null)
const desconsiderando = ref(null)
const abonando = ref(false)
const abonoHoras = ref(false)
const horainicio = ref(null)
const horafim = ref(null)

const limpar = () => {
  hora.value = null
  motivo.value = null
  desconsiderando.value = null
  abonando.value = false
  abonoHoras.value = false
  horainicio.value = null
  horafim.value = null
}

watch(dialog, (aberto) => {
  if (aberto) limpar()
})

const obrigatorio = (v) => !!v || 'Preenchimento obrigatório'
const horaValida = (v) => /^([01]\d|2[0-3]):[0-5]\d$/.test(v || '') || 'Hora inválida'
const depoisDoInicio = (v) => !horainicio.value || (v || '') > horainicio.value || 'Antes do início'

// Antes das 5h é a madrugada seguinte, que ainda conta neste dia
const batidaDaHora = (h) => (h < '05:00' ? `${somaDias(props.data, 1)} ${h}` : `${props.data} ${h}`)

const alterado = (ret) => {
  if (!ret) return
  limpar()
  emit('alterado')
}

// --- batidas ---

const incluir = async () => {
  const ret = await sPonto.incluirBatida(
    props.ponto.colaborador.codcolaborador,
    batidaDaHora(hora.value),
    motivo.value,
  )
  alterado(ret)
}

const excluir = (b) => {
  $q.dialog({
    title: 'Excluir batida',
    message: `Excluir a batida das ${b.hora}, incluída por ${b.usuariocriacao || '—'}?`,
    cancel: true,
  }).onOk(async () => alterado(await sPonto.excluirBatida(b.codbatida)))
}

const pedirMotivo = (b) => {
  limpar()
  desconsiderando.value = b
}

const desconsiderar = async () => {
  alterado(await sPonto.tratarBatida(desconsiderando.value.codbatida, true, motivo.value))
}

const valeEsta = async (b) => alterado(await sPonto.tratarBatida(b.codbatida, false))

const automatico = async (b) => alterado(await sPonto.tratarBatida(b.codbatida, null))

const iconeBatida = (b) => {
  if (b.tipo === 'E') return 'login'
  if (b.tipo === 'S') return 'logout'
  return 'block'
}

// --- abono ---

const pedirAbono = () => {
  limpar()
  abonando.value = true
}

const abonar = async () => {
  const ret = await sPonto.salvarAtestado(null, {
    codcolaborador: props.ponto.colaborador.codcolaborador,
    tipo: 'abono',
    inicio: props.data,
    fim: props.data,
    horainicio: abonoHoras.value ? horainicio.value : null,
    horafim: abonoHoras.value ? horafim.value : null,
    motivo: motivo.value,
  })
  alterado(ret)
}

// --- diária de CLT com batida: as horas ficam com a diária ou entram no ponto ---

const textoDiaria = computed(() => {
  const p = dia.value?.diaria?.ponto
  if (p === 'D') return 'As horas ficam com a diária, fora do ponto'
  if (p === 'P') return 'As horas entram no ponto'
  return 'As horas ficam com a diária ou entram no ponto?'
})

const decidirDiaria = async (ponto) =>
  alterado(await sPonto.diaria(dia.value.diaria.coddiaria, ponto))

const excluirAbono = (a) => {
  $q.dialog({
    title: 'Excluir abono',
    message: a.horainicio
      ? `Excluir o abono das ${a.horainicio} às ${a.horafim}?`
      : 'Excluir o abono do dia?',
    cancel: true,
  }).onOk(async () => alterado(await sPonto.excluirAtestado(a.codatestado)))
}
</script>

<template>
  <q-dialog v-model="dialog">
    <q-card v-if="dia" flat style="width: 600px; max-width: 95vw">
      <q-item-label header class="text-h6 q-pb-none">{{ titulo }}</q-item-label>
      <q-item-label header class="q-pt-xs">{{ textoDiaPonto(dia) }}</q-item-label>
      <q-separator inset />

      <!-- BATIDAS -->
      <q-list separator>
        <q-item v-for="b in dia.batidas" :key="b.codbatida">
          <q-item-section avatar>
            <q-icon :name="iconeBatida(b)" color="grey-6" />
          </q-item-section>
          <q-item-section>
            <q-item-label :class="classeBatida(b)">{{ b.hora }}</q-item-label>
            <q-item-label caption>{{ nomeBatida(b) }} · {{ textoBatida(b) }}</q-item-label>
          </q-item-section>
          <q-item-section side>
            <div class="row no-wrap">
              <q-btn
                v-if="b.origem === 'I'"
                flat
                dense
                round
                size="sm"
                color="grey-7"
                icon="delete"
                :disable="sPonto.salvando"
                @click="excluir(b)"
              >
                <q-tooltip>Excluir a batida incluída</q-tooltip>
              </q-btn>
              <q-btn
                v-else-if="b.repetida"
                flat
                dense
                round
                size="sm"
                color="grey-7"
                icon="check_circle"
                :disable="sPonto.salvando"
                @click="valeEsta(b)"
              >
                <q-tooltip>Vale esta, não a repetida</q-tooltip>
              </q-btn>
              <q-btn
                v-else-if="b.forcada !== null"
                flat
                dense
                round
                size="sm"
                color="grey-7"
                icon="undo"
                :disable="sPonto.salvando"
                @click="automatico(b)"
              >
                <q-tooltip>
                  {{ b.forcada ? 'Voltar a considerar' : 'Voltar à escolha automática' }}
                </q-tooltip>
              </q-btn>
              <q-btn
                v-else
                flat
                dense
                round
                size="sm"
                color="grey-7"
                icon="block"
                :disable="sPonto.salvando"
                @click="pedirMotivo(b)"
              >
                <q-tooltip>Desconsiderar: não vale</q-tooltip>
              </q-btn>
            </div>
          </q-item-section>
        </q-item>
        <q-item v-if="!dia.batidas.length">
          <q-item-section class="text-grey-7">Nenhuma batida neste dia.</q-item-section>
        </q-item>

        <!-- ATESTADOS E ABONOS DO DIA: o abono sai daqui; o resto, do cadastro da pessoa -->
        <q-item v-for="a in dia.atestados" :key="'a' + a.codatestado">
          <q-item-section avatar>
            <q-icon :name="tipoAtestado(a.tipo).icone" color="grey-6" />
          </q-item-section>
          <q-item-section>
            <q-item-label>{{ a.nome }}</q-item-label>
            <q-item-label caption>
              {{ a.horainicio ? `${a.horainicio}–${a.horafim}` : 'Dia inteiro' }}
            </q-item-label>
          </q-item-section>
          <q-item-section v-if="a.tipo === 'abono'" side>
            <q-btn
              flat
              dense
              round
              size="sm"
              color="grey-7"
              icon="delete"
              :disable="sPonto.salvando"
              @click="excluirAbono(a)"
            >
              <q-tooltip>Excluir o abono</q-tooltip>
            </q-btn>
          </q-item-section>
        </q-item>

        <!-- PAGA OU FOLGA: a decisão mora na janela do dia da escala -->
        <q-item v-if="dia.pendencias.includes('compensacao')">
          <q-item-section avatar>
            <q-icon name="warning" color="orange-8" />
          </q-item-section>
          <q-item-section>
            <q-item-label>Trabalhou no domingo ou no feriado</q-item-label>
            <q-item-label caption>
              Marque Paga ou Folga na janela do dia da escala
              <template v-if="!dia.escala">: lance o dia na escala primeiro</template>
            </q-item-label>
          </q-item-section>
        </q-item>

        <!-- DIÁRIA DE CLT NO DIA -->
        <template v-if="dia.diaria">
          <q-item>
            <q-item-section avatar>
              <q-icon
                name="payments"
                :color="dia.diaria.ponto || !dia.batidas.length ? 'grey-6' : 'orange-8'"
              />
            </q-item-section>
            <q-item-section>
              <q-item-label>Diária no {{ dia.diaria.unidade }}</q-item-label>
              <q-item-label caption>{{ textoDiaria }}</q-item-label>
            </q-item-section>
          </q-item>
          <div class="row justify-end q-px-md q-pb-sm q-gutter-sm">
            <q-btn
              v-if="dia.diaria.ponto"
              flat
              dense
              no-caps
              label="Desfazer"
              color="grey-7"
              :disable="sPonto.salvando"
              @click="decidirDiaria(null)"
            />
            <q-btn
              v-if="dia.diaria.ponto !== 'D'"
              flat
              dense
              no-caps
              label="Na diária"
              color="primary"
              :disable="sPonto.salvando"
              @click="decidirDiaria('D')"
            />
            <q-btn
              v-if="dia.diaria.ponto !== 'P'"
              flat
              dense
              no-caps
              label="No ponto"
              color="primary"
              :disable="sPonto.salvando"
              @click="decidirDiaria('P')"
            />
          </div>
        </template>
      </q-list>
      <q-separator inset />

      <!-- DESCONSIDERAR -->
      <q-form v-if="desconsiderando" @submit.prevent="desconsiderar()">
        <q-item-label header>Desconsiderar a batida das {{ desconsiderando.hora }}</q-item-label>
        <q-card-section class="q-pt-none">
          <MgInput
            v-model="motivo"
            label="Por que não vale?"
            maxlength="150"
            autofocus
            :rules="[obrigatorio]"
          />
        </q-card-section>
        <q-card-actions align="right" class="text-primary">
          <q-btn flat label="Voltar" color="grey-8" tabindex="-1" @click="limpar()" />
          <q-btn
            flat
            label="Desconsiderar"
            type="submit"
            :loading="sPonto.salvando"
            :disable="sPonto.salvando"
          />
        </q-card-actions>
      </q-form>

      <!-- ABONAR -->
      <q-form v-else-if="abonando" @submit.prevent="abonar()">
        <q-item-label header>Abonar a falta ou o atraso</q-item-label>
        <q-card-section class="q-pt-none">
          <div class="row q-col-gutter-md">
            <div class="col-12">
              <q-toggle v-model="abonoHoras" label="Só algumas horas do dia" />
            </div>
            <template v-if="abonoHoras">
              <div class="col-6">
                <MgInput
                  v-model="horainicio"
                  label="Das"
                  mask="##:##"
                  :rules="[obrigatorio, horaValida]"
                />
              </div>
              <div class="col-6">
                <MgInput
                  v-model="horafim"
                  label="Às"
                  mask="##:##"
                  :rules="[obrigatorio, horaValida, depoisDoInicio]"
                />
              </div>
            </template>
            <div class="col-12">
              <MgInput
                v-model="motivo"
                label="Motivo"
                maxlength="150"
                autofocus
                :rules="[obrigatorio]"
              />
            </div>
          </div>
        </q-card-section>
        <q-card-actions align="right" class="text-primary">
          <q-btn flat label="Voltar" color="grey-8" tabindex="-1" @click="limpar()" />
          <q-btn
            flat
            label="Abonar"
            type="submit"
            :loading="sPonto.salvando"
            :disable="sPonto.salvando"
          />
        </q-card-actions>
      </q-form>

      <!-- INCLUIR BATIDA -->
      <q-form v-else-if="!dia.futuro" @submit.prevent="incluir()">
        <q-item-label header>Incluir a batida que faltou</q-item-label>
        <q-card-section class="q-pt-none">
          <div class="row q-col-gutter-md">
            <div class="col-4">
              <MgInput
                v-model="hora"
                label="Hora"
                mask="##:##"
                hint="Antes das 05:00 é a madrugada seguinte"
                autofocus
                :rules="[obrigatorio, horaValida]"
              />
            </div>
            <div class="col-8">
              <MgInput v-model="motivo" label="Motivo" maxlength="150" :rules="[obrigatorio]" />
            </div>
          </div>
        </q-card-section>
        <q-card-actions class="text-primary">
          <q-btn flat label="Abonar" tabindex="-1" @click="pedirAbono()" />
          <q-space />
          <q-btn flat label="Fechar" color="grey-8" v-close-popup tabindex="-1" />
          <q-btn
            flat
            label="Incluir"
            type="submit"
            :loading="sPonto.salvando"
            :disable="sPonto.salvando"
          />
        </q-card-actions>
      </q-form>

      <q-card-actions v-else class="text-primary">
        <q-btn flat label="Abonar" @click="pedirAbono()" />
        <q-space />
        <q-btn flat label="Fechar" color="grey-8" v-close-popup />
      </q-card-actions>
    </q-card>
  </q-dialog>
</template>
