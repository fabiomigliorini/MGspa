<script setup>
import { computed, onMounted, ref, watch } from 'vue'
import { useRoute } from 'vue-router'
import MGLayout from 'layouts/MGLayout.vue'
import { formataData } from '@components/formatters'
import { abrirPdf } from '@components/abrirPdf'
import { api } from 'src/services/api'
import { pontoStore } from 'stores/ponto'
import { NOMES_MES } from 'src/utils/escala'
import { mesAntesDoPonto, mesVizinho } from 'src/utils/ponto'
import CabecalhoEscala from 'components/escala/CabecalhoEscala.vue'
import PontoColaborador from 'components/ponto/PontoColaborador.vue'
import DialogDiaPonto from 'components/ponto/DialogDiaPonto.vue'
import DialogCientePonto from 'components/ponto/DialogCientePonto.vue'

// O ponto de um colaborador no mês (TASK-312), para o gerente e o RH.

const route = useRoute()
const sPonto = pontoStore()

const ano = computed(() => String(route.params.ano))
const mes = computed(() => String(route.params.mes))
const codcolaborador = computed(() => Number(route.params.codcolaborador))

// Só mostra o que é deste endereço: ao trocar de mês, o anterior some até chegar o novo
const ponto = computed(() => {
  const p = sPonto.colaborador
  if (!p || p.colaborador.codcolaborador !== codcolaborador.value) return null
  if (p.mes.ano !== Number(ano.value) || p.mes.mes !== Number(mes.value)) return null
  return p
})

const titulo = computed(() => ponto.value?.colaborador.fantasia || 'Ponto')

// A trilha volta para o mês de todos
const trilha = computed(() => [
  {
    label: `${NOMES_MES[Number(mes.value) - 1]} de ${ano.value}`,
    to: { name: 'pontoMes', params: { ano: ano.value, mes: mes.value } },
  },
])

const subtitulo = computed(() => {
  if (!ponto.value) return ''
  const p = ponto.value
  const partes = [
    `${formataData(p.mes.inicio, 0)} a ${formataData(p.mes.fim, 0)}`,
    p.colaborador.cargo,
    p.colaborador.filial,
  ]
  if (p.mes.fechado) partes.push('mês fechado')
  return partes.filter(Boolean).join(' · ')
})

// Antes do início do ponto não tem mês: a seta fica desabilitada
const vizinho = (n) => {
  const v = mesVizinho(ano.value, mes.value, n)
  if (mesAntesDoPonto(v, ponto.value?.mes.inicioponto)) return null
  return { name: 'pontoColaborador', params: { ...v, codcolaborador: codcolaborador.value } }
}

const carregar = () => sPonto.carregarColaborador(ano.value, mes.value, codcolaborador.value)

// Rescisão no mês: o RH tira o relatório só deste colaborador, até a rescisão
const rescisaoNoMes = computed(() => {
  const p = ponto.value
  const r = p?.colaborador.rescisao?.substring(0, 10)
  return !!r && r >= p.mes.inicio && r <= p.mes.fim
})

const espelho = () =>
  abrirPdf(
    api,
    `v1/ponto/${ano.value}/${mes.value}/colaborador/${codcolaborador.value}/espelho`,
    {},
    { title: `Espelho de ponto · ${titulo.value}` },
  )

// o colaborador assina o ciente do espelho no celular do gerente
const dialogCiente = ref(false)
const codpontociente = ref(null)
const abrirCiente = (cod) => {
  codpontociente.value = cod
  dialogCiente.value = true
}

const relatorioRescisao = () =>
  abrirPdf(
    api,
    `v1/ponto/${ano.value}/${mes.value}/colaborador/${codcolaborador.value}/rescisao`,
    {},
    { title: `Ponto da rescisão · ${titulo.value}` },
  )

// --- a janela do dia, para ajustar ---

const dialogDia = ref(false)
const diaAberto = ref(null)

const abrirDia = (d) => {
  diaAberto.value = d.data
  dialogDia.value = true
}

// DSR da semana com falta ou atraso: desconta, mantém ou desfaz
const decidirDsr = async ({ semana, desconta }) => {
  const cod = codcolaborador.value
  const ret =
    desconta === null
      ? await sPonto.desfazerDsr(cod, semana)
      : await sPonto.dsr(cod, semana, desconta)
  if (ret) carregar()
}

// Saldo negativo no fim do semestre: desconta, passa ou desfaz
const decidirBanco = async (decisao) => {
  const cod = codcolaborador.value
  const fim = ponto.value.banco.fim
  const ret =
    decisao === null
      ? await sPonto.desfazerBanco(cod, fim)
      : await sPonto.decidirBanco(cod, fim, decisao)
  if (ret) carregar()
}

watch(() => route.fullPath, carregar)
onMounted(carregar)
</script>

<template>
  <MGLayout>
    <template #tituloPagina>
      <span class="q-pl-sm">Ponto</span>
    </template>

    <template #content>
      <q-page>
        <div class="q-pa-md" style="max-width: 1086px; margin: auto">
          <CabecalhoEscala
            :titulo="titulo"
            :trilha="trilha"
            :subtitulo="subtitulo"
            :anterior="vizinho(-1)"
            :proximo="vizinho(1)"
          >
            <q-btn
              v-if="ponto?.rh && rescisaoNoMes"
              flat
              dense
              round
              size="sm"
              color="grey-7"
              icon="receipt_long"
              @click="relatorioRescisao()"
            >
              <q-tooltip>Relatório da rescisão, para o contador</q-tooltip>
            </q-btn>
            <q-btn
              v-if="ponto"
              flat
              dense
              round
              size="sm"
              color="grey-7"
              icon="print"
              @click="espelho()"
            >
              <q-tooltip>Espelho de ponto em PDF</q-tooltip>
            </q-btn>
            <q-btn
              v-if="ponto"
              flat
              dense
              round
              size="sm"
              color="grey-7"
              icon="person"
              :to="{ name: 'pessoaView', params: { id: ponto.colaborador.codpessoa } }"
            >
              <q-tooltip>Cadastro da pessoa</q-tooltip>
            </q-btn>
          </CabecalhoEscala>

          <div v-if="!ponto && sPonto.carregando" class="q-pa-xl flex flex-center">
            <q-spinner color="primary" size="40px" />
          </div>

          <template v-else-if="ponto">
            <PontoColaborador
              :ponto="ponto"
              @dia="abrirDia"
              @dsr="decidirDsr"
              @banco="decidirBanco"
              @ciente="abrirCiente"
            />
            <DialogDiaPonto
              v-model="dialogDia"
              :ponto="ponto"
              :data="diaAberto"
              @alterado="carregar()"
            />
            <DialogCientePonto
              v-model="dialogCiente"
              :codpontociente="codpontociente"
              @assinou="carregar()"
            />
          </template>
        </div>
      </q-page>
    </template>
  </MGLayout>
</template>
