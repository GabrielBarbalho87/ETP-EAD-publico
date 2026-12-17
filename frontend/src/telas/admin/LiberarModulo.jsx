// ============================================================
// LiberarModulo.jsx — A VÁLVULA DE ESCAPE DA TRAVA DE MÓDULO.
//
// A regra normal do curso é automática: terminou o Módulo 1, o
// Módulo 2 abre sozinho. Ninguém precisa autorizar nada — e é
// assim que vai ser pra quase todo mundo.
//
// Esta janela é pro resto da vida real:
//   • o aluno entrou na turma no meio do curso;
//   • ele já viu aquele conteúdo presencialmente;
//   • deu problema no vídeo e ele ficou preso.
//
// Sem ela, resolver isso significaria mexer no banco de dados com
// o sistema no ar. Com ela, é a secretaria digitando a matrícula.
//
// 📌 01/09/2026b — A TURMA INTEIRA ENTROU AQUI, e vem primeiro.
// Liberar uma turma de 40 alunos um por um não é uma tarefa, é um
// convite a esquecer três. E a liberação da turma FICA VALENDO:
// quem entrar depois já encontra o módulo aberto, porque o que
// fica gravado é a turma, não a lista de matrículas de hoje.
//
// A LISTA DE QUEM JÁ FOI LIBERADO APARECE AQUI DENTRO de
// propósito: tirar uma liberação sem ver a lista seria às cegas —
// a pessoa teria que lembrar a matrícula de cor, e errar um
// dígito não daria erro nenhum, simplesmente não faria nada.
// ============================================================

import { useEffect, useState } from 'react'
import { api } from '../../lib/api'
import { Modal } from '../../componentes/Modal'
import { Icone } from '../../componentes/Icone'
import '../../estilos/admin-liberar.css'

export function LiberarModulo({ modulo, aoFechar }) {
  const [liberacoes, setLiberacoes] = useState([])
  const [turmasLiberadas, setTurmasLiberadas] = useState([])
  const [turmas, setTurmas] = useState([])
  const [carregando, setCarregando] = useState(true)

  const [matricula, setMatricula] = useState('')
  const [motivo, setMotivo] = useState('')

  const [turmaId, setTurmaId] = useState('')
  const [motivoTurma, setMotivoTurma] = useState('')
  const [salvandoTurma, setSalvandoTurma] = useState(false)

  const [salvando, setSalvando] = useState(false)
  const [erro, setErro] = useState('')
  const [recado, setRecado] = useState('')

  async function carregar() {
    try {
      const r = await api.get('/modulos/' + modulo.id + '/liberacoes')
      setLiberacoes(r.liberacoes ?? [])
      setTurmasLiberadas(r.turmas ?? [])
      setErro('')
    } catch (e) {
      setErro(e.message)
    } finally {
      setCarregando(false)
    }
  }

  useEffect(() => {
    carregar()
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, [modulo.id])

  // A lista de turmas muda muito pouco (é o Sponte que manda), e
  // não depende do módulo — por isso é buscada uma vez só.
  useEffect(() => {
    api
      .get('/turmas')
      .then((r) => setTurmas(r.turmas ?? []))
      .catch(() => setTurmas([]))
  }, [])

  async function liberar(e) {
    e.preventDefault()
    setSalvando(true)
    setErro('')
    setRecado('')

    try {
      const r = await api.post('/modulos/' + modulo.id + '/liberar', {
        matricula: matricula.trim(),
        motivo: motivo.trim(),
      })
      setMatricula('')
      setMotivo('')
      setRecado(r.mensagem ?? 'Módulo liberado.')
      await carregar()
    } catch (e2) {
      setErro(e2.message)
    } finally {
      setSalvando(false)
    }
  }

  async function liberarTurma(e) {
    e.preventDefault()
    setSalvandoTurma(true)
    setErro('')
    setRecado('')

    try {
      const r = await api.post('/modulos/' + modulo.id + '/liberar-turma', {
        turma_id: Number(turmaId),
        motivo: motivoTurma.trim(),
      })
      setTurmaId('')
      setMotivoTurma('')
      setRecado(r.mensagem ?? 'Módulo liberado para a turma.')
      await carregar()
    } catch (e2) {
      setErro(e2.message)
    } finally {
      setSalvandoTurma(false)
    }
  }

  async function retirarTurma(t) {
    setErro('')
    setRecado('')
    try {
      await api.delete('/modulos/' + modulo.id + '/liberar-turma', { turma_id: t.turma_id })
      setRecado('Liberação da turma retirada. Todos voltam a seguir o prazo.')
      await carregar()
    } catch (e) {
      setErro(e.message)
    }
  }

  async function retirar(matriculaDaLinha) {
    setErro('')
    setRecado('')
    try {
      // O aluno não perde nada do que já assistiu: ele só volta a
      // depender do módulo anterior, como todo mundo.
      await api.delete('/modulos/' + modulo.id + '/liberar', { matricula: matriculaDaLinha })
      setRecado('Liberação retirada. O aluno volta a seguir a regra normal.')
      await carregar()
    } catch (e) {
      setErro(e.message)
    }
  }

  return (
    <Modal
      largo
      titulo={'Liberar o módulo ' + modulo.numero}
      sub={`"${modulo.titulo}" abre para o aluno mesmo que ele ainda não tenha terminado o módulo anterior.`}
      aoFechar={aoFechar}
    >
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

      {/* ---------- A TURMA INTEIRA (01/09/2026b) ---------- */}
      {/* Vem PRIMEIRO de propósito: é o caso que a direção pediu e
          o que resolve 40 alunos de uma vez. Liberar um por um
          continua embaixo, pro caso particular. */}
      <div className="liberar-bloco">
        <div className="liberar-bloco__titulo">Liberar para uma turma inteira</div>

        {turmas.length === 0 ? (
          <p className="dica" style={{ margin: 0 }}>
            Nenhuma turma conhecida ainda. A turma de cada aluno chega sozinha do Sponte na
            primeira vez que ele abre as aulas em vídeo.
          </p>
        ) : (
          <form className="form" onSubmit={liberarTurma}>
            <div className="liberar-dupla">
              <div className="campo">
                <label className="campo__label" htmlFor="lib-turma">
                  Turma
                </label>
                <select
                  id="lib-turma"
                  className="input"
                  value={turmaId}
                  onChange={(e) => setTurmaId(e.target.value)}
                  required
                >
                  <option value="">Escolha a turma…</option>
                  {turmas.map((t) => (
                    <option key={t.turma_id} value={t.turma_id}>
                      {t.turma_nome} ({t.alunos} no EAD)
                    </option>
                  ))}
                </select>
                <span className="dica">
                  A contagem é de quem já abriu as aulas em vídeo, não de matriculados.
                </span>
              </div>

              <div className="campo">
                <label className="campo__label" htmlFor="lib-motivo-turma">
                  Por quê? (fica registrado)
                </label>
                <input
                  id="lib-motivo-turma"
                  className="input"
                  value={motivoTurma}
                  onChange={(e) => setMotivoTurma(e.target.value)}
                  placeholder="Ex.: turma adiantada pela coordenação"
                />
              </div>
            </div>

            <button
              type="submit"
              className="btn btn--accent"
              style={{ alignSelf: 'flex-start' }}
              disabled={salvandoTurma || turmaId === ''}
            >
              {salvandoTurma ? (
                <span className="girando" />
              ) : (
                <Icone nome="cadeado-aberto" tamanho={18} />
              )}
              {salvandoTurma ? 'Liberando…' : 'Liberar para a turma'}
            </button>

            <p className="dica" style={{ marginTop: 0 }}>
              A liberação fica valendo: o aluno dessa turma que abrir as aulas pela primeira vez
              amanhã já encontra este módulo aberto.
            </p>
          </form>
        )}

        {turmasLiberadas.length > 0 && (
          <div className="liberar-lista">
            <div className="liberar-lista__titulo">Turmas liberadas neste módulo</div>
            {turmasLiberadas.map((t) => (
              <div className="liberado" key={t.turma_id}>
                <div style={{ minWidth: 0 }}>
                  <div className="linha__t">{t.turma_nome ?? 'Turma ' + t.turma_id}</div>
                  <div className="linha__s">
                    {t.alunos} aluno(s) no EAD hoje
                    {t.motivo ? ' · ' + t.motivo : ''}
                    {t.liberado_por ? ' · por ' + t.liberado_por : ''}
                    {t.criado_em ? ' · ' + formatarData(t.criado_em) : ''}
                  </div>
                </div>

                <button
                  className="acao acao--perigo"
                  onClick={() => retirarTurma(t)}
                  aria-label={'Retirar a liberação da turma ' + (t.turma_nome ?? t.turma_id)}
                  title="Retirar a liberação da turma"
                >
                  <Icone nome="cadeado" tamanho={18} />
                </button>
              </div>
            ))}
          </div>
        )}
      </div>

      {/* ---------- UM ALUNO SÓ ---------- */}
      <div className="liberar-bloco__titulo" style={{ marginTop: 20 }}>
        Liberar para um aluno só
      </div>

      <form className="form" onSubmit={liberar} style={{ marginTop: 4 }}>
        <div className="liberar-dupla">
          <div className="campo">
            <label className="campo__label" htmlFor="lib-matricula">
              Matrícula do aluno
            </label>
            <input
              id="lib-matricula"
              className="input"
              value={matricula}
              onChange={(e) => setMatricula(e.target.value)}
              placeholder="Ex.: 9761"
              required
              autoFocus
            />
            <span className="dica">É a mesma matrícula com que ele entra no site.</span>
          </div>

          <div className="campo">
            <label className="campo__label" htmlFor="lib-motivo">
              Por quê? (fica registrado)
            </label>
            <input
              id="lib-motivo"
              className="input"
              value={motivo}
              onChange={(e) => setMotivo(e.target.value)}
              placeholder="Ex.: veio da turma presencial"
            />
          </div>
        </div>

        <button
          type="submit"
          className="btn btn--accent"
          style={{ alignSelf: 'flex-start' }}
          disabled={salvando}
        >
          {salvando ? <span className="girando" /> : <Icone nome="cadeado-aberto" tamanho={18} />}
          {salvando ? 'Liberando…' : 'Liberar para este aluno'}
        </button>
      </form>

      {/* ---------- Quem já está liberado ---------- */}
      <div className="liberar-lista">
        <div className="liberar-lista__titulo">Alunos já liberados neste módulo</div>

        {carregando ? (
          <div className="carregando-centro">
            <span className="girando" />
          </div>
        ) : liberacoes.length === 0 ? (
          <p className="admin-vazio" style={{ padding: '18px 0' }}>
            Ninguém foi liberado na mão aqui. Todo mundo está seguindo a regra normal.
          </p>
        ) : (
          liberacoes.map((l) => (
            <div className="liberado" key={l.matricula}>
              <div style={{ minWidth: 0 }}>
                <div className="linha__t">{l.nome ?? 'Matrícula ' + l.matricula}</div>
                <div className="linha__s">
                  mat. {l.matricula} · {l.motivo || 'sem motivo anotado'}
                  {l.liberado_por ? ' · por ' + l.liberado_por : ''}
                  {l.criado_em ? ' · ' + formatarData(l.criado_em) : ''}
                </div>
              </div>

              <button
                className="acao acao--perigo"
                onClick={() => retirar(l.matricula)}
                aria-label={'Retirar a liberação da matrícula ' + l.matricula}
                title="Retirar a liberação"
              >
                <Icone nome="cadeado" tamanho={18} />
              </button>
            </div>
          ))
        )}
      </div>
    </Modal>
  )
}

// O banco devolve "2026-08-18 14:32:05". Vira "18/08/2026".
// Sem new Date() de propósito: o navegador entenderia esse texto
// como horário de Londres e, no fim da noite, mostraria o dia
// errado aqui no Brasil.
function formatarData(texto) {
  const [data] = String(texto).split(' ')
  const [ano, mes, dia] = data.split('-')
  return dia && mes && ano ? `${dia}/${mes}/${ano}` : texto
}
