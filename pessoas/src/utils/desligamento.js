import { formataData } from '@components/formatters'

// O motivo do aviso laranja de quem saiu com o usuário ainda ativo (TASK-99): recebe o
// { rescisao, pessoainativo } que o servidor monta (UsuarioService::desligamento). É a frase do
// AvisoDesligamento e a do ícone na lista do grupo (TASK-360).
export function motivoDesligamento(d) {
  if (d?.rescisao && d?.pessoainativo) {
    return `Colaborador desligado em ${formataData(d.rescisao)} e cadastro inativo`
  }
  if (d?.rescisao) return `Colaborador desligado em ${formataData(d.rescisao)}`
  return `Cadastro da pessoa inativo desde ${formataData(d?.pessoainativo)}`
}
