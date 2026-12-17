// ============================================================
// avisos.js — 🔔 A BOLINHA DE "TEM NOVIDADE" NAS DÚVIDAS.
//
// 📌 10/09/2026. Escolha dela: o aviso é DENTRO da plataforma —
// uma bolinha com número no menu —, e não e-mail nem notificação
// de celular.
//
//   • ALUNO   → quantas respostas ele ainda não abriu;
//   • ESCOLA  → quantas dúvidas estão esperando resposta.
//
// Quem pergunta o número é a moldura (LayoutAluno / LayoutAdmin),
// em três momentos:
//   • ao montar a tela (ou seja, a cada troca de tela);
//   • a cada minuto, enquanto a aba do navegador está à vista;
//   • quando a pessoa volta pra aba.
//
// E num quarto, que é o que faz a bolinha apagar NA HORA: quando
// uma tela de dúvidas lê ou responde uma conversa, ela chama
// `avisarQueAsDuvidasMudaram()`. Sem isso o aluno abriria a
// resposta e a bolinha continuaria acesa por até um minuto — o
// que parece defeito.
// ============================================================

import { useEffect, useState } from 'react'
import { api } from './api'

const EVENTO = 'etp:duvidas-mudaram'
const UM_MINUTO = 60 * 1000

export function avisarQueAsDuvidasMudaram() {
  window.dispatchEvent(new Event(EVENTO))
}

// rota:  '/aluno/duvidas/avisos' ou '/duvidas/avisos'
// campo: qual número da resposta vira a bolinha
//
// Sem rota (null) não pergunta nada — é o caso da tela da aula,
// que esconde o menu e não teria onde mostrar a bolinha.
export function usarAvisoDeDuvidas(rota, campo) {
  const [numero, setNumero] = useState(0)

  useEffect(() => {
    if (!rota) return undefined
    let vivo = true

    function buscar() {
      api
        .get(rota)
        .then((r) => {
          if (vivo) setNumero(Number(r?.[campo] ?? 0))
        })
        // ⚠️ Falhar aqui NÃO pode quebrar a moldura: sem o número,
        // só não há bolinha.
        .catch(() => {})
    }

    // Aba escondida não pergunta: ninguém está olhando, e quando
    // a pessoa voltar o `visibilitychange` pergunta na hora.
    function aCadaMinuto() {
      if (document.visibilityState === 'visible') buscar()
    }

    buscar()
    const relogio = setInterval(aCadaMinuto, UM_MINUTO)
    document.addEventListener('visibilitychange', aCadaMinuto)
    window.addEventListener(EVENTO, buscar)

    return () => {
      vivo = false
      clearInterval(relogio)
      document.removeEventListener('visibilitychange', aCadaMinuto)
      window.removeEventListener(EVENTO, buscar)
    }
  }, [rota, campo])

  return numero
}

// "12" vira "9+": a bolinha é pequena, e daí pra cima o número
// exato não muda o que a pessoa vai fazer.
export function textoDaBolinha(n) {
  return n > 9 ? '9+' : String(n)
}
