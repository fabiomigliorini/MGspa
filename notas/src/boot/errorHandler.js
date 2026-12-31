import { defineBoot } from '#q-app/wrappers'
import { instalarErrorHandler } from '@components/errorHandler'

// O aviso de erro inesperado mora em @components (TASK-383); aqui só se instala
export default defineBoot(({ app }) => instalarErrorHandler(app))
