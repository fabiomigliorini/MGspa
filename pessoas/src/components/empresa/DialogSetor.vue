<script setup>
// Novo/editar setor, na tela Empresas (TASK-298). Sem codsetor é novo. A unidade é a da linha de
// onde a janela abriu, sem campo para trocar.
import MgInput from '@components/MgInput.vue'
import SelectTipoSetor from '@components/MgSelectTipoSetor.vue'
import { ref, computed, watch } from 'vue'
import { useQuasar } from 'quasar'
import { setorStore } from 'src/stores/setor'
import { extrairErro } from 'src/utils/rhFormatters'

const props = defineProps({
  modelValue: { type: Boolean, default: false },
  setor: { type: Object, default: () => ({}) },
})
const emit = defineEmits(['update:modelValue'])

const $q = useQuasar()
const sSetor = setorStore()

const aberto = computed({
  get: () => props.modelValue,
  set: (valor) => emit('update:modelValue', valor),
})
const novo = computed(() => !props.setor?.codsetor)
const model = ref({})

watch(
  () => props.modelValue,
  (valor) => {
    if (!valor) return
    const s = props.setor || {}
    model.value = {
      codsetor: s.codsetor,
      setor: s.setor || '',
      codunidadenegocio: s.codunidadenegocio || null,
      codtiposetor: s.codtiposetor || null,
      indicadorvendedor: s.indicadorvendedor || false,
      indicadorcaixa: s.indicadorcaixa || false,
      indicadorcoletivo: s.indicadorcoletivo || false,
      indicadorfila: s.indicadorfila || false,
      telefone: s.telefone || null,
      celular: s.celular || null,
      slug: s.slug || null,
    }
  },
)

// a janela só fecha quando salva: com erro (o nome no endereço repetido, por exemplo) o que foi
// digitado continua ali para corrigir
const salvando = ref(false)
const salvar = async () => {
  if (salvando.value) return
  salvando.value = true
  try {
    if (novo.value) {
      await sSetor.criar(model.value)
    } else {
      await sSetor.atualizar(model.value.codsetor, model.value)
    }
    aberto.value = false
    $q.notify({
      color: 'green-5',
      textColor: 'white',
      icon: 'done',
      message: novo.value ? 'Setor criado' : 'Setor alterado',
    })
    await sSetor.getListagem()
  } catch (error) {
    $q.notify({
      color: 'red-5',
      textColor: 'white',
      icon: 'error',
      message: extrairErro(error, 'Erro ao salvar setor'),
    })
  } finally {
    salvando.value = false
  }
}
</script>

<template>
  <q-dialog v-model="aberto">
    <q-card flat style="width: 400px; max-width: 90vw">
      <q-form @submit.prevent="salvar">
        <q-item-label header class="text-h6">
          <template v-if="novo">Novo Setor</template>
          <template v-else>Editar Setor</template>
        </q-item-label>

        <q-separator inset />

        <q-card-section>
          <div class="row q-col-gutter-md">
            <div class="col-12">
              <MgInput
                v-model="model.setor"
                label="Nome do Setor"
                autofocus
                :rules="[(val) => (val && val.length > 0) || 'Nome obrigatório']"
              />
            </div>
            <div class="col-12">
              <SelectTipoSetor
                v-model="model.codtiposetor"
                label="Tipo de Setor"
                :rules="[(val) => !!val || 'Obrigatório']"
              />
            </div>
            <!-- o nome no endereço das cópias: loja.mgpapelaria.com.br/copias/setor/centro (TASK-367) -->
            <div class="col-12">
              <MgInput
                v-model="model.slug"
                label="Nome no endereço"
                hint="Para o link das cópias: centro, andre-maggi"
                maxlength="50"
                clearable
                :rules="[
                  (val) =>
                    !val ||
                    /^[a-z0-9]+(-[a-z0-9]+)*$/.test(val) ||
                    'Só letras minúsculas sem acento, números e hífen entre as palavras',
                ]"
              />
            </div>
            <!-- telefones do setor: saem no orçamento do PDV (TASK-292) -->
            <div class="col-12 col-sm-6">
              <MgInput
                v-model="model.telefone"
                label="Telefone fixo"
                mask="(##) ####-####"
                clearable
              />
            </div>
            <div class="col-12 col-sm-6">
              <MgInput v-model="model.celular" label="Celular" mask="(##) #####-####" clearable />
            </div>
            <div class="col-12">
              <q-toggle v-model="model.indicadorvendedor" label="Indicador Vendedor" />
              <q-toggle v-model="model.indicadorcaixa" label="Indicador Caixa" />
              <q-toggle v-model="model.indicadorcoletivo" label="Indicador Coletivo" />
              <!-- libera o totem e o pedido pelo celular (tblsetor.indicadorfila, TASK-332) -->
              <q-toggle v-model="model.indicadorfila" label="Fila de atendimento" />
            </div>
          </div>
        </q-card-section>

        <q-separator inset />

        <q-card-actions align="right">
          <q-btn flat label="Cancelar" color="grey-8" v-close-popup tabindex="-1" />
          <q-btn
            flat
            label="Salvar"
            color="primary"
            type="submit"
            :loading="salvando"
            :disable="salvando"
          />
        </q-card-actions>
      </q-form>
    </q-card>
  </q-dialog>
</template>
