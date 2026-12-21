<script setup>
import { ref, watch } from 'vue'
import { useQuasar } from 'quasar'
import { api } from 'src/services/api'
import { useAvatarPessoaStore } from '@components/stores/avatarPessoaStore'
import MgGaleria from '@components/midia/MgGaleria.vue'

// Galeria de fotos da pessoa (TASK-82), com vida própria: recebe só o codpessoa e faz tudo pela
// API (v1/pessoa/{codpessoa}/midia): lista, sobe, gira ou corta, marca a principal, ordena e
// exclui. Quem pode mexer a API responde em `pode` (RH se a pessoa tem colaborador, senão
// Financeiro); ver, todo usuário logado. A principal é o avatar: depois de mexer, avisa o
// avatarPessoaStore, e todo MgAvatarPessoa da pessoa se atualiza.
// Rosto (só pessoa física): é uma foto só, a impressa no termo de adesão, que vira rosto ao anexar
// o papel assinado (TASK-337, doc-11). A galeria não marca: o botão de rosto fica desabilitado,
// com o motivo. Enquanto o termo vale, a foto dele vem com `trava` da API e não se exclui, gira
// nem corta. A foto de pessoa física é 3:4, como a 3x4 de documento: a grade e o editor ficam
// presos nela (o termo só sai com a principal em 3:4).
// Os slots `marca` e `acoes` do MgGaleria continuam abertos para quem usa.
const props = defineProps({
  codpessoa: { type: [Number, String], required: true },
})

const $q = useQuasar()
const avatar = useAvatarPessoaStore()

const galeria = ref(null)
const imagens = ref([])
const pode = ref(false)
const carregando = ref(false)
const fisica = ref(false)

const SO_TERMO = 'Só a foto impressa no termo de adesão vira rosto, ao anexar o papel assinado.'

// Sem o multipart, o Content-Type json padrão da instância faz o axios converter o FormData em
// JSON e a foto não chega. E upload de foto no celular passa fácil dos 15 s do padrão.
const UPLOAD = { headers: { 'Content-Type': 'multipart/form-data' }, timeout: 120000 }

const url = (resto = '') => `v1/pessoa/${props.codpessoa}/midia${resto}`

function aplicar(ret) {
  imagens.value = (ret.data.data || []).map((r) => ({
    id: r.codpessoamidia,
    codmidia: r.codmidia,
    url: r.url,
    principal: r.principal,
    rosto: r.rosto,
    trava: r.trava,
    largura: r.largura,
    altura: r.altura,
    bytes: r.bytes,
    criacao: r.criacao,
  }))
  pode.value = !!ret.data.pode
  fisica.value = !!ret.data.fisica
}

async function carregar() {
  if (!props.codpessoa) return
  carregando.value = true
  try {
    aplicar(await api.get(url()))
  } catch {
    $q.notify({ color: 'red-5', message: 'Não consegui carregar as fotos.' })
  } finally {
    carregando.value = false
  }
}

watch(() => props.codpessoa, carregar, { immediate: true })

// cada ação devolve a galeria inteira; no erro, avisa e repassa para a MgGaleria não fechar nada
async function chamar(requisicao, { sucesso = null, mudaAvatar = true } = {}) {
  try {
    aplicar(await requisicao)
  } catch (e) {
    $q.notify({
      color: 'red-5',
      message: e.response?.data?.message || 'Não consegui salvar a foto.',
    })
    throw e
  }
  if (mudaAvatar) avatar.recarregar(props.codpessoa)
  if (sucesso) $q.notify({ color: 'green-5', message: sucesso })
}

const EXTENSAO = { 'image/jpeg': 'jpg', 'image/png': 'png', 'image/webp': 'webp' }

function formulario(blob) {
  const fd = new FormData()
  fd.append('imagem', blob, `foto.${EXTENSAO[blob.type] || 'jpg'}`)
  return fd
}

const incluir = (blob) =>
  chamar(api.post(url(), formulario(blob), UPLOAD), {
    sucesso: 'Foto incluída.',
  })

const substituir = (img, blob) =>
  chamar(api.post(url(`/${img.id}/substituir`), formulario(blob), UPLOAD), {
    sucesso: 'Foto salva.',
  })

const principal = (img) => chamar(api.post(url(`/${img.id}/principal`)))

const ordenar = (ids) =>
  chamar(api.put(url('/ordem'), { codpessoamidia: ids }), { mudaAvatar: false })

const excluir = (img) => chamar(api.post(url(`/${img.id}/inativo`)), { sucesso: 'Foto excluída.' })

defineExpose({
  carregar,
  abrirPrincipal: () => galeria.value?.abrirPrincipal(),
})
</script>

<template>
  <MgGaleria
    ref="galeria"
    :imagens="imagens"
    :pode-editar="pode"
    :retrato="fisica"
    :carregando="carregando"
    :incluir="incluir"
    :substituir="substituir"
    :principal="principal"
    :ordenar="ordenar"
    :excluir="excluir"
  >
    <template #marca="{ imagem }">
      <q-avatar v-if="imagem.rosto" size="22px" color="white" text-color="primary" icon="face">
        <q-tooltip>Rosto</q-tooltip>
      </q-avatar>
      <slot name="marca" :imagem="imagem" />
    </template>
    <template #acoes="{ imagem }">
      <!-- o span leva o tooltip: o botão desabilitado não recebe o mouse -->
      <span v-if="fisica && pode">
        <q-btn
          flat
          dense
          round
          size="sm"
          :color="imagem.rosto ? 'primary' : 'grey-7'"
          icon="face"
          disable
        />
        <q-tooltip>{{
          imagem.rosto ? 'É o rosto: a foto do termo de adesão' : SO_TERMO
        }}</q-tooltip>
      </span>
      <q-icon v-else-if="imagem.rosto" name="face" color="primary" size="sm">
        <q-tooltip>É rosto</q-tooltip>
      </q-icon>
      <slot name="acoes" :imagem="imagem" />
    </template>
  </MgGaleria>
</template>
