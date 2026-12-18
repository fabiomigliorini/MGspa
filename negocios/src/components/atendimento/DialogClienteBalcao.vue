<script setup>
import { ref, watch } from 'vue'
import { useQuasar } from 'quasar'
import { extrairErro } from '@components/extrairErro'
import { formataCnpjCpf } from '@components/formatters'
import MgInput from '@components/MgInput.vue'
import { atendimentoStore } from 'stores/atendimento'

// O cliente do balcão (TASK-330), tudo opcional: o nome, o celular, o CPF/CNPJ e a observação do
// atendimento, que só a loja vê. A mesma janela altera o card do cliente da senha e cria o
// "Atender sem senha" (sem a senha): ela nasce normal, já em atendimento com quem tocou.
const model = defineModel({ type: Boolean, default: false })
const props = defineProps({
  // a senha do card; sem ela, a janela é o Atender sem senha
  codatendimentosenha: { type: Number, default: null },
  // o que já tem: { nome, celular, cnpj, fisica, observacoesatendimento }
  cliente: { type: Object, default: null },
})
const emit = defineEmits(['salvo'])

const $q = useQuasar()
const sAtendimento = atendimentoStore()

const vazio = () => ({ nome: '', celular: '', cnpj: '', observacoesatendimento: '' })
const form = ref(vazio())

watch(model, (aberto) => {
  if (!aberto) return
  const c = props.cliente
  form.value = {
    nome: c?.nome || '',
    celular: c?.celular || '',
    cnpj: c?.cnpj ? formataCnpjCpf(c.cnpj, c.fisica) : '',
    observacoesatendimento: c?.observacoesatendimento || '',
  }
})

const regraCelular = (v) => !v || v.length >= 10 || 'Celular com DDD.'
const regraDocumento = (v) => {
  const n = (v || '').replace(/[^0-9A-Za-z]/g, '')
  return !n || n.length === 11 || n.length === 14 || 'CPF com 11 números ou CNPJ com 14.'
}

const salvar = async () => {
  if (sAtendimento.salvando) return
  const dados = {
    nome: form.value.nome?.trim() || null,
    celular: form.value.celular || null,
    cnpj: form.value.cnpj || null,
    observacoesatendimento: form.value.observacoesatendimento?.trim() || null,
  }
  try {
    const ret = props.codatendimentosenha
      ? await sAtendimento.alterarCliente(props.codatendimentosenha, dados)
      : await sAtendimento.atenderSemSenha(dados)
    model.value = false
    $q.notify({
      color: 'green-5',
      message: props.codatendimentosenha
        ? 'Cliente alterado.'
        : `Senha ${ret.senha} em atendimento.`,
    })
    emit('salvo', ret)
  } catch (e) {
    $q.notify({
      color: 'red-5',
      message: extrairErro(e, 'Não consegui salvar o cliente.'),
      timeout: 6000,
    })
  }
}
</script>

<template>
  <q-dialog v-model="model">
    <q-card flat style="width: 400px; max-width: 90vw">
      <q-form @submit.prevent="salvar">
        <q-item-label header class="text-h6">
          {{ codatendimentosenha ? 'Cliente' : 'Atender sem senha' }}
        </q-item-label>
        <q-separator inset />
        <q-card-section v-if="!codatendimentosenha" class="text-caption text-grey-7 q-pb-none">
          Para quem chegou ao balcão sem senha: ela nasce em atendimento com você, sem imprimir.
          Tudo aqui é opcional.
        </q-card-section>
        <q-card-section>
          <div class="row q-col-gutter-md">
            <div class="col-12">
              <MgInput v-model="form.nome" label="Nome" autofocus maxlength="100" />
            </div>
            <div class="col-12">
              <MgInput
                v-model="form.celular"
                label="Celular"
                type="tel"
                mask="(##) #####-####"
                unmasked-value
                :rules="[regraCelular]"
              />
            </div>
            <div class="col-12">
              <MgInput
                v-model="form.cnpj"
                label="CPF ou CNPJ (para a nota)"
                maxlength="18"
                :rules="[regraDocumento]"
              />
            </div>
            <div class="col-12">
              <MgInput
                v-model="form.observacoesatendimento"
                label="Observação do atendimento"
                type="textarea"
                autogrow
                maxlength="500"
                hint="Só a loja vê"
              />
            </div>
          </div>
        </q-card-section>
        <q-separator inset />
        <q-card-actions align="right">
          <q-btn flat label="Cancelar" color="grey-8" v-close-popup tabindex="-1" />
          <q-btn
            flat
            :label="codatendimentosenha ? 'Salvar' : 'Atender'"
            color="primary"
            type="submit"
            :loading="sAtendimento.salvando"
          />
        </q-card-actions>
      </q-form>
    </q-card>
  </q-dialog>
</template>
