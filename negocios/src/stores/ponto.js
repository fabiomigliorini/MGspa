import { defineStore } from 'pinia'
import { api } from 'src/services/api'

// Bater o ponto no aparelho da loja (TASK-313): as chamadas são só do dispositivo (o uuid vai
// no X-Pdv pelo interceptor), sem ninguém logado.
export const pontoStore = defineStore('ponto', {
  state: () => ({
    aparelho: null,
    // hora do servidor - hora do aparelho, em ms: o relógio da tela é o do servidor
    diferenca: 0,
    salvando: false,
  }),

  actions: {
    async carregarAparelho() {
      const antes = Date.now()
      const { data } = await api.get('v1/ponto/aparelho')
      const depois = Date.now()
      this.aparelho = data.data
      this.diferenca = data.data.agora - Math.round((antes + depois) / 2)
      return this.aparelho
    },

    // A foto da câmera vai para o servidor reconhecer (TASK-396): devolve { codcolaborador,
    // codpessoa, nome, semelhanca, foto, desafio, gesto, segundos }, ou 404 (não reconheceu) ou
    // 422 com o motivo (afastar, vivo, semrosto) e a mensagem para a pessoa
    async reconhecer(foto) {
      const form = new FormData()
      form.append('foto', foto, 'rosto.jpg')
      const { data } = await api.post('v1/ponto/aparelho/reconhecimento', form)
      return data.data
    },

    // uma foto do gesto do desafio: { conferido: true }, ou 422 com o que falta (motivo gesto)
    async gesto(desafio, foto) {
      const form = new FormData()
      form.append('desafio', desafio)
      form.append('foto', foto, 'gesto.jpg')
      const { data } = await api.post('v1/ponto/aparelho/gesto', form)
      return data.data
    },

    // bate pelo rosto, com o desafio do gesto conferido
    async bater({ desafio, latitude, longitude, precisao }) {
      this.salvando = true
      try {
        const { data } = await api.post('v1/ponto/aparelho/batida', {
          desafio,
          latitude,
          longitude,
          precisao,
        })
        return data.data
      } finally {
        this.salvando = false
      }
    },

    async baterComSenha({ usuario, senha, foto, latitude, longitude, precisao }) {
      this.salvando = true
      try {
        const form = new FormData()
        form.append('usuario', usuario)
        form.append('senha', senha)
        // sem câmera, vai sem a foto: a API aceita e avisa o RH na ocorrência
        if (foto) form.append('foto', foto, 'batida.jpg')
        if (latitude != null) form.append('latitude', latitude)
        if (longitude != null) form.append('longitude', longitude)
        if (precisao != null) form.append('precisao', precisao)
        const { data } = await api.post('v1/ponto/aparelho/batida-senha', form)
        return data.data
      } finally {
        this.salvando = false
      }
    },
  },
})
