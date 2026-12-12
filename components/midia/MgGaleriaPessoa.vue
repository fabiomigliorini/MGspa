<script setup>
import { ref, watch } from 'vue'
import { useQuasar } from 'quasar'
import { api } from 'src/services/api'
import { useAvatarPessoaStore } from '@components/stores/avatarPessoaStore'
import MgGaleria from '@components/midia/MgGaleria.vue'
import MgTermoRosto from '@components/midia/MgTermoRosto.vue'
import { MODELO, assinaturaDoRosto } from '@components/midia/rosto'

// Galeria de fotos da pessoa (TASK-82), com vida própria: recebe só o codpessoa e faz tudo pela
// API (v1/pessoa/{codpessoa}/midia): lista, sobe, gira ou corta, marca a principal, ordena e
// exclui. Quem pode mexer a API responde em `pode` (RH se a pessoa tem colaborador, senão
// Financeiro); ver, todo usuário logado. A principal é o avatar: depois de mexer, avisa o
// avatarPessoaStore, e todo MgAvatarPessoa da pessoa se atualiza.
// Rosto (só pessoa física): o botão de rosto na janela da foto marca ou desmarca. Marcar pede o
// termo da LGPD assinado (sem ele, o termo abre antes) e a Human confere que a foto tem um rosto
// só, gerando aqui a assinatura do rosto que a API guarda. Girar ou cortar uma foto de rosto
// recalcula a assinatura na foto nova. O termo também abre pelo botão no título do card.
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
const codpessoaconsentimento = ref(null)
const termo = ref(false)
const conferindo = ref(false)
// a foto que esperava o termo ser assinado para virar rosto
let esperandoTermo = null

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
    largura: r.largura,
    altura: r.altura,
    bytes: r.bytes,
    criacao: r.criacao,
  }))
  pode.value = !!ret.data.pode
  fisica.value = !!ret.data.fisica
  codpessoaconsentimento.value = ret.data.codpessoaconsentimento || null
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

// ===== Rosto =====

// A assinatura do rosto da foto pela Human, ou o motivo de não ser rosto
async function lerRosto(blob) {
  let r
  try {
    const bitmap = await createImageBitmap(blob)
    try {
      r = await assinaturaDoRosto(bitmap)
    } finally {
      bitmap.close()
    }
  } catch {
    return { motivo: 'Não consegui carregar o reconhecimento de rosto.' }
  }
  if (r.rostos === 0) return { motivo: 'Não achei rosto nesta foto.' }
  if (r.rostos > 1)
    return { motivo: `A foto tem ${r.rostos} rostos: o rosto precisa estar sozinho.` }
  if (!r.assinatura) return { motivo: 'Não consegui ler o rosto desta foto.' }
  return { assinatura: r.assinatura }
}

async function marcarRosto(img) {
  conferindo.value = true
  try {
    let blob = null
    try {
      const ret = await fetch(img.url.full)
      if (ret.ok) blob = await ret.blob()
    } catch {
      blob = null
    }
    if (!blob) {
      $q.notify({ color: 'red-5', message: 'Não consegui abrir a foto para conferir o rosto.' })
      return
    }
    const r = await lerRosto(blob)
    if (r.motivo) {
      $q.notify({ color: 'red-5', message: r.motivo })
      return
    }
    await chamar(api.post(url(`/${img.id}/rosto`), { assinatura: r.assinatura, modelo: MODELO }), {
      sucesso: 'Foto marcada como rosto.',
      mudaAvatar: false,
    }).catch(() => null)
  } finally {
    conferindo.value = false
  }
}

function alternarRosto(img) {
  if (conferindo.value) return
  if (img.rosto) {
    chamar(api.delete(url(`/${img.id}/rosto`)), {
      sucesso: 'A foto não é mais rosto.',
      mudaAvatar: false,
    }).catch(() => null)
    return
  }
  if (!codpessoaconsentimento.value) {
    esperandoTermo = img
    termo.value = true
    return
  }
  marcarRosto(img)
}

function termoAssinou(ativo) {
  codpessoaconsentimento.value = ativo?.codpessoaconsentimento || null
  const img = esperandoTermo
  esperandoTermo = null
  if (img && codpessoaconsentimento.value) marcarRosto(img)
}

function termoFechou(aberto) {
  if (!aberto) esperandoTermo = null
}

// sem o termo, as fotos deixaram de ser rosto: a galeria vem de novo
function termoRetirou() {
  codpessoaconsentimento.value = null
  carregar()
}

// Girar ou cortar uma foto de rosto: a foto nova vai com a assinatura recalculada; se ela não
// tem um rosto só, é salva assim mesmo e deixa de ser rosto, com o aviso.
async function substituir(img, blob) {
  const fd = formulario(blob)
  let motivo = null
  if (img.rosto) {
    const r = await lerRosto(blob)
    if (r.assinatura)
      fd.append('rosto', JSON.stringify({ assinatura: r.assinatura, modelo: MODELO }))
    else motivo = r.motivo
  }
  await chamar(api.post(url(`/${img.id}/substituir`), fd, UPLOAD), {
    sucesso: motivo ? null : 'Foto salva.',
  })
  if (motivo)
    $q.notify({ color: 'red-5', message: `Foto salva, mas deixou de ser rosto. ${motivo}` })
}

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
    :carregando="carregando"
    :incluir="incluir"
    :substituir="substituir"
    :principal="principal"
    :ordenar="ordenar"
    :excluir="excluir"
  >
    <template #cabecalho>
      <q-btn
        v-if="fisica"
        flat
        dense
        round
        size="sm"
        color="grey-7"
        icon="policy"
        @click="termo = true"
      >
        <q-tooltip>Termo do rosto (LGPD)</q-tooltip>
      </q-btn>
    </template>
    <template #marca="{ imagem }">
      <q-avatar v-if="imagem.rosto" size="22px" color="white" text-color="primary" icon="face">
        <q-tooltip>Rosto</q-tooltip>
      </q-avatar>
      <slot name="marca" :imagem="imagem" />
    </template>
    <template #acoes="{ imagem }">
      <q-btn
        v-if="fisica && pode"
        flat
        dense
        round
        size="sm"
        :color="imagem.rosto ? 'primary' : 'grey-7'"
        icon="face"
        :loading="conferindo"
        @click="alternarRosto(imagem)"
      >
        <q-tooltip>{{ imagem.rosto ? 'É rosto: tocar desmarca' : 'Marcar como rosto' }}</q-tooltip>
      </q-btn>
      <q-icon v-else-if="imagem.rosto" name="face" color="primary" size="sm">
        <q-tooltip>É rosto</q-tooltip>
      </q-icon>
      <slot name="acoes" :imagem="imagem" />
    </template>
  </MgGaleria>

  <MgTermoRosto
    v-model="termo"
    :codpessoa="codpessoa"
    @assinou="termoAssinou"
    @retirou="termoRetirou"
    @update:model-value="termoFechou"
  />
</template>
