<template>
  <MGLayout drawer>
    <template #tituloPagina> Pessoas </template>

    <template #content>
      <q-page>
        <div class="q-pa-md" style="max-width: 1086px; margin: auto">
          <!-- Loading inicial -->
          <div v-if="loading && sPessoa.arrPessoas.length === 0" class="row justify-center q-py-xl">
            <q-spinner color="primary" size="3em" />
          </div>

          <!-- Vazio -->
          <MgEmptyState v-else-if="sPessoa.arrPessoas.length === 0" icon="people">
            Nenhuma pessoa encontrada.
            <div class="text-caption q-mt-xs">Tente ajustar os filtros.</div>
          </MgEmptyState>

          <q-infinite-scroll v-else @load="scrollInfinito" :disable="loading" :offset="250">
            <q-card flat bordered>
              <q-list separator>
                <template v-for="linha in linhas" :key="linha.chave">
                  <!-- Faixa do grupo econômico, antes das pessoas dele -->
                  <q-item
                    v-if="linha.grupo"
                    clickable
                    :to="'/grupoeconomico/' + linha.grupo.codgrupoeconomico"
                    class="bg-grey-1"
                  >
                    <q-item-section avatar>
                      <!-- o avatar do grupo; sem imagem, o ícone de grupo -->
                      <MgAvatarGrupoEconomico
                        :codgrupoeconomico="linha.grupo.codgrupoeconomico"
                        size="40px"
                        class="bg-grey-3"
                      >
                        <q-icon name="groups" color="grey-7" size="22px" />
                      </MgAvatarGrupoEconomico>
                    </q-item-section>
                    <q-item-section>
                      <q-item-label class="text-caption text-weight-bold ellipsis">
                        {{ linha.grupo.grupoeconomico }}
                      </q-item-label>
                      <q-item-label class="text-caption text-grey-7 ellipsis">
                        Grupo econômico
                        <template v-if="linha.quantidade">
                          · {{ linha.quantidade }}
                          {{ linha.quantidade == 1 ? 'pessoa' : 'pessoas' }}
                        </template>
                      </q-item-label>
                    </q-item-section>
                    <!-- no celular a seta sai, como na linha da pessoa -->
                    <q-item-section side class="gt-xs">
                      <q-icon name="chevron_right" color="grey-5" />
                    </q-item-section>
                  </q-item>

                  <!-- Pessoa; a do grupo fica recuada embaixo da faixa -->
                  <q-item
                    v-else
                    clickable
                    :to="'/pessoa/' + linha.pessoa.codpessoa"
                    :class="linha.membro ? ($q.screen.lt.sm ? 'q-pl-lg' : 'q-pl-xl') : ''"
                  >
                    <q-item-section avatar>
                      <!-- a foto principal da pessoa; sem foto, o ícone de física ou jurídica -->
                      <MgAvatarPessoa
                        :codpessoa="linha.pessoa.codpessoa"
                        size="40px"
                        class="bg-grey-3"
                      >
                        <q-icon
                          :name="linha.pessoa.fisica ? 'person' : 'business'"
                          :color="linha.pessoa.fisica ? 'blue' : 'purple'"
                          size="22px"
                        />
                      </MgAvatarPessoa>
                    </q-item-section>

                    <q-item-section>
                      <!-- full-width: sem ela o navegador mede a altura com as colunas
                           estreitas e a linha fica mais alta que o conteúdo (TASK-177) -->
                      <div class="row items-start full-width">
                        <!-- Fantasia, com a razão social embaixo -->
                        <div class="q-pr-sm col-12 col-md-4">
                          <div
                            class="text-caption text-weight-bold ellipsis"
                            :class="
                              linha.pessoa.inativo ? 'text-strike text-grey-6' : 'text-primary'
                            "
                          >
                            {{ linha.pessoa.fantasia }}
                          </div>
                          <div class="text-caption text-grey-7 ellipsis">
                            {{ linha.pessoa.pessoa }}
                          </div>
                        </div>

                        <!-- CNPJ/CPF, com a IE embaixo -->
                        <div class="q-pr-sm col-6 col-md-2">
                          <div class="text-caption ellipsis">
                            {{ formataCnpjCpf(linha.pessoa.cnpj, linha.pessoa.fisica) }}
                          </div>
                          <div class="text-caption text-grey-7 ellipsis">
                            {{ linha.pessoa.ie }}
                          </div>
                        </div>

                        <!-- Cidade, com a rua e o bairro embaixo -->
                        <div class="q-pr-sm col-6 col-md-3">
                          <template v-if="linha.endereco">
                            <div class="text-caption ellipsis">
                              {{ linha.endereco.cidade }} / {{ linha.endereco.uf }}
                            </div>
                            <div class="text-caption text-grey-7 ellipsis">
                              {{ linha.endereco.endereco }}, {{ linha.endereco.numero
                              }}<template v-if="linha.endereco.complemento"
                                >, {{ linha.endereco.complemento }}</template
                              >
                              · {{ linha.endereco.bairro }}
                            </div>
                          </template>
                        </div>

                        <!-- Telefone, com o e-mail embaixo; no celular, os dois numa linha -->
                        <div class="q-pr-sm col-12 col-md-3">
                          <div class="text-caption ellipsis">
                            <template v-if="linha.telefone">
                              ({{ linha.telefone.ddd }})
                              {{ formataTelefone(linha.telefone.telefone, linha.telefone.tipo) }}
                            </template>
                            <span v-if="linha.email" class="xs text-grey-7">
                              <template v-if="linha.telefone"> · </template>{{ linha.email.email }}
                            </span>
                          </div>
                          <div v-if="linha.email" class="gt-xs text-caption text-grey-7 ellipsis">
                            {{ linha.email.email }}
                          </div>
                        </div>
                      </div>
                    </q-item-section>

                    <!-- no celular a seta sai: a largura vai para o CNPJ, e a linha toda abre -->
                    <q-item-section side class="gt-xs">
                      <q-icon name="chevron_right" color="grey-5" />
                    </q-item-section>
                  </q-item>
                </template>
              </q-list>
            </q-card>

            <template v-slot:loading>
              <div class="row justify-center q-my-md">
                <q-spinner-dots color="primary" size="40px" />
              </div>
            </template>
          </q-infinite-scroll>

          <!-- o respiro para o botão de nova pessoa não cobrir o fim da lista -->
          <div class="q-py-xl" />
        </div>

        <q-page-sticky
          position="bottom-right"
          :offset="[18, 18]"
          v-if="user.temPermissao('Publico')"
        >
          <q-btn fab icon="add" color="primary" :to="{ name: 'pessoanova' }">
            <q-tooltip anchor="center left" self="center right">Nova Pessoa</q-tooltip>
          </q-btn>
        </q-page-sticky>
      </q-page>
    </template>

    <!-- Menu Drawer personalizado filtro -->
    <template #drawer>
      <div class="q-pa-none q-pt-sm">
        <q-card flat>
          <q-list>
            <q-item-label header>
              Filtro Pessoa
              <q-btn
                icon="replay"
                @click="buscarPessoas()"
                flat
                dense
                round
                color="grey-7"
                no-caps
              />
            </q-item-label>
          </q-list>
        </q-card>
        <q-form @change="buscarPessoas()">
          <div class="q-pa-md q-gutter-md">
            <MgSelect
              outlined
              v-model="sPessoa.filtroPesquisa.fisica"
              label="Tipo Pessoa"
              :options="[
                { label: 'Pessoa Física', value: true },
                { label: 'Pessoa Jurídica', value: false },
              ]"
              map-options
              emit-value
              clearable
            />
            <MgInputValor
              v-model="sPessoa.filtroPesquisa.codpessoa"
              :decimals="0"
              :grouping="false"
              label="#"
              ref="codpessoa"
            />
            <MgInput
              outlined
              v-model="sPessoa.filtroPesquisa.pessoa"
              ref="pessoa"
              label="Pessoa"
              clearable
              autofocus
              unmasked-value
            />
            <MgInput
              outlined
              v-model="sPessoa.filtroPesquisa.cnpj"
              ref="cnpj"
              label="Cnpj/Cpf"
              unmasked-value
            />
            <MgInput outlined v-model="sPessoa.filtroPesquisa.email" ref="email" label="Email" />
            <MgInput
              outlined
              v-model="sPessoa.filtroPesquisa.fone"
              ref="fone"
              label="Fone"
              type="tel"
            />
            <SelectGrupoEconomico
              v-model="sPessoa.filtroPesquisa.codgrupoeconomico"
              label="Grupo Econômico"
              clearable
            >
            </SelectGrupoEconomico>
            <SelectCidade v-model="sPessoa.filtroPesquisa.codcidade" label="Cidade" clearable>
            </SelectCidade>
            <MgSelect
              outlined
              v-model="sPessoa.filtroPesquisa.inativo"
              label="Ativo / Inativo"
              :options="[
                { label: 'Ativos', value: 'A' },
                { label: 'Inativos', value: 'I' },
              ]"
              map-options
              emit-value
              clearable
            />

            <SelectFormaPagamento
              v-model="sPessoa.filtroPesquisa.codformapagamento"
              label="Forma Pagamento"
              clearable
            >
            </SelectFormaPagamento>
            <SelectGrupoCliente
              v-model="sPessoa.filtroPesquisa.codgrupocliente"
              label="Grupo Cliente"
              clearable
            >
            </SelectGrupoCliente>
          </div>
        </q-form>
      </div>
    </template>
  </MGLayout>
</template>

<script>
import MgInput from '@components/MgInput.vue'
import MgSelect from '@components/MgSelect.vue'
import MgInputValor from '@components/MgInputValor.vue'
import MgEmptyState from '@components/MgEmptyState.vue'
import MgAvatarPessoa from '@components/midia/MgAvatarPessoa.vue'
import MgAvatarGrupoEconomico from '@components/midia/MgAvatarGrupoEconomico.vue'
import { formataCnpjCpf, formataTelefone } from '@components/formatters'
import { ref, computed, onMounted, defineAsyncComponent, watch } from 'vue'
import { useQuasar } from 'quasar'
import { useRouter } from 'vue-router'
import { useAuthStore } from 'src/stores'
import { pessoaStore } from 'src/stores/pessoa'
import { debounce } from 'quasar'

export default {
  components: {
    MgInput,
    MgInputValor,
    MgSelect,
    MGLayout: defineAsyncComponent(() => import('layouts/MGLayout.vue')),
    SelectGrupoEconomico: defineAsyncComponent(
      () => import('@components/MgSelectGrupoEconomico.vue'),
    ),
    SelectCidade: defineAsyncComponent(() => import('@components/MgSelectCidade.vue')),
    SelectFormaPagamento: defineAsyncComponent(
      () => import('@components/MgSelectFormaPagamento.vue'),
    ),
    SelectGrupoCliente: defineAsyncComponent(() => import('@components/MgSelectGrupoCliente.vue')),
    MgEmptyState,
    MgAvatarPessoa,
    MgAvatarGrupoEconomico,
  },

  setup() {
    const $q = useQuasar()
    const router = useRouter()
    const user = useAuthStore()
    const sPessoa = pessoaStore()
    // A lista fica guardada na store: voltando para a tela com ela já carregada, o scroll
    // infinito começa liberado para buscar a página seguinte.
    const loading = ref(sPessoa.arrPessoas.length == 0)
    const filtro = ref([])

    const listapessoas = ref([])

    const buscarPessoas = debounce(async () => {
      $q.loadingBar.start()
      sPessoa.filtroPesquisa.page = 1
      try {
        await sPessoa.buscarPessoas()
        loading.value = false
        $q.loadingBar.stop()
        // lista vazia: a tela mostra o MgEmptyState no lugar da lista
      } catch (error) {
        console.log(error)
        $q.loadingBar.stop()
      }
    }, 500)

    watch(
      () => sPessoa.filtroPesquisa.codformapagamento,
      () => buscarPessoas(),
      { deep: true },
    )

    watch(
      () => sPessoa.filtroPesquisa.inativo,
      () => buscarPessoas(),
      { deep: true },
    )

    watch(
      () => sPessoa.filtroPesquisa.codgrupocliente,
      () => buscarPessoas(),
      { deep: true },
    )

    watch(
      () => sPessoa.filtroPesquisa.fisica,
      () => buscarPessoas(),
      { deep: true },
    )

    // A API manda as pessoas do mesmo grupo econômico juntas, na posição do nome do grupo
    // (TASK-317). Cada sequência de um grupo ganha a faixa dele antes das pessoas, que ficam
    // recuadas. O endereço é o da nota (o mesmo que o card mostrava); telefone e e-mail, os
    // primeiros da ordem.
    const linhas = computed(() => {
      const ret = []
      let grupoAnterior = null
      for (const pessoa of sPessoa.arrPessoas) {
        const codgrupo = pessoa.codgrupoeconomico || null
        if (codgrupo && codgrupo !== grupoAnterior) {
          ret.push({
            chave: 'g' + codgrupo + '-' + pessoa.codpessoa,
            grupo: pessoa.GrupoEconomico,
            quantidade: pessoa.quantidadegrupo,
          })
        }
        ret.push({
          chave: 'p' + pessoa.codpessoa,
          pessoa,
          membro: !!codgrupo,
          endereco: (pessoa.PessoaEnderecoS || []).find((e) => e.nfe) || null,
          telefone: pessoa.PessoaTelefoneS?.[0] || null,
          email: pessoa.PessoaEmailS?.[0] || null,
        })
        grupoAnterior = codgrupo
      }
      return ret
    })

    onMounted(async () => {
      // Antes de buscar: o filtro vem do localStorage e pode estar corrompido (ver store).
      sPessoa.sanearFiltroPesquisa()
      if (sPessoa.arrPessoas.length == 0) {
        buscarPessoas()
      }
      // O SelectCidade resolve o label do codcidade sozinho (via v1/select/cidade/{id}).
    })

    return {
      model: ref(null),
      listapessoas,
      filtro,
      user,
      router,
      buscarPessoas,
      sPessoa,
      loading,
      linhas,
      formataCnpjCpf,
      formataTelefone,
      async scrollInfinito(index, done) {
        loading.value = true
        $q.loadingBar.start()
        sPessoa.filtroPesquisa.page++
        const ret = await sPessoa.buscarPessoas()
        loading.value = false
        $q.loadingBar.stop()
        if (ret.data.data.length == 0) {
          loading.value = true
        }
        await done()
      },
    }
  },
}
</script>
