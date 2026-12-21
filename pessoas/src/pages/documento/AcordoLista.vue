<script setup>
import { ref, computed, onMounted } from 'vue'
import { useQuasar } from 'quasar'
import { storeToRefs } from 'pinia'
import MGLayout from 'layouts/MGLayout.vue'
import MgSelect from '@components/MgSelect.vue'
import MgSelectFilial from '@components/MgSelectFilial.vue'
import MgEmptyState from '@components/MgEmptyState.vue'
import { formataData } from '@components/formatters'
import { documentoStore, copiarMensagemAssinatura } from 'src/stores/documento'
import DialogQrAssinatura from 'components/documento/DialogQrAssinatura.vue'

// Acordo 5x2 e banco de horas (TASK-337, fase 3): os CLT que batem ponto e a situação do acordo
// de cada um. Marca quem não tem e emite para todos de uma vez; quem falta assinar tem a
// mensagem do WhatsApp e o QR code.

const SITUACOES = [
  { value: 'falta', label: 'Não emitido' },
  { value: 'pendente', label: 'Falta assinar' },
  { value: 'assinado', label: 'Assinado' },
]
const ICONE = { falta: 'handshake', pendente: 'schedule', assinado: 'task_alt' }
const COR = { falta: 'grey-6', pendente: 'orange', assinado: 'green' }
const COR_LEGENDA = { falta: 'grey-8', pendente: 'orange-9', assinado: 'green-9' }

const $q = useQuasar()
const sDocumento = documentoStore()
const { acordos, filtroAcordo, carregando, salvando } = storeToRefs(sDocumento)

const marcados = ref([])
const qr = ref(null)
const resultado = ref(null)

const semAcordo = computed(() => acordos.value.filter((a) => a.situacao === 'falta'))

// o "marcar todos" do cabeçalho: marcado, desmarcado ou alguns (null)
const todos = computed(() => {
  if (!marcados.value.length) return false
  return marcados.value.length === semAcordo.value.length ? true : null
})
const marcarTodos = () => {
  marcados.value = todos.value === true ? [] : semAcordo.value.map((a) => a.codcolaborador)
}

const legenda = (a) => {
  if (a.situacao === 'falta') return 'Não emitido'
  if (a.situacao === 'assinado') return 'Assinado em ' + formataData(a.concluido)
  return (
    (a.link ? 'Falta assinar' : 'Falta a empresa assinar') +
    ', emitido em ' +
    formataData(a.emitido)
  )
}

// cargo, admissão e filial; o cargo falta quando o cadastro não tem
const quem = (a) =>
  [a.cargo, 'admissão ' + formataData(a.contratacao), a.filial].filter(Boolean).join(' · ')

const nomes = (lista) => {
  const n = lista.map((a) => a.pessoa)
  return n.length > 1 ? n.slice(0, -1).join(', ') + ' e ' + n[n.length - 1] : n[0]
}

const totalEmitidos = (n) => {
  if (!n) return 'Nenhum acordo emitido'
  return n === 1 ? '1 acordo emitido' : n + ' acordos emitidos'
}

const emitir = () => {
  const lista = semAcordo.value.filter((a) => marcados.value.includes(a.codcolaborador))
  let message =
    lista.length === 1
      ? 'Emitir para ' +
        lista[0].pessoa +
        '? A pessoa assina no celular, pelo link ou pelo QR code, e a filial assina por último.'
      : 'Emitir para os ' +
        lista.length +
        ' marcados? Cada um assina no celular, pelo link ou pelo QR code, e a filial dele ' +
        'assina por último.'
  const semTermo = lista.filter((a) => !a.termo)
  if (semTermo.length) {
    message +=
      ' ' +
      nomes(semTermo) +
      (semTermo.length === 1 ? ' não assinou' : ' não assinaram') +
      ' o termo de adesão: o acordo sai, mas a assinatura vale menos.'
  }
  $q.dialog({ title: 'Emitir o acordo 5x2', message, cancel: true }).onOk(async () => {
    const ret = await sDocumento.emitirAcordos(lista.map((a) => a.codcolaborador))
    if (!ret) return
    marcados.value = []
    const emitidos = ret.filter((r) => !r.erro).length
    const erros = ret.filter((r) => r.erro)
    if (erros.length) {
      resultado.value = { emitidos, erros }
    } else {
      $q.notify({
        type: 'positive',
        color: 'green-5',
        message: totalEmitidos(emitidos),
      })
    }
    carregar()
  })
}

const carregar = async () => {
  await sDocumento.carregarAcordos()
  // quem já recebeu o acordo, ou saiu do filtro, desmarca
  const falta = semAcordo.value.map((a) => a.codcolaborador)
  marcados.value = marcados.value.filter((c) => falta.includes(c))
}

onMounted(carregar)
</script>

<template>
  <MGLayout drawer>
    <template #tituloPagina>
      <span class="q-pl-sm">Acordo 5x2</span>
    </template>

    <template #content>
      <q-page>
        <div class="q-pa-md" style="max-width: 1086px; margin: auto">
          <q-card flat bordered>
            <q-item-label header class="row items-center no-wrap">
              <q-checkbox
                :model-value="todos"
                :disable="!semAcordo.length"
                toggle-indeterminate
                class="q-mr-sm"
                @update:model-value="marcarTodos()"
              />
              CLT que batem ponto · {{ marcados.length }}
              {{ marcados.length === 1 ? 'marcado' : 'marcados' }} de {{ semAcordo.length }} sem
              acordo
              <q-space />
              <q-spinner v-if="carregando" color="grey-5" />
            </q-item-label>

            <q-list v-if="acordos.length" separator>
              <template v-for="a in acordos" :key="a.codcolaborador">
                <!-- sem acordo: o item marca e desmarca -->
                <q-item v-if="a.situacao === 'falta'" tag="label" clickable>
                  <q-item-section side>
                    <q-checkbox v-model="marcados" :val="a.codcolaborador" />
                  </q-item-section>
                  <q-item-section avatar>
                    <q-icon :name="ICONE.falta" :color="COR.falta" />
                  </q-item-section>
                  <q-item-section>
                    <q-item-label>{{ a.pessoa }}</q-item-label>
                    <q-item-label caption>
                      {{ quem(a) }}
                    </q-item-label>
                    <q-item-label caption :class="'text-' + COR_LEGENDA.falta">
                      {{ legenda(a) }}
                    </q-item-label>
                    <q-item-label v-if="!a.termo" caption class="text-red-8">
                      Não assinou o termo de adesão
                    </q-item-label>
                    <q-item-label v-if="a.aviso === 'marcado'" caption class="text-red-8">
                      Marcado "Tem acordo de banco de horas" sem o acordo assinado
                    </q-item-label>
                  </q-item-section>
                </q-item>

                <!-- emitido: abre o documento -->
                <q-item
                  v-else
                  clickable
                  :to="{ name: 'documento', params: { coddocumento: a.coddocumento } }"
                >
                  <q-item-section side>
                    <q-checkbox :model-value="false" disable class="invisible" />
                  </q-item-section>
                  <q-item-section avatar>
                    <q-icon :name="ICONE[a.situacao]" :color="COR[a.situacao]" />
                  </q-item-section>
                  <q-item-section>
                    <q-item-label>{{ a.pessoa }}</q-item-label>
                    <q-item-label caption>
                      {{ quem(a) }}
                    </q-item-label>
                    <q-item-label caption :class="'text-' + COR_LEGENDA[a.situacao]">
                      {{ legenda(a) }}
                    </q-item-label>
                    <q-item-label v-if="!a.termo" caption class="text-red-8">
                      Não assinou o termo de adesão
                    </q-item-label>
                    <q-item-label v-if="a.aviso === 'marcado'" caption class="text-red-8">
                      Marcado "Tem acordo de banco de horas" sem o acordo assinado
                    </q-item-label>
                    <q-item-label v-if="a.aviso === 'desligado'" caption class="text-red-8">
                      Acordo assinado, mas "Tem acordo de banco de horas" desligado
                    </q-item-label>
                  </q-item-section>
                  <q-item-section side>
                    <div class="row items-center no-wrap">
                      <template v-if="a.link">
                        <q-btn
                          flat
                          dense
                          round
                          size="sm"
                          color="grey-7"
                          icon="content_copy"
                          @click.stop.prevent="copiarMensagemAssinatura(a.pessoa, a.titulo, a.link)"
                        >
                          <q-tooltip>Copiar a mensagem para o WhatsApp</q-tooltip>
                        </q-btn>
                        <q-btn
                          flat
                          dense
                          round
                          size="sm"
                          color="grey-7"
                          icon="qr_code_2"
                          @click.stop.prevent="qr = a.coddocumento"
                        >
                          <q-tooltip>Mostrar o QR code</q-tooltip>
                        </q-btn>
                      </template>
                      <q-icon name="chevron_right" color="grey-6" class="q-ml-sm" />
                    </div>
                  </q-item-section>
                </q-item>
              </template>
            </q-list>
            <MgEmptyState v-else-if="!carregando" plain icon="handshake">
              Nenhum colaborador encontrado.
            </MgEmptyState>
          </q-card>
          <div class="q-py-xl" />
        </div>

        <q-page-sticky position="bottom-right" :offset="[18, 18]">
          <q-btn
            fab
            icon="send"
            color="primary"
            :disable="!marcados.length"
            :loading="salvando"
            @click="emitir()"
          >
            <q-tooltip anchor="center left" self="center right">
              Emitir o acordo para os marcados
            </q-tooltip>
          </q-btn>
        </q-page-sticky>
      </q-page>
    </template>

    <template #drawer>
      <q-list>
        <q-item-label header>
          Filtros
          <q-btn icon="replay" flat dense round size="sm" color="grey-7" @click="carregar()">
            <q-tooltip>Atualizar</q-tooltip>
          </q-btn>
        </q-item-label>
      </q-list>
      <div class="q-px-md row q-col-gutter-md">
        <div class="col-12">
          <MgSelect
            v-model="filtroAcordo.situacao"
            :options="SITUACOES"
            label="Acordo"
            emit-value
            map-options
            clearable
            @update:model-value="carregar()"
          />
        </div>
        <div class="col-12">
          <MgSelectFilial
            v-model="filtroAcordo.codfilial"
            clearable
            @update:model-value="carregar()"
          />
        </div>
      </div>
    </template>
  </MGLayout>

  <dialog-qr-assinatura v-model="qr" />

  <!-- O QUE NÃO SAIU NA EMISSÃO -->
  <q-dialog :model-value="!!resultado" @hide="resultado = null">
    <q-card v-if="resultado" flat class="column no-wrap" style="width: 600px; max-width: 90vw">
      <q-item-label header class="text-h6">Emitir o acordo 5x2</q-item-label>
      <q-separator inset />
      <q-card-section class="col scroll q-pa-none">
        <q-list separator>
          <q-item>
            <q-item-section avatar>
              <q-icon name="task_alt" :color="resultado.emitidos ? 'green' : 'grey-6'" />
            </q-item-section>
            <q-item-section>
              <q-item-label>
                {{ totalEmitidos(resultado.emitidos) }}
              </q-item-label>
            </q-item-section>
          </q-item>
          <q-item v-for="e in resultado.erros" :key="e.codcolaborador">
            <q-item-section avatar>
              <q-icon name="error_outline" color="red-8" />
            </q-item-section>
            <q-item-section>
              <q-item-label>{{ e.pessoa }}</q-item-label>
              <q-item-label caption class="text-red-8">{{ e.erro }}</q-item-label>
            </q-item-section>
          </q-item>
        </q-list>
      </q-card-section>
      <q-separator inset />
      <q-card-actions align="right">
        <q-btn flat label="Fechar" color="grey-8" v-close-popup />
      </q-card-actions>
    </q-card>
  </q-dialog>
</template>
