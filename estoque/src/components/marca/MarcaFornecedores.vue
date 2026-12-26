<script setup>
import { computed, watch } from 'vue'
import { storeToRefs } from 'pinia'
import MgAvatarPessoa from '@components/midia/MgAvatarPessoa.vue'
import MgAvatarGrupoEconomico from '@components/midia/MgAvatarGrupoEconomico.vue'
import { formataData, formataNumero } from '@components/formatters'
import { useMarcaStore } from 'src/stores/marcaStore'

// Fornecedores da marca (TASK-348): quem vendeu produtos dela para nós, pelas NF-e de terceiro,
// sem as nossas filiais. Busca sozinho, pela rota própria, para não segurar o detalhe. A árvore é
// cópia da listagem do Pessoas (TASK-317): o grupo é a faixa azul com avatar quadrado; um fio azul
// sai dele e liga cada pessoa do grupo, recuada, e termina na última. A pessoa sem grupo fica na
// margem, sem fio. O separador é feito à mão: entre as pessoas do grupo ele começa no recuo, para
// não cortar o fio. O nome abre o cadastro no Pessoas.
const props = defineProps({
  codmarca: { type: [Number, String], required: true },
})

const PESSOAS_URL = process.env.PESSOAS_URL || ''

const sMarca = useMarcaStore()
const { fornecedores, carregandoFornecedores, anosFornecedores } = storeToRefs(sMarca)

const periodos = [
  { label: '1 ano', value: 1 },
  { label: '2 anos', value: 2 },
  { label: 'Tudo', value: null },
]

function escolher(anos) {
  if (anos === anosFornecedores.value) return
  anosFornecedores.value = anos
  sMarca.carregarFornecedores(props.codmarca)
}

watch(
  () => props.codmarca,
  (cod) => {
    if (!cod) return
    // cada marca abre no período padrão
    anosFornecedores.value = 1
    sMarca.carregarFornecedores(cod)
  },
  { immediate: true },
)

const linhas = computed(() => {
  const ret = []
  let grupoAnterior = null
  for (const f of fornecedores.value) {
    const codgrupo = f.codgrupoeconomico || null
    if (codgrupo && codgrupo !== grupoAnterior) {
      ret.push({
        chave: 'g' + codgrupo,
        grupo: { codgrupoeconomico: codgrupo, grupoeconomico: f.grupoeconomico },
        quantidade: fornecedores.value.filter((o) => o.codgrupoeconomico === codgrupo).length,
      })
    }
    ret.push({
      chave: 'p' + f.codpessoa,
      pessoa: f,
      membro: !!codgrupo,
      // a razão social só aparece quando não repete a fantasia
      razao: (f.pessoa || '').trim().toLowerCase() !== (f.fantasia || '').trim().toLowerCase(),
    })
    grupoAnterior = codgrupo
  }
  // a última pessoa de cada sequência do grupo: ali o fio termina
  ret.forEach((linha, i) => {
    if (linha.membro) linha.ultimo = !ret[i + 1]?.membro
  })
  return ret
})
</script>

<template>
  <q-card flat bordered>
    <q-item-label header class="row items-center no-wrap">
      Fornecedores
      <q-badge rounded color="grey-6" :label="fornecedores.length" class="q-ml-xs" />
      <q-space />
      <q-btn
        v-for="p in periodos"
        :key="p.label"
        flat
        dense
        no-caps
        size="sm"
        :color="anosFornecedores === p.value ? 'primary' : 'grey-7'"
        :label="p.label"
        @click="escolher(p.value)"
      />
    </q-item-label>

    <div v-if="carregandoFornecedores" class="row justify-center q-pb-md">
      <q-spinner-dots color="primary" size="32px" />
    </div>

    <q-card-section v-else-if="!fornecedores.length" class="text-grey-7 q-pt-none">
      Nenhuma compra desta marca no período.
    </q-card-section>

    <q-list v-else>
      <template v-for="(linha, i) in linhas" :key="linha.chave">
        <q-separator v-if="i > 0" :style="linha.membro ? 'margin-left: 48px' : ''" />

        <!-- Faixa do grupo econômico, antes das pessoas dele -->
        <q-item
          v-if="linha.grupo"
          clickable
          :href="`${PESSOAS_URL}/grupoeconomico/${linha.grupo.codgrupoeconomico}`"
          target="_blank"
          class="bg-blue-1"
        >
          <!-- o fio desce do meio do avatar até o fim da faixa -->
          <div
            class="absolute bg-blue-4"
            style="left: 35px; top: calc(50% + 20px); bottom: 0; width: 2px"
          />
          <q-item-section avatar>
            <MgAvatarGrupoEconomico
              :codgrupoeconomico="linha.grupo.codgrupoeconomico"
              size="40px"
              rounded
              class="bg-grey-3"
            >
              <q-icon name="groups" color="grey-7" size="22px" />
            </MgAvatarGrupoEconomico>
          </q-item-section>
          <q-item-section>
            <q-item-label class="text-weight-bold ellipsis">
              {{ linha.grupo.grupoeconomico }}
            </q-item-label>
            <q-item-label caption class="ellipsis">
              Grupo econômico · {{ linha.quantidade }}
              {{ linha.quantidade == 1 ? 'pessoa' : 'pessoas' }}
            </q-item-label>
          </q-item-section>
          <q-item-section side class="gt-xs">
            <q-icon name="chevron_right" color="grey-5" />
          </q-item-section>
        </q-item>

        <!-- Pessoa; a do grupo fica recuada, pendurada no fio -->
        <q-item
          v-else
          clickable
          :href="`${PESSOAS_URL}/pessoa/${linha.pessoa.codpessoa}`"
          target="_blank"
          :class="linha.membro ? 'q-pl-xl' : ''"
        >
          <template v-if="linha.membro">
            <!-- o fio passa pela linha toda (o -1px cobre o separador); na última pessoa do
                 grupo ele para no meio, onde sai o traço até o avatar -->
            <div
              class="absolute bg-blue-4"
              style="left: 35px; top: -1px; width: 2px"
              :style="{ bottom: linha.ultimo ? '50%' : '0' }"
            />
            <div
              class="absolute bg-blue-4"
              style="left: 35px; top: calc(50% - 1px); width: 13px; height: 2px"
            />
          </template>
          <q-item-section avatar>
            <MgAvatarPessoa :codpessoa="linha.pessoa.codpessoa" size="40px" class="bg-grey-3">
              <q-icon
                :name="linha.pessoa.fisica ? 'person' : 'business'"
                :color="linha.pessoa.fisica ? 'blue' : 'purple'"
                size="22px"
              />
            </MgAvatarPessoa>
          </q-item-section>

          <q-item-section>
            <q-item-label
              class="text-weight-bold"
              :class="linha.pessoa.inativo ? 'text-strike text-grey-6' : 'text-primary'"
            >
              {{ linha.pessoa.fantasia }}
            </q-item-label>
            <q-item-label v-if="linha.razao" caption>{{ linha.pessoa.pessoa }}</q-item-label>
            <!-- endereço, com a cidade no fim; o · fica grudado no que vem antes, para nenhuma
                 linha começar por ele -->
            <q-item-label v-if="linha.pessoa.endereco" caption>
              {{ linha.pessoa.endereco.endereco }}, {{ linha.pessoa.endereco.numero
              }}<template v-if="linha.pessoa.endereco.complemento"
                >, {{ linha.pessoa.endereco.complemento }}</template
              >&nbsp;· {{ linha.pessoa.endereco.bairro }}&nbsp;·
              <span class="text-no-wrap"
                >{{ linha.pessoa.endereco.cidade }} / {{ linha.pessoa.endereco.uf }}</span
              >
            </q-item-label>
            <!-- no celular a compra fica embaixo do nome -->
            <q-item-label caption class="xs">
              Última compra {{ formataData(linha.pessoa.ultimacompra) }} · {{ linha.pessoa.notas }}
              {{ linha.pessoa.notas == 1 ? 'nota' : 'notas' }} · R$
              {{ formataNumero(linha.pessoa.valor, 0) }}
            </q-item-label>
          </q-item-section>

          <!-- a última compra em cima, as notas e o valor do período embaixo -->
          <q-item-section side top class="gt-xs">
            <q-item-label class="text-black">
              {{ formataData(linha.pessoa.ultimacompra) }}
            </q-item-label>
            <q-item-label caption>
              {{ linha.pessoa.notas }} {{ linha.pessoa.notas == 1 ? 'nota' : 'notas' }} · R$
              {{ formataNumero(linha.pessoa.valor, 0) }}
            </q-item-label>
          </q-item-section>

          <q-item-section side class="gt-xs">
            <q-icon name="chevron_right" color="grey-5" />
          </q-item-section>
        </q-item>
      </template>
    </q-list>
  </q-card>
</template>
