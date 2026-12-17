// ============================================================
// apostilas.js — O ENDEREÇO DO MINHAS APOSTILAS.
//
// Quem usa: o botão "Voltar para Apostilas" do ALUNO (no
// cabeçalho, desde 02/09/2026) e, desde 10/09/2026, o do PAINEL
// DA ESCOLA (no pé do menu). Mora aqui, e não dentro de uma das
// molduras, justamente porque as duas precisam dele.
//
// O endereço vem do SERVIDOR, pela rota `/onde-entrar`. Assim ele
// aponta para o lugar certo em cada máquina — produção no
// servidor, localhost em quem desenvolve — sem ninguém ter que
// lembrar de trocar antes de publicar.
//
// Vazio = a ponte não está configurada, e aí o botão simplesmente
// não aparece. Melhor nenhum botão do que um que não leva a lugar
// nenhum.
// ============================================================

import { useEffect, useState } from 'react'
import { api } from './api'

// Buscado UMA vez por carregamento da página, e não a cada troca
// de tela: o endereço não muda no meio da sessão.
let promessaDoEndereco = null

export function usarEnderecoDasApostilas() {
  const [url, setUrl] = useState('')

  useEffect(() => {
    let vivo = true

    if (!promessaDoEndereco) {
      // ⚠️ Falhar aqui NÃO pode quebrar a moldura: a pessoa veio
      // fazer outra coisa. Sem endereço, só não há botão.
      promessaDoEndereco = api.ondeEntrar().catch(() => ({ apostilas_url: '' }))
    }

    promessaDoEndereco.then((r) => {
      if (vivo) setUrl(r?.apostilas_url ?? '')
    })

    return () => {
      vivo = false
    }
  }, [])

  return url
}
