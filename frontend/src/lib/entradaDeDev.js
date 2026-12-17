// ============================================================
// entradaDeDev.js — A PORTA DOS FUNDOS DO DESENVOLVIMENTO.
//
// PROBLEMA QUE ISTO RESOLVE
// Pra entrar como ALUNO é preciso uma matrícula de verdade do
// Sponte. Enquanto a gente monta as telas, isso trava o trabalho:
// não dá pra ficar usando a matrícula de um aluno real só pra
// conferir se um cadeado apareceu no lugar certo.
//
// Então existe este atalho: um crachá de teste gerado no seu
// computador entra pelo endereço, assim:
//   http://localhost:5173/#dev-token=eyJhbGci...
//
// 🔒 POR QUE ISTO NÃO É UM BURACO DE SEGURANÇA
//
// 1. O código some do site publicado. O "import.meta.env.DEV" é
//    verdadeiro só enquanto você roda "npm run dev". Quando roda
//    "npm run build", ele vira falso e o Vite APAGA este trecho
//    inteiro do arquivo final — não fica nem comentado.
//
// 2. Mesmo que ficasse, não adiantaria nada: isto aqui não CRIA
//    crachá nenhum, só guarda um que já existe. E crachá só vale
//    se estiver assinado com a chave secreta do servidor, que
//    fica no config.php e nunca sai de lá. Sem a chave, o
//    servidor recusa qualquer coisa colada aqui.
//
// Ou seja: isto é conveniência de trabalho, não uma porta.
// ============================================================

import { guardarSessao } from './api'

export function conferirEntradaDeDev() {
  // No site publicado esta função inteira deixa de existir.
  if (!import.meta.env.DEV) return false

  // O pedaço do endereço depois do "#".
  const marca = window.location.hash
  if (!marca.startsWith('#dev-token=')) return false

  const token = marca.slice('#dev-token='.length)
  if (!token) return false

  // Um crachá tem três partes separadas por ponto. Se não tiver,
  // nem tenta — provavelmente é um endereço copiado pela metade.
  const partes = token.split('.')
  if (partes.length !== 3) {
    console.warn('[dev] O crachá colado no endereço não tem cara de crachá.')
    return false
  }

  try {
    // O miolo do crachá é o "quem é você", escrito em base64.
    // A gente lê só pra saber o nome de quem entrou — quem
    // CONFERE se o crachá é legítimo é sempre o servidor.
    const miolo = JSON.parse(atob(partes[1].replace(/-/g, '+').replace(/_/g, '/')))

    guardarSessao(token, miolo.user)

    // Limpa o crachá do endereço, pra ele não ficar no histórico
    // do navegador nem aparecer se alguém tirar print da tela.
    window.history.replaceState(null, '', window.location.pathname)

    console.info('[dev] Entrou como:', miolo.user?.nome ?? '(sem nome)')
    return true
  } catch (e) {
    console.warn('[dev] Não consegui ler o crachá colado no endereço.', e)
    return false
  }
}
