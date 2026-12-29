<script setup>
import { computed, onMounted, ref, watch } from 'vue'
import { useRoute } from 'vue-router'
import { useQuasar } from 'quasar'
import { storeToRefs } from 'pinia'
import MGLayout from 'layouts/MGLayout.vue'
import MgInfoCriacao from '@components/MgInfoCriacao.vue'
import MgEmptyState from '@components/MgEmptyState.vue'
import MgAvatarPessoa from '@components/midia/MgAvatarPessoa.vue'
import { formataCnpjCpf, formataData, formataNumero } from '@components/formatters'
import { folhaPagamentoStore } from 'src/stores/folhaPagamento'

// Detalhe do lote da folha (TASK-291). O título é do Financeiro: a baixa é no
// app de contas, e no contas ele fica travado (só o lote altera ou inativa).

const $q = useQuasar()
const route = useRoute()
const sFolha = folhaPagamentoStore()
const { lote, pdfs, enviandoPdf } = storeToRefs(sFolha)

const codfolhapagamento = computed(() => Number(route.params.codfolhapagamento))

const urlTitulo = computed(() =>
  lote.value?.codtitulo ? `${process.env.CONTAS_URL}/titulo/${lote.value.codtitulo}` : null,
)

const corSituacao = computed(() => {
  if (!lote.value) return 'grey'
  if (lote.value.inativo) return 'grey'
  if (lote.value.titulo_situacao === 'Baixado') return 'green'
  if (lote.value.titulo_situacao === 'Aberto') return 'orange'
  return 'blue-grey'
})

const inativar = () => {
  $q.dialog({
    title: 'Inativar lote',
    message: 'O título do lote será estornado no contas. Continuar?',
    cancel: true,
  }).onOk(() => sFolha.inativarLote(codfolhapagamento.value))
}

// --- PDFs guardados no lote ---

const lixeira = ref(false)
const inputPdfs = ref(null)

const listaPdfs = computed(() => (lixeira.value ? pdfs.value.inativos : pdfs.value.ativos))

const tamanho = (bytes) =>
  bytes >= 1048576
    ? formataNumero(bytes / 1048576, 1) + ' MB'
    : formataNumero(Math.max(1, Math.round(bytes / 1024)), 0) + ' KB'

const escolherPdfs = () => inputPdfs.value?.click()

const enviarPdfs = async (evento) => {
  const arquivos = [...(evento.target.files || [])]
  evento.target.value = ''
  if (!arquivos.length) return
  lixeira.value = false
  await sFolha.adicionarPdfs(codfolhapagamento.value, arquivos)
}

const excluirDeVez = (pdf) => {
  $q.dialog({
    title: 'Excluir de vez',
    message: 'O PDF "' + pdf.label + '" sai da lixeira e não tem mais volta. Continuar?',
    cancel: true,
  }).onOk(() => sFolha.excluirPdf(codfolhapagamento.value, pdf.nome))
}

const carregar = () => {
  lixeira.value = false
  sFolha.carregarLote(codfolhapagamento.value)
  sFolha.carregarPdfs(codfolhapagamento.value)
}

watch(codfolhapagamento, carregar)
onMounted(carregar)
</script>

<template>
  <MGLayout back-button>
    <template #tituloPagina>
      <span class="q-pl-sm">Lote da folha</span>
    </template>

    <template #botaoVoltar>
      <q-btn
        flat
        dense
        round
        :to="{ name: 'rhFolhaPagamentoLista' }"
        icon="arrow_back"
        aria-label="Voltar"
      />
    </template>

    <template #content>
      <q-page>
        <div
          v-if="lote && lote.codfolhapagamento === codfolhapagamento"
          class="q-pa-md"
          style="max-width: 1086px; margin: auto"
        >
          <!-- CABEÇALHO -->
          <q-card flat bordered class="q-mb-md" :class="lote.inativo ? 'bg-grey-3' : ''">
            <q-item class="q-py-md">
              <q-item-section avatar class="gt-xs">
                <q-avatar color="amber" text-color="white" size="80px" icon="request_quote" />
              </q-item-section>
              <q-item-section>
                <div class="text-h4 text-grey-9">{{ lote.tipo_descricao }}</div>
                <div class="text-subtitle1 text-grey-7">{{ lote.filial }}</div>
                <div class="text-caption text-grey-7">
                  Pagar em {{ formataData(lote.pagamento) }}
                  <template v-if="lote.observacao"> · {{ lote.observacao }}</template>
                </div>
              </q-item-section>
              <q-item-section side top>
                <div class="row items-center no-wrap">
                  <q-btn
                    v-if="!lote.inativo"
                    flat
                    round
                    size="sm"
                    color="grey-7"
                    icon="download"
                    @click="sFolha.baixarArquivoBb(lote.codfolhapagamento)"
                  >
                    <q-tooltip
                      >Arquivo BB — importar em Folhas de Pagamento (CPF e valor)</q-tooltip
                    >
                  </q-btn>
                  <q-btn
                    v-if="lote.editavel"
                    flat
                    round
                    size="sm"
                    color="grey-7"
                    icon="edit"
                    :to="{
                      name: 'rhFolhaPagamentoEditar',
                      params: { codfolhapagamento: lote.codfolhapagamento },
                    }"
                  >
                    <q-tooltip>Alterar (o título acompanha)</q-tooltip>
                  </q-btn>
                  <q-btn
                    v-if="lote.editavel"
                    flat
                    round
                    size="sm"
                    color="grey-7"
                    icon="pause"
                    @click="inativar()"
                  >
                    <q-tooltip>Inativar e estornar o título</q-tooltip>
                  </q-btn>
                  <MgInfoCriacao :registro="lote" />
                </div>
              </q-item-section>
            </q-item>

            <q-separator />

            <q-card-section class="row q-col-gutter-md">
              <div class="col-6 col-sm-3">
                <div class="text-caption text-grey-7">Total</div>
                <div class="text-h6 text-grey-9">R$ {{ formataNumero(lote.valor) }}</div>
              </div>
              <div class="col-6 col-sm-3">
                <div class="text-caption text-grey-7">Colaboradores</div>
                <div class="text-h6 text-grey-9">{{ lote.quantidade }}</div>
              </div>
              <div class="col-12 col-sm-6">
                <div class="text-caption text-grey-7">Título no contas</div>
                <div class="row items-center q-gutter-sm">
                  <a :href="urlTitulo" target="_blank" class="text-primary text-h6">
                    {{ lote.titulo }}
                    <q-tooltip>Abrir o título no app de Contas</q-tooltip>
                  </a>
                  <q-badge
                    :color="corSituacao"
                    :label="lote.inativo ? 'Lote inativo' : lote.titulo_situacao"
                  />
                </div>
              </div>
            </q-card-section>
          </q-card>

          <!-- Colaboradores à esquerda, PDFs à direita; no celular um embaixo do outro -->
          <div class="row q-col-gutter-md">
            <div class="col-12 col-md-7">
              <!-- COLABORADORES -->
              <q-card flat bordered>
                <q-card-section class="text-grey-9 text-overline">COLABORADORES</q-card-section>
                <q-list v-if="lote.colaboradores.length" separator>
                  <q-separator />
                  <q-item
                    v-for="c in lote.colaboradores"
                    :key="c.codfolhapagamentocolaborador"
                    clickable
                    :to="{ name: 'pessoaView', params: { id: c.codpessoa } }"
                  >
                    <q-item-section avatar>
                      <MgAvatarPessoa :codpessoa="c.codpessoa" />
                    </q-item-section>
                    <q-item-section>
                      <q-item-label class="text-primary">{{ c.nome }}</q-item-label>
                      <q-item-label caption>
                        <span v-if="c.numerocontabilidade" class="text-no-wrap q-mr-sm">
                          Código {{ c.numerocontabilidade }}
                        </span>
                        <span class="text-no-wrap">CPF {{ formataCnpjCpf(c.cpf, c.fisica) }}</span>
                      </q-item-label>
                    </q-item-section>
                    <q-item-section side>
                      <q-item-label class="text-grey-9"
                        >R$ {{ formataNumero(c.valor) }}</q-item-label
                      >
                    </q-item-section>
                    <q-item-section side>
                      <q-icon name="chevron_right" color="grey-7" />
                    </q-item-section>
                  </q-item>
                </q-list>
                <MgEmptyState v-else icon="groups">Nenhum colaborador no lote.</MgEmptyState>
              </q-card>
            </div>
            <div class="col-12 col-md-5">
              <!-- PDFs DO ESCRITÓRIO -->
              <q-card flat bordered>
                <q-card-section class="row items-center no-wrap">
                  <div class="col text-grey-9 text-overline">
                    {{ lixeira ? 'LIXEIRA DOS PDFS' : 'PDFS DO ESCRITÓRIO' }}
                  </div>
                  <div class="col-auto">
                    <input
                      ref="inputPdfs"
                      type="file"
                      accept="application/pdf,.pdf"
                      multiple
                      class="hidden"
                      @change="enviarPdfs"
                    />
                    <q-btn
                      flat
                      round
                      size="sm"
                      :color="lixeira ? 'primary' : 'grey-7'"
                      :icon="lixeira ? 'visibility' : 'delete_outline'"
                      @click="lixeira = !lixeira"
                    >
                      <q-tooltip>
                        {{ lixeira ? 'Mostrar os PDFs guardados' : 'Mostrar a lixeira' }}
                        ({{ lixeira ? pdfs.ativos.length : pdfs.inativos.length }})
                      </q-tooltip>
                    </q-btn>
                    <q-btn
                      flat
                      round
                      size="sm"
                      icon="add"
                      color="primary"
                      :loading="enviandoPdf"
                      @click="escolherPdfs()"
                    >
                      <q-tooltip>Acrescentar PDFs (um ou vários)</q-tooltip>
                    </q-btn>
                  </div>
                </q-card-section>

                <q-list v-if="listaPdfs.length" separator>
                  <q-separator />
                  <q-item v-for="p in listaPdfs" :key="p.nome">
                    <q-item-section avatar>
                      <q-icon name="picture_as_pdf" :color="lixeira ? 'grey-5' : 'red-5'" />
                    </q-item-section>
                    <q-item-section
                      class="cursor-pointer"
                      @click="
                        sFolha.abrirPdf(codfolhapagamento, lixeira ? 'inativos' : 'ativos', p.nome)
                      "
                    >
                      <q-item-label class="text-primary ellipsis">
                        {{ p.label }}
                        <q-tooltip>{{ p.label }}</q-tooltip>
                      </q-item-label>
                      <q-item-label caption>
                        {{ tamanho(p.tamanho) }} · {{ formataData(p.alteracao) }}
                        {{ String(p.alteracao || '').slice(11, 16) }}
                        <template v-if="p.usuario"> · {{ p.usuario }}</template>
                      </q-item-label>
                    </q-item-section>
                    <q-item-section side>
                      <div class="row no-wrap">
                        <q-btn
                          flat
                          round
                          size="sm"
                          color="grey-7"
                          icon="open_in_new"
                          @click="
                            sFolha.abrirPdf(
                              codfolhapagamento,
                              lixeira ? 'inativos' : 'ativos',
                              p.nome,
                            )
                          "
                        >
                          <q-tooltip>Abrir</q-tooltip>
                        </q-btn>
                        <template v-if="!lixeira">
                          <q-btn
                            flat
                            round
                            size="sm"
                            color="grey-7"
                            icon="delete"
                            @click="sFolha.inativarPdf(codfolhapagamento, p.nome)"
                          >
                            <q-tooltip>Mandar para a lixeira</q-tooltip>
                          </q-btn>
                        </template>
                        <template v-else>
                          <q-btn
                            flat
                            round
                            size="sm"
                            color="grey-7"
                            icon="restore_from_trash"
                            @click="sFolha.restaurarPdf(codfolhapagamento, p.nome)"
                          >
                            <q-tooltip>Restaurar</q-tooltip>
                          </q-btn>
                          <q-btn
                            flat
                            round
                            size="sm"
                            color="grey-7"
                            icon="delete_forever"
                            @click="excluirDeVez(p)"
                          >
                            <q-tooltip>Excluir de vez</q-tooltip>
                          </q-btn>
                        </template>
                      </div>
                    </q-item-section>
                  </q-item>
                </q-list>
                <MgEmptyState v-else plain icon="picture_as_pdf">
                  {{ lixeira ? 'Lixeira vazia.' : 'Nenhum PDF guardado neste lote.' }}
                </MgEmptyState>
              </q-card>
            </div>
          </div>
        </div>
      </q-page>
    </template>
  </MGLayout>
</template>
