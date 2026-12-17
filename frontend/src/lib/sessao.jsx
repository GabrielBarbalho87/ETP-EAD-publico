// ============================================================
// sessao.jsx — QUEM ESTÁ LOGADO AGORA.
//
// Um monte de tela precisa saber a mesma coisa: quem entrou, se
// é aluno ou admin, e como sair. Passar essa informação de tela
// em tela na mão seria um inferno.
//
// Então a gente usa um "quadro de avisos" do React (Context):
// escreve num lugar só, e qualquer tela lê de onde estiver.
// ============================================================

import { createContext, useContext, useEffect, useState } from 'react'
import { api, guardarSessao, limparSessao, lerUsuario, lerToken, definirAoExpirar } from './api'
import { conferirEntradaDeDev } from './entradaDeDev'

const QuadroDeAvisos = createContext(null)

export function ProvedorDeSessao({ children }) {
  // Quem está logado. null = ninguém.
  //
  // A entrada de dev é conferida ANTES de ler a gaveta: se veio um
  // crachá de teste no endereço, ele já foi guardado e é ele que
  // vale. (Em produção esta linha não faz nada — ver entradaDeDev.)
  const [usuario, setUsuario] = useState(() => {
    conferirEntradaDeDev()
    return lerUsuario()
  })

  // "Ainda estou conferindo o crachá guardado."
  // Isso evita o piscar feio: sem essa espera, a pessoa que já
  // estava logada veria a tela de login por um instante antes de
  // o app perceber que ela tem crachá.
  const [conferindo, setConferindo] = useState(true)

  // ----------------------------------------------------------
  // AO ABRIR O APP: o crachá guardado ainda vale?
  //
  // O crachá fica no navegador e tem prazo. Se a pessoa deixou a
  // aba aberta a semana toda, ele pode ter vencido. Perguntar ao
  // servidor é a única forma de ter certeza.
  // ----------------------------------------------------------
  useEffect(() => {
    let cancelado = false

    async function conferir() {
      if (!lerToken()) {
        // Nem crachá tem: é só mostrar o login.
        if (!cancelado) setConferindo(false)
        return
      }

      try {
        const eu = await api.validar()
        if (!cancelado) setUsuario(eu)
      } catch {
        // Crachá vencido ou inválido. O api.js já limpou a gaveta.
        if (!cancelado) setUsuario(null)
      } finally {
        if (!cancelado) setConferindo(false)
      }
    }

    conferir()

    // Se a tela sumir no meio da conferida, a gente cancela — senão
    // o React reclama de estar mexendo em tela que não existe mais.
    return () => {
      cancelado = true
    }
  }, [])

  // ----------------------------------------------------------
  // O crachá pode vencer NO MEIO do uso (a pessoa ficou horas na
  // tela e clicou em algo). O api.js avisa aqui, e a gente
  // desloga na hora, em vez de deixar erro na tela.
  // ----------------------------------------------------------
  useEffect(() => {
    definirAoExpirar(() => setUsuario(null))
  }, [])

  async function entrar(dados) {
    const resposta = await api.login(dados)
    guardarSessao(resposta.token, resposta.user)
    setUsuario(resposta.user)
    return resposta.user
  }

  // A entrada pelo atalho "Minhas aulas" do Minhas Apostilas.
  // É o mesmo fim do entrar() — muda só como a pessoa provou quem
  // é: lá foi senha, aqui foi um passe que o outro sistema emitiu
  // e que o nosso servidor já conferiu com ele.
  async function entrarComPasse(passe) {
    const resposta = await api.entrarComPasse(passe)
    guardarSessao(resposta.token, resposta.user)
    setUsuario(resposta.user)
    return resposta.user
  }

  function sair() {
    // Avisa o servidor por educação, mas não espera a resposta:
    // sair tem que ser instantâneo, mesmo sem internet.
    api.post('/auth/logout').catch(() => {})
    limparSessao()
    setUsuario(null)
  }

  const valor = {
    usuario,
    conferindo,
    entrar,
    entrarComPasse,
    sair,
    ehAluno: usuario?.role === 'aluno',
    ehAdmin: usuario?.role === 'admin',
  }

  return <QuadroDeAvisos.Provider value={valor}>{children}</QuadroDeAvisos.Provider>
}

// O atalho que as telas usam: const { usuario, sair } = useSessao()
export function useSessao() {
  const valor = useContext(QuadroDeAvisos)
  if (!valor) {
    // Acontece se alguém usar useSessao fora do provedor. Melhor
    // estourar com mensagem clara do que devolver undefined e a
    // tela quebrar dez linhas depois, sem explicação.
    throw new Error('useSessao precisa estar dentro de <ProvedorDeSessao>')
  }
  return valor
}
