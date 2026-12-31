<script setup>
import MgInput from '@components/MgInput.vue'
import { fimMes, hoje, inicioMes, somaDias } from '@components/utils/datas'
import { ref, onMounted, watch } from 'vue'
import { debounce } from 'quasar'
import { useAuthStore } from '@components/auth/authStore'
import MGLayout from 'src/layouts/MGLayout.vue'
import MgInputData from '@components/MgInputData.vue'
import { api } from 'src/services/api'

const user = useAuthStore()
const caixas = ref([])

const filtro = ref({
  // o mês de 10 dias atrás
  inicio: `${inicioMes(somaDias(hoje(), -10))} 00:00:00`,
  fim: `${fimMes(somaDias(hoje(), -10))} 23:59:59`,
})

const buscar = debounce(async () => {
  try {
    const ret = await api.get('v1/comissao-caixas', { params: filtro.value })
    caixas.value = ret.data
  } catch (error) {
    console.log(error)
  }
}, 500)

watch(
  () => filtro,
  () => buscar(),
  { deep: true },
)

const columns = ref([
  {
    name: 'filial',
    label: 'Filial',
    field: 'filial',
    align: 'left',
    sortable: true,
  },
  {
    name: 'pessoa',
    label: 'Colaborador',
    field: 'pessoa',
    align: 'left',
    sortable: true,
  },
  {
    name: 'cargo',
    label: 'Cargo',
    field: 'cargo',
    align: 'left',
    sortable: true,
  },
  {
    name: 'negocios',
    label: 'Vendas',
    field: 'negocios',
    format: (val) => {
      return new Intl.NumberFormat('pt-BR', {
        style: 'decimal',
      }).format(val)
    },
    align: 'right',
    sortable: true,
    sort: (a, b) => parseFloat(a) - parseFloat(b),
  },
  {
    name: 'valor',
    label: 'Valor',
    field: 'valor',
    format: (val) => {
      return new Intl.NumberFormat('pt-BR', {
        minimumFractionDigits: 2,
        style: 'decimal',
      }).format(val)
    },
    align: 'right',
    sortable: true,
    sort: (a, b) => parseFloat(a) - parseFloat(b),
  },
  {
    name: 'comissaocaixa',
    label: '% Comissão',
    field: 'comissaocaixa',
    format: (val) => {
      return new Intl.NumberFormat('pt-BR', {
        style: 'percent',
        minimumFractionDigits: 2,
      }).format(val / 100)
    },
    align: 'right',
    sortable: true,
    sort: (a, b) => parseFloat(a) - parseFloat(b),
  },
  {
    name: 'comissao',
    label: 'Comissão',
    field: 'comissao',
    format: (val) => {
      return new Intl.NumberFormat('pt-BR', {
        minimumFractionDigits: 2,
        maximumFractionDigits: 2,
        style: 'decimal',
      }).format(val)
    },
    align: 'right',
    sortable: true,
    sort: (a, b) => parseFloat(a) - parseFloat(b),
  },
])

const pagination = ref({
  rowsPerPage: 0,
})

onMounted(() => {
  buscar()
})

const filter = ref('')
</script>
<template>
  <MGLayout drawer v-if="user.temPermissao('Recursos Humanos')">
    <template #tituloPagina> Comissão Caixas </template>
    <template #content>
      <div class="q-pa-md">
        <q-table
          flat
          bordered
          title="Caixas"
          :rows="caixas"
          row-key="codpessoa"
          :columns="columns"
          virtual-scroll
          v-model:pagination="pagination"
          :rows-per-page-options="[0]"
          hide-pagination
          :filter="filter"
        >
          <template v-slot:top-right>
            <MgInput outlined dense debounce="300" v-model="filter" placeholder="Search">
              <template v-slot:append>
                <q-icon name="search" />
              </template>
            </MgInput>
          </template>
        </q-table>
      </div>
    </template>

    <template #drawer>
      <div class="q-pa-none q-pt-sm">
        <q-card flat>
          <q-list>
            <q-item-label header>
              Período
              <q-btn icon="replay" @click="buscar()" flat dense round color="grey-7" no-caps />
            </q-item-label>
          </q-list>
        </q-card>
        <div class="q-pa-md q-gutter-md">
          <MgInputData type="timestamp" :seconds="false" v-model="filtro.inicio" label="Início" />
          <MgInputData type="timestamp" :seconds="false" v-model="filtro.fim" label="Fim" />
        </div>
      </div>
    </template>
  </MGLayout>
</template>
