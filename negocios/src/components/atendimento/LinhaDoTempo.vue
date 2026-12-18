<script setup>
import { formataCodigo, formataHora, formataTimestamp } from '@components/formatters'

// A linha do tempo do atendimento no PDV (TASK-331): os eventos um a um, do mais antigo ao mais
// novo, com o vai e volta (Na fila → Em atendimento → Na fila → Em atendimento → Pago…). O ponto
// grande, com o ícone, é a mudança de situação: o nome dela e, embaixo, a hora, o que aconteceu e
// quem fez. O pequeno é o que aconteceu sem mudar a situação (arquivos, negócio gerado ou
// cancelado). Depois vêm as etapas que faltam: a que dá para fazer agora tem o botão, a outra diz
// por quê. O botão do último ponto mexe na situação de agora (Voltar para a fila, Assumir,
// Desfazer pronto, Reabrir). O número do negócio leva a ele, o cancelado riscado. O PDV de quem fez
// fica na dica da hora. O que vem no slot fica embaixo dos pontos.
const props = defineProps({
  // [{ tipo: 'situacao' | 'evento' | 'falta', nome, icone, descricao, hora, usuario, pdv,
  // codnegocio, negocio, acao, motivo, fazer, agora: { label, icone, motivo, fazer } }]
  pontos: { type: Array, required: true },
  desabilitado: { type: Boolean, default: false },
})

const emit = defineEmits(['tocar'])

const tocar = (o) => {
  if (!props.desabilitado && o?.fazer && !o.motivo) emit('tocar', o)
}

// a hora; o primeiro ponto e o que muda de dia levam a data junto
const quando = (i) => {
  const p = props.pontos[i]
  if (!p.hora) return ''
  const antes = props.pontos[i - 1]?.hora
  if (!antes || antes.slice(0, 10) !== p.hora.slice(0, 10)) return formataTimestamp(p.hora, 0)
  return formataHora(p.hora)
}

// o texto com o número do negócio separado, para virar link: [antes, número, depois]
const partes = (p) => {
  if (!p.codnegocio || !p.descricao) return null
  const numero = formataCodigo(p.codnegocio)
  const i = p.descricao.indexOf(numero)
  if (i < 0) return null
  return [p.descricao.slice(0, i), numero, p.descricao.slice(i + numero.length)]
}

const corDoNegocio = (situacao) =>
  ({ aberto: 'text-orange-9', fechado: 'text-green-8', cancelado: 'text-grey-6' })[situacao]

// o mesmo motivo do passo de cima não se repete embaixo
const repete = (i) =>
  props.pontos[i - 1]?.tipo === 'falta' && props.pontos[i - 1].motivo === props.pontos[i].motivo

// o meio do ponto, onde o trilho chega e de onde sai
const centro = (p) => (p.tipo === 'evento' ? 11 : 17)
</script>

<template>
  <q-card flat bordered>
    <q-item-label header>Andamento</q-item-label>
    <div class="q-pl-sm q-pr-md q-pb-md">
      <div v-for="(p, i) in pontos" :key="i" class="row no-wrap">
        <!-- o trilho e o ponto -->
        <div class="relative-position" style="width: 34px; flex: none">
          <div
            v-if="i > 0"
            class="absolute"
            :class="p.tipo === 'falta' ? 'bg-grey-4' : 'bg-primary'"
            :style="`left: 16px; width: 2px; top: 0; height: ${centro(p)}px`"
          />
          <div
            v-if="i < pontos.length - 1"
            class="absolute"
            :class="pontos[i + 1].tipo === 'falta' ? 'bg-grey-4' : 'bg-primary'"
            :style="`left: 16px; width: 2px; bottom: 0; top: ${centro(p)}px`"
          />
          <div
            class="absolute row justify-center"
            :style="`left: 0; right: 0; top: ${p.tipo === 'evento' ? 6 : 4}px`"
          >
            <q-avatar
              v-if="p.tipo === 'situacao'"
              size="26px"
              font-size="15px"
              :icon="p.icone"
              color="primary"
              text-color="white"
            />
            <q-avatar
              v-else-if="p.tipo === 'falta'"
              size="26px"
              font-size="15px"
              :icon="p.icone"
              :color="p.fazer && !p.motivo ? 'white' : 'grey-2'"
              :text-color="p.fazer && !p.motivo ? 'primary' : 'grey-5'"
              :style="
                p.fazer && !p.motivo
                  ? 'border: 2px solid var(--q-primary)'
                  : 'border: 2px solid #e0e0e0'
              "
            />
            <div v-else class="bg-primary" style="width: 10px; height: 10px; border-radius: 50%" />
          </div>
        </div>

        <div
          class="col q-pl-xs"
          :class="p.tipo === 'evento' ? 'q-pb-sm' : 'q-pb-md'"
          style="padding-top: 6px; min-width: 0"
        >
          <!-- o evento menor: numa linha cinza -->
          <div
            v-if="p.tipo === 'evento'"
            class="text-caption text-grey-8"
            style="line-height: 1.35"
          >
            <span class="text-grey-6">{{ quando(i) }}&nbsp;</span>
            <template v-if="partes(p)">
              {{ partes(p)[0] }}
              <router-link
                :to="`/negocio/${p.codnegocio}`"
                :class="corDoNegocio(p.negocio)"
                :style="p.negocio === 'cancelado' ? 'text-decoration: line-through' : ''"
                >{{ partes(p)[1] }}</router-link
              >
              {{ partes(p)[2] }}
            </template>
            <template v-else>{{ p.descricao }}</template>
            <span v-if="p.usuario" class="text-grey-6"> · {{ p.usuario }}</span>
            <q-tooltip>
              {{ formataTimestamp(p.hora) }}<template v-if="p.pdv"> · {{ p.pdv }}</template>
            </q-tooltip>
          </div>

          <!-- a mudança de situação e a etapa que falta -->
          <template v-else>
            <div
              class="text-body2 text-weight-medium"
              :class="{ 'text-grey-6': p.tipo === 'falta' && (!p.fazer || p.motivo) }"
              style="line-height: 1.3"
            >
              {{ p.nome }}
            </div>
            <div v-if="p.hora" class="text-caption text-grey-7" style="line-height: 1.35">
              {{ quando(i) }}
              <template v-if="partes(p)">
                · {{ partes(p)[0] }}
                <router-link
                  :to="`/negocio/${p.codnegocio}`"
                  :class="corDoNegocio(p.negocio)"
                  :style="p.negocio === 'cancelado' ? 'text-decoration: line-through' : ''"
                  >{{ partes(p)[1] }}</router-link
                >
                {{ partes(p)[2] }}
              </template>
              <template v-else-if="p.descricao"> · {{ p.descricao }}</template>
              <span v-if="p.usuario" class="text-grey-6"> · {{ p.usuario }}</span>
              <q-tooltip>
                {{ formataTimestamp(p.hora) }}<template v-if="p.pdv"> · {{ p.pdv }}</template>
              </q-tooltip>
            </div>

            <!-- a etapa que falta: o botão do que dá para fazer agora, ou por que não -->
            <q-btn
              v-if="p.tipo === 'falta' && p.fazer && !p.motivo"
              unelevated
              no-caps
              color="primary"
              size="sm"
              class="q-mt-xs"
              :label="p.acao"
              :disable="desabilitado"
              @click="tocar(p)"
            />
            <div
              v-else-if="p.tipo === 'falta' && p.motivo && !repete(i)"
              class="text-caption text-grey-6"
              style="line-height: 1.35"
            >
              {{ p.motivo }}
            </div>

            <!-- o último ponto: o que muda a situação de agora -->
            <div v-if="p.agora" class="q-mt-xs">
              <q-btn
                outline
                no-caps
                color="grey-7"
                size="sm"
                :icon="p.agora.icone"
                :label="p.agora.label"
                :disable="desabilitado || !!p.agora.motivo"
                @click="tocar(p.agora)"
              />
              <q-tooltip v-if="p.agora.motivo">{{ p.agora.motivo }}</q-tooltip>
            </div>
          </template>
        </div>
      </div>
    </div>
    <slot />
  </q-card>
</template>
