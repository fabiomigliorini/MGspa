// A localização do celular para o "Já estou na loja", para conferir o setor do link e para pôr
// os setores da página inicial em ordem de distância (TASK-324).

// { latitude, longitude, precisao }; recusa quando o cliente nega ou o celular não acha.
// O "Já estou na loja" pede a posição de agora (maximumAge 0): quem tocou longe e andou até a
// loja não pode receber a posição guardada de antes.
export const pegarLocalizacao = (timeout = 15000, maximumAge = 0) =>
  new Promise((resolve, reject) => {
    if (!navigator.geolocation) {
      reject(new Error('sem localização'))
      return
    }
    navigator.geolocation.getCurrentPosition(
      (p) =>
        resolve({
          latitude: p.coords.latitude,
          longitude: p.coords.longitude,
          precisao: p.coords.accuracy,
        }),
      reject,
      { enableHighAccuracy: true, timeout, maximumAge },
    )
  })

// metros entre dois pontos (haversine), a mesma conta da API
export const distancia = (lat1, lng1, lat2, lng2) => {
  const r = 6371000
  const rad = (g) => (g * Math.PI) / 180
  const a =
    Math.sin(rad(lat2 - lat1) / 2) ** 2 +
    Math.cos(rad(lat1)) * Math.cos(rad(lat2)) * Math.sin(rad(lng2 - lng1) / 2) ** 2
  return Math.round(r * 2 * Math.atan2(Math.sqrt(a), Math.sqrt(1 - a)))
}

export const formataDistancia = (metros) =>
  metros < 1000
    ? `${metros} m`
    : `${(metros / 1000).toLocaleString('pt-BR', { maximumFractionDigits: 1 })} km`
