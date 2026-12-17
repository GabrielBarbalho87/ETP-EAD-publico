// ============================================================
// ConferirCertificado.jsx — A PÁGINA PÚBLICA (25/11/2026).
//
// minhasaulas.etpeducacional.com.br/certificado/XXXX-XXXX-XXXX
//
// É o endereço impresso no certificado. Quem abre é a empresa (ou
// a escola seguinte) que recebeu o papel do aluno e quer saber se é
// verdadeiro — por isso funciona SEM LOGIN, logado ou não.
//
// 🔒 Mostra só o que está impresso no papel. Matrícula e nota não
// saem do servidor por esta rota.
// ============================================================

import { useEffect, useState } from 'react'
import { useNavigate, useParams } from 'react-router-dom'
import { api } from '../lib/api'
import { Icone } from '../componentes/Icone'
import logoEtp from '../assets/logo-etp.png'
import '../estilos/certificado.css'

export function ConferirCertificado() {
  const { codigo: codigoDaUrl } = useParams()
  const navegar = useNavigate()

  const [digitado, setDigitado] = useState(codigoDaUrl ?? '')
  const [dados, setDados] = useState(null)
  const [erro, setErro] = useState('')
  const [carregando, setCarregando] = useState(Boolean(codigoDaUrl))

  useEffect(() => {
    if (!codigoDaUrl) {
      setDados(null)
      setErro('')
      setCarregando(false)
      return
    }
    let cancelado = false
    setCarregando(true)
    setErro('')
    api
      .get('/certificados/conferir/' + encodeURIComponent(codigoDaUrl))
      .then((r) => {
        if (!cancelado) setDados(r)
      })
      .catch((e) => {
        if (!cancelado) {
          setDados(null)
          setErro(e.status === 404 ? 'Não encontramos nenhum certificado com este código.' : e.message)
        }
      })
      .finally(() => {
        if (!cancelado) setCarregando(false)
      })
    return () => {
      cancelado = true
    }
  }, [codigoDaUrl])

  function conferir(e) {
    e.preventDefault()
    const limpo = digitado.trim()
    if (limpo) navegar('/certificado/' + encodeURIComponent(limpo.toUpperCase()))
  }

  return (
    <main className="conferir">
      <div className="conferir__caixa">
        <img src={logoEtp} alt="ETP — Escola Técnica Particular" className="conferir__logo" />

        <section className="card">
          <div className="card__head">
            <span className="card__title">Conferir certificado</span>
          </div>
          <div className="card__body" style={{ display: 'grid', gap: 16 }}>
            <form className="conferir__form" onSubmit={conferir}>
              <label className="so-leitor" htmlFor="codigo">
                Código de autenticidade
              </label>
              <input
                id="codigo"
                className="input"
                value={digitado}
                onChange={(e) => setDigitado(e.target.value)}
                placeholder="XXXX-XXXX-XXXX"
                autoComplete="off"
                spellCheck={false}
              />
              <button type="submit" className="btn btn--primary">
                <Icone nome="busca" tamanho={16} />
                Conferir
              </button>
            </form>
            <p className="dica" style={{ margin: 0 }}>
              O código está no canto de baixo do certificado, à esquerda.
            </p>

            {carregando && (
              <div className="carregando-centro">
                <span className="girando" />
                <span className="so-leitor">Conferindo…</span>
              </div>
            )}

            {erro && !carregando && (
              <div className="recado-erro" role="alert">
                <Icone nome="atencao" tamanho={18} />
                <span>{erro}</span>
              </div>
            )}

            {dados && !carregando && (
              <>
                <div className="recado-ok" role="status">
                  <Icone nome="certificado" tamanho={18} />
                  <span>Certificado verdadeiro, emitido pela ETP Educacional.</span>
                </div>
                <dl className="conferir__dados">
                  <div>
                    <dt>Aluno</dt>
                    <dd>{dados.aluno}</dd>
                  </div>
                  <div>
                    <dt>Minicurso</dt>
                    <dd>{dados.minicurso}</dd>
                  </div>
                  <div>
                    <dt>Curso</dt>
                    <dd>{dados.curso}</dd>
                  </div>
                  {dados.carga_horaria && (
                    <div>
                      <dt>Carga horária</dt>
                      <dd>
                        {dados.carga_horaria} {dados.carga_horaria === 1 ? 'hora' : 'horas'}
                      </dd>
                    </div>
                  )}
                  <div>
                    <dt>Concluído em</dt>
                    <dd>{formatarData(dados.aprovado_em)}</dd>
                  </div>
                  {dados.unidade && (
                    <div>
                      <dt>Unidade</dt>
                      <dd>{dados.unidade}</dd>
                    </div>
                  )}
                  <div>
                    <dt>Código</dt>
                    <dd className="prova-mini__codigo">{dados.codigo}</dd>
                  </div>
                </dl>
              </>
            )}
          </div>
        </section>
      </div>
    </main>
  )
}

function formatarData(iso) {
  if (!iso) return '—'
  const [a, m, d] = String(iso).slice(0, 10).split('-')
  return `${d}/${m}/${a}`
}
