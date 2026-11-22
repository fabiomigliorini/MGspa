<script setup>
import { ref, watch, nextTick } from 'vue'
import { LoadingBar, Notify, debounce, Dialog } from 'quasar'
import { db } from 'boot/db'
import {
  formataCnpjCpf,
  formataIe,
  primeiraLetraMaiuscula,
  mascaraTelefone,
} from '@components/formatters'
import { documentoLimpo, isCpfValido, isCnpjValido, isCnpjCpfValido } from '@components/validador'
import { isEmailValido, isTelefoneValido } from 'src/utils/validador.js'
import SelectCidade from '@components/MgSelectCidade.vue'
import MgInputFormatado from '@components/MgInputFormatado.vue'
import { sincronizacaoStore } from 'src/stores/sincronizacao'
import { negocioStore } from 'src/stores/negocio'
import { api } from 'src/services/api'
import axios from 'axios'
import emitter from 'src/utils/emitter'
import MgInput from '@components/MgInput.vue'

const sSinc = sincronizacaoStore()
const sNegocio = negocioStore()
const dialog = ref(false)
const step = ref(3)
const stepper = ref(null)
const opcoes = ref([])
// navegacao por teclado na lista de pessoas: 1o registro ja vem selecionado apos a pesquisa
const indice = ref(0)
const itensPessoa = ref([])
// texto que gerou as opcoes atuais: Enter antes do debounce terminar nao confirma resultado velho
const textoPesquisado = ref(null)
const tiposTelefone = ref([
  {
    label: 'Celular',
    value: 2,
  },
  {
    label: 'Fixo',
    value: 1,
  },
  {
    label: 'Outro',
    value: 9,
  },
])
const cnpj = ref(null)
const consultando = ref(false)
const formPessoa = ref(null)
const inputTelefone = ref(null)
const inputCnpjModeNumeric = ref(true)
const inputCnpj = ref(null)
const pessoa = ref({
  cnpj: null,
  fisica: false,
  fantasia: null,
  pessoa: null,
})
const consultaSefaz = ref(null)

const props = defineProps({
  modelValue: {
    type: Number,
  },
  somenteAtivos: {
    type: Boolean,
    default: true,
  },
  somenteVendedores: {
    type: Boolean,
    default: false,
  },
})

const abrir = () => {
  step.value = 1
  opcoes.value = []
  indice.value = 0
  textoPesquisado.value = null

  cnpj.value = null
  if (sNegocio.negocio.cpf) {
    cnpj.value = sNegocio.negocio.cpf
  } else if (sNegocio.negocio.codpessoa != 1) {
    const numero = documentoLimpo(sNegocio.negocio.Pessoa.cnpj)
    if (sNegocio.negocio.Pessoa.fisica) {
      cnpj.value = numero.padStart(11, '0')
    } else {
      cnpj.value = numero.padStart(14, '0')
    }
  }

  if (cnpj.value) {
    pesquisa()
  }

  dialog.value = true
}

emitter.on('informarPessoa', () => {
  abrir()
})

const selecionar = (codpessoa, cpf) => {
  sNegocio.informarPessoa(codpessoa, cpf)
  dialog.value = false
}

const confirmar = (codpessoa, cpf) => {
  if (cpf) {
    cpf = cpf.replace(/\D/g, '')
  }
  if (sNegocio.negocio.codpessoa != 1 || sNegocio.negocio.cpf != null) {
    Dialog.create({
      title: 'Alterar Pessoa',
      message: 'Tem certeza que você deseja alterar a pessoa do negócio?',
      cancel: { label: 'Cancelar', color: 'grey-8', flat: true },
      ok: { label: 'OK', color: 'primary', flat: true },
    }).onOk(() => {
      selecionar(codpessoa, cpf)
    })
  } else {
    selecionar(codpessoa, cpf)
  }
}

const pesquisa = debounce(async () => {
  // verifica se tem texto de busca
  // o botao de limpar zera o cnpj, entao o valor pode chegar nulo aqui
  const texto = (cnpj.value ?? '').trim()
  if (texto.length < 3) {
    consultando.value = false
    return
  }

  // sinaliza pro usuario que está pesquisando
  LoadingBar.start()
  consultando.value = true

  // monta array de palavras pra buscas
  // CNPJ/CPF valido, com ou sem pontuacao (o CNPJ pode ter letras), busca pelo documento limpo
  const documento = documentoLimpo(texto)
  const numeric = texto.replace(/\D/g, '')
  const alpha = texto.replace(/[^\w\s]/gi, '')
  var palavras = []
  if (isCnpjCpfValido(documento)) {
    palavras = [documento]
  } else if (!/\s/g.test(texto) && numeric == alpha && numeric.length > 3) {
    palavras = [numeric]
  } else {
    palavras = texto.split(' ')
  }

  const documentoServidor = [documento, numeric].find(isCnpjCpfValido)
  if (documentoServidor) {
    try {
      await sSinc.pessoaPeloCnpj(documentoServidor)
    } catch (error) {
      console.log(error)
    }
  }

  // Busca Pessoas baseados na primeira palavra de pesquisa
  // distinct() é obrigatório: buscaArr é indice multiEntry, entao uma pessoa com duas
  // variacoes da mesma palavra (ex: "SAN" na razao social e "San" na fantasia) casa duas
  // vezes com o startsWithIgnoreCase e sairia repetida na lista
  var colPessoas = await db.pessoa.where('buscaArr').startsWithIgnoreCase(palavras[0]).distinct()

  if (props.somenteAtivos) {
    colPessoas.and((p) => p.inativo == null)
  }

  if (props.somenteVendedores) {
    colPessoas.and((p) => p.vendedor == true)
  }

  // se estiver buscando por mais de uma palavra
  if (palavras.length > 1) {
    // monta expressoes regulares
    var regexes = []
    for (let i = 1; i < palavras.length; i++) {
      try {
        regexes.push(new RegExp('.*' + palavras[i] + '.*', 'i'))
      } catch (error) {
        console.log(error)
      }
    }

    // percorre todos registros filtrando pelas expressoes regulares
    const iMax = regexes.length
    colPessoas = await colPessoas.and(function (pessoa) {
      for (let i = 0; i < iMax; i++) {
        if (!regexes[i].test(pessoa.busca)) {
          return false
        }
      }
      return true
    })
  }
  var arrPessoas = await colPessoas.toArray()
  arrPessoas = arrPessoas.sort((a, b) => {
    if (a.fantasia > b.fantasia) {
      return 1
    } else {
      return -1
    }
  })
  // esconde barra
  opcoes.value = arrPessoas.slice(0, 20)
  indice.value = 0
  textoPesquisado.value = texto
  LoadingBar.stop()
  consultando.value = false
}, 1000)

const moverSelecao = (delta) => {
  indice.value = Math.min(Math.max(indice.value + delta, 0), opcoes.value.length - 1)
  nextTick(() => {
    itensPessoa.value[indice.value]?.$el?.scrollIntoView({ block: 'nearest' })
  })
}

// Enter que comecou (keydown) no campo de pesquisa: so ele confirma no keyup
const enterPesquisa = ref(false)

// setas navegam na lista e Enter confirma, sem tirar o foco do campo de pesquisa
const teclaPesquisa = (e) => {
  switch (e.key) {
    case 'ArrowDown':
    case 'ArrowUp':
      if (opcoes.value.length) {
        e.preventDefault()
        moverSelecao(e.key == 'ArrowDown' ? 1 : -1)
      }
      break

    case 'Enter':
      // impede o submit do form (salvar() e do passo de cadastro)
      e.preventDefault()
      enterPesquisa.value = true
      break
  }
}

// Enter confirma no keyup, como o q-btn: se fechasse no keydown, o foco volta pro
// item "Consumidor" que abriu o dialog e o keyup clica nele, reabrindo o dialog
const soltaTeclaPesquisa = (e) => {
  if (e.key != 'Enter' || !enterPesquisa.value) {
    return
  }
  enterPesquisa.value = false
  if (consultando.value || (cnpj.value ?? '').trim() != textoPesquisado.value) {
    return
  }
  // CNPJ antes do CPF: o isCpfValido ignora letras, e um CNPJ alfanumerico pode ter 11 digitos
  if (opcoes.value.length) {
    confirmar(opcoes.value[indice.value].codpessoa, null)
  } else if (isCnpjValido(cnpj.value)) {
    nova(false)
  } else if (isCpfValido(cnpj.value)) {
    confirmar(1, cnpj.value)
  }
}

const nova = async (fisica) => {
  cnpj.value = fisica ? cnpj.value.replace(/\D/g, '') : documentoLimpo(cnpj.value)
  pessoa.value = {
    cnpj: cnpj.value,
    fisica: fisica,
    ie: null,
    pessoa: null,
    fantasia: null,
    enderecos: [
      {
        endereco: null,
        numero: null,
        municipio: null,
        uf: null,
        codcidade: null,
        bairro: null,
        complemento: null,
        cep: null,
      },
    ],
    emails: [null],
    telefones: [
      {
        tipo: 2,
        numero: null,
      },
    ],
  }
  consultarDocumento()
  step.value = 2
}

const consultarDocumento = async () => {
  LoadingBar.start()
  consultando.value = true
  try {
    let url = '/v1/pessoa/verifica-ie-sefaz'
    let params = {
      codfilial: 101,
      cpf: null,
      cnpj: null,
    }
    if (pessoa.value.fisica) {
      params.cpf = pessoa.value.cnpj
    } else {
      params.cnpj = pessoa.value.cnpj
    }
    const ret = await api.get(url, { params: params })
    consultaSefaz.value = ret.data
    if (consultaSefaz.value.retSefaz) {
      consultaSefaz.value.retSefaz.forEach((ie) => {
        if (!Array.isArray(ie.ender)) {
          ie.ender = [ie.ender]
        }
      })
    }
    parseConsultaPix()
    parseReceitaWs()
    if (consultaSefaz.value.retSefaz && pessoa.value.fisica == false) {
      const ie = consultaSefaz.value.retSefaz.filter((i) => i.cSit == '1')
      switch (ie.length) {
        case 0:
          step.value = 3
          break
        case 1:
          await parseIe(ie[0])
          step.value = 3
          break
      }
    }
  } catch (error) {
    console.log(error)
    Notify.create({
      type: 'negative',
      message: 'Falha ao consultar API da SEFAZ/ReceitaWS!',
    })
  } finally {
    consultando.value = false
    LoadingBar.stop()
  }
}

const parseConsultaPix = () => {
  if (consultaSefaz.value.retPix == null) {
    return
  }
  if (consultaSefaz.value.retPix.nome == null) {
    return
  }
  pessoa.value.fantasia = primeiraLetraMaiuscula(consultaSefaz.value.retPix.nome)
  pessoa.value.pessoa = pessoa.value.fantasia
}

const parseReceitaWs = async () => {
  if (consultaSefaz.value.retReceita == null) {
    return
  }
  if (consultaSefaz.value.retReceita.status != 'OK') {
    return
  }
  const ret = consultaSefaz.value.retReceita
  pessoa.value.fantasia = primeiraLetraMaiuscula(ret.fantasia)
  pessoa.value.pessoa = primeiraLetraMaiuscula(ret.nome)
  pessoa.value.enderecos[0] = {
    endereco: primeiraLetraMaiuscula(ret.logradouro),
    numero: ret.numero,
    municipio: ret.municipio,
    uf: ret.uf,
    codcidade: await procurarCidade(ret.municipio, ret.uf),
    bairro: primeiraLetraMaiuscula(ret.bairro),
    complemento: primeiraLetraMaiuscula(ret.complemento),
    cep: ret.cep,
  }
  pessoa.value.emails = [ret.email]
  pessoa.value.telefones = [
    {
      tipo: 1,
      numero: ret.telefone,
    },
  ]
}

const procurarCidade = async (cidade, uf) => {
  try {
    const ret = await api.get('/v1/select/cidade?busca=' + cidade + ' ' + uf)
    if (ret.data.length == 1) {
      return ret.data[0].value
    } else {
      Notify.create({
        type: 'negative',
        message:
          "Localizada mais de uma cidade para '" + cidade + '/' + uf + "'! Informe manualmente!",
      })
    }
    return null
  } catch (error) {
    console.log(error)
    Notify.create({
      type: 'negative',
      message: 'Falha ao consultar código da cidade!',
    })
    return null
  }
}

const parseIe = async (ret) => {
  if (ret.cSit == '0') {
    Notify.create({
      type: 'negative',
      message: 'Esta Inscrição Estadual não está Habilitada!',
    })
    return
  }
  if (ret.xNome) {
    pessoa.value.pessoa = primeiraLetraMaiuscula(ret.xNome)
  }
  if (ret.xFant) {
    pessoa.value.fantasia = primeiraLetraMaiuscula(ret.xFant)
  }
  if (ret.IE) {
    pessoa.value.ie = ret.IE
  }
  if (ret.IEAtual) {
    pessoa.value.ie = ret.IEAtual
  }
  if (ret.CNPJ) {
    pessoa.value.cnpj = String(ret.CNPJ).padStart(14, '0')
  }
  if (ret.CPF) {
    pessoa.value.cnpj = String(ret.CPF).padStart(11, '0')
  }

  // se veio endereco, adiciona todos
  if (ret.ender) {
    pessoa.value.enderecos = []
    for (const end of ret.ender) {
      if (end == undefined) {
        return
      }
      let novo = {
        endereco: primeiraLetraMaiuscula(end.xLgr),
        numero: end.nro,
        municipio: end.xMun,
        uf: ret.UF,
        codcidade: null,
        bairro: primeiraLetraMaiuscula(end.xBairro),
        complemento: primeiraLetraMaiuscula(end.xCpl),
        cep: end.CEP,
      }
      if (end.xMun) {
        novo.codcidade = await procurarCidade(end.xMun, ret.UF)
      }
      await pessoa.value.enderecos.push(novo)
    }
  }

  // se nao tem endereco, adiciona um em branco
  if (pessoa.value.enderecos.length == 0) {
    pessoa.value.enderecos.push({
      endereco: null,
      numero: null,
      municipio: null,
      uf: null,
      codcidade: null,
      bairro: null,
      complemento: null,
      cep: null,
    })
  }

  step.value = 3
}

const outraIe = () => {
  pessoa.value.ie = null
  step.value = 3
}

const validarIe = (val) => {
  if (!val) {
    return true
  }
  if (val.length > 20) {
    return 'Muito longo!'
  }
}

const novoEmail = () => {
  if (pessoa.value.emails.includes(null)) {
    return
  }
  pessoa.value.emails.push(null)
}

const removerEmail = (i) => {
  if (pessoa.value.emails.length <= 1) {
    return
  }
  pessoa.value.emails.splice(i, 1)
}

const novoTelefone = () => {
  if (pessoa.value.telefones.some((t) => t.numero == null)) {
    return
  }
  pessoa.value.telefones.push({
    tipo: 2,
    numero: null,
  })
}

const removerTelefone = (i) => {
  if (pessoa.value.telefones.length <= 1) {
    return
  }
  pessoa.value.telefones.splice(i, 1)
}

const novoEndereco = () => {
  if (pessoa.value.enderecos.some((t) => t.endereco == null)) {
    return
  }
  pessoa.value.enderecos.push({
    endereco: null,
    numero: null,
    municipio: null,
    uf: null,
    bairro: null,
    complemento: null,
    cep: null,
  })
}

const removerEndereco = (i) => {
  if (pessoa.value.enderecos.length <= 1) {
    return
  }
  pessoa.value.enderecos.splice(i, 1)
}

const consultarCep = async (i) => {
  const cep = pessoa.value.enderecos[i].cep.replace(/\D/g, '')
  if (cep.length != 8) {
    return
  }

  try {
    const ax = axios.create()
    const ret = await ax.get('https://viacep.com.br/ws/' + cep + '/json/')
    if (ret.data.erro) {
      Notify.create({
        type: 'negative',
        message: 'CEP não localizado!',
      })
      return
    }
    const end = {
      endereco: primeiraLetraMaiuscula(ret.data.logradouro),
      complemento: primeiraLetraMaiuscula(ret.data.complemento),
      bairro: primeiraLetraMaiuscula(ret.data.bairro),
      municipio: primeiraLetraMaiuscula(ret.data.localidade),
      uf: primeiraLetraMaiuscula(ret.data.uf),
      codcidade: await procurarCidade(ret.data.localidade, ret.data.uf),
      cep: pessoa.value.enderecos[i].cep,
    }
    pessoa.value.enderecos[i] = end
  } catch (error) {
    console.log(error)
    Notify.create({
      type: 'negative',
      message: 'Falha ao consultar CEP!',
    })
  }
}

const salvar = async (e) => {
  if (e) {
    e.preventDefault()
  }

  // verifica se tem pelo menos 1 telefone
  if (typeof pessoa.value.telefones === 'undefined' || pessoa.value.telefones.length == 0) {
    pessoa.value.telefones = []
    novoTelefone()
    return
  }

  // verifica se tem pelo menos 1 email
  if (typeof pessoa.value.emails === 'undefined' || pessoa.value.emails.length == 0) {
    pessoa.value.emails = []
    novoEmail()
    return
  }

  // verifica se tem pelo menos 1 endereco
  if (typeof pessoa.value.enderecos === 'undefined' || pessoa.value.enderecos.length == 0) {
    pessoa.value.enderecos = []
    novoEndereco()
    return
  }

  // verifica se o form está sem erro
  if (!(await formPessoa.value.validate())) {
    return
  }

  // cria e seleciona a nova pessoa
  Dialog.create({
    title: 'Salvar',
    message: 'Tem certeza que você deseja salvar a nova pessoa?',
    cancel: { label: 'Cancelar', color: 'grey-8', flat: true },
    ok: { label: 'OK', color: 'primary', flat: true },
  }).onOk(async () => {
    const codpessoa = await sSinc.postPessoa({
      ...pessoa.value,
      cnpj: documentoLimpo(pessoa.value.cnpj),
    })
    if (codpessoa) {
      selecionar(codpessoa, null)
    }
  })
}

watch(
  () => pessoa.value.pessoa,
  (newValue, oldValue) => {
    if (step.value != 3) {
      return
    }
    if (pessoa.value.fantasia == oldValue) {
      pessoa.value.fantasia = newValue
    }
  },
)
</script>
<template>
  <q-dialog v-model="dialog">
    <q-card
      class="column no-wrap"
      style="width: 800px; max-width: 100vw; height: 800px; max-height: calc(100vh - 48px)"
    >
      <q-form ref="formPessoa" @submit="salvar" class="col column no-wrap">
        <!-- steps 2 e 3 nao tem conteudo no cabecalho: compensa o padding (48px) do step vazio -->
        <q-card-section class="q-pa-none" :style="step != 1 ? 'margin-bottom: -48px' : ''">
          <q-stepper flat v-model="step" ref="stepper" color="primary" animated>
            <q-step :name="1" title="DOC" icon="settings" :done="step > 1">
              <MgInput
                outlined
                autofocus
                label="Pesquisa"
                v-model="cnpj"
                hide-bottom-space
                @update:model-value="pesquisa()"
                @keydown="teclaPesquisa"
                @keyup="soltaTeclaPesquisa"
                :rules="[(val) => (!!val && val.length > 3) || 'Digite pelo menos 3 letras']"
                :inputmode="inputCnpjModeNumeric ? 'numeric' : 'search'"
                ref="inputCnpj"
              >
                <template v-slot:append>
                  <q-btn
                    flat
                    dense
                    round
                    @click=";((cnpj = null), inputCnpj.focus())"
                    icon="close"
                    tabindex="-1"
                  />
                  <q-btn
                    flat
                    dense
                    round
                    @click=";((inputCnpjModeNumeric = !inputCnpjModeNumeric), inputCnpj.focus())"
                    :icon="inputCnpjModeNumeric ? 'mdi-alphabetical-variant' : 'mdi-numeric'"
                    tabindex="-1"
                    class="desktop-hide"
                  />
                  <!-- <q-icon name="search" /> -->
                </template>
              </MgInput>
            </q-step>
            <q-step :name="2" title="IE" icon="create_new_folder" :done="step > 2" />
            <q-step :name="3" title="OK" icon="create_new_folder" :done="step > 2" />
          </q-stepper>
        </q-card-section>
        <q-separator />
        <q-scroll-area class="col">
          <div class="q-px-lg q-py-md">
            <div class="row" v-if="step == 1">
              <div
                class="col-12 text-center"
                style="margin-top: 15vh; height: 300px"
                v-if="consultando"
              >
                <q-spinner color="grey" size="200px" />
              </div>
              <template v-else-if="opcoes.length == 0">
                <div class="col-12 text-center text-grey" style="margin-top: 15vh" v-if="cnpj">
                  <q-icon name="mdi-account-cancel-outline" size="200px" />
                  <br />
                  Nenhuma cadastro de pessoa encontrado!
                </div>
                <div class="col-12 text-center text-grey" style="margin-top: 15vh" v-else>
                  <q-icon name="mdi-account-search-outline" size="200px" />
                  <br />
                  Digite o CNPJ, CPF ou o nome para pesquisar!
                </div>
              </template>
              <q-list separator class="col-12" v-else>
                <template v-for="(p, i) in opcoes" :key="p.codpessoa">
                  <q-item
                    :ref="(el) => (itensPessoa[i] = el)"
                    clickable
                    v-ripple
                    :active="i === indice"
                    active-class="bg-blue-1 text-primary"
                    @click="confirmar(p.codpessoa, null)"
                  >
                    <q-item-section avatar>
                      <q-avatar color="primary" text-color="white" icon="person" v-if="p.fisica" />
                      <q-avatar color="primary" text-color="white" icon="warehouse" v-else />
                    </q-item-section>
                    <q-item-section>
                      <q-item-label class="text-h6 text-primary">{{ p.fantasia }}</q-item-label>
                      <q-item-label class="text-weight-bolder text-grey-7" v-if="p.cnpj">
                        {{ formataCnpjCpf(p.cnpj, p.fisica) }}
                      </q-item-label>
                      <q-item-label class="text-weight-bolder text-grey-7" v-if="p.ie">
                        {{ formataIe(p.ie, p.uf) }}
                      </q-item-label>
                      <q-item-label caption>
                        {{ p.pessoa }}
                      </q-item-label>
                    </q-item-section>
                    <q-item-section class="gt-xs" side>
                      <q-item-label class="text-weight-bolder text-grey-7" v-if="p.cidade">
                        {{ p.cidade }} / {{ p.uf }}
                      </q-item-label>
                      <q-item-label v-if="p.bairro">
                        {{ p.bairro }}
                      </q-item-label>
                      <q-item-label caption v-if="p.endereco">
                        {{ p.endereco }}, {{ p.numero }}
                      </q-item-label>
                      <q-item-label v-if="p.complemento"> - {{ p.complemento }} </q-item-label>
                    </q-item-section>
                  </q-item>
                </template>
              </q-list>
            </div>
            <template v-else-if="step == 2">
              <div
                class="col-12 text-center"
                style="margin-top: 15vh; height: 300px"
                v-if="consultando"
              >
                <q-spinner color="primary" size="200px" v-if="consultando" />
              </div>
              <q-list separator v-else>
                <template v-for="(ie, i) in consultaSefaz?.retSefaz" :key="i">
                  <q-item clickable v-ripple @click="parseIe(ie)">
                    <q-item-section avatar>
                      <q-avatar color="primary" text-color="white">
                        {{ i + 1 }}
                      </q-avatar>
                    </q-item-section>
                    <q-item-section>
                      <q-item-label class="text-h6 text-primary">
                        <b class="text-negative" v-if="ie.cSit == '0'"> Não Habilitada! </b>
                        {{ formataIe(ie.IE, ie.UF) }}/{{ ie.UF }}
                      </q-item-label>
                      <q-item-label class="text-weight-bolder text-grey-7" v-if="ie.xFant">
                        {{ ie.xFant }}
                      </q-item-label>
                      <q-item-label caption v-if="ie.xNome">
                        {{ ie.xNome }}
                      </q-item-label>
                    </q-item-section>
                    <q-item-section class="gt-xs" side v-if="ie.ender">
                      <template v-if="ie.ender[0] != undefined">
                        <q-item-label class="text-weight-bolder text-grey-7">
                          {{ ie.ender[0].xMun }}/{{ ie.UF }}
                        </q-item-label>
                        <q-item-label v-if="ie.ender[0].xBairro">
                          {{ ie.ender[0].xBairro }}
                        </q-item-label>
                        <q-item-label caption v-if="ie.ender[0].xLgr">
                          {{ ie.ender[0].xLgr }}, {{ ie.ender[0].nro }}
                        </q-item-label>
                        <q-item-label caption v-if="ie.ender[0].xCpl">
                          {{ ie.ender[0].xCpl }}
                        </q-item-label>
                      </template>
                    </q-item-section>
                  </q-item>
                </template>
                <q-item clickable v-ripple @click="outraIe()">
                  <q-item-section avatar>
                    <q-avatar color="negative" text-color="white"> S </q-avatar>
                  </q-item-section>
                  <q-item-section>
                    <q-item-label class="text-h6 text-negative"> Sem IE / Outra IE </q-item-label>
                    <q-item-label caption>
                      Pessoa <b>NÃO TEM INSCRIÇÃO</b> estadual <b>OU</b> deseja
                      <b>INFORMAR MANUALMENTE</b>.
                    </q-item-label>
                  </q-item-section>
                </q-item>
              </q-list>
            </template>
            <template v-else>
              <div class="row q-col-gutter-md q-mb-md">
                <MgInput
                  class="col-md-3 col-sm-6 col-xs-12"
                  outlined
                  v-model="pessoa.cnpj"
                  label="CPF"
                  mask="###.###.###-##"
                  :rules="[(val) => !!val || 'Obrigatório']"
                  v-if="pessoa.fisica"
                  inputmode="numeric"
                />
                <MgInput
                  class="col-md-3 col-sm-6 col-xs-12"
                  outlined
                  v-model="pessoa.cnpj"
                  label="CNPJ"
                  mask="XX.XXX.XXX/XXXX-##"
                  :rules="[
                    (val) => !!val || 'Obrigatório',
                    (val) => isCnpjValido(val) || 'Inválido',
                  ]"
                  v-else
                />
                <MgInput
                  class="col-md-3 col-sm-6 col-xs-12"
                  outlined
                  v-model="pessoa.ie"
                  label="Inscrição Estadual"
                  :rules="[(val) => validarIe(val)]"
                  counter
                  maxlength="20"
                  inputmode="tel"
                />
              </div>
              <div class="row q-col-gutter-md q-mb-md">
                <MgInputFormatado
                  class="col-md-6 col-sm-12 col-xs-12"
                  outlined
                  v-model="pessoa.pessoa"
                  label="Razão Social"
                  :rules="[
                    (val) => !!val || 'Obrigatório',
                    (val) => val.length > 3 || 'Muito Curto',
                    (val) => val.length <= 100 || 'Muito longo, abrevie!',
                  ]"
                  counter
                  maxlength="100"
                  autofocus
                />
                <MgInputFormatado
                  class="col-md-6 col-sm-12 col-xs-12"
                  outlined
                  v-model="pessoa.fantasia"
                  label="Fantasia"
                  :rules="[
                    (val) => !!val || 'Obrigatório',
                    (val) => val.length > 3 || 'Muito Curto',
                    (val) => val.length <= 50 || 'Muito longo, abrevie!',
                  ]"
                  maxlength="50"
                />
              </div>
              <div class="row q-col-gutter-md q-mb-md">
                <template v-for="(e, i) in pessoa.emails" :key="i">
                  <MgInput
                    class="col-md-6 col-sm-12 col-xs-12"
                    outlined
                    v-model="pessoa.emails[i]"
                    label="Email"
                    :rules="[
                      (val) => !!val || 'Obrigatório',
                      (val) => isEmailValido(val) || 'Inválido',
                      (val) => val.length <= 100 || 'Muito longo!',
                    ]"
                    counter
                    maxlength="100"
                    inputmode="email"
                    type="email"
                  >
                    <template v-slot:append>
                      <q-btn flat round dense icon="add" @click="novoEmail()" tabindex="-1" />
                      <q-btn
                        flat
                        round
                        dense
                        icon="remove"
                        @click="removerEmail(i)"
                        v-if="pessoa.emails.length > 1"
                        tabindex="-1"
                      />
                    </template>
                  </MgInput>
                </template>
              </div>
              <div class="row q-col-gutter-md q-mb-md">
                <template v-for="(e, i) in pessoa.telefones" :key="i">
                  <MgInput
                    class="col-md-6 col-sm-12 col-xs-12"
                    outlined
                    v-model="pessoa.telefones[i].numero"
                    label="Telefone"
                    ref="inputTelefone"
                    :rules="[
                      (val) => !!val || 'Obrigatório',
                      (val) => isTelefoneValido(val, pessoa.telefones[i].tipo) || 'Inválido',
                      (val) => val.length <= 20 || 'Muito longo!',
                    ]"
                    counter
                    maxlength="20"
                    :mask="mascaraTelefone(pessoa.telefones[i].tipo)"
                    inputmode="tel"
                  >
                    <template v-slot:before>
                      <q-select
                        outlined
                        v-model="pessoa.telefones[i].tipo"
                        :options="tiposTelefone"
                        label="Tipo"
                        emit-value
                        map-options
                        style="width: 90px"
                      />
                    </template>
                    <template v-slot:append>
                      <q-btn flat round dense icon="add" @click="novoTelefone()" tabindex="-1" />
                      <q-btn
                        flat
                        round
                        dense
                        icon="remove"
                        @click="removerTelefone(i)"
                        v-if="pessoa.telefones.length > 1"
                        tabindex="-1"
                      />
                    </template>
                  </MgInput>
                </template>
              </div>

              <template v-for="(e, i) in pessoa.enderecos" :key="i">
                <div class="row q-col-gutter-md q-mb-md">
                  <MgInput
                    class="col-md-3 col-sm-3 col-xs-12"
                    outlined
                    v-model="pessoa.enderecos[i].cep"
                    label="CEP"
                    :rules="[(val) => !!val || 'Obrigatório']"
                    mask="##.###-###"
                    @update:model-value="consultarCep(i)"
                    inputmode="numeric"
                  >
                  </MgInput>
                  <MgInputFormatado
                    class="col-md-6 col-sm-6 col-xs-8"
                    outlined
                    v-model="pessoa.enderecos[i].endereco"
                    label="Endereço"
                    :rules="[
                      (val) => !!val || 'Obrigatório',
                      (val) => val.length <= 60 || 'Muito longo!',
                    ]"
                    counter
                    maxlength="60"
                  >
                    <template v-slot:append>
                      <q-btn flat round dense icon="add" @click="novoEndereco()" tabindex="-1" />
                      <q-btn
                        flat
                        round
                        dense
                        icon="remove"
                        @click="removerEndereco(i)"
                        v-if="pessoa.enderecos.length > 1"
                        tabindex="-1"
                      />
                    </template>
                  </MgInputFormatado>
                  <MgInput
                    class="col-md-3 col-sm-3 col-xs-4"
                    outlined
                    v-model="pessoa.enderecos[i].numero"
                    label="Número"
                    :rules="[
                      (val) => !!val || 'Obrigatório',
                      (val) => val.length <= 10 || 'Muito longo!',
                    ]"
                    counter
                    maxlength="10"
                    inputmode="tel"
                  >
                  </MgInput>
                  <MgInputFormatado
                    class="col-md-3 col-sm-3 col-xs-12"
                    outlined
                    v-model="pessoa.enderecos[i].bairro"
                    label="Bairro"
                    :rules="[
                      (val) => !!val || 'Obrigatório',
                      (val) => val.length <= 50 || 'Muito longo!',
                    ]"
                    counter
                    maxlength="50"
                  >
                  </MgInputFormatado>
                  <MgInputFormatado
                    class="col-md-3 col-sm-3 col-xs-12"
                    outlined
                    v-model="pessoa.enderecos[i].complemento"
                    label="Complemento"
                    :rules="[(val) => String(val).length <= 50 || 'Muito longo!']"
                    counter
                    maxlength="50"
                  >
                  </MgInputFormatado>
                  <select-cidade
                    outlined
                    v-model="pessoa.enderecos[i].codcidade"
                    class="col-md-6 col-sm-6 col-xs-12"
                    label="Cidade"
                    :rules="[(val) => !!val || 'Obrigatório']"
                  />
                </div>
              </template>
            </template>
          </div>
        </q-scroll-area>
        <q-separator />
        <q-card-actions>
          <q-btn flat color="primary" label="Salvar" type="submit" v-if="step == 3" />
          <q-btn
            flat
            color="primary"
            v-if="step == 1"
            label="CONSUMIDOR"
            @click="confirmar(1, null)"
          />
          <q-btn
            flat
            color="primary"
            v-if="step == 1 && isCpfValido(cnpj)"
            label="CONSUMIDOR C/CPF"
            @click="confirmar(1, cnpj)"
          />
          <q-btn
            flat
            color="secondary"
            v-if="step == 1 && isCnpjValido(cnpj)"
            label="CADASTRAR CNPJ"
            @click="nova(false)"
          />
          <q-btn
            flat
            color="secondary"
            v-if="step == 1 && isCpfValido(cnpj)"
            label="CADASTRAR CPF"
            @click="nova(true)"
          />
          <q-btn
            flat
            color="primary"
            v-if="step > 1"
            @click="$refs.stepper.previous()"
            label="VOLTAR"
            class="q-ml-sm"
          />
          <q-btn flat color="grey-8" label="CANCELAR" tabindex="-1" @click="dialog = false" />
        </q-card-actions>
      </q-form>
    </q-card>
  </q-dialog>
</template>
