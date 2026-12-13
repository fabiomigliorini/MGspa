<script setup>
import { onMounted, ref, watch } from 'vue'
import { formataData } from '@components/formatters'
import { pontoStore } from 'stores/ponto'
import { corSaldo, formataSaldo } from 'src/utils/ponto'

// Banco de horas do colaborador, na tela da pessoa (TASK-316): só o saldo de hoje. O
// extrato, o ajuste e o fechamento ficam na tela do colaborador da escala e ponto.

const props = defineProps({
  codcolaborador: { type: Number, required: true },
})

const sPonto = pontoStore()

const dados = ref(null)

const carregar = async () => {
  dados.value = await sPonto.banco(props.codcolaborador)
}

onMounted(carregar)
watch(() => props.codcolaborador, carregar)
</script>

<template>
  <template v-if="dados?.banco?.bancohoras">
    <q-item-label header>Banco de horas</q-item-label>
    <q-list>
      <q-item
        :to="{
          name: 'escalaColaborador',
          params: dados.codperiodo
            ? { codcolaborador, codperiodo: dados.codperiodo }
            : { codcolaborador },
        }"
      >
        <q-item-section avatar>
          <q-icon name="savings" color="grey-6" />
        </q-item-section>
        <q-item-section>
          <q-item-label :class="corSaldo(dados.banco.saldo)">
            {{ formataSaldo(dados.banco.saldo) }}
          </q-item-label>
          <q-item-label caption>
            Saldo hoje, aberto desde {{ formataData(dados.banco.abertodesde, 0) }}
          </q-item-label>
          <q-item-label v-if="dados.banco.aviso" caption class="text-orange-8">
            {{ dados.banco.aviso }}
          </q-item-label>
        </q-item-section>
        <q-item-section side>
          <q-icon name="chevron_right" color="grey-6" />
        </q-item-section>
      </q-item>
    </q-list>
  </template>
</template>
