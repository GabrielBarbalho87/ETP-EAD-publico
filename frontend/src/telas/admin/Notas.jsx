// ============================================================
// Notas.jsx — A PORTA DE ENTRADA DAS NOTAS.
//
// Nota, aqui, é sempre nota DE UM EXERCÍCIO. Então esta tela não
// mostra número nenhum: ela só ajuda a achar o exercício certo.
//
// O caminho é: escolhe o curso → aparece a lista de exercícios
// daquele curso, módulo por módulo, já dizendo quantos alunos
// responderam cada um. Clicou, vai pra tela das notas.
//
// Só aparecem os cursos que TÊM conteúdo montado. Os 67 cursos do
// catálogo do Sponte no seletor deixariam a escolha impossível —
// e curso sem módulo não tem exercício nenhum pra mostrar.
// ============================================================

import { useEffect, useState } from 'react'
import { useNavigate } from 'react-router-dom'
import { api } from '../../lib/api'
import { LayoutAdmin } from '../../componentes/LayoutAdmin'
import { Icone } from '../../componentes/Icone'
import '../../estilos/admin-notas.css'

export function Notas() {
  const navegar = useNavigate()

  const [cursos, setCursos] = useState([])
  const [cursoId, setCursoId] = useState('')

  // Os módulos do curso escolhido, cada um com os exercícios
  // dentro: [{ modulo, exercicios: [...] }]
  const [blocos, setBlocos] = useState([])

  const [carregando, setCarregando] = useState(true)
  const [carregandoCurso, setCarregandoCurso] = useState(false)
  const [erro, setErro] = useState('')

  // ---- Os cursos ----
  useEffect(() => {
    let cancelado = false

    api
      .get('/cursos')
      .then((r) => {
        if (cancelado) return
        const comConteudo = (r.cursos ?? []).filter((c) => c.total_modulos > 0)
        setCursos(comConteudo)

        // Um curso só? Então não faz sentido pedir pra escolher.
        if (comConteudo.length === 1) setCursoId(String(comConteudo[0].id))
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

  // ---- Os exercícios do curso escolhido ----
  useEffect(() => {
    if (!cursoId) {
      setBlocos([])
      return
    }

    let cancelado = false
    setCarregandoCurso(true)

    async function buscar() {
      try {
        const r = await api.get('/modulos?curso_id=' + cursoId)

        // Todos os módulos de uma vez, em paralelo. Um de cada vez
        // faria a lista aparecer aos pedaços.
        const listas = await Promise.all(
          (r.modulos ?? []).map((m) =>
            api
              .get('/exercicios?modulo_id=' + m.id)
              .then((x) => ({ modulo: m, exercicios: x.exercicios ?? [] }))
              .catch(() => ({ modulo: m, exercicios: [] })),
          ),
        )

        if (cancelado) return
        // Módulo sem exercício não vira linha vazia na tela.
        setBlocos(listas.filter((b) => b.exercicios.length > 0))
        setErro('')
      } catch (e) {
        if (!cancelado) setErro(e.message)
      } finally {
        if (!cancelado) setCarregandoCurso(false)
      }
    }

    buscar()
    return () => {
      cancelado = true
    }
  }, [cursoId])

  if (carregando) {
    return (
      <LayoutAdmin titulo="Notas">
        <div className="carregando-centro">
          <span className="girando" />
        </div>
      </LayoutAdmin>
    )
  }

  const totalDeExercicios = blocos.reduce((soma, b) => soma + b.exercicios.length, 0)

  return (
    <LayoutAdmin titulo="Notas" caminho="Como a turma foi nos exercícios">
      {erro && (
        <div className="recado-erro" role="alert">
          <Icone nome="atencao" tamanho={18} />
          <span>{erro}</span>
        </div>
      )}

      <section className="card">
        <div className="card__body">
          <div className="campo" style={{ maxWidth: 460 }}>
            <label className="campo__label" htmlFor="notas-curso">
              Curso
            </label>
            <select
              id="notas-curso"
              className="input"
              value={cursoId}
              onChange={(e) => setCursoId(e.target.value)}
            >
              <option value="">Escolha o curso…</option>
              {cursos.map((c) => (
                <option key={c.id} value={c.id}>
                  {c.nome}
                </option>
              ))}
            </select>
            {cursos.length === 0 && (
              <span className="dica">
                Nenhum curso tem conteúdo montado ainda. Monte um módulo em Cursos.
              </span>
            )}
          </div>
        </div>
      </section>

      {carregandoCurso && (
        <div className="carregando-centro">
          <span className="girando" />
        </div>
      )}

      {!carregandoCurso && cursoId && totalDeExercicios === 0 && (
        <section className="card">
          <div className="card__body">
            <p className="admin-vazio">
              Este curso ainda não tem exercícios.
              <br />
              Crie um pelo botão de exercício no módulo, em <strong>Cursos</strong>.
            </p>
          </div>
        </section>
      )}

      {blocos.map((b) => (
        <section className="card" key={b.modulo.id}>
          <div className="card__head">
            <span className="card__title">
              Módulo {b.modulo.numero} — {b.modulo.titulo}
            </span>
          </div>

          <div>
            {b.exercicios.map((ex) => (
              <div
                className="linha linha--clicavel"
                style={{ gridTemplateColumns: '1fr 170px 34px' }}
                key={ex.id}
                onClick={() => navegar('/notas/' + ex.id)}
                role="button"
                tabIndex={0}
                onKeyDown={(e) => {
                  if (e.key === 'Enter' || e.key === ' ') {
                    e.preventDefault()
                    navegar('/notas/' + ex.id)
                  }
                }}
              >
                <div style={{ minWidth: 0 }}>
                  <div className="linha__t">{ex.titulo}</div>
                  <div className="linha__s">
                    {ex.total_questoes} {ex.total_questoes === 1 ? 'pergunta' : 'perguntas'} · vale
                    até {ex.nota_maxima}
                  </div>
                </div>

                <div className="linha__s">
                  {ex.alunos_responderam === 0
                    ? 'ninguém respondeu ainda'
                    : `${ex.alunos_responderam} ${ex.alunos_responderam === 1 ? 'aluno respondeu' : 'alunos responderam'}`}
                </div>

                <Icone nome="abrir" tamanho={18} />
              </div>
            ))}
          </div>
        </section>
      ))}
    </LayoutAdmin>
  )
}
