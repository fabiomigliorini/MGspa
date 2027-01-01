<script setup>
// O portador e o período (doc-4): o cabeçalho do portador (cadastro, usuários, extrato do banco)
// e o movimento em abas Ano → Mês → Período, só com o que existe; cada período mostra situação
// (aberto, pendente, fechado), resumo por origem e os lançamentos com o saldo corrente (com os
// botões de ajuste e transferência no cabeçalho). A URL leva direto ao período.
// Só abre para operador ou gestor do portador.
import { computed, watch, onMounted } from 'vue'
import { useRoute, useRouter } from 'vue-router'
import { useQuasar } from 'quasar'
import { storeToRefs } from 'pinia'
import MgEmptyState from '@components/MgEmptyState.vue'
import MgInfoCriacao from '@components/MgInfoCriacao.vue'
import Periodo from '@components/portador/Periodo.vue'
import ConciliacaoBanco from 'components/conciliacao/ConciliacaoBanco.vue'
import { formataNumero, formataDataAbreviada } from '@components/formatters'
import { hoje } from '@components/utils/datas'
import { periodoStore } from '@components/stores/periodoStore'
import PortadorDialog from 'components/portador/PortadorDialog.vue'
import PortadorUsuariosDialog from 'components/portador/PortadorUsuariosDialog.vue'
import PortadorDestinosDialog from 'components/portador/PortadorDestinosDialog.vue'
import { usePortadorStore } from 'src/stores/portadorStore'
import { portadorTipoLabel, portadorTipoColor } from 'src/constants/portadorTipo'
import { PERMISSOES } from 'src/constants/permissoes'
import { useAuthStore } from '@components/auth/authStore'

const MESES = ['jan', 'fev', 'mar', 'abr', 'mai', 'jun', 'jul', 'ago', 'set', 'out', 'nov', 'dez']

const route = useRoute()
const router = useRouter()
const $q = useQuasar()
const store = periodoStore()
const sPortador = usePortadorStore()
const auth = useAuthStore()
const { portador, pode, periodos, periodo, carregando } = storeToRefs(store)

const codportador = computed(() => Number(route.params.codportador))
const codperiodo = computed(() =>
  route.params.codportadorperiodo ? Number(route.params.codportadorperiodo) : null,
)

// ---- abas: o período fica no mês do início ----
const ano = (p) => new Date(p.inicio).getFullYear()
const mes = (p) => new Date(p.inicio).getMonth()
const para = (p) => ({
  name: 'portador-detalhe',
  params: { codportador: codportador.value, codportadorperiodo: p.codportadorperiodo },
})
// a aba de ano ou mês leva ao período da tela, se estiver nela; senão, ao último dela
const destino = (lista) =>
  para(
    lista.find((p) => p.codportadorperiodo === periodo.value?.codportadorperiodo) ??
      lista[lista.length - 1],
  )

// anos, meses e períodos do mais novo para o mais antigo
const anos = computed(() =>
  [...new Set(periodos.value.map(ano))].reverse().map((a) => ({
    ano: a,
    to: destino(periodos.value.filter((p) => ano(p) === a)),
  })),
)
const doAno = computed(() =>
  periodo.value ? periodos.value.filter((p) => ano(p) === ano(periodo.value)) : [],
)
const meses = computed(() =>
  [...new Set(doAno.value.map(mes))].reverse().map((m) => ({
    mes: m,
    to: destino(doAno.value.filter((p) => mes(p) === m)),
  })),
)
const doMes = computed(() =>
  periodo.value ? doAno.value.filter((p) => mes(p) === mes(periodo.value)).reverse() : [],
)

// a aba mostra só a data final (15/jul/2026); sem fim, "aberto"
const rotulo = (p) => (p.fim ? formataDataAbreviada(p.fim, 4) : 'aberto')
const BADGE = { aberto: ['green-7', 'Aberto'], pendente: ['amber-8', 'Pendente'] }
// espécie com período aberto (badge no cabeçalho)
const caixaAberto = computed(
  () => !!portador.value?.ehCaixa && periodos.value.some((p) => p.situacao === 'aberto'),
)

// ---- carregar: sem período na URL, o servidor manda o último (o watch abaixo leva a URL) ----
async function carregar() {
  await store.carregar(codportador.value, codperiodo.value)
}

watch([codportador, codperiodo], ([cod, per]) => {
  if (cod === portador.value?.codportador && per && per === periodo.value?.codportadorperiodo)
    return
  carregar()
})
onMounted(carregar)

// sem período na URL (ou o primeiro movimento de um portador sem período): a URL vai para o da tela
watch(
  () => periodo.value?.codportadorperiodo,
  (id) => {
    if (id && !codperiodo.value) router.replace(para(periodo.value))
  },
)

// ---- conciliação (TASK-301), do Financeiro ----
const podeConciliar = computed(() =>
  auth.temAlgumaPermissao([PERMISSOES.ADMINISTRADOR, PERMISSOES.FINANCEIRO]),
)
// o portador banco mostra o extrato × razão do período no lugar do resumo e dos lançamentos
const banco = computed(() => portador.value?.tipo === 'B' && podeConciliar.value)
const deConciliacao = computed(() => periodo.value?.inicio?.slice(0, 10))
const ateConciliacao = computed(() => periodo.value?.fim?.slice(0, 10) ?? hoje())

// o cadastro do dispositivo fica no negocios
const urlDispositivo = (coddispositivo) =>
  `${process.env.NEGOCIOS_URL}/dispositivo/${coddispositivo}`

function excluir() {
  $q.dialog({
    title: 'Excluir',
    message: `Excluir o portador "${portador.value.portador}"? Com movimento, só inativando.`,
    ok: { label: 'Excluir', color: 'red-5', flat: true },
    cancel: { label: 'Cancelar', color: 'grey-8', flat: true },
  }).onOk(async () => {
    if (await sPortador.excluir(portador.value)) router.push({ name: 'portador' })
  })
}

// ---- abrir novo período (espécie; só um aberto por portador; quem opera o portador): só
// confirma; o início quem decide é o servidor ----
const podeAbrir = computed(
  () =>
    !!pode.value.operar &&
    !!portador.value?.ehCaixa &&
    !periodos.value.some((p) => p.situacao === 'aberto'),
)

function abrirPeriodo() {
  $q.dialog({
    title: 'Abrir novo período',
    message: `Abrir um novo período em ${portador.value.portador}?`,
    cancel: { label: 'Não', color: 'grey-8', flat: true },
    ok: { label: 'Sim', color: 'primary', flat: true },
  }).onOk(async () => {
    const cod = await store.abrir()
    if (cod) router.push(para({ codportadorperiodo: cod }))
  })
}
</script>

<template>
  <q-page>
    <div class="q-pa-md" style="max-width: 1086px; margin: auto">
      <template v-if="portador">
        <!-- Cabeçalho: inicial, nome e resumo; saldo e ações à direita. No celular o saldo e as
             ações descem para a linha de baixo -->
        <div class="row items-center q-mb-md">
          <div class="col-12 col-sm row items-center no-wrap">
            <q-avatar color="grey-8" text-color="grey-4">{{
              portador.portador.slice(0, 1)
            }}</q-avatar>
            <div class="col q-ml-md overflow-hidden">
              <div class="text-h5 ellipsis">{{ portador.portador }}</div>
              <div class="text-caption text-grey-7 ellipsis">
                <q-badge v-if="portador.inativo" color="orange-7" label="Inativo" class="q-mr-xs" />
                <q-badge v-if="caixaAberto" color="green-7" label="Aberto" class="q-mr-xs" />
                <q-badge
                  :color="portadorTipoColor(portador.tipo)"
                  :label="portador.ehGaveta ? 'Gaveta' : portadorTipoLabel(portador.tipo)"
                  class="q-mr-xs"
                />
                {{ portador.filial ?? 'Sem filial' }}
                <template v-if="portador.banco"> · {{ portador.banco }}</template>
                <template v-if="portador.conta">
                  · ag {{ portador.agencia }} cc {{ portador.conta }}-{{ portador.contadigito }}
                </template>
                <template v-if="portador.portadorvinculado">
                  · vinculado a {{ portador.portadorvinculado }}
                </template>
              </div>
            </div>
          </div>
          <div class="col-12 col-sm-auto row items-center justify-end no-wrap">
            <div v-if="portador.tipo === 'E'" class="text-h6 text-primary q-mr-sm">
              R$ {{ formataNumero(portador.saldo) }}
            </div>
            <div v-else class="text-caption text-grey-6 q-mr-sm">saldo após a conciliação</div>
            <q-space />
            <q-btn
              v-if="portador.tipo === 'I' && podeConciliar"
              flat
              no-caps
              color="primary"
              icon="rule"
              :label="$q.screen.gt.xs ? 'Conciliação' : undefined"
              :to="{ name: 'portador-conciliacao', params: { codportador } }"
            >
              <q-tooltip v-if="$q.screen.xs">Conciliação</q-tooltip>
            </q-btn>
            <q-btn
              v-if="pode.destinos"
              flat
              dense
              round
              size="sm"
              color="grey-7"
              icon="alt_route"
              @click="store.dialogDestinos = true"
            >
              <q-tooltip>Destinos do dinheiro</q-tooltip>
            </q-btn>
            <q-btn
              v-if="pode.usuarios"
              flat
              dense
              round
              size="sm"
              color="grey-7"
              icon="admin_panel_settings"
              @click="store.dialogUsuarios = true"
            >
              <q-tooltip>Usuários e papéis</q-tooltip>
            </q-btn>
            <template v-if="pode.cadastro">
              <MgInfoCriacao :registro="portador" />
              <q-btn
                flat
                dense
                round
                size="sm"
                color="grey-7"
                icon="edit"
                @click="sPortador.editar(portador)"
              >
                <q-tooltip>Editar</q-tooltip>
              </q-btn>
              <q-btn
                flat
                dense
                round
                size="sm"
                color="grey-7"
                :icon="portador.inativo ? 'play_arrow' : 'pause'"
                @click="sPortador.alternarInativo(portador)"
              >
                <q-tooltip>{{ portador.inativo ? 'Reativar' : 'Inativar' }}</q-tooltip>
              </q-btn>
              <q-btn flat dense round size="sm" color="grey-7" icon="delete" @click="excluir">
                <q-tooltip>Excluir (só sem movimento)</q-tooltip>
              </q-btn>
            </template>
          </div>
        </div>

        <!-- dispositivos que apontam para ele (o que o faz gaveta); a gaveta se troca no cadastro deles -->
        <q-card v-if="portador.dispositivos?.length" flat bordered class="q-mb-md">
          <q-item-label header>Dispositivos vinculados</q-item-label>
          <q-list separator>
            <q-item
              v-for="d in portador.dispositivos"
              :key="d.coddispositivo"
              clickable
              :href="urlDispositivo(d.coddispositivo)"
              target="_blank"
            >
              <q-item-section avatar>
                <q-icon name="point_of_sale" color="grey-6" />
              </q-item-section>
              <q-item-section>
                <q-item-label :class="d.inativo ? 'text-strike text-grey-6' : ''">
                  {{ d.apelido || 'Sem apelido' }}
                </q-item-label>
                <q-item-label caption>
                  {{ d.filial ?? 'Sem filial' }}<template v-if="d.inativo"> · inativo</template>
                </q-item-label>
              </q-item-section>
            </q-item>
          </q-list>
        </q-card>

        <q-card v-if="(periodos.length && periodo) || podeAbrir" flat bordered class="q-mb-md">
          <!-- abas: ano → mês → período -->
          <template v-if="periodos.length && periodo">
            <q-tabs
              align="left"
              outside-arrows
              mobile-arrows
              no-caps
              active-color="primary"
              indicator-color="primary"
              class="text-grey-8"
            >
              <q-route-tab v-for="a in anos" :key="a.ano" :to="a.to" exact :label="String(a.ano)" />
            </q-tabs>
            <q-separator />
            <q-tabs
              align="left"
              outside-arrows
              mobile-arrows
              no-caps
              active-color="primary"
              indicator-color="primary"
              class="text-grey-8"
            >
              <q-route-tab v-for="m in meses" :key="m.mes" :to="m.to" exact :label="MESES[m.mes]" />
            </q-tabs>
            <q-separator />
            <q-tabs
              align="left"
              outside-arrows
              mobile-arrows
              no-caps
              active-color="primary"
              indicator-color="primary"
              class="text-grey-8"
            >
              <!-- sem período aberto, o novo vem antes de todos, no formato de uma aba -->
              <div
                v-if="podeAbrir"
                v-ripple
                role="button"
                tabindex="0"
                class="q-tab q-tab--no-caps relative-position self-stretch flex flex-center text-center cursor-pointer text-primary"
                @click="abrirPeriodo"
                @keyup.enter="abrirPeriodo"
              >
                <div class="column items-center q-py-xs">
                  <q-icon name="add" size="20px" />
                  <div class="text-weight-medium">Novo período</div>
                  <div class="text-caption text-grey-6">abrir</div>
                </div>
              </div>
              <q-route-tab v-for="p in doMes" :key="p.codportadorperiodo" :to="para(p)" exact>
                <div class="column items-center q-py-xs">
                  <div class="text-weight-medium">{{ rotulo(p) }}</div>
                  <div class="text-caption">R$ {{ formataNumero(p.saldofinal) }}</div>
                  <q-badge
                    v-if="BADGE[p.situacao]"
                    :color="BADGE[p.situacao][0]"
                    :label="BADGE[p.situacao][1]"
                  />
                  <div v-else class="text-caption text-grey-6">fechado</div>
                </div>
              </q-route-tab>
            </q-tabs>
          </template>
          <!-- espécie ainda sem período -->
          <template v-else>
            <div class="row justify-end q-pa-sm">
              <q-btn
                v-if="pode.operar"
                flat
                no-caps
                color="primary"
                icon="add"
                label="Abrir novo período"
                @click="abrirPeriodo"
              />
            </div>
          </template>
        </q-card>

        <ConciliacaoBanco
          v-if="banco && periodo"
          :codportador="codportador"
          :de="deConciliacao"
          :ate="ateConciliacao"
        />
        <Periodo v-else>
          <MgEmptyState v-if="!periodos.length && !carregando" icon="receipt_long">
            Nenhum movimento neste portador.
          </MgEmptyState>
        </Periodo>
      </template>
    </div>

    <q-inner-loading :showing="carregando" color="primary" />

    <PortadorUsuariosDialog />
    <PortadorDestinosDialog />
    <PortadorDialog />
  </q-page>
</template>
