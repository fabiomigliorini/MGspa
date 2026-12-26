#!/usr/bin/env bash
#
# Deploy do MGspa.
#
# Traz o codigo, atualiza as dependencias, recria os caches da API, builda os
# frontends e reinicia a fila.
#
# Uso:
#   ./deploy.sh                          pergunta etapa por etapa
#   ./deploy.sh -git -optimize -negocios roda so essas, sem perguntar
#   ./deploy.sh -tudo                    roda todas, sem perguntar
#
# Etapas: -git -composer -optimize -fila e o nome de cada app (-agro,
# -atendimento, -contas, -estoque, -loja, -negocios, -notas, -pessoas, -quasar).
# Rodam sempre na ordem abaixo, qualquer que seja a ordem digitada.
#
# A ordem nao e arbitraria:
#   git pull          -> traz o codigo novo
#   composer install  -> ajusta o vendor pro codigo novo
#   optimize          -> cacheia ja com o codigo e o vendor finais
#   queue:restart     -> workers sobem lendo o cache novo; fecha o backend
#   builds            -> frontends, que nao dependem de nada acima
#
set -euo pipefail

ROOT_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)"

# project:service-name (nome do service no docker compose)
PROJECTS=(
  "agro:agro"
  "atendimento:atendimento"
  "contas:contas"
  "estoque:estoque"
  "loja:loja"
  "negocios:negocios"
  "notas:notas"
  "pessoas:pessoas"
  "quasar:quasar-mgspa"
)

ETAPAS=(git composer optimize fila)
for entry in "${PROJECTS[@]}"; do
  ETAPAS+=("${entry%%:*}")
done

# ----------------------------------------------------- Linha de comando
# Sem opcao nenhuma, ESCOLHIDAS fica vazio e o script pergunta cada etapa.
declare -A ESCOLHIDAS=()

uso() {
  echo "Uso: $0 [-tudo]$(printf ' [-%s]' "${ETAPAS[@]}")" >&2
  echo "Sem opcao, pergunta etapa por etapa." >&2
}

for arg in "$@"; do
  nome="${arg#-}"
  if [[ "$arg" != -* ]]; then
    echo "Opcao sem o '-': $arg" >&2
    uso
    exit 1
  fi
  if [[ "$nome" == "tudo" ]]; then
    for e in "${ETAPAS[@]}"; do
      ESCOLHIDAS[$e]=1
    done
    continue
  fi
  valida=false
  for e in "${ETAPAS[@]}"; do
    [[ "$e" == "$nome" ]] && valida=true
  done
  if ! $valida; then
    echo "Etapa desconhecida: $arg" >&2
    uso
    exit 1
  fi
  ESCOLHIDAS[$nome]=1
done

titulo() {
  echo ""
  echo "=========================================="
  echo ">>> $1"
  echo "=========================================="
}

# Retorna 0 (executa) com Enter, s ou sim. Qualquer outra coisa pula.
# Sempre usado dentro de `if`, entao o return 1 nao dispara o `set -e`.
confirma() {
  local resp
  read -r -p ">>> $1  Executar? [S/n] " resp
  case "$resp" in
    ''|[sS]|[sS][iI][mM]) return 0 ;;
    *) echo "    ...pulado." ; return 1 ;;
  esac
}

# etapa NOME TITULO PERGUNTA
# Com opcoes na linha de comando, executa so as escolhidas, sem perguntar
# (as outras nem aparecem). Sem opcao, mostra o titulo e pergunta.
etapa() {
  if (( ${#ESCOLHIDAS[@]} > 0 )); then
    [[ -n "${ESCOLHIDAS[$1]:-}" ]] || return 1
    titulo "$2"
    return 0
  fi
  titulo "$2"
  confirma "$3"
}

# ----------------------------------------------------------------- Codigo
if etapa git "Git — traz o codigo do origin/master" "git pull em $ROOT_DIR"; then
  cd "$ROOT_DIR"
  git pull
fi

# ----------------------------------------------------------- Dependencias
# Roda como root de proposito: o vendor/ pertence ao root, e como 82:82
# falharia ao escrever. Substitui arquivos com o PHP-FPM no ar, entao
# rode fora do pico — uma requisicao pode pegar o vendor pela metade.
if etapa composer "Composer — dependencias do backend" "composer install"; then
  docker exec mgspa-api composer install --no-interaction --prefer-dist --optimize-autoloader
fi

# ------------------------------------------------------------------- API
if etapa optimize "API — caches (config, rotas, views, eventos)" "php artisan optimize"; then
  # -u 82:82 = usuario do app (mesmo dos containers scheduler e worker).
  # Sem isso os arquivos de cache ficam com dono root.
  docker exec -u 82:82 mgspa-api php artisan optimize
fi

# ----------------------------------------------------------------- Fila
# Logo apos o optimize: os workers precisam do cache novo, mas nao tem
# relacao nenhuma com os builds dos frontends. Deixar pro fim manteria os
# 16 workers com codigo velho durante os minutos de build.
if etapa fila "Fila — reinicia os workers" "queue:restart no mglara e na api"; then
  docker exec mglara-mglara-1 php artisan queue:restart
  # O sinal vai pro Redis e as 16 replicas (api-worker-N) escutam —
  # basta rodar uma vez no container da api.
  docker exec mgspa-api php artisan queue:restart
fi

# ------------------------------------------------------------ Frontends
for entry in "${PROJECTS[@]}"; do
  project="${entry%%:*}"
  service="${entry##*:}"

  # A loja e' Nuxt: o container roda o servidor do Nuxt (docker-compose.prod.yml), que so'
  # le' o build novo depois de reiniciar.
  if [[ "$project" == "loja" ]]; then
    build="npm i && npm run build"
  else
    build="npm i && quasar build -m pwa"
  fi

  if etapa "$project" "Build: $project  (service: $service)" "$build"; then
    cd "$ROOT_DIR/$project"
    docker compose exec -T "$service" \
      sh -c "cd /opt/www/MGspa/$project && $build"
    if [[ "$project" == "loja" ]]; then
      docker compose restart "$service"
    fi
    echo ">>> [$project] finalizado."
  fi
done

titulo "Deploy concluído"
