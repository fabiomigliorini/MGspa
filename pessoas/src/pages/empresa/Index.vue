<script setup>
// Empresas (TASK-298): um título por empresa e um card por filial, com o detalhe da filial, o
// Simples e as unidades de negócio com os setores dentro. Empresa, filial, unidade, setor e tipo
// de setor se cadastram aqui, em janela.
import MgInput from '@components/MgInput.vue'
import { ref, computed, onMounted } from 'vue'
import { useQuasar } from 'quasar'
import { empresaStore } from 'src/stores/empresa'
import { unidadeNegocioStore } from 'src/stores/unidadenegocio'
import { setorStore } from 'src/stores/setor'
import { tipoSetorStore } from 'src/stores/tiposetor'
import { useAuthStore } from 'src/stores/auth'
import { extrairErro } from 'src/utils/rhFormatters'
import { formataTimestamp } from '@components/formatters'
import MGLayout from 'layouts/MGLayout.vue'
import MgInfoCriacao from '@components/MgInfoCriacao.vue'
import CardFilial from 'components/empresa/CardFilial.vue'
import DialogEmpresa from 'components/empresa/DialogEmpresa.vue'
import DialogContingencia from 'components/empresa/DialogContingencia.vue'
import DialogFilial from 'components/empresa/DialogFilial.vue'
import DialogUnidade from 'components/empresa/DialogUnidade.vue'

const $q = useQuasar()
const sEmpresa = empresaStore()
const sUnidade = unidadeNegocioStore()
const sSetor = setorStore()
const sTipoSetor = tipoSetorStore()
const auth = useAuthStore()

// Empresa e filial são cadastro do Administrador; unidade e setor, de Meta e RH (a API recusa)
const admin = computed(() => auth.temPermissao('Administrador'))
// Entrar e sair da contingência da NFC-e: Gerente, como era na tela de editar empresa
const podeContingencia = computed(() => auth.temPermissao('Gerente'))

// --- FILTROS ---

// Um olho por lugar, como nos cards da pessoa: o do topo mostra as empresas inativas; o do
// título de cada empresa, as filiais inativas dela; o do card da filial, unidades e setores
const filtroEmpresa = ref('ativos')
const filiaisInativas = ref({})
const filtroTipoSetor = ref('ativos')

const empresasVisiveis = computed(() =>
  (sEmpresa.empresas || []).filter((e) => filtroEmpresa.value === 'todos' || !e.inativo),
)

const mostraFiliaisInativas = (empresa) => !!filiaisInativas.value[empresa.codempresa]

const alternaFiliaisInativas = (empresa) => {
  filiaisInativas.value[empresa.codempresa] = !mostraFiliaisInativas(empresa)
}

const filiaisDaEmpresa = (empresa) =>
  (sEmpresa.todasFiliais || []).filter(
    (f) => f.codempresa === empresa.codempresa && (mostraFiliaisInativas(empresa) || !f.inativo),
  )

const temFilial = (empresa) =>
  (sEmpresa.todasFiliais || []).some((f) => f.codempresa === empresa.codempresa)

const unidadesSemFilial = computed(() => (sUnidade.listagem || []).filter((u) => !u.codfilial))

const tiposSetorFiltrados = computed(() => {
  const lista = sTipoSetor.listagem || []
  if (filtroTipoSetor.value === 'ativos') return lista.filter((x) => !x.inativo)
  return lista
})

// --- AVISOS ---

const avisaOk = (message) => {
  $q.notify({ color: 'green-5', textColor: 'white', icon: 'done', message })
}

const avisaErro = (error, fallback) => {
  $q.notify({
    color: 'red-5',
    textColor: 'white',
    icon: 'error',
    message: extrairErro(error, fallback),
  })
}

// --- EMPRESA ---

const dialogEmpresa = ref(false)
const empresaEditando = ref({})

const novaEmpresa = () => {
  empresaEditando.value = {}
  dialogEmpresa.value = true
}

const editarEmpresa = (empresa) => {
  empresaEditando.value = empresa
  dialogEmpresa.value = true
}

const excluirEmpresa = (empresa) => {
  if (temFilial(empresa)) {
    $q.notify({
      color: 'red-5',
      textColor: 'white',
      icon: 'error',
      message: 'Não é possível excluir uma empresa que possui filiais. Exclua as filiais primeiro.',
    })
    return
  }
  $q.dialog({
    title: 'Excluir Empresa',
    message: `Para excluir a empresa "${empresa.empresa}", digite EXCLUIR abaixo:`,
    prompt: {
      model: '',
      type: 'text',
      isValid: (val) => val === 'EXCLUIR',
    },
    cancel: { label: 'Cancelar', color: 'grey-8', flat: true },
    ok: { label: 'Excluir', color: 'red-5', flat: true },
  }).onOk(async () => {
    try {
      await sEmpresa.removerEmpresa(empresa.codempresa)
      avisaOk('Empresa excluída')
    } catch (error) {
      avisaErro(error, 'Erro ao excluir empresa')
    }
  })
}

const inativarEmpresa = async (empresa) => {
  try {
    await sEmpresa.inativarEmpresa(empresa.codempresa)
    avisaOk('Inativado')
  } catch (error) {
    avisaErro(error, 'Erro ao inativar')
  }
}

const ativarEmpresa = async (empresa) => {
  try {
    await sEmpresa.ativarEmpresa(empresa.codempresa)
    avisaOk('Ativado')
  } catch (error) {
    avisaErro(error, 'Erro ao ativar')
  }
}

// --- CONTINGÊNCIA DA NFC-e: entrar abre janela; voltar ao normal pede confirmação ---

const dialogContingencia = ref(false)
const empresaContingencia = ref({})

const entrarContingencia = (empresa) => {
  empresaContingencia.value = empresa
  dialogContingencia.value = true
}

const sairContingencia = (empresa) => {
  $q.dialog({
    title: 'Voltar ao modo normal',
    message:
      'A NFC-e de ' +
      empresa.empresa +
      ' volta a ser transmitida direto para a SEFAZ. As notas já emitidas off-line continuam ' +
      'pendentes e serão transmitidas pelo robô.',
    cancel: { label: 'Cancelar', color: 'grey-8', flat: true },
    ok: { label: 'Voltar ao normal', color: 'primary', flat: true },
  }).onOk(async () => {
    try {
      await sEmpresa.sairContingencia(empresa.codempresa)
      await sEmpresa.buscarEmpresas()
      avisaOk('Emissão normal restabelecida')
    } catch (error) {
      avisaErro(error, 'Erro ao sair da contingência')
    }
  })
}

// --- FILIAL NOVA (editar fica no card) ---

const dialogFilial = ref(false)
const filialNova = ref({})

const novaFilial = (empresa) => {
  filialNova.value = { codempresa: empresa.codempresa }
  dialogFilial.value = true
}

// --- UNIDADE SEM FILIAL ---

const dialogUnidade = ref(false)
const unidadeEditando = ref({})

const editarUnidade = (unidade) => {
  unidadeEditando.value = unidade
  dialogUnidade.value = true
}

// --- TIPO DE SETOR ---

const dialogTipoSetor = ref(false)
const isNovoTipoSetor = ref(false)
const modelTipoSetor = ref({})

const abrirNovoTipoSetor = () => {
  modelTipoSetor.value = { tiposetor: '' }
  isNovoTipoSetor.value = true
  dialogTipoSetor.value = true
}

const editarTipoSetor = (tipo) => {
  modelTipoSetor.value = {
    codtiposetor: tipo.codtiposetor,
    tiposetor: tipo.tiposetor,
  }
  isNovoTipoSetor.value = false
  dialogTipoSetor.value = true
}

const submitTipoSetor = async () => {
  dialogTipoSetor.value = false
  try {
    if (isNovoTipoSetor.value) {
      await sTipoSetor.criar(modelTipoSetor.value)
      avisaOk('Tipo criado')
    } else {
      await sTipoSetor.atualizar(modelTipoSetor.value.codtiposetor, modelTipoSetor.value)
      avisaOk('Tipo alterado')
    }
    await sTipoSetor.getListagem()
  } catch (error) {
    avisaErro(error, 'Erro ao salvar tipo de setor')
  }
}

const excluirTipoSetor = (tipo) => {
  $q.dialog({
    title: 'Excluir Tipo de Setor',
    message: 'Tem certeza que deseja excluir "' + tipo.tiposetor + '"?',
    cancel: { label: 'Cancelar', color: 'grey-8', flat: true },
    ok: { label: 'Excluir', color: 'red-5', flat: true },
  }).onOk(async () => {
    try {
      await sTipoSetor.excluir(tipo.codtiposetor)
      avisaOk('Tipo excluído')
    } catch (error) {
      avisaErro(error, 'Erro ao excluir tipo de setor')
    }
  })
}

const inativarTipoSetor = async (tipo) => {
  try {
    await sTipoSetor.inativar(tipo.codtiposetor)
    avisaOk('Inativado')
  } catch (error) {
    avisaErro(error, 'Erro ao inativar')
  }
}

const ativarTipoSetor = async (tipo) => {
  try {
    await sTipoSetor.ativar(tipo.codtiposetor)
    avisaOk('Ativado')
  } catch (error) {
    avisaErro(error, 'Erro ao ativar')
  }
}

// --- LIFECYCLE ---

onMounted(async () => {
  try {
    await Promise.all([
      sEmpresa.buscarEmpresas(),
      sEmpresa.buscarTodasFiliais(),
      sUnidade.getListagem(),
      sSetor.getListagem(),
      sTipoSetor.getListagem(),
    ])
  } catch (error) {
    avisaErro(error, 'Erro ao carregar dados')
  }
})
</script>

<template>
  <DialogEmpresa v-model="dialogEmpresa" :empresa="empresaEditando" />
  <DialogContingencia v-model="dialogContingencia" :empresa="empresaContingencia" />
  <DialogFilial v-model="dialogFilial" :filial="filialNova" />
  <DialogUnidade v-model="dialogUnidade" :unidade="unidadeEditando" />

  <!-- DIALOG TIPO SETOR -->
  <q-dialog v-model="dialogTipoSetor">
    <q-card flat style="width: 400px; max-width: 90vw">
      <q-form @submit.prevent="submitTipoSetor">
        <q-item-label header class="text-h6">
          <template v-if="isNovoTipoSetor">Novo Tipo de Setor</template>
          <template v-else>Editar Tipo de Setor</template>
        </q-item-label>

        <q-separator inset />

        <q-card-section>
          <MgInput
            v-model="modelTipoSetor.tiposetor"
            label="Tipo de Setor"
            autofocus
            :rules="[(val) => (val && val.length > 0) || 'Nome obrigatório']"
          />
        </q-card-section>

        <q-separator inset />

        <q-card-actions align="right">
          <q-btn flat label="Cancelar" color="grey-8" v-close-popup tabindex="-1" />
          <q-btn flat label="Salvar" color="primary" type="submit" />
        </q-card-actions>
      </q-form>
    </q-card>
  </q-dialog>

  <MGLayout>
    <template #tituloPagina>
      <span class="q-pl-sm">Empresas</span>
    </template>

    <template #content>
      <q-page>
        <div class="q-pa-md" style="max-width: 1086px; margin: auto">
          <!-- CABEÇALHO: o título da tela com o olho das empresas inativas e a nova empresa -->
          <div class="row items-center no-wrap q-mb-md">
            <div class="text-h5">Empresas</div>
            <q-space />
            <q-btn
              flat
              dense
              round
              size="sm"
              :color="filtroEmpresa === 'todos' ? 'primary' : 'grey-7'"
              :icon="filtroEmpresa === 'todos' ? 'visibility' : 'visibility_off'"
              @click="filtroEmpresa = filtroEmpresa === 'todos' ? 'ativos' : 'todos'"
            >
              <q-tooltip>
                {{
                  filtroEmpresa === 'todos'
                    ? 'Mostrar só as empresas ativas'
                    : 'Mostrar as empresas inativas'
                }}
              </q-tooltip>
            </q-btn>
            <q-btn
              v-if="admin"
              flat
              dense
              round
              size="sm"
              color="primary"
              icon="add"
              @click="novaEmpresa"
            >
              <q-tooltip>Nova Empresa</q-tooltip>
            </q-btn>
          </div>

          <!-- UM TÍTULO POR EMPRESA, UM CARD POR FILIAL -->
          <div v-for="empresa in empresasVisiveis" :key="empresa.codempresa" class="q-mb-lg">
            <div class="row items-center no-wrap q-mb-sm">
              <div class="text-h6 ellipsis" :class="{ 'text-strike': empresa.inativo }">
                {{ empresa.empresa }}
              </div>
              <q-badge v-if="empresa.inativo" color="red-5" label="Inativa" class="q-ml-sm">
                <q-tooltip>Inativa desde {{ formataTimestamp(empresa.inativo) }}</q-tooltip>
              </q-badge>
              <q-badge
                v-if="empresa.modoemissaonfce === 9"
                color="orange"
                class="q-ml-sm"
                :label="
                  empresa.contingenciadata
                    ? 'NFC-e em contingência desde ' + formataTimestamp(empresa.contingenciadata)
                    : 'NFC-e em contingência'
                "
              >
                <q-tooltip v-if="empresa.contingenciajustificativa">
                  {{ empresa.contingenciajustificativa }}
                </q-tooltip>
              </q-badge>
              <q-badge v-else outline color="grey-7" class="q-ml-sm" label="NFC-e Normal" />
              <template v-if="podeContingencia">
                <q-btn
                  v-if="empresa.modoemissaonfce === 9"
                  flat
                  dense
                  round
                  size="sm"
                  color="grey-7"
                  icon="cloud_done"
                  class="q-ml-xs"
                  @click="sairContingencia(empresa)"
                >
                  <q-tooltip>Voltar a NFC-e ao normal</q-tooltip>
                </q-btn>
                <q-btn
                  v-else
                  flat
                  dense
                  round
                  size="sm"
                  color="grey-7"
                  icon="cloud_off"
                  class="q-ml-xs"
                  @click="entrarContingencia(empresa)"
                >
                  <q-tooltip>Entrar em contingência da NFC-e</q-tooltip>
                </q-btn>
              </template>
              <q-space />
              <q-btn
                flat
                dense
                round
                size="sm"
                :color="mostraFiliaisInativas(empresa) ? 'primary' : 'grey-7'"
                :icon="mostraFiliaisInativas(empresa) ? 'visibility' : 'visibility_off'"
                @click="alternaFiliaisInativas(empresa)"
              >
                <q-tooltip>
                  {{
                    mostraFiliaisInativas(empresa)
                      ? 'Mostrar só as filiais ativas'
                      : 'Mostrar as filiais inativas'
                  }}
                </q-tooltip>
              </q-btn>
              <MgInfoCriacao :registro="empresa" />
              <q-btn
                v-if="admin"
                flat
                dense
                round
                size="sm"
                color="grey-7"
                icon="edit"
                @click="editarEmpresa(empresa)"
              >
                <q-tooltip>Editar</q-tooltip>
              </q-btn>
              <template v-if="admin">
                <q-btn
                  v-if="!empresa.inativo"
                  flat
                  dense
                  round
                  size="sm"
                  color="grey-7"
                  icon="pause"
                  @click="inativarEmpresa(empresa)"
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
                  @click="ativarEmpresa(empresa)"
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
                @click="excluirEmpresa(empresa)"
              >
                <q-tooltip>Excluir</q-tooltip>
              </q-btn>
              <q-btn
                v-if="admin"
                flat
                dense
                round
                size="sm"
                color="primary"
                icon="add"
                @click="novaFilial(empresa)"
              >
                <q-tooltip>Nova Filial</q-tooltip>
              </q-btn>
            </div>

            <div v-if="filiaisDaEmpresa(empresa).length" class="row q-col-gutter-md">
              <div
                v-for="filial in filiaisDaEmpresa(empresa)"
                :key="filial.codfilial"
                class="col-12 col-md-6"
              >
                <CardFilial :filial="filial" class="full-height" />
              </div>
            </div>
            <div v-else class="text-grey-7">
              <template v-if="temFilial(empresa)">Nenhuma filial ativa</template>
              <template v-else>Nenhuma filial</template>
            </div>
          </div>

          <!-- UNIDADES SEM FILIAL (a coluna aceita vazio; só aparece se houver) -->
          <q-card v-if="unidadesSemFilial.length" flat bordered class="q-mb-lg">
            <q-item-label header>Unidades de Negócio sem filial</q-item-label>
            <q-list separator>
              <q-item v-for="unidade in unidadesSemFilial" :key="unidade.codunidadenegocio">
                <q-item-section>
                  <q-item-label :class="{ 'text-strike': unidade.inativo }">
                    {{ unidade.descricao }}
                  </q-item-label>
                </q-item-section>
                <q-item-section side>
                  <q-btn
                    flat
                    dense
                    round
                    size="sm"
                    color="grey-7"
                    icon="edit"
                    @click="editarUnidade(unidade)"
                  >
                    <q-tooltip>Editar</q-tooltip>
                  </q-btn>
                </q-item-section>
              </q-item>
            </q-list>
          </q-card>

          <!-- TIPOS DE SETOR -->
          <div class="row q-col-gutter-md">
            <div class="col-12 col-md-6">
              <q-card flat bordered>
                <q-item-label header class="row items-center no-wrap">
                  Tipos de Setor
                  <q-space />
                  <q-btn
                    flat
                    dense
                    round
                    size="sm"
                    :color="filtroTipoSetor === 'todos' ? 'primary' : 'grey-7'"
                    :icon="filtroTipoSetor === 'todos' ? 'visibility' : 'visibility_off'"
                    @click="filtroTipoSetor = filtroTipoSetor === 'todos' ? 'ativos' : 'todos'"
                  >
                    <q-tooltip>
                      {{
                        filtroTipoSetor === 'todos' ? 'Mostrar só os ativos' : 'Mostrar inativos'
                      }}
                    </q-tooltip>
                  </q-btn>
                  <q-btn
                    flat
                    dense
                    round
                    size="sm"
                    color="primary"
                    icon="add"
                    @click="abrirNovoTipoSetor()"
                  >
                    <q-tooltip>Novo Tipo de Setor</q-tooltip>
                  </q-btn>
                </q-item-label>

                <q-list v-if="tiposSetorFiltrados.length > 0" separator>
                  <q-item v-for="tipo in tiposSetorFiltrados" :key="tipo.codtiposetor">
                    <q-item-section>
                      <q-item-label :class="{ 'text-strike': tipo.inativo }">
                        {{ tipo.tiposetor }}
                      </q-item-label>
                      <q-item-label v-if="tipo.inativo" caption class="text-red-14">
                        Inativo desde {{ formataTimestamp(tipo.inativo) }}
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
                          @click="editarTipoSetor(tipo)"
                        >
                          <q-tooltip>Editar</q-tooltip>
                        </q-btn>
                        <q-btn
                          v-if="!tipo.inativo"
                          flat
                          dense
                          round
                          size="sm"
                          color="grey-7"
                          icon="pause"
                          @click="inativarTipoSetor(tipo)"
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
                          @click="ativarTipoSetor(tipo)"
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
                          @click="excluirTipoSetor(tipo)"
                        >
                          <q-tooltip>Excluir</q-tooltip>
                        </q-btn>
                      </div>
                    </q-item-section>
                  </q-item>
                </q-list>
                <q-card-section v-else class="text-grey-7 q-pt-none">
                  Nenhum tipo cadastrado
                </q-card-section>
              </q-card>
            </div>
          </div>
        </div>
      </q-page>
    </template>
  </MGLayout>
</template>
