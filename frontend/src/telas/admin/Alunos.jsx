// ============================================================
// Alunos.jsx — O PRAZO DE CADA ALUNO.
//
// 📌 Nasceu em 01/09/2026 com a 5ª entrega da direção: o módulo
// abre por TEMPO. É aqui que a escola diz, aluno por aluno, DE
// QUANDO conta o relógio.
//
// 📌 09/09/2026 — O CAMPO "UM MÓDULO A CADA QUANTOS DIAS" SAIU
// DAQUI, e a tela ficou com uma coisa só pra fazer. O tempo de
// cada módulo passou a ser cadastrado NO MÓDULO, na tela do curso,
// porque a escola precisa de tempos diferentes para módulos
// diferentes — e um intervalo único por aluno nunca daria isso.
//
// O que sobrou aqui é a DATA DE ENTRADA, que é justamente a parte
// que é do aluno e não do curso.
//
// 📌 01/09/2026b — TRÊS COISAS MUDARAM AQUI:
//   • a data de entrada NASCE SOZINHA no primeiro acesso, então a
//     tela deixou de falar em "quem não tem data" como o caso
//     normal e passou a dizer QUEM pôs cada data;
//   • a TURMA do aluno aparece (vem do Sponte na entrada dele);
//   • a linha ganhou LIBERAR MÓDULO. Era a ação que faltava: o
//     cadeado aberto que existia aqui na verdade TIRAVA o prazo,
//     e ela clicou nele procurando liberar um módulo.
//
// ⚠️ ESTA NÃO É A LISTA DE MATRICULADOS DA ESCOLA. Quem manda
// nisso é o Sponte. Aqui aparece quem já abriu as aulas em vídeo
// pelo menos uma vez (o sistema anota sozinho na entrada) mais
// quem foi incluído na mão pra adiantar o prazo. A tela diz isso
// em voz alta, senão alguém vai achar que "sumiu" aluno.
//
// 🔑 A RÉGUA DE DATAS É A PARTE MAIS IMPORTANTE DA TELA.
// Uma data digitada errada não PARECE errada — 2027 no lugar de
// 2026 passa batido. Mas "o 2º módulo abre em 06/09/2027" salta
// aos olhos. Por isso cada aluno com prazo mostra, em letra
// miúda, quando cada um dos primeiros módulos abre pra ele.
// Quem calcula é o servidor: a conta do prazo mora num lugar só.
//
// 📌 09/09/2026 — E ELA PASSOU A SAIR DOS MÓDULOS DE VERDADE do
// curso do aluno, com o título de cada um. Antes eram quatro
// posições genéricas de 180 em 180; agora que cada módulo tem o
// seu prazo, régua genérica mostraria datas que não existem.
// ============================================================

import { useEffect, useState } from 'react'
import { api } from '../../lib/api'
import { LayoutAdmin } from '../../componentes/LayoutAdmin'
import { Icone } from '../../componentes/Icone'
import { Modal, useConfirmacao } from '../../componentes/Modal'
import '../../estilos/admin-alunos.css'
import { useSessao } from '../../lib/sessao'

export function Alunos() {
  // 📌 08/12/2026 — o coordenador só OLHA: sem incluir, sem mudar
  // prazo, sem liberar módulo (o servidor também recusa).
  const { usuario } = useSessao()
  const soVer = usuario?.adminRole === 'coordenador'
  const [alunos, setAlunos] = useState([])
  const [resumo, setResumo] = useState(null)
  const [diasPadrao, setDiasPadrao] = useState(180)

  const [busca, setBusca] = useState('')
  const [carregando, setCarregando] = useState(true)
  const [erro, setErro] = useState('')
  const [recado, setRecado] = useState(null)

  // Quem está com a janela de prazo aberta. O objeto vazio com
  // `novo: true` é o "incluir por matrícula".
  const [editando, setEditando] = useState(null)

  // Quem está com a janela de LIBERAR MÓDULO aberta (01/09/2026b).
  const [liberando, setLiberando] = useState(null)

  const confirmar = useConfirmacao()

  async function carregar(texto = '') {
    try {
      const r = await api.get('/alunos' + (texto ? '?busca=' + encodeURIComponent(texto) : ''))
      setAlunos(r.alunos ?? [])
      setResumo(r.resumo ?? null)
      setDiasPadrao(r.dias_padrao ?? 180)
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

  // A busca espera a pessoa parar de digitar. Sem isso seria um
  // pedido ao servidor por letra digitada.
  useEffect(() => {
    const t = setTimeout(() => carregar(busca), 350)
    return () => clearTimeout(t)
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, [busca])

  // Devolve true quando o prazo foi mesmo tirado, pra quem chamou
  // saber se pode fechar a janela.
  async function tirarPrazo(aluno) {
    const ok = await confirmar.perguntar({
      titulo: 'Tirar o prazo deste aluno?',
      texto:
        `${aluno.nome ?? 'A matrícula ' + aluno.matricula} deixa de esperar prazo nenhum. ` +
        'Ele passa a abrir cada módulo assim que concluir o anterior, sem data. Não perde nada ' +
        'do que já assistiu, e o prazo pode ser cadastrado de novo quando você quiser.',
      botao: 'Tirar o prazo',
    })
    if (!ok) return false

    try {
      const r = await api.delete('/alunos/prazo', { matricula: aluno.matricula })
      setRecado({ texto: r.mensagem, regua: null })
      await carregar(busca)
      return true
    } catch (e) {
      setErro(e.message)
      return false
    }
  }

  if (carregando) {
    return (
      <LayoutAdmin titulo="Alunos">
        <div className="carregando-centro">
          <span className="girando" />
        </div>
      </LayoutAdmin>
    )
  }

  return (
    <LayoutAdmin titulo="Alunos" caminho="Quando cada módulo abre para cada aluno">
      {erro && (
        <div className="recado-erro" role="alert">
          <Icone nome="atencao" tamanho={18} />
          <span>{erro}</span>
        </div>
      )}

      {recado && (
        <div className="recado-ok" role="status">
          <Icone nome="check" tamanho={18} />
          <div>
            <div>{recado.texto}</div>
            {/* 🔑 A régua aparece junto do "salvo": é o momento em
                que a pessoa ainda está olhando, e é quando um ano
                digitado errado precisa saltar aos olhos.

                O título do módulo aparece escrito AQUI (na lista
                ele fica só no `title`): é o momento em que a
                pessoa confere o que acabou de digitar, e o nome do
                módulo é o que ela reconhece — "o Rotinas abre em
                março" diz mais que "o 2º abre em março". */}
            {recado.regua && (
              <div className="alunos-regua alunos-regua--recado">
                {recado.regua.map((p) => (
                  <span key={p.posicao}>
                    {p.titulo ?? p.posicao + 'º módulo'} <strong>{porExtenso(p.abre_em)}</strong>
                  </span>
                ))}
              </div>
            )}
          </div>
        </div>
      )}

      <section className="card">
        <div className="card__head">
          <span className="card__title">Prazo dos alunos</span>
          {!soVer && (
            <button className="btn btn--sm" onClick={() => setEditando({ novo: true })}>
              <Icone nome="mais" tamanho={16} />
              Incluir por matrícula
            </button>
          )}
        </div>

        <div className="card__body">
          <p className="alunos-explica">
            A <strong>data de entrada</strong> é marcada sozinha na primeira vez que o aluno abre
            as aulas em vídeo — corrija aqui quando a turma dele começou antes disso. É dela que o
            relógio conta.
          </p>
          <p className="alunos-explica alunos-explica--fraca">
            Em quantos dias cada módulo abre é cadastrado no próprio módulo, na tela do curso.
            Módulo sem prazo cadastrado abre a cada {diasPadrao} dias. Além do prazo, o aluno
            precisa ter concluído o módulo anterior.
          </p>
          <p className="alunos-explica alunos-explica--fraca">
            Esta lista não é a matrícula da escola. Aparece aqui quem já abriu as aulas em vídeo
            pelo menos uma vez — nome, curso e turma chegam sozinhos do Sponte no primeiro
            acesso. Quem ainda não entrou pode ser incluído pela matrícula.
          </p>

          <label className="alunos-busca">
            <Icone nome="busca" tamanho={18} />
            <input
              className="input"
              value={busca}
              onChange={(e) => setBusca(e.target.value)}
              placeholder="Buscar por nome, matrícula ou turma"
              aria-label="Buscar aluno por nome, matrícula ou turma"
            />
          </label>

          {resumo && (
            <div className="alunos-resumo">
              {resumo.total} aluno(s) · <strong>{resumo.com_prazo}</strong> com prazo ·{' '}
              {resumo.sem_prazo} sem prazo
            </div>
          )}
        </div>

        {alunos.length === 0 ? (
          <p className="admin-vazio" style={{ padding: '26px 10px' }}>
            {busca
              ? 'Nenhum aluno encontrado com esse nome ou matrícula.'
              : 'Nenhum aluno ainda. Eles aparecem aqui na primeira vez que abrirem as aulas em vídeo.'}
          </p>
        ) : (
          <div>
            {alunos.map((a) => (
              <div className="linha alunos-linha" key={a.matricula}>
                <div style={{ minWidth: 0 }}>
                  <div className="linha__t">
                    {a.nome ?? <span className="alunos-sem-nome">Matrícula {a.matricula}</span>}
                  </div>
                  <div className="linha__s">
                    mat. {a.matricula}
                    {a.curso ? ' · ' + a.curso : ''}
                    {!a.nome && ' · ainda não entrou nas aulas em vídeo'}
                  </div>

                  {/* A turma vem do Sponte na entrada do aluno. É por
                      ela que a escola libera um módulo pra turma
                      inteira, então ela precisa estar visível aqui —
                      é onde a secretaria confere se o aluno está na
                      turma certa antes de estranhar o cadeado dele. */}
                  {a.turma && (
                    <div className="alunos-turma">
                      <Icone nome="alunos" tamanho={14} />
                      {a.turma}
                    </div>
                  )}

                  {a.tem_prazo ? (
                    <>
                      <div className="alunos-prazo">
                        <Icone nome="relogio" tamanho={14} />
                        Entrada {porExtenso(a.data_entrada)}
                        {/* 🔑 Dizer QUEM pôs a data. A automática é o
                            dia em que ele abriu o EAD, que pode não
                            ser o dia em que o curso dele começou —
                            e é exatamente essa a data que a
                            secretaria vai querer corrigir. */}
                        {a.data_automatica && (
                          <span className="alunos-auto">marcada no 1º acesso</span>
                        )}
                      </div>
                      {/* O título do módulo vai no `title` e não
                          escrito: aqui cabem quatro datas numa
                          linha, e quatro títulos por extenso
                          empurrariam a régua pra três linhas em
                          cada aluno da lista. */}
                      <div className="alunos-regua">
                        {a.regua.map((p) => (
                          <span key={p.posicao} title={p.titulo ?? undefined}>
                            {p.posicao}º <strong>{porExtenso(p.abre_em)}</strong>
                          </span>
                        ))}
                      </div>
                    </>
                  ) : (
                    <div className="alunos-prazo alunos-prazo--sem">
                      Sem prazo — os módulos abrem quando ele conclui o anterior
                    </div>
                  )}
                </div>

                {/* ⚠️ SÓ DUAS AÇÕES AQUI, E O CADEADO ABERTO AGORA
                    ABRE MESMO. Até 01/09/2026b este botão era o
                    "tirar o prazo" — um cadeado aberto para uma ação
                    que na verdade FECHA o aluno na regra antiga. Ela
                    clicou procurando liberar um módulo e não achou.
                    Tirar o prazo é raro e virou um botão escrito,
                    dentro da janela de prazo, onde ele faz sentido. */}
                <div className="linha__acoes">
                  {!soVer && <button
                    className="acao"
                    onClick={() => setEditando(a)}
                    title={a.tem_prazo ? 'Mudar o prazo' : 'Cadastrar a data de entrada'}
                    aria-label={'Prazo de ' + (a.nome ?? a.matricula)}
                  >
                    <Icone nome="lapis" tamanho={18} />
                  </button>}
                  <button
                    className="acao"
                    onClick={() => setLiberando(a)}
                    title={soVer ? 'Ver os módulos deste aluno' : 'Liberar um módulo para este aluno'}
                    aria-label={(soVer ? 'Módulos de ' : 'Liberar módulo para ') + (a.nome ?? a.matricula)}
                  >
                    <Icone nome="cadeado-aberto" tamanho={18} />
                  </button>
                </div>
              </div>
            ))}
          </div>
        )}
      </section>

      {editando && (
        <JanelaDePrazo
          aluno={editando}
          aoFechar={() => setEditando(null)}
          aoSalvar={async (mensagem, regua) => {
            setEditando(null)
            setRecado({ texto: mensagem, regua })
            await carregar(busca)
          }}
          aoTirarPrazo={async () => {
            const feito = await tirarPrazo(editando)
            if (feito) setEditando(null)
          }}
        />
      )}

      {liberando && (
        <LiberarModulosDoAluno
          soVer={soVer}
          aluno={liberando}
          aoFechar={() => setLiberando(null)}
          aoMudar={async (mensagem) => {
            setRecado({ texto: mensagem, regua: null })
            await carregar(busca)
          }}
        />
      )}

      {confirmar.janela}
    </LayoutAdmin>
  )
}

// ============================================================
// A JANELA DE PRAZO.
//
// Serve pros dois casos: mexer no prazo de quem está na lista e
// incluir na mão quem ainda não entrou no EAD.
// ============================================================
function JanelaDePrazo({ aluno, aoFechar, aoSalvar, aoTirarPrazo }) {
  const novo = Boolean(aluno.novo)

  const [matricula, setMatricula] = useState(novo ? '' : aluno.matricula)

  // A data já vem SUGERIDA com o primeiro acesso do aluno — foi
  // decisão dela. Na maioria dos casos é a data certa, e a
  // secretaria só corrige quando o aluno matriculou num mês e só
  // abriu a plataforma noutro. Nada vale enquanto ela não salvar.
  const [data, setData] = useState(aluno.data_entrada ?? soODia(aluno.primeiro_acesso) ?? '')

  const [salvando, setSalvando] = useState(false)
  const [erro, setErro] = useState('')

  const sugerida = !aluno.data_entrada && Boolean(soODia(aluno.primeiro_acesso))

  async function salvar(e) {
    e.preventDefault()
    setSalvando(true)
    setErro('')

    try {
      const r = await api.post('/alunos/prazo', {
        matricula: matricula.trim(),
        data_entrada: data,
      })
      await aoSalvar(r.mensagem, r.regua ?? null)
    } catch (e2) {
      setErro(e2.message)
      setSalvando(false)
    }
  }

  return (
    <Modal
      titulo={novo ? 'Incluir aluno por matrícula' : 'Prazo do aluno'}
      sub={
        novo
          ? 'Para quem ainda não abriu as aulas em vídeo. O nome chega sozinho no primeiro acesso dele.'
          : (aluno.nome ?? 'Matrícula ' + aluno.matricula)
      }
      aoFechar={aoFechar}
    >
      <form className="form" onSubmit={salvar}>
        {erro && (
          <div className="recado-erro" role="alert">
            <Icone nome="atencao" tamanho={18} />
            <span>{erro}</span>
          </div>
        )}

        <div className="campo">
          <label className="campo__label" htmlFor="pz-mat">
            Matrícula
          </label>
          <input
            id="pz-mat"
            className="input"
            value={matricula}
            onChange={(e) => setMatricula(e.target.value)}
            // Só dá pra digitar quando é inclusão: mudar a
            // matrícula de uma linha existente moveria o prazo de
            // um aluno pro outro sem ninguém perceber.
            readOnly={!novo}
            required
            autoFocus={novo}
            style={{ maxWidth: 200, fontFamily: 'var(--mono)' }}
          />
        </div>

        <div className="campo">
          <label className="campo__label" htmlFor="pz-data">
            Data de entrada do aluno
          </label>
          <input
            id="pz-data"
            className="input"
            type="date"
            value={data}
            onChange={(e) => setData(e.target.value)}
            required
            autoFocus={!novo}
            style={{ maxWidth: 200 }}
          />
          <span className="dica">
            {aluno.data_automatica
              ? 'Marcada sozinha no primeiro acesso dele às aulas em vídeo. Corrija se a turma dele começou antes disso.'
              : sugerida
                ? 'Sugerida pelo primeiro acesso dele às aulas em vídeo. Corrija se a turma dele começou antes.'
                : 'É desta data que o relógio conta. O primeiro módulo abre nela.'}
          </span>
        </div>

        {/* 📌 09/09/2026 — aqui ficava o "um módulo a cada quantos
            dias". Ele saiu: o prazo de cada módulo é cadastrado no
            próprio módulo, na tela do curso. Módulo sem prazo
            cadastrado abre no padrao da escola. */}
        <p className="dica" style={{ marginTop: 0 }}>
          Depois de salvar, confira as datas que aparecem na lista: é assim que se pega um ano
          digitado errado.
        </p>

        {/* Tirar o prazo mora AQUI, e escrito por extenso. É uma
            ação rara e de consequência grande — o aluno sai da regra
            do tempo — então ela não pode ser um ícone solto na
            lista, do lado de ações do dia a dia. */}
        {aluno.tem_prazo && aoTirarPrazo && (
          <div className="alunos-tirar">
            <button type="button" className="link-perigo" onClick={aoTirarPrazo}>
              Tirar o prazo deste aluno
            </button>
            <span className="dica">
              Ele volta a abrir cada módulo concluindo o anterior. Não perde nada do que já
              assistiu.
            </span>
          </div>
        )}

        <div className="modal__botoes">
          <button type="button" className="btn btn--outline" onClick={aoFechar}>
            Cancelar
          </button>
          <button type="submit" className="btn btn--accent" disabled={salvando}>
            {salvando ? <span className="girando" /> : null}
            {salvando ? 'Salvando…' : 'Salvar prazo'}
          </button>
        </div>
      </form>
    </Modal>
  )
}

// ============================================================
// LiberarModulosDoAluno — OS MÓDULOS DESTE ALUNO, UM A UM.
//
// 📌 Nasceu em 01/09/2026b. Antes, liberar um módulo pra um aluno
// só era possível indo na tela do MÓDULO e digitando a matrícula
// de cor. Mas a pergunta nunca nasce assim: nasce olhando pro
// aluno ("o que está travando a Adrielly?"). Esta janela responde
// isso na linha dele.
//
// 🔑 ELA MOSTRA A DATA DE CADA MÓDULO ANTES DE LIBERAR. Sem isso a
// secretaria liberaria no escuro — e liberaria à toa um módulo que
// abre sozinho na semana que vem.
// ============================================================
function LiberarModulosDoAluno({ aluno, aoFechar, aoMudar, soVer = false }) {
  const [modulos, setModulos] = useState([])
  const [cabecalho, setCabecalho] = useState(null)
  const [aviso, setAviso] = useState('')
  const [carregando, setCarregando] = useState(true)
  const [ocupado, setOcupado] = useState(0)
  const [erro, setErro] = useState('')

  async function carregar() {
    try {
      const r = await api.get('/alunos/' + encodeURIComponent(aluno.matricula) + '/modulos')
      setModulos(r.modulos ?? [])
      setCabecalho(r.aluno ?? null)
      setAviso(r.aviso ?? '')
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
  }, [aluno.matricula])

  async function liberar(modulo) {
    setOcupado(modulo.id)
    setErro('')
    try {
      const r = await api.post('/modulos/' + modulo.id + '/liberar', {
        matricula: aluno.matricula,
        motivo: 'liberado pela tela de Alunos',
      })
      await carregar()
      await aoMudar(r.mensagem ?? 'Módulo liberado.')
    } catch (e) {
      setErro(e.message)
    } finally {
      setOcupado(0)
    }
  }

  async function retirar(modulo) {
    setOcupado(modulo.id)
    setErro('')
    try {
      const r = await api.delete('/modulos/' + modulo.id + '/liberar', {
        matricula: aluno.matricula,
      })
      await carregar()
      await aoMudar(r.mensagem ?? 'Liberação retirada.')
    } catch (e) {
      setErro(e.message)
    } finally {
      setOcupado(0)
    }
  }

  return (
    <Modal
      largo
      titulo={soVer ? 'Módulos do aluno' : 'Liberar módulo para o aluno'}
      sub={aluno.nome ?? 'Matrícula ' + aluno.matricula}
      aoFechar={aoFechar}
    >
      {erro && (
        <div className="recado-erro" role="alert">
          <Icone nome="atencao" tamanho={18} />
          <span>{erro}</span>
        </div>
      )}

      {cabecalho?.turma && (
        <p className="dica" style={{ marginTop: 4 }}>
          Turma <strong>{cabecalho.turma}</strong>. Para abrir um módulo para a turma inteira, o
          caminho é a tela do curso — aqui é aluno por aluno.
        </p>
      )}

      {carregando ? (
        <div className="carregando-centro">
          <span className="girando" />
        </div>
      ) : aviso ? (
        <p className="admin-vazio" style={{ padding: '22px 0' }}>
          {aviso}
        </p>
      ) : modulos.length === 0 ? (
        <p className="admin-vazio" style={{ padding: '22px 0' }}>
          O curso deste aluno ainda não tem módulos cadastrados.
        </p>
      ) : (
        <div className="alunos-modulos">
          {modulos.map((m) => (
            <div className="alunos-modulo" key={m.id}>
              <div style={{ minWidth: 0 }}>
                <div className="linha__t">
                  {m.posicao}º módulo — {m.titulo}
                </div>
                <div className={'alunos-modulo__s alunos-modulo__s--' + m.estado}>
                  {m.estado === 'liberado' && (
                    <>
                      <Icone nome="cadeado-aberto" tamanho={14} />
                      {m.liberado_turma && !m.liberado_aluno
                        ? 'Aberto pela liberação da turma'
                        : 'Aberto — liberado na mão'}
                    </>
                  )}
                  {m.estado === 'aberto' && (
                    <>
                      <Icone nome="check" tamanho={14} />
                      {m.abre_em ? 'Aberto desde ' + porExtenso(m.abre_em) : 'Aberto'}
                    </>
                  )}
                  {/* 📌 09/09/2026b — O MOTIVO VEM PRONTO DO
                      SERVIDOR, palavra por palavra igual ao que o
                      aluno está lendo no cadeado dele.

                      🔑 Antes esta tela montava a própria frase, e
                      dava pra fazer isso enquanto o cadeado era só
                      a data. Agora o módulo pode estar fechado por
                      data, por não ter concluído o anterior, ou
                      pelos dois — e a secretaria precisa saber
                      QUAL, porque é ela quem vai responder ao
                      aluno que ligou perguntando. */}
                  {m.estado === 'fechado' && (
                    <>
                      <Icone nome={m.abre_em ? 'relogio' : 'cadeado'} tamanho={14} />
                      {m.por_que_fechado ?? 'Fechado'}
                    </>
                  )}
                </div>
              </div>

              {!soVer && <div className="linha__acoes">
                {/* Quem foi liberado PELA TURMA não tem o que
                    retirar aqui: a liberação não é dele, é da turma,
                    e desfazer no lugar errado é como a secretaria
                    passa meia hora sem entender por que "não sai". */}
                {m.liberado_aluno ? (
                  <button
                    className="btn btn--sm btn--outline"
                    onClick={() => retirar(m)}
                    disabled={ocupado === m.id}
                  >
                    {ocupado === m.id ? <span className="girando" /> : <Icone nome="cadeado" tamanho={16} />}
                    Retirar
                  </button>
                ) : m.liberado_turma ? (
                  <span className="dica">liberado pela turma</span>
                ) : (
                  <button
                    className="btn btn--sm"
                    onClick={() => liberar(m)}
                    disabled={ocupado === m.id}
                  >
                    {ocupado === m.id ? (
                      <span className="girando" />
                    ) : (
                      <Icone nome="cadeado-aberto" tamanho={16} />
                    )}
                    Liberar
                  </button>
                )}
              </div>}
            </div>
          ))}
        </div>
      )}

      <div className="modal__botoes">
        <button type="button" className="btn btn--outline" onClick={aoFechar}>
          Fechar
        </button>
      </div>
    </Modal>
  )
}

// ------------------------------------------------------------
// "2026-03-10" vira "10/03/2026".
//
// ⚠️ Feito na mão, sem new Date(): o navegador lê "2026-03-10"
// como meia-noite em Londres, e no Brasil isso volta um dia —
// a data apareceria 09/03 na tela e ninguém entenderia por quê.
// ------------------------------------------------------------
function porExtenso(iso) {
  if (!iso) return ''
  const [a, m, d] = String(iso).slice(0, 10).split('-')
  return d && m && a ? `${d}/${m}/${a}` : String(iso)
}

// "2026-03-10 14:22:01" vira "2026-03-10" (o que o campo de data
// espera).
function soODia(dataHora) {
  if (!dataHora) return null
  return String(dataHora).slice(0, 10)
}
