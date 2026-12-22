<script setup>
import MgInput from '@components/MgInput.vue'
import MgSelect from '@components/MgSelect.vue'
import { ref, computed } from 'vue'
import { useQuasar } from 'quasar'
import { useRouter } from 'vue-router'
import { pessoaStore } from 'stores/pessoa'
import { GrupoEconomicoStore } from 'stores/GrupoEconomico'
import {
  formataData,
  formataPisPasep,
  formataIe,
  formataCpf,
  formataTitulo,
  formataCnpj,
  formataCodigo,
} from '@components/formatters'
import { verificaIdade } from '@components/utils/datas'
import { isPisValido } from '@components/validador'
import { useAuthStore } from 'stores/index'
import SelectGrupoEconomico from '@components/MgSelectGrupoEconomico.vue'
import SelectCidade from '@components/MgSelectCidade.vue'
import SelectEstado from '@components/MgSelectEstado.vue'
import InputIe from 'components/pessoa/InputIe.vue'
import MgInputFormatado from '@components/MgInputFormatado.vue'
import MgInputData from '@components/MgInputData.vue'
import SelectPessoa from '@components/MgSelectPessoa.vue'
import MgInfoCriacao from '@components/MgInfoCriacao.vue'
import SelectEstadoCivil from '@components/MgSelectEstadoCivil.vue'
import SelectEtnia from '@components/MgSelectEtnia.vue'
import SelectGrauInstrucao from '@components/MgSelectGrauInstrucao.vue'
import DialogGerarUsuario from 'components/pessoa/DialogGerarUsuario.vue'

const $q = useQuasar()
const router = useRouter()
const sPessoa = pessoaStore()
const sGrupoEconomico = GrupoEconomicoStore()
const user = useAuthStore()

async function criarGrupoEconomico(nome, done) {
  $q.dialog({
    title: 'Deseja criar um novo Grupo Econômico?',
    cancel: { label: 'Cancelar', color: 'grey-8', flat: true },
    ok: { label: 'Criar', color: 'primary', flat: true },
  }).onOk(async () => {
    try {
      const ret = await sGrupoEconomico.novoGrupoEconomico(nome)
      modelPessoa.value.codgrupoeconomico = ret.data.data.codgrupoeconomico
      done()
    } catch (error) {
      $q.notify({
        color: 'red-5',
        textColor: 'white',
        icon: 'error',
        message: error.message,
      })
    }
  })
}

const ufNfe = computed(() => {
  const enderecos = sPessoa.item?.PessoaEnderecoS || []
  const nfe = enderecos.find((e) => e.nfe === true)
  return nfe?.uf || null
})

const DialogDetalhes = ref(false)
const DialogMercos = ref(false)
const DialogUsuario = ref(false)

const usuarioGerado = (usuario) => {
  sPessoa.item.UsuarioS = [{ codusuario: usuario.codusuario, usuario: usuario.usuario }]
}
const modelPessoa = ref({})
const mercosTransferir = ref({ mercosid: null, codpessoanova: null })

const inativar = async (codpessoa) => {
  try {
    const ret = await sPessoa.inativarPessoa(codpessoa)
    if (ret.data) {
      sPessoa.item = ret.data.data
      $q.notify({
        color: 'green-5',
        textColor: 'white',
        icon: 'done',
        message: 'Inativado!',
      })
    }
  } catch (error) {
    $q.notify({
      color: 'negative',
      textColor: 'white',
      icon: 'error',
      message: error.response.data,
    })
  }
}
const temDependentes = computed(() => {
  return (sPessoa.item?.DependenteResponsavelS || []).some((d) => !d.inativo)
})
const ativar = async (codpessoa) => {
  try {
    const ret = await sPessoa.ativarPessoa(codpessoa)
    if (ret.data) {
      sPessoa.item = ret.data.data
      $q.notify({
        color: 'green-5',
        textColor: 'white',
        icon: 'done',
        message: 'Ativado!',
      })
    }
  } catch (error) {
    $q.notify({
      color: 'negative',
      textColor: 'white',
      icon: 'error',
      message: error.response.data,
    })
  }
}

const removerPessoa = (codpessoa, pessoa) => {
  $q.dialog({
    title: 'Excluir pessoa',
    message: 'Tem certeza que deseja excluir ' + pessoa + '?',
    cancel: { label: 'Cancelar', color: 'grey-8', flat: true },
    ok: { label: 'Excluir', color: 'red-5', flat: true },
  }).onOk(async () => {
    try {
      const ret = await sPessoa.removePessoa(codpessoa)
      if (ret.data.result === true) {
        $q.notify({
          color: 'green-5',
          textColor: 'white',
          icon: 'done',
          message: 'Removido',
        })
        router.push('/pessoa')
      }
    } catch (error) {
      $q.notify({
        color: 'red-5',
        textColor: 'white',
        icon: 'warning',
        message: error.response.data.message,
      })
    }
  })
}

const editarDetalhes = async () => {
  DialogDetalhes.value = true
  modelPessoa.value = {
    cnpj: sPessoa.item.fisica
      ? String(sPessoa.item.cnpj).padStart(11, '0')
      : String(sPessoa.item.cnpj).padStart(14, '0'),
    rntrc: sPessoa.item.rntrc,
    ie: sPessoa.item.ie,
    inscricaomunicipal: sPessoa.item.inscricaomunicipal,
    retemiss: sPessoa.item.retemiss,
    fantasia: sPessoa.item.fantasia,
    pessoa: sPessoa.item.pessoa,
    tipotransportador: sPessoa.item.tipotransportador,
    fisica: sPessoa.item.fisica,
    cliente: sPessoa.item.cliente,
    fornecedor: sPessoa.item.fornecedor,
    vendedor: sPessoa.item.vendedor,
    observacoes: sPessoa.item.observacoes,
    codgrupoeconomico: sPessoa.item.codgrupoeconomico,
    codcidade: sPessoa.item.PessoaEnderecoS?.find((item) => item.nfe === true)?.codcidade ?? null,
    rg: sPessoa.item.rg,
    nascimento: sPessoa.item.nascimento ?? null,
    pai: sPessoa.item.pai,
    mae: sPessoa.item.mae,
    codcidadenascimento: sPessoa.item.codcidadenascimento,
    pispasep: sPessoa.item.pispasep
      ? String(sPessoa.item.pispasep).padStart(11, '0')
      : sPessoa.item.pispasep,
    tituloeleitor: sPessoa.item.tituloeleitor,
    titulozona: sPessoa.item.titulozona
      ? String(sPessoa.item.titulozona).padStart(3, '0')
      : sPessoa.item.titulozona,
    titulosecao: sPessoa.item.titulosecao
      ? String(sPessoa.item.titulosecao).padStart(4, '0')
      : sPessoa.item.titulosecao,
    ctps: sPessoa.item.ctps,
    seriectps: sPessoa.item.seriectps,
    emissaoctps: sPessoa.item.emissaoctps ?? null,
    codestadoctps: sPessoa.item.codestadoctps,
    codestadocivil: sPessoa.item.codestadocivil,
    codetnia: sPessoa.item.codetnia,
    codgrauinstrucao: sPessoa.item.codgrauinstrucao,
  }
}

const abrirDialogMercos = () => {
  mercosTransferir.value.codpessoanova = null
  mercosTransferir.value.mercosid =
    sPessoa.item.mercosId?.length > 0 ? sPessoa.item.mercosId[0] : null
  DialogMercos.value = true
}

const salvarMercos = (evt) => {
  if (evt) evt.preventDefault()
  $q.dialog({
    title: 'Confirma',
    message: 'Tem certeza que deseja confirmar a transferência do Mercos ID?',
    cancel: { label: 'Cancelar', color: 'grey-8', flat: true },
    ok: { label: 'Confirmar', color: 'primary', flat: true },
  }).onOk(async () => {
    try {
      const ret = await sPessoa.transferirMercosId(
        sPessoa.item.codpessoa,
        mercosTransferir.value.mercosid,
        mercosTransferir.value.codpessoanova,
      )
      sPessoa.item = ret.data.data
      $q.notify({
        color: 'green-5',
        textColor: 'white',
        icon: 'done',
        message: 'MercosID Transferido',
      })
      DialogMercos.value = false
    } catch (error) {
      console.log(error)
      $q.notify({
        color: 'red-5',
        textColor: 'white',
        icon: 'error',
        message: 'Falha ao transferir MercosID!',
      })
    }
  })
}

const salvarDetalhes = async () => {
  const editar = { ...modelPessoa.value }
  try {
    const ret = await sPessoa.clienteSalvar(sPessoa.item.codpessoa, editar)
    sPessoa.item = ret.data.data
    if (ret.data.data) {
      $q.notify({
        color: 'green-5',
        textColor: 'white',
        icon: 'done',
        message: 'Alterado',
      })
      DialogDetalhes.value = false
    }
  } catch (error) {
    if (error.response.data.errors?.cnpj) {
      $q.notify({
        color: 'red-5',
        textColor: 'white',
        icon: 'error',
        message: error.response.data.errors.cnpj,
      })
    } else if (error.response.data.errors?.ie) {
      $q.notify({
        color: 'red-5',
        textColor: 'white',
        icon: 'error',
        message: error.response.data.errors.ie,
      })
    } else {
      $q.notify({
        color: 'red-5',
        textColor: 'white',
        icon: 'error',
        message: error.response.data.message,
      })
    }
  }
}
</script>

<template>
  <!-- DIALOG EDITAR DETALHES -->
  <q-dialog v-model="DialogDetalhes">
    <q-card bordered flat class="column no-wrap" style="width: 800px; max-width: 80vw">
      <q-form class="col column no-wrap" @submit="salvarDetalhes()">
        <q-item-label header class="text-h6"> Editar Detalhes </q-item-label>

        <q-separator inset />

        <div class="col scroll">
          <q-card-section class="row q-col-gutter-md">
            <MgInput
              class="col-md-3 col-sm-6 col-xs-12"
              outlined
              v-model="modelPessoa.cnpj"
              :label="modelPessoa.fisica ? 'CPF' : 'CNPJ'"
              :mask="modelPessoa.fisica ? '###.###.###-##' : 'XX.XXX.XXX/XXXX-##'"
              unmasked-value
              disable
            />
            <MgInput
              class="col-md-3 col-sm-6 col-xs-12"
              outlined
              v-model="modelPessoa.rg"
              v-if="modelPessoa.fisica == true"
              label="RG"
              unmasked-value
            />
            <input-ie
              class="col-md-3 col-sm-6 col-xs-12"
              v-model="modelPessoa.ie"
              label="Inscrição Estadual"
              disable
            />
            <MgInput
              class="col-md-3 col-sm-6 col-xs-12"
              outlined
              v-model="modelPessoa.inscricaomunicipal"
              label="Inscrição Municipal"
              maxlength="15"
            />
            <!-- A nota de servico pre-seleciona a retencao ao escolher este tomador (TASK-282) -->
            <MgSelect
              :class="
                modelPessoa.fisica ? 'col-md-6 col-sm-6 col-xs-12' : 'col-md-3 col-sm-6 col-xs-12'
              "
              v-model="modelPessoa.retemiss"
              label="Retenção do ISS"
              :options="[
                { label: 'Não retém', value: false },
                { label: 'Retém', value: true },
              ]"
              map-options
              emit-value
            />
            <MgInputData
              type="date"
              :class="
                modelPessoa.fisica ? 'col-md-6 col-sm-6 col-xs-12' : 'col-md-4 col-sm-6 col-xs-12'
              "
              v-model="modelPessoa.nascimento"
              :label="modelPessoa.fisica ? 'Nascimento' : 'Fundação'"
            />

            <MgInputFormatado
              outlined
              v-model="modelPessoa.fantasia"
              label="Fantasia"
              :rules="[(val) => (val && val.length > 0) || 'Nome Fantasia é Obrigatório']"
              autofocus
              class="col-md-4 col-sm-6 col-xs-12"
            />
            <MgInputFormatado
              outlined
              v-model="modelPessoa.pessoa"
              label="Razão Social"
              :rules="[(val) => (val && val.length > 0) || 'Razão Social é Obrigatório']"
              class="col-md-4 col-sm-6 col-xs-12"
            />
            <select-grupo-economico
              class="col-md-4 col-sm-6 col-xs-12"
              v-model="modelPessoa.codgrupoeconomico"
              label="Grupo Econômico"
              permite-adicionar
              clearable
              @adicionar="criarGrupoEconomico"
            />

            <template v-if="modelPessoa.fisica">
              <select-cidade
                class="col-md-4 col-sm-6 col-xs-12"
                v-model="modelPessoa.codcidadenascimento"
                label="Nascido em"
                clearable
              />
              <MgInputFormatado
                class="col-md-4 col-sm-6 col-xs-12"
                outlined
                v-model="modelPessoa.pai"
                label="Nome do Pai"
              />
              <MgInputFormatado
                class="col-md-4 col-sm-6 col-xs-12"
                outlined
                v-model="modelPessoa.mae"
                label="Nome da Mãe"
              />
              <template v-if="sPessoa.item?.permissaoRH">
                <MgInput
                  class="col-md-4 col-sm-6 col-xs-12"
                  outlined
                  v-model="modelPessoa.tituloeleitor"
                  mask="####.####.####"
                  label="Título de Eleitor"
                  unmasked-value
                />
                <MgInput
                  class="col-md-2 col-sm-3 col-xs-6"
                  outlined
                  v-model="modelPessoa.titulozona"
                  label="Zona"
                  mask="###"
                  unmasked-value
                />
                <MgInput
                  class="col-md-2 col-sm-3 col-xs-6"
                  outlined
                  v-model="modelPessoa.titulosecao"
                  label="Seção"
                  mask="####"
                  unmasked-value
                />
                <MgInput
                  class="col-md-4 col-sm-4 col-xs-12"
                  outlined
                  v-model="modelPessoa.pispasep"
                  label="PIS/PASEP"
                  mask="###.#####.##-#"
                  unmasked-value
                  :rules="[(val) => !val || isPisValido(val) || 'PIS inválido']"
                />
                <MgInput
                  class="col-md-4 col-sm-3 col-xs-12"
                  outlined
                  v-model="modelPessoa.ctps"
                  label="CTPS"
                  inputmode="numeric"
                  mask="#######"
                  unmasked-value
                />
                <MgInput
                  class="col-md-2 col-sm-2 col-xs-6"
                  outlined
                  v-model="modelPessoa.seriectps"
                  label="Série"
                  mask="####"
                  inputmode="numeric"
                  unmasked-value
                />
                <select-estado
                  class="col-md-2 col-sm-3 col-xs-6"
                  v-model="modelPessoa.codestadoctps"
                  label="UF"
                  clearable
                />
                <MgInputData
                  type="date"
                  class="col-md-4 col-sm-6 col-xs-12"
                  v-model="modelPessoa.emissaoctps"
                  label="Emissão CTPS"
                />
              </template>
              <select-estado-civil
                class="col-md-4 col-sm-6 col-xs-12"
                v-model="modelPessoa.codestadocivil"
                clearable
              />
              <template v-if="sPessoa.item?.permissaoRH">
                <select-etnia
                  class="col-md-4 col-sm-6 col-xs-12"
                  v-model="modelPessoa.codetnia"
                  clearable
                />
              </template>
              <select-grau-instrucao
                class="col-md-4 col-sm-6 col-xs-12"
                v-model="modelPessoa.codgrauinstrucao"
                clearable
              />
            </template>

            <MgInput
              v-if="sPessoa.item?.permissaoRH"
              class="col-md-4 col-sm-6 col-xs-12"
              outlined
              v-model="modelPessoa.rntrc"
              label="RNTRC"
              mask="#########"
              unmasked-value
            />
            <MgSelect
              class="col-md-8 col-sm-12 col-xs-12"
              outlined
              v-model="modelPessoa.tipotransportador"
              label="Tipo Transportador"
              :options="[
                { label: 'Nenhum', value: 0 },
                { label: 'ETC - Empresa', value: 1 },
                { label: 'TAC - Autônomo', value: 2 },
                { label: 'CTC - Cooperativa', value: 3 },
              ]"
              map-options
              emit-value
              clearable
            />
            <MgInput
              outlined
              borderless
              autogrow
              v-model="modelPessoa.observacoes"
              label="Observações"
              type="textarea"
              class="col-12"
            />
            <div class="col-12">
              <q-toggle v-model="modelPessoa.cliente" label="Cliente" />
              &nbsp;
              <q-toggle v-model="modelPessoa.fornecedor" label="Fornecedor" />
              &nbsp;
              <q-toggle v-model="modelPessoa.vendedor" label="Vendedor" />
            </div>
          </q-card-section>
        </div>

        <q-separator inset />

        <q-card-actions align="right" class="text-primary">
          <q-btn flat label="Cancelar" color="grey-8" v-close-popup tabindex="-1" />
          <q-btn flat label="Salvar" type="submit" />
        </q-card-actions>
      </q-form>
    </q-card>
  </q-dialog>

  <!-- DIALOG MERCOS -->
  <q-dialog v-model="DialogMercos">
    <q-card bordered flat style="width: 300px">
      <q-form @submit="salvarMercos">
        <q-item-label header class="text-h6"> Transferir Mercos ID </q-item-label>

        <q-separator inset />

        <q-card-section>
          <q-select
            outlined
            v-model="mercosTransferir.mercosid"
            label="Mercos ID"
            :rules="[(val) => val > 1 || 'Obrigatório']"
            :options="sPessoa.item.mercosId"
          />
          <select-pessoa
            autofocus
            outlined
            v-model="mercosTransferir.codpessoanova"
            label="Transferir para Pessoa"
            somente-ativos
            :rules="[(val) => val > 1 || 'Obrigatório']"
          />
        </q-card-section>

        <q-separator inset />

        <q-card-actions align="right" class="text-primary">
          <q-btn flat label="Cancelar" color="grey-8" v-close-popup tabindex="-1" />
          <q-btn flat label="Salvar" type="submit" />
        </q-card-actions>
      </q-form>
    </q-card>
  </q-dialog>

  <DialogGerarUsuario
    v-if="sPessoa.item?.codpessoa"
    v-model="DialogUsuario"
    :codpessoa="sPessoa.item.codpessoa"
    @gerado="usuarioGerado"
  />

  <!-- CARD PRINCIPAL -->
  <q-card bordered flat>
    <q-item-label header class="row items-center no-wrap">
      Detalhes da Pessoa
      <q-space />
      <template v-if="user.temPermissao('Publico')">
        <q-btn flat round dense icon="edit" size="sm" color="grey-7" @click="editarDetalhes()">
          <q-tooltip>Editar</q-tooltip>
        </q-btn>
        <q-btn
          flat
          round
          dense
          icon="delete"
          size="sm"
          color="grey-7"
          @click="removerPessoa(sPessoa.item.codpessoa, sPessoa.item.pessoa)"
        >
          <q-tooltip>Excluir</q-tooltip>
        </q-btn>
        <q-btn
          v-if="!sPessoa.item.inativo"
          flat
          round
          dense
          icon="pause"
          size="sm"
          color="grey-7"
          @click="inativar(sPessoa.item.codpessoa)"
        >
          <q-tooltip>Inativar</q-tooltip>
        </q-btn>
        <q-btn
          v-else
          flat
          round
          dense
          icon="play_arrow"
          size="sm"
          color="grey-7"
          @click="ativar(sPessoa.item.codpessoa)"
        >
          <q-tooltip>Ativar</q-tooltip>
        </q-btn>
        <MgInfoCriacao :registro="sPessoa.item" />
      </template>
    </q-item-label>

    <!-- Info Grid -->
    <q-list class="row">
      <q-item class="col-xs-12 col-sm-6">
        <q-item-section avatar>
          <q-icon name="tag" color="grey-6" />
        </q-item-section>
        <q-item-section>
          <q-item-label>
            {{ formataCodigo(sPessoa.item.codpessoa) }}
          </q-item-label>
          <q-item-label caption>Código</q-item-label>
        </q-item-section>
      </q-item>
      <q-item class="col-xs-12 col-sm-6" v-for="mid in sPessoa.item.mercosId" :key="mid">
        <q-item-section avatar>
          <q-icon name="hub" color="grey-6" />
        </q-item-section>
        <q-item-section>
          <q-item-label>{{ mid }}</q-item-label>
          <q-item-label caption
            >Mercos Id
            <q-btn
              dense
              flat
              icon="launch"
              size="xs"
              color="primary"
              :href="'https://app.mercos.com/354041/clientes/' + mid"
              target="_blank"
            >
              <q-tooltip>Ir para Mercos!</q-tooltip>
            </q-btn>
            <q-btn
              dense
              flat
              icon="manage_accounts"
              size="xs"
              color="primary"
              @click="abrirDialogMercos"
            >
              <q-tooltip>Transferir MercosID</q-tooltip>
            </q-btn></q-item-label
          >
        </q-item-section>
      </q-item>
      <q-item
        class="col-xs-12 col-sm-6"
        v-for="usuario in sPessoa.item.UsuarioS"
        :key="usuario.codusuario"
      >
        <q-item-section avatar>
          <q-icon name="account_circle" color="grey-6" />
        </q-item-section>
        <q-item-section>
          <q-item-label>
            <q-btn
              flat
              dense
              no-caps
              padding="0"
              color="primary"
              :to="'/usuarios/' + usuario.codusuario"
              :label="usuario.usuario"
            />
          </q-item-label>
          <q-item-label caption>Usuário</q-item-label>
        </q-item-section>
      </q-item>
      <q-item
        class="col-xs-12 col-sm-6"
        v-if="
          sPessoa.item.fisica &&
          !sPessoa.item.UsuarioS?.length &&
          user.temPermissao('Recursos Humanos')
        "
      >
        <q-item-section avatar>
          <q-icon name="account_circle" color="grey-6" />
        </q-item-section>
        <q-item-section>
          <q-item-label>Sem usuário</q-item-label>
          <q-item-label caption>Usuário</q-item-label>
          <q-item-label caption v-if="sPessoa.item.desligamento" class="text-orange-9">
            <template v-if="sPessoa.item.desligamento.rescisao">
              Colaborador desligado, não gera usuário
            </template>
            <template v-else>Cadastro inativo, reative para gerar</template>
          </q-item-label>
        </q-item-section>
        <q-item-section side>
          <q-btn
            flat
            dense
            round
            size="sm"
            color="primary"
            icon="add"
            :disable="!!sPessoa.item.desligamento"
            @click="DialogUsuario = true"
          >
            <q-tooltip>Gerar usuário</q-tooltip>
          </q-btn>
        </q-item-section>
      </q-item>
      <q-item class="col-xs-12 col-sm-6">
        <q-item-section avatar>
          <q-icon name="badge" color="grey-6" />
        </q-item-section>
        <q-item-section>
          <q-item-label>
            {{
              sPessoa.item.fisica ? formataCpf(sPessoa.item.cnpj) : formataCnpj(sPessoa.item.cnpj)
            }}
            <span v-if="sPessoa.item.ie"> / {{ formataIe(sPessoa.item.ie, ufNfe) }} </span>
            <span v-if="sPessoa.item.inscricaomunicipal">
              / IM {{ sPessoa.item.inscricaomunicipal }}
            </span>
            <span v-if="sPessoa.item.rg"> / {{ sPessoa.item.rg }} </span> </q-item-label
          ><q-item-label v-if="sPessoa.item.retemiss">Retém ISS</q-item-label>
          <q-item-label caption>Documentos</q-item-label>
        </q-item-section>
      </q-item>
      <q-item class="col-xs-12 col-sm-6" v-if="sPessoa.item.nascimento">
        <q-item-section avatar>
          <q-icon name="cake" color="grey-6" />
        </q-item-section>
        <q-item-section>
          <q-item-label>
            {{ verificaIdade(sPessoa.item.nascimento) }} anos
            <template v-if="sPessoa.item.codcidadenascimento">
              , nascido em {{ sPessoa.item.cidadenascimento }}/{{ sPessoa.item.ufnascimento }}
            </template>
            , {{ formataData(sPessoa.item.nascimento) }}
          </q-item-label>
          <q-item-label caption>Idade / Nascimento</q-item-label>
        </q-item-section>
      </q-item>
      <q-item class="col-xs-12 col-sm-6" v-if="sPessoa.item.codgrupoeconomico">
        <q-item-section avatar>
          <q-icon name="groups" color="grey-6" />
        </q-item-section>
        <q-item-section>
          <q-item-label>
            <q-btn
              flat
              dense
              no-caps
              padding="0"
              color="primary"
              :to="'/grupoeconomico/' + sPessoa.item.codgrupoeconomico"
              :label="sPessoa.item.GrupoEconomico.grupoeconomico"
            />
          </q-item-label>
          <q-item-label caption>Grupo Econômico</q-item-label>
        </q-item-section>
      </q-item>
      <q-item class="col-xs-12 col-sm-6" v-if="sPessoa.item.pai || sPessoa.item.mae">
        <q-item-section avatar>
          <q-icon name="family_restroom" color="grey-6" />
        </q-item-section>
        <q-item-section>
          <q-item-label>
            {{ sPessoa.item.pai }}
            <template v-if="sPessoa.item.pai && sPessoa.item.mae"> e </template>
            {{ sPessoa.item.mae }}
          </q-item-label>
          <q-item-label caption>Filiação</q-item-label>
        </q-item-section>
      </q-item>
      <q-item class="col-xs-12 col-sm-6" v-if="sPessoa.item.pispasep">
        <q-item-section avatar>
          <q-icon name="assignment_ind" color="grey-6" />
        </q-item-section>
        <q-item-section>
          <q-item-label>
            {{ formataPisPasep(sPessoa.item.pispasep) }}
          </q-item-label>
          <q-item-label caption>PIS/PASEP</q-item-label>
        </q-item-section>
      </q-item>
      <q-item class="col-xs-12 col-sm-6" v-if="sPessoa.item.tituloeleitor">
        <q-item-section avatar>
          <q-icon name="how_to_vote" color="grey-6" />
        </q-item-section>
        <q-item-section>
          <q-item-label>
            {{ formataTitulo(sPessoa.item.tituloeleitor) }} /
            {{ String(sPessoa.item.titulozona ?? '').padStart(3, '0') }} /
            {{ String(sPessoa.item.titulosecao ?? '').padStart(4, '0') }}
          </q-item-label>
          <q-item-label caption>Título Eleitor / Zona / Seção</q-item-label>
        </q-item-section>
      </q-item>
      <q-item class="col-xs-12 col-sm-6" v-if="sPessoa.item.ctps">
        <q-item-section avatar>
          <q-icon name="work" color="grey-6" />
        </q-item-section>
        <q-item-section>
          <q-item-label>
            {{ sPessoa.item.ctps }} / Serie {{ sPessoa.item.seriectps }} /
            {{ sPessoa.item.ufctpsS }} /
            {{ formataData(sPessoa.item.emissaoctps) }}
          </q-item-label>
          <q-item-label caption>CTPS</q-item-label>
        </q-item-section>
      </q-item>
      <q-item
        class="col-xs-12 col-sm-6"
        v-if="
          sPessoa.item.fisica &&
          (sPessoa.item.estadocivil || sPessoa.item.etnia || sPessoa.item.grauinstrucao)
        "
      >
        <q-item-section avatar>
          <q-icon name="person" color="grey-6" />
        </q-item-section>
        <q-item-section>
          <q-item-label>
            <template v-if="sPessoa.item.estadocivil">
              {{ sPessoa.item.estadocivil }}
            </template>
            <template v-if="sPessoa.item.etnia">
              {{ sPessoa.item.estadocivil ? ' / ' : '' }}{{ sPessoa.item.etnia }}
            </template>
            <template v-if="sPessoa.item.grauinstrucao">
              {{ sPessoa.item.estadocivil || sPessoa.item.etnia ? ' / ' : ''
              }}{{ sPessoa.item.grauinstrucao }}
            </template>
          </q-item-label>
          <q-item-label caption>Estado Civil / Etnia / Instrução</q-item-label>
        </q-item-section>
      </q-item>
      <q-item
        class="col-xs-12 col-sm-6"
        v-if="sPessoa.item.rntrc || sPessoa.item.tipotransportador"
      >
        <q-item-section avatar>
          <q-icon name="local_shipping" color="grey-6" />
        </q-item-section>
        <q-item-section>
          <q-item-label>
            <template v-if="sPessoa.item.tipotransportador">
              <span v-if="sPessoa.item.tipotransportador == 1">ETC - Empresa</span>
              <span v-if="sPessoa.item.tipotransportador == 2">TAC - Autonomo</span>
              <span v-if="sPessoa.item.tipotransportador == 3">CTC - Cooperativa</span>
              |
            </template>
            {{ sPessoa.item.rntrc }}
          </q-item-label>
          <q-item-label caption>RNTRC</q-item-label>
        </q-item-section>
      </q-item>
      <q-item class="col-6">
        <q-item-section avatar>
          <q-icon name="escalator_warning" color="grey-6" />
        </q-item-section>
        <q-item-section>
          <q-item-label>
            {{ temDependentes ? 'Sim' : 'Não' }}
          </q-item-label>
          <q-item-label caption>Possui Dependentes</q-item-label>
        </q-item-section>
      </q-item>
      <q-item class="col-12" v-if="sPessoa.item.observacoes">
        <q-item-section avatar>
          <q-icon name="notes" color="grey-6" />
        </q-item-section>
        <q-item-section>
          <q-item-label style="white-space: pre-line">
            {{ sPessoa.item.observacoes }}
          </q-item-label>
          <q-item-label caption>Observações</q-item-label>
        </q-item-section>
      </q-item>
    </q-list>
  </q-card>
</template>

<style scoped></style>
