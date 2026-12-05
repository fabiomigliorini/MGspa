<script setup>
// Dialog especialista da cobrança PIX (QR Code): transmite ao banco se for nova, mostra o QR,
// foca em Consultar (Enter) e consulta sozinho a cada 3s enquanto estiver pendente.
import { ref, watch } from 'vue'
import { Dialog, Notify, debounce } from 'quasar'
import QRCode from 'qrcode'
import { pixStore } from '@components/stores/pixStore'
import {
  formataCpf,
  formataCnpj,
  formataData,
  formataHora,
  formataNumero,
  formataTimestampCompleto,
} from '@components/formatters'
import { paraDate } from '@components/utils/datas'
import { useConsultaAutomatica } from './useConsultaAutomatica.js'
import { avisar } from './eventos.js'
import { cancelarPagamento } from './cancelarPagamento.js'

// impressora térmica (PDV) para o QR impresso; sem ela o botão some
const props = defineProps({
  // codimpressora (TASK-255)
  impressora: {
    type: [Number, String],
    default: null,
  },
})

const sPix = pixStore()

const btnConsultarRef = ref(null)
const qrDataUrl = ref(null)

// NOVA (ainda não transmitida) e ATIVA: as outras já se resolveram (paga, vencida, cancelada)
const pendente = () => ['NOVA', 'ATIVA'].includes(sPix.pixCob?.status)

// o status como o banco devolve; o cancelamento vem com um nome técnico (TASK-306)
const textoStatus = () =>
  sPix.pixCob.status == 'REMOVIDA_PELO_USUARIO_RECEBEDOR' ? 'CANCELADA' : sPix.pixCob.status

const verificarConcluida = () => {
  if (sPix.pixCob.status == 'CONCLUIDA') {
    parar()
    sPix.dialog.detalhesPixCob = false
    avisar('cobrancaConcluida', { tipo: 'pix', dados: sPix.pixCob })
  }
}

const { iniciar, parar } = useConsultaAutomatica({
  pendente,
  consultar: async () => {
    const ok = await sPix.consultarPixCob(true)
    verificarConcluida()
    return ok
  },
})

const consultar = debounce(async () => {
  await sPix.consultarPixCob()
  verificarConcluida()
  iniciar()
}, 500)

const onShow = async () => {
  if (sPix.pixCob.qrcode == null) {
    await sPix.transmitirPixCob()
  }
  btnConsultarRef.value?.$el?.focus()
  iniciar()
}

const onHide = () => {
  parar()
}

// QR gerado localmente (funciona sem internet e não manda o payload para fora)
watch(
  () => sPix.pixCob?.qrcode,
  async (qrcode) => {
    qrDataUrl.value = qrcode ? await QRCode.toDataURL(qrcode, { width: 512, margin: 1 }) : null
  },
  { immediate: true },
)

const transmitir = () => {
  sPix.transmitirPixCob()
}

const imprimir = () => {
  sPix.imprimirPixCob(props.impressora)
}

// até quando o QR vale: criação no sistema + expiração (o banco conta da transmissão, segundos
// depois, então nunca prometemos prazo maior que o real) (TASK-306)
const validoAte = () => {
  const d = paraDate(sPix.pixCob.criacao)
  if (!d || !sPix.pixCob.expiracao) return null
  d.setSeconds(d.getSeconds() + Number(sPix.pixCob.expiracao))
  return d
}

const textoMensagem = () => {
  var mensagem = 'Olá,\n\n'
  mensagem +=
    'Você está recebendo um link para pagamento via PIX de sua compra na *MG Papelaria* no valor de R$ *' +
    sPix.pixCob.valororiginal.toLocaleString('pt-br', {
      minimumFractionDigits: 2,
    }) +
    '*!\n\n'
  mensagem +=
    'Abra https://pix.mgpapelaria.com.br/' + sPix.pixCob.codpixcob + ' e siga as instruções:\n\n'
  const ate = validoAte()
  if (ate) {
    mensagem += 'O PIX vale até *' + formataData(ate) + ' às ' + formataHora(ate) + '*.\n\n'
  }
  mensagem += '*Obrigado* pela confiança!'
  return mensagem
}

const mensagem = () => {
  navigator.clipboard.writeText(textoMensagem()).then(() => {
    Notify.create({
      type: 'positive',
      message: 'Mensagem copiada para a área de transferência!',
      timeout: 1000, // 1 segundo
      actions: [{ icon: 'close', color: 'white' }],
    })
  })
}

const whatsapp = () => {
  window.open('whatsapp://send?text=' + encodeURI(textoMensagem()))
}

// cancela no banco a cobrança ainda não paga (o QR gerado de novo, com o valor errado): o QR
// para de aceitar pagamento. Se já foi paga, o banco recusa e o erro aparece (TASK-306)
const cancelarCobranca = () => {
  Dialog.create({
    title: 'Cancelar cobrança?',
    message:
      'Cancelar a cobrança PIX de R$ ' +
      formataNumero(sPix.pixCob.valororiginal) +
      '? O QR Code para de aceitar pagamento.',
    ok: { label: 'Cancelar cobrança', color: 'negative', flat: true },
    cancel: { label: 'Voltar', color: 'grey-8', flat: true },
  }).onOk(async () => {
    if (await sPix.cancelarPixCob()) {
      parar()
      sPix.dialog.detalhesPixCob = false
    }
  })
}

// o pagamento que esta cobrança gerou: cancela em qualquer tela; quem pode e o que falta (a venda
// aberta), o servidor diz (TASK-30)
const cancelarPagamentoGerado = async () => {
  const ok = await cancelarPagamento({
    codpagamento: sPix.pixCob.codpagamento,
    codnegocio: sPix.pixCob.codnegocio,
    aviso: 'O PIX volta para Sem uso na tela PIX.',
  })
  if (ok) {
    sPix.pixCob.codpagamento = null
    sPix.dialog.detalhesPixCob = false
  }
}
</script>
<template>
  <q-dialog v-model="sPix.dialog.detalhesPixCob" @show="onShow" @hide="onHide">
    <!-- título e botões fixos; só o meio rola, e a barra não come o canto do card -->
    <q-card flat class="column no-wrap">
      <q-item-label header class="text-h6">
        Cobrança PIX de R$ {{ formataNumero(sPix.pixCob.valororiginal) }}
      </q-item-label>
      <q-card-section class="q-pt-none col scroll">
        <div class="text-subtitle2 text-grey">
          {{ textoStatus() }}
          <span v-if="pendente()"> · consultando automaticamente</span>
        </div>

        <template v-if="sPix.pixCob.status == 'CONCLUIDA'">
          <template v-for="pix in sPix.pixCob.PixS" :key="pix.codpix">
            <q-list>
              <q-separator spaced />

              <!-- VALOR -->
              <q-item>
                <q-item-section avatar>
                  <q-icon color="primary" name="attach_money" />
                </q-item-section>
                <q-item-section>
                  <q-item-label> R$ {{ formataNumero(pix.valor) }} </q-item-label>
                  <q-item-label caption> Valor efetivamente Pago </q-item-label>
                </q-item-section>
              </q-item>
              <q-separator spaced />

              <!-- NOME -->
              <q-item>
                <q-item-section avatar>
                  <q-icon color="primary" name="person" />
                </q-item-section>
                <q-item-section>
                  <q-item-label>
                    {{ pix.nome }}
                  </q-item-label>
                  <q-item-label caption>
                    <template v-if="pix.cpf">
                      {{ formataCpf(pix.cpf) }}
                    </template>
                    <template v-if="pix.cnpj">
                      {{ formataCnpj(pix.cnpj) }}
                    </template>
                  </q-item-label>
                </q-item-section>
              </q-item>
              <q-separator spaced />

              <!-- ID -->
              <q-item>
                <q-item-section avatar>
                  <q-icon color="primary" name="fingerprint" />
                </q-item-section>
                <q-item-section>
                  <q-item-label class="ellipsis">
                    {{ pix.e2eid }}
                  </q-item-label>
                  <q-item-label caption class="ellipsis">
                    {{ pix.txid }}
                  </q-item-label>
                </q-item-section>
              </q-item>
              <q-separator spaced />

              <!-- PORTADOR -->
              <q-item>
                <q-item-section avatar>
                  <q-icon color="primary" name="place" />
                </q-item-section>
                <q-item-section>
                  <q-item-label>
                    {{ sPix.pixCob.portador }}
                  </q-item-label>
                  <q-item-label caption>
                    {{ formataTimestampCompleto(pix.horario) }}
                  </q-item-label>
                </q-item-section>
              </q-item>
            </q-list>
          </template>
        </template>
        <template v-else>
          <q-img v-if="qrDataUrl" class="q-my-lg" :src="qrDataUrl" ratio="1" />
          <q-list>
            <!-- ID -->
            <q-item>
              <q-item-section avatar>
                <q-icon color="primary" name="fingerprint" />
              </q-item-section>
              <q-item-section>
                <q-item-label class="ellipsis">
                  {{ sPix.pixCob.qrcode }}
                </q-item-label>
                <q-item-label caption class="ellipsis">
                  {{ sPix.pixCob.txid }}
                </q-item-label>
              </q-item-section>
            </q-item>

            <div class="gt-xs">
              <q-separator spaced />

              <!-- PORTADOR -->
              <q-item>
                <q-item-section avatar>
                  <q-icon color="primary" name="place" />
                </q-item-section>
                <q-item-section>
                  <q-item-label>
                    {{ sPix.pixCob.portador }}
                  </q-item-label>
                  <q-item-label caption>
                    {{ formataTimestampCompleto(sPix.pixCob.criacao) }}
                  </q-item-label>
                </q-item-section>
              </q-item>
            </div>
          </q-list>
        </template>
      </q-card-section>
      <q-separator inset />
      <q-card-actions align="right">
        <template v-if="pendente()">
          <q-btn flat label="Enviar" color="primary" @click="transmitir()" tabindex="-1">
            <q-tooltip>Transmitir a cobrança ao banco</q-tooltip>
          </q-btn>
          <q-btn
            flat
            label="whatsapp"
            color="primary"
            @click="whatsapp()"
            tabindex="-1"
            class="mobile-only"
          />
          <q-btn
            flat
            label="Copiar"
            color="primary"
            @click="mensagem()"
            tabindex="-1"
            class="desktop-only"
          >
            <q-tooltip>Copiar a mensagem com o link do PIX para mandar ao cliente</q-tooltip>
          </q-btn>
          <q-btn
            v-if="impressora"
            flat
            label="imprimir"
            color="primary"
            @click="imprimir()"
            tabindex="-1"
          />
        </template>
        <q-btn
          v-if="sPix.pixCob.codpagamento"
          flat
          label="Cancelar pagamento"
          color="negative"
          @click="cancelarPagamentoGerado()"
          tabindex="-1"
        />
        <q-btn
          v-if="sPix.pixCob.status == 'ATIVA' && !sPix.pixCob.codpagamento"
          flat
          label="Cancelar"
          color="negative"
          @click="cancelarCobranca()"
          tabindex="-1"
        >
          <q-tooltip>Cancelar a cobrança no banco: o QR Code para de aceitar pagamento</q-tooltip>
        </q-btn>
        <q-btn flat label="consultar" color="primary" @click="consultar()" ref="btnConsultarRef" />
        <q-btn
          flat
          label="Fechar"
          color="primary"
          @click="sPix.dialog.detalhesPixCob = false"
          tabindex="-1"
        />
      </q-card-actions>
    </q-card>
  </q-dialog>
</template>
