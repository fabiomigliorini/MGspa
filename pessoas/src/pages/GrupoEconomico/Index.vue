<script setup>
import MgInput from '@components/MgInput.vue'
import { ref, onMounted } from 'vue'
import { useQuasar, debounce } from 'quasar'
import { useRouter } from 'vue-router'
import { GrupoEconomicoStore } from 'stores/GrupoEconomico'
import { useAuthStore } from '@components/auth/authStore'
import MGLayout from 'layouts/MGLayout.vue'

const $q = useQuasar()
const router = useRouter()
const sPessoa = GrupoEconomicoStore()
// a lista fica guardada: com ela já carregada, a rolagem começa liberada
const loading = ref(sPessoa.arrGrupos.length == 0)
const user = useAuthStore()

const buscarGrupos = debounce(async () => {
  loading.value = true
  $q.loadingBar.start()
  try {
    await sPessoa.buscaGrupos()
    if (sPessoa.arrGrupos.length == 0) {
      $q.notify({
        color: 'red-5',
        textColor: 'white',
        icon: 'warning',
        message: 'Nenhum Registro encontrado',
      })
    }
  } catch (error) {
    console.log(error)
  } finally {
    loading.value = false
    $q.loadingBar.stop()
  }
}, 500)

const scrollGrupo = async (index, done) => {
  $q.loadingBar.start()
  try {
    await sPessoa.buscaGrupos(true)
  } catch (error) {
    console.log(error)
  } finally {
    $q.loadingBar.stop()
    done()
  }
}

const novoGrupo = () => {
  $q.dialog({
    title: 'Novo Grupo Econômico',
    prompt: { model: '', type: 'text' },
    cancel: { label: 'Cancelar', color: 'grey-8', flat: true },
    ok: { label: 'Salvar', color: 'primary', flat: true },
  }).onOk(async (grupoeconomico) => {
    const ret = await sPessoa.novoGrupoEconomico(grupoeconomico)
    if (ret.data.data) {
      $q.notify({
        color: 'green-5',
        textColor: 'white',
        icon: 'done',
        message: 'Grupo Criado!',
      })
      router.push('/grupoeconomico/' + ret.data.data.codgrupoeconomico)
    }
  })
}

const pessoasOrdenadas = (pessoas) => {
  if (!pessoas) return []
  return [...pessoas].sort((a, b) =>
    (a.fantasia || '').localeCompare(b.fantasia || '', 'pt-BR', { sensitivity: 'base' }),
  )
}

onMounted(() => {
  if (sPessoa.arrGrupos.length == 0) {
    buscarGrupos()
  }
})
</script>

<template>
  <MGLayout drawer>
    <template #tituloPagina> Grupo Econômico </template>

    <template #content>
      <q-infinite-scroll
        @load="scrollGrupo"
        :disable="loading || !sPessoa.temMaisGrupos"
        style="min-height: 100vh"
      >
        <div class="row q-pa-md q-col-gutter-md">
          <div
            class="col-md-4 col-sm-6 col-xs-12 col-lg-3 col-xl-2"
            v-for="grupoEconomico in sPessoa.arrGrupos"
            :key="grupoEconomico.codgrupoeconomico"
          >
            <router-link
              :to="'/grupoeconomico/' + grupoEconomico.codgrupoeconomico"
              class="link-card"
            >
              <q-card bordered flat class="cursor-pointer full-height">
                <q-badge v-if="grupoEconomico.inativo" color="red" floating label="Inativo" />
                <q-card-section class="text-grey-9 text-overline">
                  <div class="flex items-center" style="height: 3rem">
                    <div class="ellipsis-2-lines titulo-grupo">
                      {{ grupoEconomico.grupoeconomico }}
                    </div>
                  </div>
                </q-card-section>

                <!-- PESSOAS DO GRUPO -->
                <q-list class="lista-pessoas">
                  <template
                    v-for="pessoa in pessoasOrdenadas(grupoEconomico.PessoasdoGrupo)"
                    :key="pessoa.codpessoa"
                  >
                    <q-separator inset />
                    <q-item>
                      <q-item-section side>
                        <q-icon :name="pessoa.fisica ? 'person' : 'business'" color="grey" />
                      </q-item-section>
                      <q-item-section>
                        <q-item-label class="ellipsis text-caption">
                          {{ pessoa.fantasia }}
                        </q-item-label>
                      </q-item-section>
                    </q-item>
                  </template>
                  <q-item v-if="!grupoEconomico.PessoasdoGrupo?.length">
                    <q-item-section>
                      <q-item-label class="text-caption text-grey"> Nenhuma pessoa </q-item-label>
                    </q-item-section>
                  </q-item>
                </q-list>

                <template v-if="grupoEconomico.observacoes">
                  <q-separator inset />
                  <q-card-section class="q-pt-sm q-pb-sm">
                    <div class="text-caption text-grey ellipsis">
                      {{ grupoEconomico.observacoes }}
                    </div>
                  </q-card-section>
                </template>
              </q-card>
            </router-link>
          </div>
        </div>
      </q-infinite-scroll>

      <q-page-sticky
        position="bottom-right"
        :offset="[18, 18]"
        v-if="user.temPermissao('Financeiro')"
      >
        <q-fab icon="add" direction="up" color="accent" @click="novoGrupo()" />
      </q-page-sticky>
    </template>

    <template #drawer>
      <div class="q-pa-none q-pt-sm">
        <q-card flat>
          <q-list>
            <q-item-label header>
              Filtro Grupo Econômico
              <q-btn
                icon="replay"
                @click="buscarGrupos()"
                flat
                dense
                round
                color="grey-7"
                no-caps
              />
            </q-item-label>
          </q-list>
        </q-card>
        <div class="q-pa-md q-gutter-md">
          <MgInput
            outlined
            v-model="sPessoa.filtroGrupoPesquisa.nome"
            label="Nome"
            @change="buscarGrupos()"
          />
        </div>
      </div>
    </template>
  </MGLayout>
</template>

<style scoped>
.link-card {
  text-decoration: none;
  color: inherit;
}

.titulo-grupo {
  line-height: 1.3;
  font-size: 1rem;
}

.razao-social {
  text-transform: none;
}

.lista-pessoas {
  max-height: 200px;
  overflow-y: auto;
}
</style>
