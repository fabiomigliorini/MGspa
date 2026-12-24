// A localização do celular: para pôr os setores em ordem de distância e, depois, para o
// "Já estou na loja" e para conferir o setor do link.

export interface Localizacao {
  latitude: number
  longitude: number
  precisao: number
}

// Recusa quando o cliente nega ou o celular não acha. maximumAge 0 pede a posição de agora:
// quem tocou longe e andou até a loja não pode receber a posição guardada de antes.
export function pegarLocalizacao(timeout = 15000, maximumAge = 0): Promise<Localizacao> {
  return new Promise((resolve, reject) => {
    if (!navigator.geolocation) {
      reject(new Error('sem localização'))
      return
    }
    navigator.geolocation.getCurrentPosition(
      p => resolve({
        latitude: p.coords.latitude,
        longitude: p.coords.longitude,
        precisao: p.coords.accuracy
      }),
      reject,
      { enableHighAccuracy: true, timeout, maximumAge }
    )
  })
}

// Metros entre dois pontos (haversine), a mesma conta da API.
export function distancia(lat1: number, lng1: number, lat2: number, lng2: number): number {
  const r = 6371000
  const rad = (g: number) => (g * Math.PI) / 180
  const a = Math.sin(rad(lat2 - lat1) / 2) ** 2
    + Math.cos(rad(lat1)) * Math.cos(rad(lat2)) * Math.sin(rad(lng2 - lng1) / 2) ** 2
  return Math.round(r * 2 * Math.atan2(Math.sqrt(a), Math.sqrt(1 - a)))
}
