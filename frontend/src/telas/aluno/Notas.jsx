// ============================================================
// Notas.jsx — A ABA "NOTAS" DO ALUNO.
//
// Quanto ele tirou em cada exercício, e a média.
//
// Usa a MESMA rota da aba Exercícios (/aluno/exercicios): é a
// mesma lista, muda só o que a tela destaca. Duas rotas quase
// iguais viram, um dia, duas médias diferentes.
//
// ⚠️ A nota que vale é a MELHOR das tentativas. O aluno faz cada
// exercício NO MÁXIMO 2 VEZES (direção, 27/08/2026 — antes era à
// vontade).
// Isso está escrito na tela: nota que aparece sem explicação vira
// dúvida na secretaria.
// ============================================================

import { useEffect, useState } from 'react'
import { useNavigate } from 'react-router-dom'
import { api } from '../../lib/api'
import { LayoutAluno } from '../../componentes/LayoutAluno'
import { Icone } from '../../componentes/Icone'
import { formatarNota } from './Exercicios'
import '../../estilos/aluno-listas.css'

export function Notas() {
  const navegar = useNavigate()

  const [dados, setDados] = useState(null)
  const [carregando, setCarregando] = useState(true)
  const [erro, setErro] = useState('')

  useEffect(() => {
    let cancelado = false

    api
      .get('/aluno/exercicios')
      .then((r) => {
        if (!cancelado) setDados(r)
      })
      .catch((e) => {
        if (!cancelado) setErro(e.message)
      })
      .finally(() => {
        if (!cancelado) setCarregando(false)
      })

    return () => {
      cancelado = true
    }
  }, [])

  if (carregando) {
    return (
      <LayoutAluno titulo="Minhas notas">
        <div className="carregando-centro">
          <span className="girando" />
        </div>
      </LayoutAluno>
    )
  }

  const resumo = dados?.resumo
  const respondidos = (dados?.exercicios ?? []).filter((e) => e.minha_melhor_nota !== null)
  const faltando = (dados?.exercicios ?? []).filter(
    (e) => e.minha_melhor_nota === null && e.liberado,
  )

  return (
    <LayoutAluno titulo="Minhas notas" sub="a melhor nota de cada exercício">
      {erro && (
        <div className="recado-erro" role="alert">
          <Icone nome="atencao" tamanho={18} />
          <span>{erro}</span>
        </div>
      )}

      {/* ---------- A MÉDIA ---------- */}
      <section className="nota-media">
        <div className="nota-media__n">
          {resumo?.media !== null && resumo?.media !== undefined
            ? formatarNota(resumo.media)
            : '—'}
        </div>
        <div className="nota-media__r">
          {resumo?.respondidos > 0 ? (
            <>
              sua média em {resumo.respondidos}{' '}
              {resumo.respondidos === 1 ? 'exercício respondido' : 'exercícios respondidos'}
            </>
          ) : (
            'você ainda não respondeu nenhum exercício'
          )}
        </div>
      </section>

      {/* ---------- O QUE JÁ FOI RESPONDIDO ---------- */}
      {respondidos.length > 0 && (
        <section className="card">
          <div className="card__head">
            <span className="card__title">Respondidos</span>
          </div>

          <div>
            {respondidos.map((ex) => {
              // ⚠️ 2 tentativas por exercício (direção, 27/08/2026).
              // Quem já usou as duas continua vendo a nota, mas o
              // item não leva mais ao exercício: ele só levaria a um
              // erro. Vira uma linha de leitura, não um botão.
              const acabou = ex.pode_refazer === false

              const dentro = (
                <>
                  <span className="item__nota">{formatarNota(ex.minha_melhor_nota)}</span>

                  <div style={{ minWidth: 0 }}>
                    <div className="item__t">{ex.titulo}</div>
                    <div className="item__s">
                      Módulo {ex.modulo.numero} · de {formatarNota(ex.nota_maxima)} ·{' '}
                      {ex.minhas_tentativas}
                      {ex.tentativas_max > 0 ? ` de ${ex.tentativas_max}` : ''}{' '}
                      {ex.minhas_tentativas === 1 && ex.tentativas_max <= 0
                        ? 'tentativa'
                        : 'tentativas'}
                    </div>
                  </div>

                  <span className="etiqueta">{acabou ? 'concluído' : 'refazer'}</span>
                </>
              )

              return acabou ? (
                <div className="item" key={ex.id}>{dentro}</div>
              ) : (
                <button
                  className="item item--clicavel"
                  key={ex.id}
                  onClick={() => navegar('/exercicio/' + ex.id)}
                >
                  {dentro}
                </button>
              )
            })}
          </div>

          <div className="card__body">
            <span className="dica">
              Cada exercício pode ser feito 2 vezes. Vale sempre a sua melhor nota.
            </span>
          </div>
        </section>
      )}

      {/* ---------- O QUE AINDA FALTA ---------- */}
      {faltando.length > 0 && (
        <section className="card">
          <div className="card__head">
            <span className="card__title">Ainda sem nota</span>
          </div>

          <div>
            {faltando.map((ex) => (
              <button
                className="item item--clicavel"
                key={ex.id}
                onClick={() => navegar('/exercicio/' + ex.id)}
              >
                <span className="item__icone">
                  <Icone nome="exercicio" tamanho={18} />
                </span>

                <div style={{ minWidth: 0 }}>
                  <div className="item__t">{ex.titulo}</div>
                  <div className="item__s">Módulo {ex.modulo.numero} · ainda não respondido</div>
                </div>

                <span className="etiqueta">fazer</span>
              </button>
            ))}
          </div>
        </section>
      )}

      {respondidos.length === 0 && faltando.length === 0 && (
        <section className="card">
          <div className="card__body">
            <p className="admin-vazio" style={{ padding: '26px 10px' }}>
              Quando você responder um exercício, a nota aparece aqui.
            </p>
          </div>
        </section>
      )}
    </LayoutAluno>
  )
}
