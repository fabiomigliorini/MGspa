<script setup>
import { computed, ref, watch } from 'vue'
import MgInput from '@components/MgInput.vue'
import MgSelect from '@components/MgSelect.vue'
import MgSelectUnidadeNegocio from '@components/MgSelectUnidadeNegocio.vue'
import { relogioPontoStore } from 'stores/relogioPonto'

// Cadastro do relógio de ponto (TASK-307): criar e alterar no mesmo formulário.
// Na alteração a senha vem em branco; em branco, fica a gravada. O relógio lido por
// arquivo (TASK-86, o Secullum) não tem endereço, usuário nem senha: o RH sobe os arquivos.
// As unidades que batem nele (TASK-359): quem entra numa delas ganha este relógio.

const props = defineProps({
  relogio: { type: Object, default: null },
})
const emit = defineEmits(['salvo'])
const dialog = defineModel({ type: Boolean, default: false })

const sRelogio = relogioPontoStore()

const MODELOS = [
  { value: 'henry_superfacil', label: 'Henry SuperFácil' },
  { value: 'secullum_arquivo', label: 'Secullum (arquivo)' },
]

const model = ref({})
const alterando = computed(() => !!model.value.codrelogioponto)
const porArquivo = computed(() => model.value.modelo === 'secullum_arquivo')

watch(dialog, (aberto) => {
  if (!aberto) return
  const r = props.relogio
  model.value = r
    ? {
        codrelogioponto: r.codrelogioponto,
        relogioponto: r.relogioponto,
        codunidadenegocio: r.codunidadenegocio,
        modelo: r.modelo,
        endereco: r.endereco,
        usuario: r.usuario,
        senha: null,
        unidades: r.unidades || [],
      }
    : { modelo: 'henry_superfacil', unidades: [] }
})

const obrigatorio = (v) => !!v || 'Preenchimento obrigatório'
const senhaObrigatoria = (v) => alterando.value || !!v || 'Preenchimento obrigatório'

const salvar = async () => {
  const ret = await sRelogio.salvar(model.value)
  if (!ret) return
  dialog.value = false
  emit('salvo', ret)
}
</script>

<template>
  <q-dialog v-model="dialog">
    <q-card flat class="column no-wrap" style="width: 400px; max-width: 95vw">
      <q-form class="col column no-wrap" @submit.prevent="salvar()">
        <q-item-label header class="text-h6">
          {{ alterando ? 'Alterar relógio de ponto' : 'Novo relógio de ponto' }}
        </q-item-label>
        <q-separator inset />
        <q-card-section class="col scroll">
          <div class="row q-col-gutter-md">
            <div class="col-12">
              <MgInput
                v-model="model.relogioponto"
                label="Nome"
                maxlength="60"
                hint="Depósito, Botânico…"
                autofocus
                :rules="[obrigatorio]"
              />
            </div>
            <div class="col-12">
              <MgSelectUnidadeNegocio v-model="model.codunidadenegocio" :rules="[obrigatorio]" />
            </div>
            <div class="col-12">
              <MgSelect
                v-model="model.modelo"
                :options="MODELOS"
                label="Modelo"
                emit-value
                map-options
                :hint="porArquivo ? 'Sem rede: o RH sobe os arquivos gerados no Secullum' : ''"
                :rules="[obrigatorio]"
              />
            </div>
            <div v-if="!porArquivo" class="col-12">
              <MgInput
                v-model="model.endereco"
                label="Endereço na rede"
                maxlength="100"
                hint="IP do relógio, como 192.168.1.60"
                :rules="[obrigatorio]"
              />
            </div>
            <div v-if="!porArquivo" class="col-6">
              <MgInput
                v-model="model.usuario"
                label="Usuário"
                maxlength="20"
                autocomplete="off"
                :rules="[obrigatorio]"
              />
            </div>
            <div v-if="!porArquivo" class="col-6">
              <MgInput
                v-model="model.senha"
                label="Senha"
                type="password"
                maxlength="100"
                autocomplete="new-password"
                :hint="alterando ? 'Em branco, fica a atual' : ''"
                :rules="[senhaObrigatoria]"
              />
            </div>
            <div v-if="!porArquivo" class="col-12">
              <MgSelectUnidadeNegocio
                v-model="model.unidades"
                multiple
                label="Unidades que batem aqui"
                hint="Quem entra numa dessas unidades ganha este relógio"
              />
            </div>
          </div>
        </q-card-section>
        <q-separator inset />
        <q-card-actions align="right" class="text-primary">
          <q-btn flat label="Cancelar" color="grey-8" v-close-popup tabindex="-1" />
          <q-btn
            flat
            label="Salvar"
            type="submit"
            :loading="sRelogio.salvando"
            :disable="sRelogio.salvando"
          />
        </q-card-actions>
      </q-form>
    </q-card>
  </q-dialog>
</template>
