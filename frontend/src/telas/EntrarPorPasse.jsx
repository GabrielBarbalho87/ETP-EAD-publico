// ============================================================
// EntrarPorPasse.jsx — A CHEGADA DE QUEM VEIO DO MINHAS APOSTILAS.
//
// O aluno clicou em "Minhas aulas" lá no outro sistema e caiu
// aqui, trazendo um passe no endereço. Esta tela existe pra fazer
// uma coisa só: trocar esse passe por uma sessão e sumir.
//
// Na prática o aluno mal vê esta tela — ela aparece por um
// segundo, com o aviso de "entrando", e já vira a home das aulas.
// Ela só fica visível de verdade quando dá errado, e aí precisa
// explicar o que fazer.
//
// 🔒 LIMPA O ENDEREÇO ASSIM QUE USA. O passe morre no servidor
// depois do primeiro uso, mas deixá-lo escrito na barra do
// navegador é convite pra alguém copiar e colar num grupo achando
// que é "o link das aulas". Some do endereço, some do histórico
// do "voltar", e o que sobra é um endereço limpo.
// ============================================================

import { useEffect, useRef, useState } from 'react'
import { useNavigate, useSearchParams } from 'react-router-dom'
import { useSessao } from '../lib/sessao'
import { Icone } from '../componentes/Icone'
import '../estilos/passe.css'

export function EntrarPorPasse() {
  const [parametros] = useSearchParams()
  const navegar = useNavigate()
  const { entrarComPasse } = useSessao()

  const [erro, setErro] = useState('')

  // 🔒 Trava contra a segunda tentativa. Em desenvolvimento o React
  // monta cada tela DUAS vezes de propósito, e sem esta trava a
  // segunda montagem tentaria usar um passe que a primeira já
  // queimou — o aluno veria "acesso expirou" mesmo tendo dado tudo
  // certo. Vale a pena mesmo fora do modo de desenvolvimento.
  const jaTentou = useRef(false)

  useEffect(() => {
    if (jaTentou.current) return
    jaTentou.current = true

    const passe = parametros.get('passe') || ''

    if (!passe) {
      setErro('Este endereço não veio com um acesso válido.')
      return
    }

    // Tira o passe da barra de endereço antes mesmo de usar.
    window.history.replaceState(null, '', '/entrar')

    entrarComPasse(passe)
      .then(() => {
        // replace: true = o "voltar" do navegador NÃO traz o aluno
        // de volta pra esta tela (que não serve mais pra nada).
        navegar('/', { replace: true })
      })
      .catch((e) => {
        setErro(e?.message || 'Não foi possível entrar. Tente de novo pelo Minhas Apostilas.')
      })
  }, [parametros, entrarComPasse, navegar])

  if (erro) {
    return (
      <div className="passe-tela">
        <div className="passe-caixa">
          <span className="passe-icone passe-icone--erro" aria-hidden="true">
            <Icone nome="atencao" tamanho={28} />
          </span>

          <h1 className="passe-titulo">Não deu para entrar</h1>
          <p className="passe-texto">{erro}</p>

          <p className="passe-dica">
            Volte ao <strong>Minhas Apostilas</strong> e clique em
            {' '}<strong>“Minhas aulas”</strong> de novo. Cada acesso serve uma
            vez só — por isso um link antigo, ou recarregar esta página, não funciona.
          </p>

          <a className="passe-botao" href="https://minhasapostilas.etpeducacional.com.br">
            Ir para o Minhas Apostilas
          </a>

          {/* ⚠️ Aqui existia um "ou entrar com matrícula e senha".
              Saiu em 27/08/2026 junto com o login próprio do EAD:
              hoje ele levaria a pessoa pra uma tela que só diria,
              de novo, pra ir ao Minhas Apostilas. Dois caminhos
              pro mesmo lugar é o tipo de coisa que faz alguém
              achar que tentou tudo e nada funciona. */}
        </div>
      </div>
    )
  }

  return (
    <div className="passe-tela">
      <div className="passe-caixa">
        <span className="girando" />
        <h1 className="passe-titulo">Entrando nas suas aulas…</h1>
        <p className="passe-texto">Só um instante.</p>
      </div>
    </div>
  )
}
