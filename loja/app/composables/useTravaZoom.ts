// O quadro de assinatura e o editor de fotos ocupam a tela inteira e vivem do dedo: enquanto um
// deles está aberto, a página volta a 100% e o zoom com dois dedos fica travado. Fechou, o zoom
// da página volta a ser livre (o viewport do app.vue)
export function useTravaZoom(travado: MaybeRefOrGetter<boolean>) {
  useHead({
    meta: computed(() => toValue(travado)
      ? [{ name: 'viewport', content: 'width=device-width, initial-scale=1, maximum-scale=1, user-scalable=no' }]
      : [])
  })
}
