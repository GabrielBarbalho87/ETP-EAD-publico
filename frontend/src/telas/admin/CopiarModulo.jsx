// ============================================================
// CopiarModulo.jsx — MANDAR O MÓDULO PRAS OUTRAS UNIDADES.
//
// O pedido veio de um funcionário: "são muitas aulas e elas se
// repetem em todas as unidades". Sem esta janela, ele cadastra o
// mesmo módulo TRÊS vezes — três vezes o link de cada vídeo, três
// vezes cada pergunta.
//
// O QUE ESTA TELA PRECISA DEIXAR CLARO, porque copiar é uma ação
// que escreve na casa das outras unidades:
//
//   1. O QUE vai junto (o resumo, em cima) — a pessoa vê o tamanho
//      do que está mandando antes de mandar.
//   2. PRA ONDE vai, e dentro de QUAL curso de lá. O curso de
//      mesmo nome vem sugerido, mas quem confirma é ela: o número
//      do curso no Sponte só coincide entre unidades em 24 de 103
//      casos, então casar automático erraria em silêncio.
//   3. Que depois disso as unidades ficam INDEPENDENTES.
//
// ⚠️ NADA VEM MARCADO. A pessoa marca a unidade de propósito.
// Copiar só cria (nunca apaga nem sobrescreve), mas ainda assim
// escreve conteúdo na unidade dos outros — não é coisa pra
// acontecer por um clique distraído.
// ============================================================

import { useEffect, useState } from 'react'
import { api } from '../../lib/api'
import { Modal } from '../../componentes/Modal'
import { Icone } from '../../componentes/Icone'
import '../../estilos/admin-copiar.css'

export function CopiarModulo({ modulo, aoFechar }) {
  const [dados, setDados] = useState(null)
  const [carregando, setCarregando] = useState(true)

  // Quais unidades estão marcadas, e com qual curso de destino:
  //   { 2: 77, 3: 0 }  → a unidade 2 vai pro curso 77
  // Unidade fora deste objeto = não marcada.
  const [escolhas, setEscolhas] = useState({})

  const [copiando, setCopiando] = useState(false)
  const [erro, setErro] = useState('')
  const [recibos, setRecibos] = useState(null)

  async function carregar() {
    try {
      const r = await api.get('/modulos/' + modulo.id + '/destinos')
      setDados(r)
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

  function alternar(destino) {
    setEscolhas((atual) => {
      const copia = { ...atual }
      if (destino.unidadeId in copia) {
        delete copia[destino.unidadeId]
      } else {
        // Ao marcar, já entra com o curso sugerido. Se não houver
        // sugestão, entra em zero e o botão fica bloqueado até a
        // pessoa escolher — melhor do que copiar pro curso errado.
        copia[destino.unidadeId] = destino.cursoSugerido ?? 0
      }
      return copia
    })
  }

  function trocarCurso(unidadeId, cursoId) {
    setEscolhas((atual) => ({ ...atual, [unidadeId]: Number(cursoId) }))
  }

  const marcadas = Object.keys(escolhas)
  const faltaCurso = marcadas.some((u) => !escolhas[u])

  async function copiar() {
    setCopiando(true)
    setErro('')
    setRecibos(null)

    try {
      const r = await api.post('/modulos/' + modulo.id + '/copiar', {
        destinos: marcadas.map((u) => ({
          unidadeId: Number(u),
          cursoId: escolhas[u],
        })),
      })
      setRecibos(r.resultados ?? [])
      setEscolhas({})
      // Recarrega para o aviso de "já existe" aparecer atualizado
      // se a pessoa continuar na janela.
      await carregar()
    } catch (e) {
      setErro(e.message)
    } finally {
      setCopiando(false)
    }
  }

  const resumo = dados?.resumo

  return (
    <Modal
      largo
      titulo={'Copiar o módulo ' + modulo.numero}
      sub={`"${modulo.titulo}" é criado do zero na unidade que você escolher.`}
      aoFechar={aoFechar}
    >
      {erro && (
        <div className="recado-erro" role="alert">
          <Icone nome="atencao" tamanho={18} />
          <span>{erro}</span>
        </div>
      )}

      {carregando ? (
        <div className="carregando-centro">
          <span className="girando" />
        </div>
      ) : (
        <>
          {/* ---------- O QUE VAI JUNTO ----------
              Os números do módulo, para a pessoa ver o tamanho do
              que está mandando antes de mandar. */}
          <div className="copiar-resumo">
            <div className="copiar-resumo__titulo">O que vai junto</div>
            <div className="copiar-resumo__itens">
              <Peca n={resumo?.disciplinas} um="disciplina" varios="disciplinas" />
              <Peca n={resumo?.aulas} um="aula" varios="aulas" />
              <Peca n={resumo?.materiais} um="material de apoio" varios="materiais de apoio" />
              <Peca n={resumo?.exercicios} um="exercício" varios="exercícios" />
              <Peca n={resumo?.questoes} um="pergunta" varios="perguntas" />
            </div>
            <p className="copiar-nota">
              As notas, o progresso e os trabalhos dos alunos <strong>não</strong> são
              copiados — eles são de cada turma.
            </p>
          </div>

          {/* ---------- PRA ONDE ---------- */}
          <div className="copiar-lista">
            <div className="copiar-lista__titulo">Copiar para</div>

            {(dados?.destinos?.length ?? 0) === 0 ? (
              <p className="admin-vazio" style={{ padding: '18px 0' }}>
                Não há outra unidade para onde copiar.
              </p>
            ) : (
              dados.destinos.map((d) => {
                const marcada = d.unidadeId in escolhas
                const semCursos = (d.cursos?.length ?? 0) === 0

                return (
                  <div
                    className={'copiar-destino' + (marcada ? ' copiar-destino--on' : '')}
                    key={d.unidadeId}
                  >
                    <label className="copiar-destino__topo">
                      <input
                        type="checkbox"
                        className="copiar-check"
                        checked={marcada}
                        disabled={semCursos}
                        onChange={() => alternar(d)}
                      />
                      <span className="copiar-destino__nome">{d.unidade}</span>

                      {d.jaExiste && (
                        <span className="copiar-selo copiar-selo--ja">
                          já tem um módulo com este título
                        </span>
                      )}
                    </label>

                    {semCursos ? (
                      <p className="dica" style={{ margin: '2px 0 0 30px' }}>
                        Esta unidade ainda não tem cursos cadastrados.
                      </p>
                    ) : (
                      <div className="copiar-destino__curso">
                        <label className="campo__label" htmlFor={'curso-' + d.unidadeId}>
                          Dentro de qual curso de {d.unidade}
                        </label>
                        <select
                          id={'curso-' + d.unidadeId}
                          className="input"
                          value={escolhas[d.unidadeId] ?? d.cursoSugerido ?? 0}
                          disabled={!marcada}
                          onChange={(e) => trocarCurso(d.unidadeId, e.target.value)}
                        >
                          <option value={0}>Escolha o curso…</option>
                          {d.cursos.map((c) => (
                            <option value={c.id} key={c.id}>
                              {c.nome}
                            </option>
                          ))}
                        </select>
                        {d.cursoSugerido && (
                          <span className="dica">
                            Sugerido pelo nome igual ao daqui ({dados.cursoNome}). Confira
                            antes de copiar.
                          </span>
                        )}
                      </div>
                    )}
                  </div>
                )
              })
            )}
          </div>

          {/* ---------- O RECIBO ----------
              Uma linha por unidade, dizendo o que aconteceu de
              verdade. Pular NÃO é erro: é resposta normal, e o
              motivo aparece escrito. */}
          {recibos && (
            <div className="copiar-recibo">
              {recibos.map((r) => (
                <div
                  className={'copiar-recibo__linha' + (r.criado ? '' : ' copiar-recibo__linha--nao')}
                  key={r.unidadeId}
                >
                  <Icone nome={r.criado ? 'check' : 'atencao'} tamanho={18} />
                  <div style={{ minWidth: 0 }}>
                    <div className="linha__t">{r.unidade ?? 'Unidade'}</div>
                    <div className="linha__s">
                      {r.criado
                        ? `Copiado para ${r.curso} — ${r.resumo?.aulas ?? 0} aula(s), ` +
                          `${r.resumo?.questoes ?? 0} pergunta(s).`
                        : r.motivo}
                    </div>
                  </div>
                </div>
              ))}
            </div>
          )}

          {/* ---------- O BOTÃO ---------- */}
          <div className="copiar-rodape">
            <p className="copiar-nota copiar-nota--forte">
              Depois de copiado, as unidades ficam independentes: mexer numa não mexe na
              outra.
            </p>

            <button
              type="button"
              className="btn btn--accent"
              disabled={copiando || marcadas.length === 0 || faltaCurso}
              onClick={copiar}
            >
              {copiando ? <span className="girando" /> : <Icone nome="copiar" tamanho={18} />}
              {copiando
                ? 'Copiando…'
                : marcadas.length === 0
                  ? 'Marque uma unidade'
                  : faltaCurso
                    ? 'Escolha o curso de destino'
                    : `Copiar para ${marcadas.length} unidade${marcadas.length > 1 ? 's' : ''}`}
            </button>
          </div>
        </>
      )}
    </Modal>
  )
}

// ------------------------------------------------------------
// Uma peça do resumo ("14 aulas"). Some quando é zero: linha
// escrita "0 material de apoio" só ocupa espaço e faz a pessoa
// procurar o que não tem.
// ------------------------------------------------------------
function Peca({ n, um, varios }) {
  const total = Number(n ?? 0)
  if (total === 0) return null
  return (
    <span className="copiar-peca">
      <strong>{total}</strong> {total === 1 ? um : varios}
    </span>
  )
}
