// ============================================================
// Modal.jsx — A JANELA QUE ABRE POR CIMA.
//
// Usada pra cadastrar módulo, cadastrar aula, montar quiz e
// confirmar exclusão.
//
// Ela cuida de três coisas que quase sempre são esquecidas e que
// fazem a diferença pra quem usa teclado ou leitor de tela:
//   1. ESC fecha;
//   2. clicar no fundo escuro fecha;
//   3. a página de trás para de rolar enquanto a janela está
//      aberta (senão você rola o fundo sem querer).
// ============================================================

import { useEffect, useState, useRef } from 'react'
import { Icone } from './Icone'

export function Modal({ titulo, sub, largo = false, aoFechar, children }) {
  const caixaRef = useRef(null)

  useEffect(() => {
    function aoTeclar(e) {
      if (e.key === 'Escape') aoFechar()
    }

    document.addEventListener('keydown', aoTeclar)

    // Trava a rolagem do fundo.
    const rolagemAntiga = document.body.style.overflow
    document.body.style.overflow = 'hidden'

    // Põe o foco dentro da janela. Sem isso, quem navega por
    // teclado continuaria "preso" no botão lá atrás e não
    // alcançaria os campos sem sair da janela.
    caixaRef.current?.focus()

    return () => {
      document.removeEventListener('keydown', aoTeclar)
      document.body.style.overflow = rolagemAntiga
    }
  }, [aoFechar])

  return (
    <div
      className="modal-fundo"
      // Só fecha se o clique foi no FUNDO mesmo. Sem esta
      // conferência, arrastar o texto de dentro e soltar fora
      // fecharia a janela e perderia o que foi digitado.
      onClick={(e) => {
        if (e.target === e.currentTarget) aoFechar()
      }}
    >
      <div
        className={'modal' + (largo ? ' modal--largo' : '')}
        role="dialog"
        aria-modal="true"
        aria-label={titulo}
        tabIndex={-1}
        ref={caixaRef}
      >
        <div style={{ display: 'flex', alignItems: 'flex-start', gap: 12 }}>
          <div style={{ flex: 1, minWidth: 0 }}>
            <h2 className="modal__t">{titulo}</h2>
            {sub && <p className="modal__s" style={{ marginBottom: 0 }}>{sub}</p>}
          </div>

          <button className="acao" onClick={aoFechar} aria-label="Fechar">
            <Icone nome="x" tamanho={18} />
          </button>
        </div>

        <div style={{ marginTop: 18 }}>{children}</div>
      </div>
    </div>
  )
}

// ============================================================
// useConfirmacao — "TEM CERTEZA?"
//
// PROBLEMA QUE ISTO RESOLVE
// O confirm() do navegador funciona, mas trava a página inteira,
// não aceita a nossa cara, e no celular aparece com o endereço
// do site em cima, o que assusta.
//
// COMO USAR, na tela:
//   const confirmar = useConfirmacao()
//   const ok = await confirmar.perguntar({ titulo, texto, botao })
//   if (!ok) return
//   ...e pôr {confirmar.janela} no fim do JSX.
//
// O segredo é o "await": a função devolve uma promessa que só se
// resolve quando a pessoa clica. Assim quem chama escreve o
// código de cima pra baixo, como se fosse uma pergunta normal.
// ============================================================
export function useConfirmacao() {
  const [pedido, setPedido] = useState(null)

  function perguntar(opcoes) {
    return new Promise((responder) => {
      setPedido({ ...opcoes, responder })
    })
  }

  function fechar(resposta) {
    pedido?.responder(resposta)
    setPedido(null)
  }

  const janela = pedido ? (
    <Modal titulo={pedido.titulo} aoFechar={() => fechar(false)}>
      <p style={{ margin: 0, fontSize: 13.5, fontWeight: 600, color: 'var(--ink)', lineHeight: 1.5 }}>
        {pedido.texto}
      </p>

      <div className="modal__botoes">
        {/* Cancelar vem PRIMEIRO e é o mais fácil de acertar: numa
            janela de apagar, o caminho seguro tem que ser o mais
            cômodo. */}
        <button className="btn btn--outline" onClick={() => fechar(false)} autoFocus>
          Cancelar
        </button>
        <button
          className={pedido.perigo ? 'btn btn--primary' : 'btn btn--accent'}
          style={
            pedido.perigo
              ? { background: '#DC2626', borderColor: '#DC2626', color: '#fff' }
              : undefined
          }
          onClick={() => fechar(true)}
        >
          {pedido.botao ?? 'Confirmar'}
        </button>
      </div>
    </Modal>
  ) : null

  return { perguntar, janela }
}
