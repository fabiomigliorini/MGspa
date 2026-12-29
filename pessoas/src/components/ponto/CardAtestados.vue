<script setup>
import { computed, onMounted, ref, watch } from 'vue'
import { useQuasar } from 'quasar'
import MgInfoCriacao from '@components/MgInfoCriacao.vue'
import MgInput from '@components/MgInput.vue'
import MgInputData from '@components/MgInputData.vue'
import MgSelect from '@components/MgSelect.vue'
import { formataData } from '@components/formatters'
import { diasEntre, hoje, lerDataBr } from '@components/utils/datas'
import { pontoStore } from 'stores/ponto'
import { TIPOS_ATESTADO, tipoAtestado } from 'src/utils/ponto'

// Atestados e abonos do colaborador (TASK-312): lança o que está no documento e
// sobe a foto ou o PDF. Dia inteiro tira a carga do dia; em horas, as horas contam
// como trabalhadas. A amamentação conta até 1 h por dia, sem horário. O ponto e a
// escala leem daqui.

const props = defineProps({
  codcolaborador: { type: Number, required: true },
})

const $q = useQuasar()
const sPonto = pontoStore()

const atestados = ref([])
const dialog = ref(false)
const model = ref({})
const arquivo = ref(null)

const carregar = async () => {
  atestados.value = (await sPonto.atestados(props.codcolaborador)) || []
}

// --- formulário ---

const comDocumento = computed(() => ['atestado', 'filho', 'vestibular'].includes(model.value.tipo))
const podeHoras = computed(() => model.value.tipo !== 'amamentacao')

const novo = () => {
  model.value = {
    codatestado: null,
    tipo: 'atestado',
    inicio: hoje(),
    fim: hoje(),
    emhoras: false,
    horainicio: null,
    horafim: null,
    emissao: null,
    medico: null,
    crm: null,
    cid: null,
    motivo: null,
    observacoes: null,
    arquivo: null,
  }
  arquivo.value = null
  dialog.value = true
}

const editar = (a) => {
  model.value = {
    codatestado: a.codatestado,
    tipo: a.tipo,
    inicio: a.inicio?.substring(0, 10),
    fim: a.fim?.substring(0, 10),
    emhoras: !!a.horainicio,
    horainicio: a.horainicio?.substring(0, 5) || null,
    horafim: a.horafim?.substring(0, 5) || null,
    emissao: a.emissao?.substring(0, 10) || null,
    medico: a.medico,
    crm: a.crm,
    cid: a.cid,
    motivo: a.motivo,
    observacoes: a.observacoes,
    arquivo: a.arquivo,
  }
  arquivo.value = null
  dialog.value = true
}

const salvar = async () => {
  const m = model.value
  const emHoras = m.emhoras && podeHoras.value
  const ret = await sPonto.salvarAtestado(
    m.codatestado,
    {
      codcolaborador: props.codcolaborador,
      tipo: m.tipo,
      inicio: m.inicio,
      fim: m.fim,
      horainicio: emHoras ? m.horainicio : null,
      horafim: emHoras ? m.horafim : null,
      emissao: comDocumento.value ? m.emissao : null,
      medico: comDocumento.value ? m.medico : null,
      crm: comDocumento.value ? m.crm : null,
      cid: comDocumento.value ? m.cid : null,
      motivo: m.motivo,
      observacoes: m.observacoes,
    },
    arquivo.value,
  )
  if (ret) {
    dialog.value = false
    carregar()
  }
}

// A foto ou o PDF a qualquer hora, mesmo com o período fechado: o documento não muda a
// apuração (TASK-316). Alterar o resto do atestado segue a regra do período.
const seletor = ref(null)
const anexando = ref(null)
const arquivoAnexo = ref(null)
const temDocumento = (a) => ['atestado', 'filho', 'vestibular'].includes(a.tipo)

const escolherArquivo = (a) => {
  anexando.value = a
  seletor.value.pickFiles()
}

const anexar = async (f) => {
  const a = anexando.value
  anexando.value = null
  arquivoAnexo.value = null
  if (!f || !a) return
  if (await sPonto.anexarArquivoAtestado(a.codatestado, f)) carregar()
}

const excluir = (a) => {
  $q.dialog({
    title: 'Excluir atestado',
    message: `Excluir ${tipoAtestado(a.tipo).label?.toLowerCase()} de ${formataData(a.inicio)}?`,
    cancel: { label: 'Cancelar', color: 'grey-8', flat: true },
    ok: { label: 'Excluir', color: 'red-5', flat: true },
  }).onOk(async () => {
    if (await sPonto.excluirAtestado(a.codatestado)) carregar()
  })
}

const obrigatorio = (v) => !!v || 'Preenchimento obrigatório'
const motivoObrigatorio = (v) => model.value.tipo !== 'abono' || !!v || 'Diga o motivo do abono'
const horaValida = (v) => /^([01]\d|2[0-3]):[0-5]\d$/.test(v || '') || 'Hora inválida'
const validaFim = (v) => {
  const fim = lerDataBr(v)
  if (!fim || !model.value.inicio) return true
  return fim >= model.value.inicio || 'O fim vem antes do início'
}
const validaHoraFim = (v) =>
  !model.value.horainicio || (v || '') > model.value.horainicio || 'O fim vem antes do início'

// --- lista ---

const textoPeriodo = (a) => {
  const ini = a.inicio?.substring(0, 10)
  const fim = a.fim?.substring(0, 10)
  const dias = diasEntre(ini, fim) + 1
  let t = ini === fim ? formataData(ini) : `${formataData(ini)} a ${formataData(fim)}`
  if (a.horainicio) t += ` · ${a.horainicio.substring(0, 5)}–${a.horafim.substring(0, 5)}`
  else t += dias === 1 ? ' · 1 dia' : ` · ${dias} dias`
  return t
}

const textoDocumento = (a) =>
  [a.medico, a.crm ? `CRM ${a.crm}` : null, a.cid ? `CID ${a.cid}` : null, a.motivo]
    .filter(Boolean)
    .join(' · ')

onMounted(carregar)
watch(() => props.codcolaborador, carregar)
</script>

<template>
  <q-item-label header class="row items-center no-wrap">
    Atestados
    <q-space />
    <q-btn flat dense round size="sm" color="primary" icon="add" @click="novo()">
      <q-tooltip>Novo atestado ou abono</q-tooltip>
    </q-btn>
  </q-item-label>

  <q-list v-if="atestados.length">
    <q-item v-for="a in atestados" :key="a.codatestado">
      <q-item-section avatar>
        <q-icon :name="tipoAtestado(a.tipo).icone" color="grey-6" />
      </q-item-section>
      <q-item-section>
        <q-item-label>{{ tipoAtestado(a.tipo).label }}</q-item-label>
        <q-item-label caption>{{ textoPeriodo(a) }}</q-item-label>
        <q-item-label v-if="textoDocumento(a)" caption>{{ textoDocumento(a) }}</q-item-label>
      </q-item-section>
      <q-item-section side>
        <div class="row no-wrap">
          <MgInfoCriacao :registro="a" />
          <q-btn
            v-if="a.arquivo"
            flat
            dense
            round
            size="sm"
            color="grey-7"
            icon="attach_file"
            @click="sPonto.abrirArquivoAtestado(a.codatestado)"
          >
            <q-tooltip>Ver o documento</q-tooltip>
          </q-btn>
          <q-btn
            v-if="temDocumento(a)"
            flat
            dense
            round
            size="sm"
            color="grey-7"
            icon="add_a_photo"
            :disable="sPonto.salvando"
            @click="escolherArquivo(a)"
          >
            <q-tooltip>{{ a.arquivo ? 'Trocar o documento' : 'Anexar o documento' }}</q-tooltip>
          </q-btn>
          <q-btn flat dense round size="sm" color="grey-7" icon="edit" @click="editar(a)">
            <q-tooltip>Alterar</q-tooltip>
          </q-btn>
          <q-btn flat dense round size="sm" color="grey-7" icon="delete" @click="excluir(a)">
            <q-tooltip>Excluir</q-tooltip>
          </q-btn>
        </div>
      </q-item-section>
    </q-item>
  </q-list>
  <div v-else class="q-px-md q-pb-sm text-caption text-grey-6">Nenhum atestado</div>

  <q-file
    ref="seletor"
    v-model="arquivoAnexo"
    accept=".jpg,.jpeg,.png,.webp,.pdf"
    class="hidden"
    @update:model-value="anexar"
  />

  <q-dialog v-model="dialog">
    <q-card flat class="column no-wrap" style="width: 600px; max-width: 95vw">
      <q-form class="col column no-wrap" @submit.prevent="salvar()">
        <q-item-label header class="text-h6">
          {{ model.codatestado ? 'Alterar atestado' : 'Novo atestado' }}
        </q-item-label>
        <q-separator inset />
        <q-card-section class="col scroll">
          <div class="row q-col-gutter-md">
            <div class="col-12">
              <MgSelect
                v-model="model.tipo"
                :options="TIPOS_ATESTADO"
                label="Tipo"
                emit-value
                map-options
                autofocus
                :rules="[obrigatorio]"
              />
            </div>
            <div class="col-6">
              <MgInputData
                v-model="model.inicio"
                type="date"
                label="Início"
                :rules="[obrigatorio]"
              />
            </div>
            <div class="col-6">
              <MgInputData
                v-model="model.fim"
                type="date"
                label="Fim"
                :rules="[obrigatorio, validaFim]"
              />
            </div>
            <div v-if="podeHoras" class="col-12">
              <q-toggle v-model="model.emhoras" label="Só algumas horas do dia" />
            </div>
            <template v-if="podeHoras && model.emhoras">
              <div class="col-6">
                <MgInput
                  v-model="model.horainicio"
                  label="Das"
                  mask="##:##"
                  :rules="[obrigatorio, horaValida]"
                />
              </div>
              <div class="col-6">
                <MgInput
                  v-model="model.horafim"
                  label="Às"
                  mask="##:##"
                  :rules="[obrigatorio, horaValida, validaHoraFim]"
                />
              </div>
            </template>
            <template v-if="comDocumento">
              <div class="col-6">
                <MgInputData v-model="model.emissao" type="date" label="Emissão" />
              </div>
              <div class="col-6">
                <MgInput v-model="model.cid" label="CID" maxlength="10" />
              </div>
              <div class="col-8">
                <MgInput v-model="model.medico" label="Médico" maxlength="100" />
              </div>
              <div class="col-4">
                <MgInput v-model="model.crm" label="CRM" maxlength="20" />
              </div>
            </template>
            <div class="col-12">
              <MgInput
                v-model="model.motivo"
                label="Motivo"
                maxlength="150"
                :hint="model.tipo === 'abono' ? 'Obrigatório no abono' : ''"
                :rules="[motivoObrigatorio]"
              />
            </div>
            <div class="col-12">
              <q-file
                v-model="arquivo"
                outlined
                label="Foto ou PDF do documento"
                accept="image/*,application/pdf"
                :hint="model.arquivo ? 'Já tem um documento; escolher outro troca' : ''"
                clearable
              >
                <template #prepend>
                  <q-icon name="attach_file" />
                </template>
              </q-file>
            </div>
            <div class="col-12">
              <MgInput v-model="model.observacoes" label="Observações" type="textarea" autogrow />
            </div>
          </div>
        </q-card-section>
        <q-separator inset />
        <q-card-actions align="right" class="text-primary">
          <q-btn flat label="Cancelar" color="grey-8" v-close-popup tabindex="-1" />
          <q-btn
            flat
            label="Salvar"
            type="submit"
            :loading="sPonto.salvando"
            :disable="sPonto.salvando"
          />
        </q-card-actions>
      </q-form>
    </q-card>
  </q-dialog>
</template>
