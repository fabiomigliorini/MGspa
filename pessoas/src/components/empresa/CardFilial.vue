<script setup>
// Card da filial na tela Empresas (TASK-298): o detalhe da filial condensado, o Simples (quem
// emite NFS-e) e as unidades de negócio com os setores de cada uma.
import { ref, computed } from 'vue'
import { useQuasar } from 'quasar'
import { empresaStore } from 'src/stores/empresa'
import { unidadeNegocioStore } from 'src/stores/unidadenegocio'
import { setorStore } from 'src/stores/setor'
import { useAuthStore } from 'src/stores/auth'
import { extrairErro } from 'src/utils/rhFormatters'
import { formataCodigo, formataTimestamp } from '@components/formatters'
import MgInfoCriacao from '@components/MgInfoCriacao.vue'
import FilialSimples from 'components/empresa/FilialSimples.vue'
import DialogFilial from 'components/empresa/DialogFilial.vue'
import DialogSenhaCertificado from 'components/empresa/DialogSenhaCertificado.vue'
import DialogUnidade from 'components/empresa/DialogUnidade.vue'
import DialogSetor from 'components/empresa/DialogSetor.vue'

const props = defineProps({
  filial: { type: Object, required: true },
})

const $q = useQuasar()
const sEmpresa = empresaStore()
const sUnidade = unidadeNegocioStore()
const sSetor = setorStore()
const auth = useAuthStore()

// Filial é cadastro do Administrador; unidade e setor, de Meta e RH (a API recusa o resto)
const admin = computed(() => auth.temPermissao('Administrador'))

// O olho do título do card: 'ativos' esconde as unidades e os setores inativos; 'todos' mostra
const filtro = ref('ativos')
const ativo = (registro) => filtro.value === 'todos' || !registro.inativo

const unidades = computed(() =>
  (sUnidade.listagem || []).filter((u) => u.codfilial === props.filial.codfilial && ativo(u)),
)

const setoresDaUnidade = (unidade) =>
  (sSetor.listagem || []).filter(
    (s) => s.codunidadenegocio === unidade.codunidadenegocio && ativo(s),
  )

// --- DETALHE EM LINHAS: pessoa e regime, notas, NFC-e (e o Simples, no componente dele) ---

const crtLabel = computed(
  () =>
    ({ 1: 'Simples Nacional', 2: 'Simples Nacional - Excesso', 3: 'Regime Normal' })[
      props.filial.crt
    ],
)

const emite = computed(() => {
  const f = props.filial
  const partes = []
  if (f.emitenfe) partes.push('NF-e')
  if (f.emitenfse) partes.push('NFS-e')
  if (f.dfe) partes.push('DF-e')
  return partes.length ? 'Emite ' + partes.join(' · ') : 'Não emite'
})

// Série sem o nome quando só há a da NF-e; com as duas, cada uma com o nome
const notasDetalhe = computed(() => {
  const f = props.filial
  const partes = []
  if (f.nfeserie && f.nfseserie) partes.push('Série NF-e ' + f.nfeserie + ' · DPS ' + f.nfseserie)
  else if (f.nfeserie) partes.push('Série ' + f.nfeserie)
  else if (f.nfseserie) partes.push('Série DPS ' + f.nfseserie)
  if (f.ultimonsu) partes.push('último NSU ' + f.ultimonsu)
  return partes.join(' · ')
})

const mostraNotas = computed(() => {
  const f = props.filial
  return f.emitenfe || f.emitenfse || f.dfe || notasDetalhe.value
})

// O token da NFC-e e o do IBPT só o Administrador vê; o ID não é segredo
const nfceDetalhe = computed(() => {
  const f = props.filial
  const partes = []
  if (f.idtokennfce) partes.push('ID ' + f.idtokennfce)
  if (admin.value && f.tokennfce) partes.push(f.tokennfce)
  return partes.join(' · ')
})

const acbr = computed(() =>
  [props.filial.acbrmonitorip, props.filial.acbrmonitorporta].filter(Boolean).join(':'),
)

// --- FILIAL ---

const dialogFilial = ref(false)
const dialogSenha = ref(false)

const inativarFilial = async () => {
  try {
    await sEmpresa.inativarFilial(props.filial.codfilial)
    avisaOk('Inativado')
  } catch (error) {
    avisaErro(error, 'Erro ao inativar')
  }
}

const ativarFilial = async () => {
  try {
    await sEmpresa.ativarFilial(props.filial.codfilial)
    avisaOk('Ativado')
  } catch (error) {
    avisaErro(error, 'Erro ao ativar')
  }
}

const excluirFilial = () => {
  $q.dialog({
    title: 'Excluir Filial',
    message: `Para excluir a filial "${props.filial.filial}", digite EXCLUIR abaixo:`,
    prompt: {
      model: '',
      type: 'text',
      isValid: (val) => val === 'EXCLUIR',
    },
    cancel: { label: 'Cancelar', color: 'grey-8', flat: true },
    ok: { label: 'Excluir', color: 'red-5', flat: true },
  }).onOk(async () => {
    try {
      await sEmpresa.removerFilial(props.filial.codfilial)
      avisaOk('Filial excluída')
    } catch (error) {
      avisaErro(error, 'Erro ao excluir filial')
    }
  })
}

// --- UNIDADE ---

const dialogUnidade = ref(false)
const unidadeEditando = ref({})

const novaUnidade = () => {
  unidadeEditando.value = { codfilial: props.filial.codfilial }
  dialogUnidade.value = true
}

const editarUnidade = (unidade) => {
  unidadeEditando.value = unidade
  dialogUnidade.value = true
}

const excluirUnidade = (unidade) => {
  $q.dialog({
    title: 'Excluir Unidade',
    message: 'Tem certeza que deseja excluir "' + unidade.descricao + '"?',
    cancel: { label: 'Cancelar', color: 'grey-8', flat: true },
    ok: { label: 'Excluir', color: 'red-5', flat: true },
  }).onOk(async () => {
    try {
      await sUnidade.excluir(unidade.codunidadenegocio)
      avisaOk('Unidade excluída')
    } catch (error) {
      avisaErro(error, 'Erro ao excluir unidade')
    }
  })
}

const inativarUnidade = async (unidade) => {
  try {
    await sUnidade.inativar(unidade.codunidadenegocio)
    avisaOk('Inativado')
  } catch (error) {
    avisaErro(error, 'Erro ao inativar')
  }
}

const ativarUnidade = async (unidade) => {
  try {
    await sUnidade.ativar(unidade.codunidadenegocio)
    avisaOk('Ativado')
  } catch (error) {
    avisaErro(error, 'Erro ao ativar')
  }
}

// --- SETOR ---

const dialogSetor = ref(false)
const setorEditando = ref({})

const novoSetor = (unidade) => {
  setorEditando.value = { codunidadenegocio: unidade.codunidadenegocio }
  dialogSetor.value = true
}

const editarSetor = (setor) => {
  setorEditando.value = setor
  dialogSetor.value = true
}

const excluirSetor = (setor) => {
  $q.dialog({
    title: 'Excluir Setor',
    message: 'Tem certeza que deseja excluir "' + setor.setor + '"?',
    cancel: { label: 'Cancelar', color: 'grey-8', flat: true },
    ok: { label: 'Excluir', color: 'red-5', flat: true },
  }).onOk(async () => {
    try {
      await sSetor.excluir(setor.codsetor)
      avisaOk('Setor excluído')
    } catch (error) {
      avisaErro(error, 'Erro ao excluir setor')
    }
  })
}

const inativarSetor = async (setor) => {
  try {
    await sSetor.inativar(setor.codsetor)
    avisaOk('Inativado')
  } catch (error) {
    avisaErro(error, 'Erro ao inativar')
  }
}

const ativarSetor = async (setor) => {
  try {
    await sSetor.ativar(setor.codsetor)
    avisaOk('Ativado')
  } catch (error) {
    avisaErro(error, 'Erro ao ativar')
  }
}

// --- AVISOS ---

function avisaOk(message) {
  $q.notify({ color: 'green-5', textColor: 'white', icon: 'done', message })
}

function avisaErro(error, fallback) {
  $q.notify({
    color: 'red-5',
    textColor: 'white',
    icon: 'error',
    message: extrairErro(error, fallback),
  })
}
</script>

<template>
  <q-card flat bordered>
    <DialogFilial v-model="dialogFilial" :filial="filial" />
    <DialogSenhaCertificado v-model="dialogSenha" :filial="filial" />
    <DialogUnidade v-model="dialogUnidade" :unidade="unidadeEditando" />
    <DialogSetor v-model="dialogSetor" :setor="setorEditando" />

    <!-- TÍTULO: a filial e as ações dela -->
    <q-item-label header class="row items-center no-wrap">
      <span class="ellipsis" :class="{ 'text-strike': filial.inativo }">{{ filial.filial }}</span>
      <span class="q-ml-xs text-no-wrap">
        {{ formataCodigo(filial.codfilial, 3) }}
        <template v-if="filial.empresadominio"> · Domínio {{ filial.empresadominio }}</template>
      </span>
      <q-badge v-if="filial.inativo" color="red-5" label="Inativa" class="q-ml-xs">
        <q-tooltip>Inativa desde {{ formataTimestamp(filial.inativo) }}</q-tooltip>
      </q-badge>
      <q-space />
      <q-btn
        flat
        dense
        round
        size="sm"
        :color="filtro === 'todos' ? 'primary' : 'grey-7'"
        :icon="filtro === 'todos' ? 'visibility' : 'visibility_off'"
        @click="filtro = filtro === 'todos' ? 'ativos' : 'todos'"
      >
        <q-tooltip>
          {{
            filtro === 'todos'
              ? 'Mostrar só as unidades e os setores ativos'
              : 'Mostrar as unidades e os setores inativos'
          }}
        </q-tooltip>
      </q-btn>
      <MgInfoCriacao :registro="filial" />
      <q-btn
        v-if="admin"
        flat
        dense
        round
        size="sm"
        color="grey-7"
        icon="edit"
        @click="dialogFilial = true"
      >
        <q-tooltip>Editar</q-tooltip>
      </q-btn>
      <q-btn
        v-if="admin"
        flat
        dense
        round
        size="sm"
        color="grey-7"
        icon="key"
        @click="dialogSenha = true"
      >
        <q-tooltip>Senha do certificado</q-tooltip>
      </q-btn>
      <template v-if="admin">
        <q-btn
          v-if="!filial.inativo"
          flat
          dense
          round
          size="sm"
          color="grey-7"
          icon="pause"
          @click="inativarFilial"
        >
          <q-tooltip>Inativar</q-tooltip>
        </q-btn>
        <q-btn
          v-else
          flat
          dense
          round
          size="sm"
          color="grey-7"
          icon="play_arrow"
          @click="ativarFilial"
        >
          <q-tooltip>Ativar</q-tooltip>
        </q-btn>
      </template>
      <q-btn
        v-if="admin"
        flat
        dense
        round
        size="sm"
        color="grey-7"
        icon="delete"
        @click="excluirFilial"
      >
        <q-tooltip>Excluir</q-tooltip>
      </q-btn>
      <q-btn flat dense round size="sm" color="primary" icon="add" @click="novaUnidade">
        <q-tooltip>Nova Unidade de Negócio</q-tooltip>
      </q-btn>
    </q-item-label>

    <!-- DETALHE EM LINHAS -->
    <q-list>
      <q-item v-if="filial.codpessoa || crtLabel">
        <q-item-section avatar>
          <q-icon name="business" color="grey-6" />
        </q-item-section>
        <q-item-section>
          <q-item-label v-if="filial.codpessoa" class="ellipsis">
            <router-link
              :to="'/pessoa/' + filial.codpessoa"
              class="text-primary"
              style="text-decoration: none"
            >
              {{ filial.Pessoa?.fantasia || filial.codpessoa }}
            </router-link>
          </q-item-label>
          <q-item-label v-if="crtLabel" caption>{{ crtLabel }}</q-item-label>
        </q-item-section>
      </q-item>

      <q-item v-if="mostraNotas">
        <q-item-section avatar>
          <q-icon name="receipt" color="grey-6" />
        </q-item-section>
        <q-item-section>
          <q-item-label>{{ emite }}</q-item-label>
          <q-item-label v-if="notasDetalhe" caption>{{ notasDetalhe }}</q-item-label>
        </q-item-section>
      </q-item>

      <q-item v-if="filial.idtokennfce || filial.tokennfce">
        <q-item-section avatar>
          <q-icon name="point_of_sale" color="grey-6" />
        </q-item-section>
        <q-item-section>
          <q-item-label>Emite NFC-e</q-item-label>
          <q-item-label v-if="nfceDetalhe" caption class="ellipsis">{{ nfceDetalhe }}</q-item-label>
          <q-item-label v-if="admin && filial.tokenibpt" caption class="ellipsis">
            IBPT {{ filial.tokenibpt }}
          </q-item-label>
        </q-item-section>
      </q-item>

      <q-item v-if="acbr || filial.caminhomonitoracbr || filial.caminhoredeacbr">
        <q-item-section avatar>
          <q-icon name="lan" color="grey-6" />
        </q-item-section>
        <q-item-section>
          <q-item-label>ACBr Monitor</q-item-label>
          <q-item-label v-if="acbr" caption>{{ acbr }}</q-item-label>
          <q-item-label v-if="filial.caminhomonitoracbr" caption class="ellipsis">
            {{ filial.caminhomonitoracbr }}
          </q-item-label>
          <q-item-label v-if="filial.caminhoredeacbr" caption class="ellipsis">
            {{ filial.caminhoredeacbr }}
          </q-item-label>
        </q-item-section>
      </q-item>

      <!-- SIMPLES: o último mês dos percentuais da nota de serviço (TASK-280) -->
      <FilialSimples v-if="filial.emitenfse" :codfilial="filial.codfilial" />
    </q-list>

    <!-- UNIDADES DE NEGÓCIO: um subtítulo por unidade, com os setores dela embaixo -->
    <template v-for="unidade in unidades" :key="unidade.codunidadenegocio">
      <q-item-label header class="row items-center no-wrap">
        <span class="ellipsis" :class="{ 'text-strike': unidade.inativo }">
          Unidade {{ unidade.descricao }}
        </span>
        <q-badge v-if="unidade.inativo" color="red-5" label="Inativa" class="q-ml-xs">
          <q-tooltip>Inativa desde {{ formataTimestamp(unidade.inativo) }}</q-tooltip>
        </q-badge>
        <q-space />
        <q-btn
          flat
          dense
          round
          size="sm"
          color="grey-7"
          icon="edit"
          @click="editarUnidade(unidade)"
        >
          <q-tooltip>Editar a unidade</q-tooltip>
        </q-btn>
        <q-btn
          v-if="!unidade.inativo"
          flat
          dense
          round
          size="sm"
          color="grey-7"
          icon="pause"
          @click="inativarUnidade(unidade)"
        >
          <q-tooltip>Inativar a unidade</q-tooltip>
        </q-btn>
        <q-btn
          v-else
          flat
          dense
          round
          size="sm"
          color="grey-7"
          icon="play_arrow"
          @click="ativarUnidade(unidade)"
        >
          <q-tooltip>Ativar a unidade</q-tooltip>
        </q-btn>
        <q-btn
          flat
          dense
          round
          size="sm"
          color="grey-7"
          icon="delete"
          @click="excluirUnidade(unidade)"
        >
          <q-tooltip>Excluir a unidade</q-tooltip>
        </q-btn>
        <q-btn flat dense round size="sm" color="primary" icon="add" @click="novoSetor(unidade)">
          <q-tooltip>Novo Setor</q-tooltip>
        </q-btn>
      </q-item-label>

      <q-list>
        <template v-for="(setor, i) in setoresDaUnidade(unidade)" :key="setor.codsetor">
          <q-separator v-if="i > 0" inset />
          <q-item>
            <q-item-section avatar>
              <q-icon name="groups" color="grey-6" />
            </q-item-section>
            <q-item-section>
              <q-item-label :class="{ 'text-strike': setor.inativo }">{{
                setor.setor
              }}</q-item-label>
              <q-item-label caption>{{ setor.TipoSetor?.tiposetor }}</q-item-label>
              <q-item-label v-if="setor.telefone || setor.celular" caption>
                <span v-if="setor.telefone" class="text-no-wrap">{{ setor.telefone }}</span>
                <template v-if="setor.telefone && setor.celular"> · </template>
                <span v-if="setor.celular" class="text-no-wrap">{{ setor.celular }}</span>
              </q-item-label>
              <q-item-label v-if="setor.inativo" caption class="text-red-14">
                Inativo desde {{ formataTimestamp(setor.inativo) }}
              </q-item-label>
              <q-item-label
                v-else-if="
                  setor.indicadorvendedor ||
                  setor.indicadorcaixa ||
                  setor.indicadorcoletivo ||
                  setor.indicadorfila
                "
                caption
              >
                <q-badge
                  v-if="setor.indicadorvendedor"
                  color="blue"
                  label="Vendedor"
                  class="q-mr-xs"
                />
                <q-badge v-if="setor.indicadorcaixa" color="purple" label="Caixa" class="q-mr-xs" />
                <q-badge
                  v-if="setor.indicadorcoletivo"
                  color="teal"
                  label="Coletivo"
                  class="q-mr-xs"
                />
                <q-badge v-if="setor.indicadorfila" color="orange" label="Fila" />
              </q-item-label>
            </q-item-section>
            <q-item-section side>
              <div class="row items-center no-wrap">
                <q-btn
                  flat
                  dense
                  round
                  size="sm"
                  color="grey-7"
                  icon="edit"
                  @click="editarSetor(setor)"
                >
                  <q-tooltip>Editar</q-tooltip>
                </q-btn>
                <q-btn
                  v-if="!setor.inativo"
                  flat
                  dense
                  round
                  size="sm"
                  color="grey-7"
                  icon="pause"
                  @click="inativarSetor(setor)"
                >
                  <q-tooltip>Inativar</q-tooltip>
                </q-btn>
                <q-btn
                  v-else
                  flat
                  dense
                  round
                  size="sm"
                  color="grey-7"
                  icon="play_arrow"
                  @click="ativarSetor(setor)"
                >
                  <q-tooltip>Ativar</q-tooltip>
                </q-btn>
                <q-btn
                  flat
                  dense
                  round
                  size="sm"
                  color="grey-7"
                  icon="delete"
                  @click="excluirSetor(setor)"
                >
                  <q-tooltip>Excluir</q-tooltip>
                </q-btn>
              </div>
            </q-item-section>
          </q-item>
        </template>
      </q-list>
    </template>
  </q-card>
</template>
