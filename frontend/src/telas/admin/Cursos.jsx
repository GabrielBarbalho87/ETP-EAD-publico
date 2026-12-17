// ============================================================
// Cursos.jsx — A LISTA DE CURSOS DA UNIDADE.
//
// É a tela inicial do painel. Ela responde "em quais cursos já
// existe aula montada?" e é a porta pra montar o conteúdo.
//
// A lista é uma CÓPIA do catálogo do Sponte, guardada aqui. O
// botão "Atualizar pelo Sponte" traz os cursos novos.
//
// ⚠️ Sincronizar NUNCA desativa curso sozinho — só cria os que
// faltam e corrige nomes. Se ela mexesse na coluna "ativo", um
// curso marcado inativo no Sponte (= parou de ser vendido)
// sumiria do app e derrubaria a turma que ainda está estudando.
// ============================================================

import { useEffect, useState } from 'react'
import { useNavigate } from 'react-router-dom'
import { api } from '../../lib/api'
import { LayoutAdmin } from '../../componentes/LayoutAdmin'
import { Icone } from '../../componentes/Icone'

export function Cursos() {
  const navegar = useNavigate()

  const [dados, setDados] = useState(null)
  const [erro, setErro] = useState('')
  const [carregando, setCarregando] = useState(true)

  const [sincronizando, setSincronizando] = useState(false)
  const [recado, setRecado] = useState('')

  // O que está escrito na caixa de busca.
  const [busca, setBusca] = useState('')

  // A lista de cursos é longa (67 em Vitória, 85 no total). Por
  // padrão mostra só os que JÁ TÊM conteúdo montado — que é o que
  // a escola olha no dia a dia. O resto entra pelo botão.
  const [mostrarTodos, setMostrarTodos] = useState(false)

  async function carregar() {
    setCarregando(true)
    try {
      setDados(await api.get('/cursos'))
      setErro('')
    } catch (e) {
      setErro(e.message)
    } finally {
      setCarregando(false)
    }
  }

  useEffect(() => {
    carregar()
  }, [])

  async function sincronizar() {
    setSincronizando(true)
    setRecado('')
    try {
      const r = await api.post('/cursos/sincronizar')
      setRecado(r.mensagem)
      await carregar()
    } catch (e) {
      setErro(e.message)
    } finally {
      setSincronizando(false)
    }
  }

  const acoes = (
    <button className="btn btn--outline btn--sm" onClick={sincronizar} disabled={sincronizando}>
      {sincronizando ? <span className="girando" /> : <Icone nome="sincronizar" tamanho={16} />}
      {sincronizando ? 'Atualizando…' : 'Atualizar pelo Sponte'}
    </button>
  )

  if (carregando) {
    return (
      <LayoutAdmin titulo="Cursos">
        <div className="carregando-centro">
          <span className="girando" />
        </div>
      </LayoutAdmin>
    )
  }

  const todos = dados?.cursos ?? []

  // Aplica os dois filtros: o texto digitado e o "só com conteúdo".
  const texto = busca.trim().toLowerCase()
  const lista = todos.filter((c) => {
    if (texto && !c.nome.toLowerCase().includes(texto)) return false
    if (!mostrarTodos && !texto && c.total_modulos === 0) return false
    return true
  })

  const comConteudo = todos.filter((c) => c.total_modulos > 0).length
  const escondidos = todos.length - comConteudo

  return (
    <LayoutAdmin titulo="Cursos" caminho={dados?.unidade} acoes={acoes}>
      {erro && (
        <div className="recado-erro" role="alert">
          <Icone nome="atencao" tamanho={18} />
          <span>{erro}</span>
        </div>
      )}

      {recado && (
        <div className="recado-ok" role="status">
          <Icone nome="check" tamanho={18} />
          <span>{recado}</span>
        </div>
      )}

      <section className="card">
        <div className="card__head">
          <span className="card__title">
            {comConteudo} {comConteudo === 1 ? 'curso montado' : 'cursos montados'}
          </span>

          <div style={{ display: 'flex', gap: 10, alignItems: 'center' }}>
            <input
              className="input"
              style={{ boxShadow: 'none', padding: '7px 11px', width: 220 }}
              placeholder="Buscar curso…"
              value={busca}
              onChange={(e) => setBusca(e.target.value)}
              aria-label="Buscar curso pelo nome"
            />
          </div>
        </div>

        <div>
          {lista.length === 0 ? (
            <p className="admin-vazio">
              {texto
                ? 'Nenhum curso com esse nome.'
                : 'Nenhum curso com conteúdo montado ainda.'}
            </p>
          ) : (
            <>
              <div className="linha linha--cab" style={{ gridTemplateColumns: '1fr 130px 110px' }}>
                <div>Curso</div>
                <div>Conteúdo</div>
                <div style={{ textAlign: 'right' }}>Situação</div>
              </div>

              {lista.map((c) => (
                <div
                  className="linha linha--clicavel"
                  style={{ gridTemplateColumns: '1fr 130px 110px' }}
                  key={c.id}
                  onClick={() => navegar('/curso/' + c.id)}
                  // Um <div> clicável não recebe foco do teclado
                  // sozinho. Estes três atributos fazem a linha se
                  // comportar como botão pra quem navega por Tab.
                  role="button"
                  tabIndex={0}
                  onKeyDown={(e) => {
                    if (e.key === 'Enter' || e.key === ' ') {
                      e.preventDefault()
                      navegar('/curso/' + c.id)
                    }
                  }}
                >
                  <div>
                    <div className="linha__t">{c.nome}</div>
                    <div className="linha__s">Código Sponte {c.sponte_curso_id}</div>
                  </div>

                  <div className="linha__s">
                    {c.total_modulos === 0
                      ? 'Sem módulos'
                      : `${c.total_modulos} ${c.total_modulos === 1 ? 'módulo' : 'módulos'}`}
                  </div>

                  <div style={{ textAlign: 'right' }}>
                    <span className={'badge ' + (c.ativo ? 'badge--ok' : 'badge--travado')}>
                      {c.ativo ? 'Ativo' : 'Inativo'}
                    </span>
                  </div>
                </div>
              ))}
            </>
          )}
        </div>
      </section>

      {/* O atalho pros cursos ainda sem conteúdo. Fica fora da
          lista porque são dezenas, e mostrá-los sempre esconderia
          os poucos que a escola realmente usa. */}
      {!texto && escondidos > 0 && (
        <button
          className="btn btn--outline"
          style={{ alignSelf: 'flex-start' }}
          onClick={() => setMostrarTodos((v) => !v)}
        >
          {mostrarTodos
            ? 'Mostrar só os cursos montados'
            : `Ver os outros ${escondidos} cursos do Sponte`}
        </button>
      )}
    </LayoutAdmin>
  )
}
