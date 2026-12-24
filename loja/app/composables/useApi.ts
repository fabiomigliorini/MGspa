import type { UseFetchOptions } from 'nuxt/app'

// O useFetch apontado para a API do Laravel (plugins/api.ts).
export function useApi<T>(
  url: string | (() => string),
  options?: UseFetchOptions<T>
) {
  return useFetch(url, {
    ...options,
    $fetch: useNuxtApp().$api as typeof $fetch
  })
}
