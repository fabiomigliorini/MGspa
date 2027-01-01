<script setup>
import { ref, computed, onMounted } from 'vue'
import { useRoute, useRouter } from 'vue-router'
import { useQuasar } from 'quasar'
import { storeToRefs } from 'pinia'
import MgEmptyState from '@components/MgEmptyState.vue'
import MgInfoCriacao from '@components/MgInfoCriacao.vue'
import MgOcorrenciaItem from '@components/MgOcorrenciaItem.vue'
import {
  formataCodigo,
  formataData,
  formataHora,
  formataNumero,
  formataTimestamp,
  tempoRelativo,
} from '@components/formatters'
import { tituloPagamento } from '@components/cobranca/pagamento.js'
import { dispositivoStore } from 'stores/dispositivo'
import { sincronizacaoStore } from 'stores/sincronizacao'
import { descricaoPerfil, nomePerfil, nomesFuncoes, statusDispositivo } from 'src/utils/dispositivo'
import { useAuth } from '@components/auth/useAuth'
import DialogDispositivo from 'components/pdv/DialogDispositivo.vue'
import DialogMoverPerfil from 'components/pdv/DialogMoverPerfil.vue'
import DialogPerfil from 'components/pdv/DialogPerfil.vue'

// Página do dispositivo (TASK-46): status e ações no cabeçalho; os cards com os mesmos grupos, a
// mesma ordem e os mesmos nomes do formulário (DialogDispositivo) — dispositivo, negócios,
// pagamento e monitoramento —; os perfis do Chrome dele (TASK-401); e os últimos negócios,
// pagamentos, ocorrências e localizações (IP e posição de cada sincronização), somando os perfis.
// Serve a lista (/dispositivo/:coddispositivo) e o "Meu Dispositivo" (/dispositivo/meu), atalho
// para o deste perfil; sem cadastro, ele mostra o Cadastrar e, cadastrado e ainda sem dispositivo,
// que aguarda a liberação. O servidor diz o que o usuário pode fazer
// aqui (`pode`); a tela só mostra os botões. Sem login (quiosque) a página só mostra.

const $q = useQuasar()
const route = useRoute()
const router = useRouter()
const { estaAutenticado, expiresAt, login } = useAuth()
const sDispositivo = dispositivoStore()
const sSinc = sincronizacaoStore()
const { dispositivo: d, pode, registros, erro } = storeToRefs(sDispositivo)

const coddispositivo = computed(() =>
  route.params.coddispositivo ? Number(route.params.coddispositivo) : null,
)
const status = computed(() => statusDispositivo(d.value))

// cada função mostra só o que usa (TASK-400), como no formulário
const vende = computed(() => !!d.value?.pdv)
const fazNegocio = computed(() => vende.value || !!d.value?.quiosque)
const usaImpressora = computed(() => fazNegocio.value || !!d.value?.totem)

const dialogEditar = ref(false)

const mapa = (l) =>
  l.latitude ? `https://maps.google.com/maps?q=${l.latitude},${l.longitude}` : undefined

// cada linha do histórico é um período no mesmo IP e posição: da 1ª à última sincronização
const periodo = (l) => {
  const inicio = formataTimestamp(l.criacao)
  const ultima = formataTimestamp(l.alteracao)
  // no mesmo minuto, "14:46 → 14:46" não diz nada
  if (l.sincronizacoes <= 1 || !l.alteracao || ultima === inicio) {
    return inicio
  }
  const fim =
    formataData(l.alteracao) === formataData(l.criacao) ? formataHora(l.alteracao) : ultima
  return `${inicio} → ${fim}`
}

const linkPagamento = (pag) => `${process.env.CONTAS_URL}/pagamento/${pag.codpagamento}`

function confirmar(titulo, mensagem, acao) {
  $q.dialog({
    title: titulo,
    message: mensagem,
    ok: { label: titulo, color: 'primary', flat: true },
    cancel: { label: 'Cancelar', color: 'grey-8', flat: true },
  }).onOk(acao)
}

// ativar é autorizar: o dispositivo passa a fazer o que as funções dele dizem
const ativar = () =>
  confirmar('Ativar', `Ativar o dispositivo "${d.value.apelido}"?`, () =>
    sDispositivo.ativar(d.value),
  )

const inativar = () =>
  confirmar('Inativar', `Inativar o dispositivo "${d.value.apelido}"?`, () =>
    sDispositivo.inativar(d.value),
  )

// ---- perfis ----
const inativos = ref(false)
const perfis = computed(() =>
  (d.value?.perfis ?? [])
    .filter((p) => inativos.value || !p.inativo)
    .sort(
      (a, b) =>
        !!a.inativo - !!b.inativo ||
        (b.sincronizacaocompleta || '').localeCompare(a.sincronizacaocompleta || '') ||
        b.coddispositivoperfil - a.coddispositivoperfil,
    ),
)
const estePerfil = (p) => p.coddispositivoperfil === sSinc.pdv.coddispositivoperfil

const perfil = ref(null)
const dialogPerfil = ref(false)
const dialogMover = ref(false)
const editarPerfil = (p) => {
  perfil.value = p
  dialogPerfil.value = true
}
const moverPerfil = (p) => {
  perfil.value = p
  dialogMover.value = true
}
const ativarPerfil = (p) =>
  confirmar('Ativar', `Ativar o perfil "${nomePerfil(p)}"?`, () => sDispositivo.ativarPerfil(p))
const inativarPerfil = (p) =>
  confirmar(
    'Inativar',
    `Inativar o perfil "${nomePerfil(p)}"? Os outros perfis do dispositivo continuam entrando.`,
    () => sDispositivo.inativarPerfil(p),
  )

const cadastrando = ref(false)
const conferindo = ref(false)

// cadastrar exige usuário logado: sem ele (ou com a sessão vencida) avisa e abre o login; depois
// de entrar, o Cadastrar é outro clique
async function cadastrar() {
  const vencida = expiresAt.value && new Date(expiresAt.value) < new Date()
  if (!estaAutenticado.value || vencida) {
    $q.notify({
      type: 'negative',
      message: vencida
        ? 'Sua sessão expirou. Entre de novo para cadastrar o perfil.'
        : 'Entre com seu usuário para cadastrar o perfil.',
    })
    login()
    return
  }
  cadastrando.value = true
  const ok = await sSinc.cadastrar()
  cadastrando.value = false
  if (ok) {
    abrirMeu()
  }
}

// a página do dispositivo deste perfil, se ele já foi liberado para um
function abrirMeu() {
  if (sSinc.pdv.coddispositivo) {
    router.replace(`/dispositivo/${sSinc.pdv.coddispositivo}`)
  }
}

// a página é a do dispositivo guardado neste perfil; se ela não abre, o perfil foi inativado ou movido
const doPerfil = computed(
  () => !!coddispositivo.value && coddispositivo.value === sSinc.pdv.coddispositivo,
)

// pergunta ao servidor a situação deste perfil: se já foi liberado, ativado ou movido
async function conferir() {
  conferindo.value = true
  try {
    await sSinc.dispositivo()
    if (doPerfil.value) await carregar()
    else abrirMeu()
  } catch {
    // o dispositivo() já avisou o erro
  } finally {
    conferindo.value = false
  }
}

async function carregar() {
  // Meu Dispositivo: abre a página do dispositivo deste perfil, se já tiver um
  if (!coddispositivo.value) {
    if (sSinc.pdv.coddispositivo) {
      abrirMeu()
    } else if (sSinc.pdv.coddispositivoperfil) {
      await conferir()
    }
    return
  }
  await sDispositivo.buscar(coddispositivo.value)
  if (d.value) {
    sDispositivo.carregarRegistros(coddispositivo.value)
  }
}

onMounted(carregar)
</script>

<template>
  <q-page>
    <div class="q-pa-md" style="max-width: 1086px; margin: auto">
      <MgEmptyState v-if="!coddispositivo && !sSinc.pdv.coddispositivoperfil" icon="devices">
        Este perfil ainda não está cadastrado.
        <div class="q-mt-md">
          <q-btn
            flat
            color="primary"
            icon="add"
            label="Cadastrar"
            :loading="cadastrando"
            @click="cadastrar"
          />
        </div>
      </MgEmptyState>

      <!-- cadastrado, à espera do Administrador -->
      <MgEmptyState v-else-if="!coddispositivo && !sSinc.pdv.coddispositivo" icon="hourglass_empty">
        Este perfil aguarda a liberação. Peça a um administrador para liberá-lo em Dispositivos,
        pelo código {{ formataCodigo(sSinc.pdv.coddispositivoperfil) }}.
        <div class="q-mt-md">
          <q-btn
            flat
            color="primary"
            icon="refresh"
            label="Conferir"
            :loading="conferindo"
            @click="conferir"
          />
        </div>
      </MgEmptyState>

      <MgEmptyState v-else-if="coddispositivo && erro" icon="block">
        {{ erro }}
        <template v-if="doPerfil">
          <div class="q-mt-sm">
            Este perfil é o {{ formataCodigo(sSinc.pdv.coddispositivoperfil) }}. Se ele foi
            inativado, peça a um administrador para ativá-lo em Dispositivos.
          </div>
          <div class="q-mt-md">
            <q-btn
              flat
              color="primary"
              icon="refresh"
              label="Conferir"
              :loading="conferindo"
              @click="conferir"
            />
          </div>
        </template>
      </MgEmptyState>

      <template v-else-if="coddispositivo && d">
        <!-- Cabeçalho: situação, apelido e resumo; ações do dispositivo à direita -->
        <div class="row items-center q-mb-md">
          <div class="col-12 col-sm row items-center no-wrap">
            <q-avatar :icon="status.icone" :color="status.cor" text-color="white" />
            <div class="col q-ml-md overflow-hidden">
              <div class="text-h5 ellipsis" :class="{ 'text-strike text-grey-6': d.inativo }">
                {{ d.apelido || 'Sem apelido' }}
              </div>
              <div class="text-caption text-grey-7 ellipsis">
                <q-badge :color="status.cor" :label="status.label" />
                <template v-if="d.filial"> · {{ d.filial }}</template>
                <template v-if="d.setor"> · {{ d.setor }}</template>
                <template v-if="sDispositivo.proprio"> · este dispositivo</template>
              </div>
            </div>
          </div>
          <div
            class="col-12 col-sm-auto row items-center justify-end no-wrap"
            :class="{ 'q-mt-sm': $q.screen.lt.sm }"
          >
            <MgInfoCriacao v-if="estaAutenticado" :registro="d" />
            <q-btn
              v-if="pode.editar"
              flat
              dense
              round
              size="sm"
              color="grey-7"
              icon="edit"
              @click="dialogEditar = true"
            >
              <q-tooltip>Editar</q-tooltip>
            </q-btn>
            <q-btn
              v-if="pode.ativar"
              flat
              dense
              round
              size="sm"
              color="grey-7"
              :icon="d.inativo ? 'play_arrow' : 'pause'"
              :disable="sDispositivo.salvando"
              @click="d.inativo ? ativar() : inativar()"
            >
              <q-tooltip>{{ d.inativo ? 'Ativar' : 'Inativar' }}</q-tooltip>
            </q-btn>
          </div>
        </div>

        <q-banner
          v-if="sDispositivo.proprio && (d.inativo || sSinc.pdv.inativo)"
          rounded
          class="bg-orange-1 text-orange-10 q-mb-md"
        >
          <template #avatar>
            <q-icon name="hourglass_empty" color="orange-8" />
          </template>
          <template v-if="d.inativo">
            Este dispositivo está inativo: nenhuma função dele abre. Peça a um administrador para
            ativá-lo aqui nesta página.
          </template>
          <template v-else>
            Este perfil está inativo: nenhuma função do dispositivo abre nele. Peça a um
            administrador para ativá-lo na lista de Perfis desta página, pelo código
            {{ formataCodigo(sSinc.pdv.coddispositivoperfil) }}.
          </template>
        </q-banner>

        <!-- os mesmos grupos e a mesma ordem do formulário (DialogDispositivo) -->
        <div class="row q-col-gutter-md q-mb-md">
          <!-- Dispositivo -->
          <div class="col-12 col-md-6">
            <q-card flat bordered class="full-height">
              <q-item-label header>Dispositivo</q-item-label>
              <q-list>
                <q-item v-if="d.apelido">
                  <q-item-section avatar>
                    <q-icon name="badge" color="grey-6" />
                  </q-item-section>
                  <q-item-section>
                    <q-item-label class="ellipsis">{{ d.apelido }}</q-item-label>
                    <q-item-label caption>Apelido</q-item-label>
                  </q-item-section>
                </q-item>
                <q-item v-if="d.observacoes">
                  <q-item-section avatar>
                    <q-icon name="notes" color="grey-6" />
                  </q-item-section>
                  <q-item-section>
                    <q-item-label>{{ d.observacoes }}</q-item-label>
                    <q-item-label caption>Observações</q-item-label>
                  </q-item-section>
                </q-item>
                <q-item>
                  <q-item-section avatar>
                    <q-icon name="tune" color="grey-6" />
                  </q-item-section>
                  <q-item-section>
                    <q-item-label>{{ nomesFuncoes(d) || 'Nenhuma' }}</q-item-label>
                    <q-item-label caption>Funções</q-item-label>
                  </q-item-section>
                </q-item>
                <q-item v-if="d.setor">
                  <q-item-section avatar>
                    <q-icon name="groups" color="grey-6" />
                  </q-item-section>
                  <q-item-section>
                    <q-item-label class="ellipsis">{{ d.setor }}</q-item-label>
                    <q-item-label caption>Setor</q-item-label>
                  </q-item-section>
                </q-item>
                <q-item v-if="d.impressora && usaImpressora">
                  <q-item-section avatar>
                    <q-icon name="print" color="grey-6" />
                  </q-item-section>
                  <q-item-section>
                    <q-item-label class="ellipsis">{{ d.impressora }}</q-item-label>
                    <q-item-label caption>Impressora</q-item-label>
                  </q-item-section>
                </q-item>
              </q-list>
            </q-card>
          </div>

          <!-- Negócios: padrões dos negócios deste dispositivo -->
          <div v-if="fazNegocio" class="col-12 col-md-6">
            <q-card flat bordered class="full-height">
              <q-item-label header>Negócios</q-item-label>
              <q-list>
                <q-item v-if="d.estoquelocal">
                  <q-item-section avatar>
                    <q-icon name="inventory_2" color="grey-6" />
                  </q-item-section>
                  <q-item-section>
                    <q-item-label class="ellipsis">{{ d.estoquelocal }}</q-item-label>
                    <q-item-label caption>Local de Estoque</q-item-label>
                  </q-item-section>
                </q-item>
                <q-item v-if="d.naturezaoperacao">
                  <q-item-section avatar>
                    <q-icon name="swap_horiz" color="grey-6" />
                  </q-item-section>
                  <q-item-section>
                    <q-item-label class="ellipsis">{{ d.naturezaoperacao }}</q-item-label>
                    <q-item-label caption>Natureza da Operação</q-item-label>
                  </q-item-section>
                </q-item>
              </q-list>
            </q-card>
          </div>

          <!-- Pagamento: pré-selecionados no recebimento -->
          <div v-if="vende" class="col-12 col-md-6">
            <q-card flat bordered class="full-height">
              <q-item-label header>Pagamento</q-item-label>
              <q-card-section
                v-if="!d.portador && !d.maquineta && !d.portadorpix"
                class="text-grey-7"
              >
                Nenhum padrão de pagamento
              </q-card-section>
              <q-list v-else>
                <q-item v-if="d.portador">
                  <q-item-section avatar>
                    <q-icon name="mdi-cash" color="grey-6" />
                  </q-item-section>
                  <q-item-section>
                    <q-item-label class="ellipsis">{{ d.portador }}</q-item-label>
                    <q-item-label caption>Portador da gaveta de dinheiro</q-item-label>
                    <!-- gaveta de outra filial (TASK-292) -->
                    <q-item-label
                      caption
                      class="text-orange-9"
                      v-if="d.portadorcodfilial && d.portadorcodfilial != d.codfilial"
                    >
                      Gaveta da filial {{ d.portadorfilial }}
                    </q-item-label>
                  </q-item-section>
                </q-item>
                <q-item v-if="d.maquineta">
                  <q-item-section avatar>
                    <q-icon name="point_of_sale" color="grey-6" />
                  </q-item-section>
                  <q-item-section>
                    <q-item-label class="ellipsis">{{ d.maquineta }}</q-item-label>
                    <q-item-label caption>Maquineta padrão</q-item-label>
                  </q-item-section>
                </q-item>
                <q-item v-if="d.portadorpix">
                  <q-item-section avatar>
                    <q-icon name="pix" color="grey-6" />
                  </q-item-section>
                  <q-item-section>
                    <q-item-label class="ellipsis">{{ d.portadorpix }}</q-item-label>
                    <q-item-label caption>PIX padrão</q-item-label>
                  </q-item-section>
                </q-item>
              </q-list>
            </q-card>
          </div>

          <!-- Monitoramento: livro de ocorrências -->
          <div v-if="vende" class="col-12 col-md-6">
            <q-card flat bordered class="full-height">
              <q-item-label header>Monitoramento</q-item-label>
              <q-list>
                <q-item>
                  <q-item-section avatar>
                    <q-icon name="event" color="grey-6" />
                  </q-item-section>
                  <q-item-section>
                    <q-item-label class="ellipsis">
                      <template v-if="d.monitoramento">{{ formataData(d.monitoramento) }}</template>
                      <template v-else>Não monitora</template>
                    </q-item-label>
                    <q-item-label caption>Monitorar a partir de</q-item-label>
                  </q-item-section>
                </q-item>
                <q-item v-if="d.minutosesquecido">
                  <q-item-section avatar>
                    <q-icon name="timer" color="grey-6" />
                  </q-item-section>
                  <q-item-section>
                    <q-item-label class="ellipsis">{{ d.minutosesquecido }}</q-item-label>
                    <q-item-label caption>Minutos até o negócio esquecido</q-item-label>
                  </q-item-section>
                </q-item>
              </q-list>
            </q-card>
          </div>
        </div>

        <!-- PERFIS do Chrome deste dispositivo (TASK-401): cada um entra e sincroniza por si. A
        lista mostra os ativos; o olho mostra também os inativos -->
        <q-card flat bordered class="q-mb-md">
          <q-item-label header class="row items-center no-wrap">
            Perfis
            <q-space />
            <q-btn
              flat
              dense
              round
              size="sm"
              color="grey-7"
              :icon="inativos ? 'visibility' : 'visibility_off'"
              @click="inativos = !inativos"
            >
              <q-tooltip>{{ inativos ? 'Ocultar inativos' : 'Mostrar inativos' }}</q-tooltip>
            </q-btn>
          </q-item-label>
          <MgEmptyState v-if="!perfis.length" plain icon="account_circle">
            {{ d.perfis?.length ? 'Nenhum perfil ativo.' : 'Nenhum perfil neste dispositivo.' }}
          </MgEmptyState>
          <q-list v-else separator>
            <q-item v-for="p in perfis" :key="p.coddispositivoperfil">
              <q-item-section avatar>
                <q-avatar
                  :icon="statusDispositivo(p).icone"
                  :color="statusDispositivo(p).cor"
                  text-color="white"
                />
              </q-item-section>
              <q-item-section>
                <q-item-label class="ellipsis" :class="{ 'text-strike text-grey-6': p.inativo }">
                  {{ nomePerfil(p) }}
                </q-item-label>
                <q-item-label caption>
                  {{ formataCodigo(p.coddispositivoperfil) }} · {{ descricaoPerfil(p) }}
                  <template v-if="estePerfil(p)"> · este perfil</template>
                </q-item-label>
                <q-item-label v-if="p.sincronizacaocompleta" caption>
                  Sincronizado {{ tempoRelativo(p.sincronizacaocompleta) }}
                  <q-tooltip>{{ formataTimestamp(p.sincronizacaocompleta) }}</q-tooltip>
                </q-item-label>
              </q-item-section>
              <q-item-section side>
                <div class="row items-center no-wrap">
                  <MgInfoCriacao v-if="estaAutenticado" :registro="p" />
                  <q-btn
                    v-if="pode.cadastro"
                    flat
                    dense
                    round
                    size="sm"
                    color="grey-7"
                    icon="edit"
                    @click="editarPerfil(p)"
                  >
                    <q-tooltip>Editar</q-tooltip>
                  </q-btn>
                  <q-btn
                    v-if="pode.ativar"
                    flat
                    dense
                    round
                    size="sm"
                    color="grey-7"
                    icon="drive_file_move"
                    @click="moverPerfil(p)"
                  >
                    <q-tooltip>Mover para outro dispositivo</q-tooltip>
                  </q-btn>
                  <q-btn
                    v-if="pode.ativar"
                    flat
                    dense
                    round
                    size="sm"
                    color="grey-7"
                    :icon="p.inativo ? 'play_arrow' : 'pause'"
                    :disable="sDispositivo.salvando"
                    @click="p.inativo ? ativarPerfil(p) : inativarPerfil(p)"
                  >
                    <q-tooltip>{{ p.inativo ? 'Ativar' : 'Inativar' }}</q-tooltip>
                  </q-btn>
                </div>
              </q-item-section>
            </q-item>
          </q-list>
        </q-card>

        <!-- últimos registros, dois por linha: localizações e ocorrências; pagamentos e negócios -->
        <div class="row q-col-gutter-md">
          <div class="col-12 col-md-6">
            <!-- LOCALIZAÇÕES: o que o Chrome informou em cada sincronização, uma linha nova
            quando muda o IP ou a posição. Desktop sem GPS é localizado pelo IP público (cidade,
            não a loja): a precisão diz o quanto confiar -->
            <q-card flat bordered class="full-height">
              <q-item-label header>Localizações</q-item-label>
              <MgEmptyState v-if="!registros.localizacoes.length" plain icon="place">
                Nenhuma sincronização registrada.
              </MgEmptyState>
              <q-list v-else separator>
                <q-item
                  v-for="l in registros.localizacoes"
                  :key="l.coddispositivoperfillocalizacao"
                  :clickable="!!mapa(l)"
                  :href="mapa(l)"
                  target="_blank"
                >
                  <q-item-section>
                    <q-item-label class="ellipsis">{{ periodo(l) }}</q-item-label>
                    <q-item-label caption class="ellipsis">
                      {{ l.ip || 'Sem IP' }} ·
                      {{ l.latitude ? `${l.latitude}, ${l.longitude}` : 'Sem localização' }}
                    </q-item-label>
                    <q-item-label caption>
                      Perfil {{ nomePerfil({ ...l, apelido: l.perfil }) }} · {{ l.sincronizacoes }}
                      {{ l.sincronizacoes == 1 ? 'sincronização' : 'sincronizações' }}
                    </q-item-label>
                  </q-item-section>
                  <q-item-section v-if="l.precisao" side>
                    <q-item-label>± {{ formataNumero(l.precisao, 0) }} m</q-item-label>
                    <q-item-label caption>Precisão</q-item-label>
                  </q-item-section>
                </q-item>
              </q-list>
            </q-card>
          </div>
          <div class="col-12 col-md-6">
            <!-- ÚLTIMAS OCORRÊNCIAS -->
            <q-card flat bordered class="full-height">
              <q-item-label header>Últimas ocorrências</q-item-label>
              <MgEmptyState v-if="!registros.ocorrencias.length" plain icon="report">
                Nenhuma ocorrência neste dispositivo.
              </MgEmptyState>
              <q-list v-else separator>
                <MgOcorrenciaItem
                  v-for="o in registros.ocorrencias"
                  :key="o.codocorrencia"
                  :ocorrencia="o"
                />
              </q-list>
            </q-card>
          </div>
          <div v-if="vende || registros.pagamentos.length" class="col-12 col-md-6">
            <!-- ÚLTIMOS PAGAMENTOS -->
            <q-card flat bordered class="full-height">
              <q-item-label header>Últimos pagamentos</q-item-label>
              <MgEmptyState v-if="!registros.pagamentos.length" plain icon="payments">
                Nenhum pagamento neste dispositivo.
              </MgEmptyState>
              <q-list v-else separator>
                <q-item
                  v-for="p in registros.pagamentos"
                  :key="p.codpagamento"
                  clickable
                  :href="linkPagamento(p)"
                  target="_blank"
                >
                  <q-item-section>
                    <q-item-label class="ellipsis">
                      {{ tituloPagamento(p) }}
                      <template v-if="p.fantasia"> · {{ p.fantasia }}</template>
                    </q-item-label>
                    <q-item-label caption class="ellipsis">
                      {{ formataTimestamp(p.transacao) }}
                      <template v-if="p.codnegocio">
                        · Negócio {{ formataCodigo(p.codnegocio) }}</template
                      >
                    </q-item-label>
                  </q-item-section>
                  <q-item-section side>
                    <q-item-label :class="{ 'text-strike': p.estado === 'C' }">
                      {{ formataNumero(p.total) }}
                    </q-item-label>
                    <q-item-label caption>{{ p.estadodescricao }}</q-item-label>
                  </q-item-section>
                </q-item>
              </q-list>
            </q-card>
          </div>
          <div v-if="fazNegocio || registros.negocios.length" class="col-12 col-md-6">
            <!-- ÚLTIMOS NEGÓCIOS -->
            <q-card flat bordered class="full-height">
              <q-item-label header>Últimos negócios</q-item-label>
              <MgEmptyState v-if="!registros.negocios.length" plain icon="receipt_long">
                Nenhum negócio neste dispositivo.
              </MgEmptyState>
              <q-list v-else separator>
                <q-item
                  v-for="n in registros.negocios"
                  :key="n.codnegocio"
                  clickable
                  :to="`/negocio/${n.codnegocio}`"
                >
                  <q-item-section>
                    <q-item-label class="ellipsis">
                      {{ n.naturezaoperacao }} · {{ n.fantasia || 'Sem pessoa' }}
                    </q-item-label>
                    <q-item-label caption class="ellipsis">
                      {{ formataCodigo(n.codnegocio) }} · {{ formataTimestamp(n.lancamento) }} ·
                      {{ n.usuario }}
                    </q-item-label>
                  </q-item-section>
                  <q-item-section side>
                    <q-item-label :class="{ 'text-strike': n.codnegociostatus == 3 }">
                      {{ formataNumero(n.valortotal) }}
                    </q-item-label>
                    <q-item-label caption>{{ n.negociostatus }}</q-item-label>
                  </q-item-section>
                </q-item>
              </q-list>
            </q-card>
          </div>
        </div>
      </template>
    </div>

    <DialogDispositivo v-if="d" v-model="dialogEditar" :pdv="d" />
    <DialogPerfil v-if="perfil" v-model="dialogPerfil" :perfil="perfil" />
    <DialogMoverPerfil v-if="perfil" v-model="dialogMover" :perfil="perfil" />
  </q-page>
</template>
