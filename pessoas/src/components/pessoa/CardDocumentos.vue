<script setup>
import { ref, computed, watch, onMounted } from 'vue'
import { useRouter } from 'vue-router'
import { useQuasar } from 'quasar'
import { storeToRefs } from 'pinia'
import { formataData } from '@components/formatters'
import { lerRosto } from '@components/midia/rosto'
import { useAvatarPessoaStore } from '@components/stores/avatarPessoaStore'
import { documentoStore, COR_SITUACAO, ICONE_SITUACAO } from 'src/stores/documento'

// Os documentos que a pessoa assina (TASK-337, doc-11) e o termo de adesão: quem não assinou
// ganha o aviso e o botão de emitir o termo, pela FDF, com o modelo das integrações. O termo traz
// o uso do rosto: sem ele, nenhuma foto vira rosto. Ele imprime a foto principal, e o botão confere
// antes, com a Human, que ela tem um rosto só e legível; sem foto, ou com a foto fora de 3:4, o
// botão fica desabilitado com o motivo. O menor de 18 anos (pela data de nascimento)
// ganha o alerta e o botão de emitir a autorização do responsável legal, até ela estar assinada.
// É só alerta: não bloqueia o termo nem o rosto.

const props = defineProps({
  codpessoa: { type: Number, required: true },
})

const $q = useQuasar()
const router = useRouter()
const sDocumento = documentoStore()
const { salvando } = storeToRefs(sDocumento)
const avatar = useAvatarPessoaStore()

const documentos = ref([])
const idade = ref(null)
// a foto principal: { codpessoamidia, url, retrato }
const foto = ref(null)
const conferindo = ref(false)

// o motivo de o termo não poder sair agora, ou nulo
const semTermo = computed(() => {
  if (!foto.value) return 'Sem foto no cadastro: tire a foto no card Fotos antes de emitir o termo'
  if (!foto.value.retrato)
    return 'A foto principal precisa ser 3:4: corte ou tire outra no card Fotos antes de emitir o termo'
  return null
})

const MAIORIDADE = 18

const termos = computed(() =>
  documentos.value.filter((d) => d.integracao === 'termo-adesao' && d.situacao !== 'cancelado'),
)
const assinouTermo = computed(() => termos.value.some((d) => d.situacao === 'concluido'))

const menor = computed(() => idade.value !== null && idade.value < MAIORIDADE)
const autorizacoes = computed(() =>
  documentos.value.filter(
    (d) => d.integracao === 'autorizacao-responsavel' && d.situacao !== 'cancelado',
  ),
)
const autorizado = computed(() => autorizacoes.value.some((d) => d.situacao === 'concluido'))

const legenda = (d) => {
  if (d.situacao === 'concluido') {
    return (d.papel ? 'Assinou à mão em ' : 'Concluído em ') + formataData(d.concluido)
  }
  const rotulo = d.situacao === 'cancelado' ? 'Cancelado' : 'Pendente'
  return rotulo + ' · emitido em ' + formataData(d.criacao)
}

const emitirTermo = () => {
  $q.dialog({
    title: 'Emitir o termo de adesão',
    message:
      'O termo sai pela FDF, com a foto principal, para a pessoa assinar à mão, no papel. ' +
      'Assinado, essa foto vira o rosto dela. Enquanto o termo valer, a foto não se exclui, ' +
      'gira nem corta.',
    cancel: true,
  }).onOk(async () => {
    conferindo.value = true
    try {
      const r = await lerRosto(foto.value.url)
      if (r.motivo) {
        $q.notify({ color: 'red-5', message: r.motivo + ' Troque a foto principal no card Fotos.' })
        return
      }
    } finally {
      conferindo.value = false
    }
    const documento = await sDocumento.emitirTermo(props.codpessoa, foto.value.codpessoamidia)
    if (documento) {
      router.push({ name: 'documento', params: { coddocumento: documento.coddocumento } })
    }
  })
}

const emitirAutorizacao = () => {
  $q.dialog({
    title: 'Emitir a autorização do responsável',
    message:
      'A autorização sai pela FDF, para o responsável legal preencher e assinar à mão, no papel.',
    cancel: true,
  }).onOk(async () => {
    const documento = await sDocumento.emitirAutorizacao(props.codpessoa)
    if (documento) {
      router.push({ name: 'documento', params: { coddocumento: documento.coddocumento } })
    }
  })
}

const carregar = async () => {
  const ret = await sDocumento.documentosDaPessoa(props.codpessoa)
  documentos.value = ret?.documentos || []
  idade.value = ret?.idade ?? null
  foto.value = ret?.foto ?? null
}

watch(() => props.codpessoa, carregar)
// a galeria mudou a foto principal (ou a primeira foto chegou): o botão do termo acompanha
watch(() => avatar.pessoas[props.codpessoa]?.dados?.url?.card, carregar)
onMounted(carregar)
</script>

<template>
  <q-card flat bordered>
    <q-item-label header class="row items-center no-wrap">
      Documentos
      <q-space />
      <!-- o span leva o tooltip: o botão desabilitado não recebe o mouse -->
      <span v-if="!termos.length">
        <q-btn
          flat
          dense
          round
          size="sm"
          color="grey-7"
          icon="history_edu"
          :disable="!!semTermo"
          :loading="salvando || conferindo"
          @click="emitirTermo()"
        />
        <q-tooltip>{{ semTermo || 'Emitir o termo de adesão' }}</q-tooltip>
      </span>
    </q-item-label>
    <q-list separator>
      <q-item v-if="!assinouTermo">
        <q-item-section avatar>
          <q-icon name="error_outline" color="red-8" />
        </q-item-section>
        <q-item-section>
          <q-item-label class="text-red-8">Não assinou o termo de adesão</q-item-label>
          <q-item-label caption>
            Sem ele, a assinatura no celular vale menos e nenhuma foto vira rosto
          </q-item-label>
        </q-item-section>
      </q-item>
      <q-item v-if="menor && !autorizado">
        <q-item-section avatar>
          <q-icon name="family_restroom" color="red-8" />
        </q-item-section>
        <q-item-section>
          <q-item-label class="text-red-8">
            Menor de idade: falta a autorização do responsável
          </q-item-label>
          <q-item-label caption>
            {{ idade }} anos.
            {{
              autorizacoes.length
                ? 'Emitida, esperando o papel assinado'
                : 'O responsável assina à mão, junto com o termo'
            }}
          </q-item-label>
        </q-item-section>
        <q-item-section side v-if="!autorizacoes.length">
          <q-btn
            flat
            dense
            round
            size="sm"
            color="primary"
            icon="add_task"
            :loading="salvando"
            @click="emitirAutorizacao()"
          >
            <q-tooltip>Emitir a autorização do responsável</q-tooltip>
          </q-btn>
        </q-item-section>
      </q-item>
      <q-item
        v-for="d in documentos"
        :key="d.coddocumento"
        clickable
        :to="{ name: 'documento', params: { coddocumento: d.coddocumento } }"
      >
        <q-item-section avatar>
          <q-icon :name="ICONE_SITUACAO[d.situacao]" :color="COR_SITUACAO[d.situacao]" />
        </q-item-section>
        <q-item-section>
          <q-item-label>{{ d.titulo }}</q-item-label>
          <q-item-label caption>{{ legenda(d) }} · {{ d.filial }}</q-item-label>
        </q-item-section>
        <q-item-section side>
          <q-icon name="chevron_right" color="grey-7" />
        </q-item-section>
      </q-item>
    </q-list>
  </q-card>
</template>
