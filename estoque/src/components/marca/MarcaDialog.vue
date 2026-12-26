<script setup>
import { storeToRefs } from 'pinia'
import { useRouter } from 'vue-router'
import MgInput from '@components/MgInput.vue'
import { useMarcaStore } from 'src/stores/marcaStore'

// Formulário único da marca (TASK-348): a lista abre para criar, o detalhe para editar. Só os
// campos do cadastro; os números da marca (ABC, vendas) não passam por aqui.
const router = useRouter()
const sMarca = useMarcaStore()
const { form, dialog, salvando, isNovo } = storeToRefs(sMarca)

const simNao = [
  { label: 'Sim', value: true },
  { label: 'Não', value: false },
]

// abcignorar = true é "fica fora" da curva ABC
const curvaAbc = [
  { label: 'Entra', value: false },
  { label: 'Fica fora', value: true },
]

async function salvar() {
  const novo = isNovo.value
  const salva = await sMarca.salvar()
  if (salva && novo) router.push({ name: 'marca-detalhe', params: { id: salva.codmarca } })
}
</script>

<template>
  <q-dialog v-model="dialog">
    <q-card flat class="column no-wrap" style="width: 600px; max-width: 90vw">
      <q-form class="col column no-wrap" @submit.prevent="salvar">
        <q-item-label header class="text-h6">
          <template v-if="isNovo">Nova Marca</template>
          <template v-else>Editar Marca</template>
        </q-item-label>
        <q-separator inset />
        <q-card-section class="col scroll">
          <div class="row q-col-gutter-md">
            <div class="col-12">
              <MgInput
                v-model="form.marca"
                label="Marca"
                maxlength="50"
                counter
                autofocus
                :rules="[(v) => (!!v && v.trim().length >= 2) || 'Mínimo 2 letras']"
              />
            </div>
            <div class="col-12">
              <MgInput
                v-model="form.descricaosite"
                type="textarea"
                autogrow
                label="Descrição do site"
                maxlength="1024"
                counter
              />
            </div>
            <div class="col-12 col-sm-4">
              <div class="text-caption text-grey-7">Disponível no site</div>
              <q-option-group v-model="form.site" :options="simNao" inline />
            </div>
            <div class="col-12 col-sm-4">
              <div class="text-caption text-grey-7">Controlada</div>
              <q-option-group v-model="form.controlada" :options="simNao" inline />
            </div>
            <div class="col-12 col-sm-4">
              <div class="text-caption text-grey-7">Curva ABC</div>
              <q-option-group v-model="form.abcignorar" :options="curvaAbc" inline />
            </div>
          </div>
        </q-card-section>
        <q-separator inset />
        <q-card-actions align="right">
          <q-btn flat label="Cancelar" color="grey-8" v-close-popup tabindex="-1" />
          <q-btn flat label="Salvar" color="primary" type="submit" :loading="salvando" />
        </q-card-actions>
      </q-form>
    </q-card>
  </q-dialog>
</template>
