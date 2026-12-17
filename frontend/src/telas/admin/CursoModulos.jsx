// ============================================================
// CursoModulos.jsx — OS MÓDULOS DE UM CURSO.
//
// É onde a escola monta o conteúdo: cria os módulos, e dentro
// de cada um cria as aulas.
//
// Os módulos aparecem abertos, com as aulas dentro, em vez de
// exigir mais um clique pra ver o que tem em cada um. Quem monta
// curso precisa ver o todo pra saber o que falta.
// ============================================================

import { useEffect, useState } from 'react'
import { useParams, useNavigate } from 'react-router-dom'
import { api } from '../../lib/api'
import { useSessao } from '../../lib/sessao'
import { LayoutAdmin } from '../../componentes/LayoutAdmin'
import { Icone } from '../../componentes/Icone'
import { Modal, useConfirmacao } from '../../componentes/Modal'
import { FormularioDeAula } from './FormularioDeAula'
import { LiberarModulo } from './LiberarModulo'
import { CopiarModulo } from './CopiarModulo'

export function CursoModulos() {
  const { id: cursoId } = useParams()
  const navegar = useNavigate()
  const { usuario } = useSessao()

  // ------------------------------------------------------------
  // QUEM PODE APAGAR CONTEÚDO: só o administrador geral.
  // Decisão da direção, 27/08/2026. A coordenação continua criando
  // e editando módulo e aula normalmente — só não apaga.
  //
  // ⚠️ Esconder o botão é CONFORTO, não é a tranca: o servidor
  // recusa o pedido de quem não é super (Auth::requireSuper em
  // modulos_excluir e aulas_excluir). Se um dia esta linha sumir
  // por engano, o estrago continua impossível.
  //
  // O motivo de esconder mesmo assim: oferecer um botão que vai
  // dar erro é pior do que não ter botão nenhum.
  // ------------------------------------------------------------
  const podeApagar = usuario?.adminRole === 'super'

  const [dados, setDados] = useState(null)
  const [erro, setErro] = useState('')
  const [carregando, setCarregando] = useState(true)

  // As aulas de cada módulo: { idDoModulo: [aulas] }
  const [aulasPorModulo, setAulasPorModulo] = useState({})

  // As disciplinas de cada módulo: { idDoModulo: [disciplinas] }
  // Lista vazia é NORMAL: é o módulo antigo, com as aulas soltas.
  const [disciplinasPorModulo, setDisciplinasPorModulo] = useState({})

  // Os exercícios de cada módulo: { idDoModulo: [exercicios] }
  const [exerciciosPorModulo, setExerciciosPorModulo] = useState({})

  // Qual janela está aberta.
  const [moduloEmEdicao, setModuloEmEdicao] = useState(null)   // {} = novo
  const [aulaEmEdicao, setAulaEmEdicao] = useState(null)       // {moduloId, aula, disciplinaId}
  const [discEmEdicao, setDiscEmEdicao] = useState(null)       // {moduloId, disciplina}
  const [moduloALiberar, setModuloALiberar] = useState(null)   // o módulo
  const [moduloACopiar, setModuloACopiar] = useState(null)     // o módulo

  const confirmar = useConfirmacao()

  async function carregar() {
    try {
      const r = await api.get('/modulos?curso_id=' + cursoId)
      setDados(r)

      // Busca as aulas e os exercícios de todos os módulos DE UMA
      // VEZ, em paralelo. Um de cada vez faria a tela aparecer aos
      // pedaços.
      const [listasDeAulas, listasDeExercicios, listasDeDisciplinas] = await Promise.all([
        Promise.all(
          r.modulos.map((m) =>
            api
              .get('/aulas?modulo_id=' + m.id)
              .then((x) => [m.id, x.aulas])
              // Se uma falhar, ela vira lista vazia em vez de
              // derrubar a tela inteira.
              .catch(() => [m.id, []]),
          ),
        ),
        Promise.all(
          r.modulos.map((m) =>
            api
              .get('/exercicios?modulo_id=' + m.id)
              .then((x) => [m.id, x.exercicios])
              .catch(() => [m.id, []]),
          ),
        ),
        Promise.all(
          r.modulos.map((m) =>
            api
              .get('/disciplinas?modulo_id=' + m.id)
              .then((x) => [m.id, x.disciplinas])
              .catch(() => [m.id, []]),
          ),
        ),
      ])
      setAulasPorModulo(Object.fromEntries(listasDeAulas))
      setExerciciosPorModulo(Object.fromEntries(listasDeExercicios))
      setDisciplinasPorModulo(Object.fromEntries(listasDeDisciplinas))
      setErro('')
    } catch (e) {
      setErro(e.message)
    } finally {
      setCarregando(false)
    }
  }

  useEffect(() => {
    setCarregando(true)
    carregar()
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, [cursoId])

  async function apagarModulo(modulo) {
    const aulas = aulasPorModulo[modulo.id]?.length ?? 0

    const ok = await confirmar.perguntar({
      titulo: 'Apagar o módulo?',
      texto:
        aulas > 0
          ? `"${modulo.titulo}" tem ${aulas} ${aulas === 1 ? 'aula' : 'aulas'} dentro. Apagar o módulo apaga as aulas junto, e o progresso dos alunos nelas. Isso não tem volta.`
          : `"${modulo.titulo}" será apagado. Isso não tem volta.`,
      botao: 'Apagar mesmo assim',
      perigo: true,
    })
    if (!ok) return

    try {
      // O servidor exige "confirmar" quando há conteúdo dentro —
      // é a trava que impede apagar sem querer.
      await api.delete('/modulos/' + modulo.id, { confirmar: true })
      await carregar()
    } catch (e) {
      setErro(e.message)
    }
  }

  // ------------------------------------------------------------
  // ORGANIZAR — o que o arrastar salva.
  //
  // `plano` é a organização INTEIRA do módulo:
  //   { disciplinas: [{ id, aulas: [ids] }], soltas: [ids] }
  //
  // 🔑 A TELA MUDA ANTES DE O SERVIDOR RESPONDER (e isso é de
  // propósito): arrastar tem que parecer instantâneo, senão a
  // pessoa solta a aula, vê ela voltar pro lugar antigo por meio
  // segundo e acha que não funcionou — e arrasta de novo.
  // Se o servidor recusar, a tela recarrega do servidor e volta
  // ao que realmente está gravado.
  // ------------------------------------------------------------
  async function organizar(moduloId, plano) {
    const disciplinasAntes = disciplinasPorModulo[moduloId] ?? []
    const aulasAntes = aulasPorModulo[moduloId] ?? []

    // --- 1. Redesenha na hora ---
    const porId = Object.fromEntries(disciplinasAntes.map((d) => [d.id, d]))
    const novasDisciplinas = [
      ...plano.disciplinas.map((d) => porId[d.id]).filter(Boolean),
      // As que o arrastar não citou continuam existindo, no fim —
      // é o mesmo que o servidor faz.
      ...disciplinasAntes.filter((d) => !plano.disciplinas.some((x) => x.id === d.id)),
    ]

    const aulaPorId = Object.fromEntries(aulasAntes.map((a) => [a.id, a]))
    const novasAulas = []
    for (const d of plano.disciplinas) {
      for (const id of d.aulas) {
        if (aulaPorId[id]) novasAulas.push({ ...aulaPorId[id], disciplina_id: d.id })
      }
    }
    for (const id of plano.soltas) {
      if (aulaPorId[id]) novasAulas.push({ ...aulaPorId[id], disciplina_id: null })
    }
    // Qualquer aula que o plano não mencionou continua onde estava.
    for (const a of aulasAntes) {
      if (!novasAulas.some((x) => x.id === a.id)) novasAulas.push(a)
    }

    setDisciplinasPorModulo((atual) => ({ ...atual, [moduloId]: novasDisciplinas }))
    setAulasPorModulo((atual) => ({ ...atual, [moduloId]: novasAulas }))

    // --- 2. Grava ---
    try {
      await api.put('/modulos/' + moduloId + '/organizar', plano)
      setErro('')
    } catch (e) {
      setErro('Não consegui salvar a nova ordem: ' + e.message)
      await carregar()   // volta pro que está gravado de verdade
    }
  }

  async function apagarDisciplina(disciplina) {
    const n = disciplina.total_aulas ?? 0

    // ⚠️ O texto diz o que REALMENTE acontece, e é diferente do
    // apagar módulo: aqui as aulas NÃO somem, elas voltam a ser
    // aulas soltas do módulo. Se a confirmação dissesse "isso não
    // tem volta" como as outras, o professor não apagaria uma
    // disciplina errada nem quando fosse seguro.
    const ok = await confirmar.perguntar({
      titulo: 'Apagar a disciplina?',
      texto:
        n > 0
          ? `"${disciplina.titulo}" tem ${n} ${n === 1 ? 'aula' : 'aulas'} dentro. ` +
            `${n === 1 ? 'Ela não será apagada' : 'Elas não serão apagadas'}: ` +
            `${n === 1 ? 'volta' : 'voltam'} a ser ${n === 1 ? 'aula solta' : 'aulas soltas'} do módulo, ` +
            'com o progresso dos alunos intacto.'
          : `"${disciplina.titulo}" está vazia e será apagada.`,
      botao: 'Apagar disciplina',
      perigo: true,
    })
    if (!ok) return

    try {
      await api.delete('/disciplinas/' + disciplina.id)
      await carregar()
    } catch (e) {
      setErro(e.message)
    }
  }

  async function apagarAula(aula) {
    const ok = await confirmar.perguntar({
      titulo: 'Apagar a aula?',
      texto: `"${aula.titulo}" será apagada, junto com o progresso dos alunos nela. Isso não tem volta.`,
      botao: 'Apagar mesmo assim',
      perigo: true,
    })
    if (!ok) return

    try {
      await api.delete('/aulas/' + aula.id, { confirmar: true })
      await carregar()
    } catch (e) {
      setErro(e.message)
    }
  }

  if (carregando) {
    return (
      <LayoutAdmin titulo="Carregando…">
        <div className="carregando-centro">
          <span className="girando" />
        </div>
      </LayoutAdmin>
    )
  }

  // 📌 17/11/2026 — "Novo minicurso" abre a MESMA janela, já marcada.
  const acoes = (
    <>
      <button className="btn btn--outline btn--sm" onClick={() => setModuloEmEdicao({ minicurso: true })}>
        <Icone nome="mais" tamanho={16} />
        Novo minicurso
      </button>
      <button className="btn btn--accent btn--sm" onClick={() => setModuloEmEdicao({})}>
        <Icone nome="mais" tamanho={16} />
        Novo módulo
      </button>
    </>
  )

  // Só os módulos comuns contam número e prazo (minicurso é livre).
  const modulosComuns = (dados?.modulos ?? []).filter((m) => !m.minicurso)

  return (
    <LayoutAdmin titulo={dados?.curso?.nome ?? 'Curso'} caminho="Cursos" acoes={acoes}>
      <button
        className="btn btn--outline btn--sm"
        style={{ alignSelf: 'flex-start' }}
        onClick={() => navegar('/')}
      >
        <Icone nome="voltar" tamanho={16} />
        Todos os cursos
      </button>

      {erro && (
        <div className="recado-erro" role="alert">
          <Icone nome="atencao" tamanho={18} />
          <span>{erro}</span>
        </div>
      )}

      {dados?.modulos?.length === 0 && (
        <section className="card">
          <div className="card__body">
            <p className="admin-vazio">
              Este curso ainda não tem módulos.
              <br />
              Comece criando o <strong>Módulo 1</strong>.
            </p>
          </div>
        </section>
      )}

      {dados?.modulos?.map((modulo, iModulo) => (
        <section className="card" key={modulo.id}>
          <div className="card__head">
            <div>
              <span className="card__title">
                {modulo.minicurso ? 'Minicurso' : 'Módulo ' + modulo.numero} — {modulo.titulo}
              </span>
              {modulo.descricao && <div className="linha__s">{modulo.descricao}</div>}

              {/* 📌 17/11/2026 — minicurso não tem prazo: diz a regra dele. */}
              {modulo.minicurso ? (
                <div className="modulo-prazo">
                  <Icone nome="cadeado-aberto" tamanho={14} />
                  <span>
                    Abre <strong>na hora</strong> para os alunos deste curso, num cartão separado,
                    e não conta no progresso do curso
                    {/* 📌 25/11/2026 — a carga do certificado, à vista. */}
                    {modulo.carga_horaria ? ` · carga horária ${modulo.carga_horaria} h` : ''}
                  </span>
                  {/* 📌 08/12/2026 — quem responde as dúvidas, à vista. */}
                  <span className="disc-dono">
                    <Icone nome="perfil" tamanho={12} />
                    {modulo.professor_nome ?? 'dúvidas com a coordenação'}
                  </span>
                </div>
              ) : (
                /* 📌 09/09/2026 — QUANDO ESTE MÓDULO ABRE.
                   Fica aqui, na lista, e não só dentro da janela de
                   editar, porque o calendário do curso só faz
                   sentido visto INTEIRO: é olhando os módulos um
                   embaixo do outro que se percebe que o 3º abre
                   depois do 4º. */
                <PrazoDoModulo
                  modulo={modulo}
                  anterior={iModulo > 0 ? dados.modulos[iModulo - 1] : null}
                  diasPadrao={dados?.dias_padrao ?? 180}
                />
              )}
            </div>

            <div className="linha__acoes">
              {/* Nova DISCIPLINA vem antes de nova aula de
                  propósito: num módulo organizado é a disciplina
                  que se cria primeiro, e a aula entra dentro dela.

                  ⚠️ Ícone "curso" e não "modulos": o de módulos já
                  está nesta mesma fileira, no botão do banco de
                  questões. Dois desenhos iguais lado a lado fazem
                  a pessoa clicar no errado. */}
              <button
                className="acao"
                onClick={() => setDiscEmEdicao({ moduloId: modulo.id, disciplina: null })}
                aria-label={'Nova disciplina no módulo ' + modulo.numero}
                title="Nova disciplina"
              >
                <Icone nome="curso" tamanho={18} />
              </button>
              <button
                className="acao"
                onClick={() => setAulaEmEdicao({ moduloId: modulo.id, aula: null })}
                aria-label={'Nova aula no módulo ' + modulo.numero}
                title="Nova aula"
              >
                <Icone nome="mais" tamanho={18} />
              </button>
              <button
                className="acao"
                onClick={() => navegar('/modulo/' + modulo.id + '/exercicio/novo')}
                aria-label={'Novo exercício no módulo ' + modulo.numero}
                title="Novo exercício"
              >
                <Icone nome="exercicio" tamanho={18} />
              </button>
              {/* O banco de questões do módulo: as perguntas que
                  os exercícios sorteiam, pra cada tentativa do
                  aluno cair diferente. */}
              <button
                className="acao"
                onClick={() => navegar('/modulo/' + modulo.id + '/banco')}
                aria-label={'Banco de questões do módulo ' + modulo.numero}
                title="Banco de questões"
              >
                <Icone nome="modulos" tamanho={18} />
              </button>
              {/* Minicurso já é livre: não há o que liberar. */}
              {!modulo.minicurso && (
                <button
                  className="acao"
                  onClick={() => setModuloALiberar(modulo)}
                  aria-label={'Liberar o módulo ' + modulo.numero + ' para um aluno'}
                  title="Liberar para um aluno"
                >
                  <Icone nome="cadeado-aberto" tamanho={18} />
                </button>
              )}
              {/* Copiar o módulo inteiro pras outras unidades —
                  disciplinas, aulas, material, exercícios e o
                  banco de questões de uma vez. Sem isto, quem
                  cadastra digita tudo três vezes. */}
              <button
                className="acao"
                onClick={() => setModuloACopiar(modulo)}
                aria-label={'Copiar o módulo ' + modulo.numero + ' para outra unidade'}
                title="Copiar para outra unidade"
              >
                <Icone nome="copiar" tamanho={18} />
              </button>
              <button
                className="acao"
                onClick={() => setModuloEmEdicao(modulo)}
                aria-label={'Editar o módulo ' + modulo.numero}
                title="Editar módulo"
              >
                <Icone nome="lapis" tamanho={18} />
              </button>
              {podeApagar && (
                <button
                  className="acao acao--perigo"
                  onClick={() => apagarModulo(modulo)}
                  aria-label={'Apagar o módulo ' + modulo.numero}
                  title="Apagar módulo"
                >
                  <Icone nome="lixo" tamanho={18} />
                </button>
              )}
            </div>
          </div>

          {/* ---------- As aulas ----------
              Dois desenhos possíveis, e é de propósito:

              • MÓDULO SEM DISCIPLINA → a lista simples de sempre.
                É como está todo o conteúdo cadastrado antes de
                29/08/2026, e ele não muda de aparência sozinho.

              • MÓDULO COM DISCIPLINA → uma caixa por disciplina,
                na ordem, com as aulas dentro. É a ordem das caixas
                que decide o cadeado do aluno. */}
          <ListaDeAulas
            modulo={modulo}
            disciplinas={disciplinasPorModulo[modulo.id] ?? []}
            aulas={aulasPorModulo[modulo.id] ?? []}
            // 📌 03/09/2026 — os exercícios entram AQUI, pra cada um
            // aparecer embaixo da aula dele. Os que não são de aula
            // nenhuma (revisão do módulo) sobram e vão pro bloco
            // logo abaixo desta lista.
            exercicios={exerciciosPorModulo[modulo.id] ?? []}
            aoVerNotas={(ex) => navegar('/notas/' + ex.id)}
            aoEditarExercicio={(ex) => navegar('/exercicio/' + ex.id)}
            podeApagar={podeApagar}
            aoNovaAula={(disciplinaId) =>
              setAulaEmEdicao({ moduloId: modulo.id, aula: null, disciplinaId })
            }
            aoEditarAula={(aula) => setAulaEmEdicao({ moduloId: modulo.id, aula })}
            aoApagarAula={apagarAula}
            aoEditarDisciplina={(disciplina) =>
              setDiscEmEdicao({ moduloId: modulo.id, disciplina })
            }
            aoApagarDisciplina={apagarDisciplina}
            aoReorganizar={(plano) => organizar(modulo.id, plano)}
          />

          {/* ---------- A revisão do módulo ----------
              📌 03/09/2026 — ESTE BLOCO ERA "Exercícios" E TINHA
              TODOS ELES. Por decisão da direção, o exercício preso a
              uma aula foi pra dentro da aula (ver ListaDeAulas), e
              aqui sobrou só o que NÃO é de aula nenhuma.

              🔑 Ele não podia simplesmente sumir: a revisão do módulo
              existe de verdade (aula_id = null), e sem lugar próprio
              ela ficaria invisível na tela de quem monta o curso.
              Fica no fim porque é onde ela existe no curso: o aluno
              assiste tudo e só então revisa o conjunto. */}
          {(() => {
            // 🪤 O CRITÉRIO NÃO É "aula_id vazio", E ISSO IMPORTA.
            //
            // Uma aula pode ser DESATIVADA em vez de apagada — o
            // próprio aulas_excluir recomenda isso ("some do app do
            // aluno e o histórico continua lá"). A aula desativada
            // não vem mais em /aulas, mas o exercício dela continua
            // vindo em /exercicios, com o aula_id preenchido.
            //
            // Filtrando por "aula_id vazio", esse exercício não
            // apareceria embaixo de aula nenhuma (a aula sumiu) NEM
            // aqui — sumiria da tela inteira, sem erro nenhum, e o
            // professor não teria como saber que ele existe.
            //
            // Por isso o critério é: tudo o que NÃO foi desenhado
            // embaixo de alguma aula cai aqui.
            const idsDasAulas = new Set((aulasPorModulo[modulo.id] ?? []).map((a) => a.id))
            const foraDeAula = (exerciciosPorModulo[modulo.id] ?? []).filter(
              (ex) => !ex.aula_id || !idsDasAulas.has(ex.aula_id),
            )
            if (foraDeAula.length === 0) return null

            // Os órfãos (aula desativada) são poucos e excepcionais,
            // mas precisam ser ditos com outro nome: chamá-los de
            // "revisão do módulo" seria mentir sobre o que são.
            const orfaos = foraDeAula.filter((ex) => ex.aula_id)
            const revisao = foraDeAula.filter((ex) => !ex.aula_id)

            return (
              <div className="exercicios-do-modulo">
                <div className="exercicios-do-modulo__titulo">
                  {revisao.length > 0 ? 'Revisão do módulo' : 'Exercícios sem aula na tela'}
                </div>

                {revisao.length > 0 && (
                  <p className="dica" style={{ padding: '0 20px 8px' }}>
                    {revisao.length === 1 ? 'Este exercício não está' : 'Estes exercícios não estão'}{' '}
                    preso{revisao.length === 1 ? '' : 's'} a nenhuma aula:{' '}
                    {revisao.length === 1 ? 'ele abre' : 'eles abrem'} junto com o módulo e não
                    segura{revisao.length === 1 ? '' : 'm'} a fila das aulas.
                  </p>
                )}

                {revisao.map((ex) => (
                  <LinhaDeExercicio
                    key={ex.id}
                    exercicio={ex}
                    aoVerNotas={() => navegar('/notas/' + ex.id)}
                    aoEditar={() => navegar('/exercicio/' + ex.id)}
                  />
                ))}

                {orfaos.length > 0 && (
                  <>
                    <div className="exercicios-do-modulo__titulo">Aula desativada</div>
                    <p className="dica" style={{ padding: '0 20px 8px' }}>
                      {orfaos.length === 1 ? 'Este exercício está preso' : 'Estes exercícios estão presos'}{' '}
                      a uma aula que não está mais na lista — provavelmente ela foi{' '}
                      <strong>desativada</strong>. O aluno não consegue abrir{' '}
                      {orfaos.length === 1 ? 'ele' : 'eles'} enquanto a aula não voltar.
                    </p>
                    {orfaos.map((ex) => (
                      <LinhaDeExercicio
                        key={ex.id}
                        exercicio={ex}
                        aoVerNotas={() => navegar('/notas/' + ex.id)}
                        aoEditar={() => navegar('/exercicio/' + ex.id)}
                      />
                    ))}
                  </>
                )}
              </div>
            )
          })()}
        </section>
      ))}

      {/* ---------- As janelas ---------- */}
      {moduloEmEdicao && (
        <FormularioDeModulo
          cursoId={Number(cursoId)}
          modulo={moduloEmEdicao.id ? moduloEmEdicao : null}
          comecaMinicurso={Boolean(moduloEmEdicao.minicurso)}
          proximoNumero={modulosComuns.length + 1}
          /* O que vale se o campo do prazo ficar em branco. Sai
             daqui, e não de dentro da janela, porque depende da
             POSIÇÃO do módulo na lista — coisa que só quem tem a
             lista inteira sabe. */
          diasSePadrao={
            (dados?.dias_padrao ?? 180) *
            (moduloEmEdicao.id
              ? Math.max(0, modulosComuns.findIndex((m) => m.id === moduloEmEdicao.id))
              : modulosComuns.length)
          }
          aoFechar={() => setModuloEmEdicao(null)}
          aoSalvar={async () => {
            setModuloEmEdicao(null)
            await carregar()
          }}
        />
      )}

      {discEmEdicao && (
        <FormularioDeDisciplina
          moduloId={discEmEdicao.moduloId}
          disciplina={discEmEdicao.disciplina}
          aoFechar={() => setDiscEmEdicao(null)}
          aoSalvar={async () => {
            setDiscEmEdicao(null)
            await carregar()
          }}
        />
      )}

      {aulaEmEdicao && (
        <FormularioDeAula
          moduloId={aulaEmEdicao.moduloId}
          aula={aulaEmEdicao.aula}
          // A lista pra ela escolher em qual disciplina a aula
          // entra. Vazia = módulo sem disciplina, e aí o campo nem
          // aparece (ver FormularioDeAula).
          disciplinas={disciplinasPorModulo[aulaEmEdicao.moduloId] ?? []}
          disciplinaId={aulaEmEdicao.disciplinaId}
          aoFechar={() => setAulaEmEdicao(null)}
          aoSalvar={async () => {
            setAulaEmEdicao(null)
            await carregar()
          }}
        />
      )}

      {moduloALiberar && (
        <LiberarModulo modulo={moduloALiberar} aoFechar={() => setModuloALiberar(null)} />
      )}

      {/* Copiar não mexe em NADA deste curso — só cria conteúdo
          nas outras unidades. Por isso ao fechar não é preciso
          recarregar a tela. */}
      {moduloACopiar && (
        <CopiarModulo modulo={moduloACopiar} aoFechar={() => setModuloACopiar(null)} />
      )}

      {confirmar.janela}
    </LayoutAdmin>
  )
}

// ============================================================
// AS AULAS DE UM MÓDULO — com ou sem disciplina.
//
// 🔑 POR QUE UM COMPONENTE SÓ PARA OS DOIS CASOS: porque os dois
// convivem de verdade. O curso antigo tem as aulas soltas no
// módulo; o novo tem disciplinas; e um módulo em meio de
// organização tem os dois ao mesmo tempo. Escrever isso em dois
// lugares faria a linha da aula divergir com o tempo — alguém
// arrumaria o botão de apagar num lado e esqueceria do outro.
// ============================================================
function ListaDeAulas({
  modulo,
  disciplinas,
  aulas,
  exercicios = [],
  podeApagar,
  aoNovaAula,
  aoEditarAula,
  aoApagarAula,
  aoVerNotas,
  aoEditarExercicio,
  aoEditarDisciplina,
  aoApagarDisciplina,
  aoReorganizar,
}) {
  const soltas = aulas.filter((a) => !a.disciplina_id)

  // ------------------------------------------------------------
  // 📌 03/09/2026 — OS EXERCÍCIOS DE CADA AULA.
  //
  // O que NÃO tem aula_id fica de fora de propósito: é a revisão do
  // módulo, e ela tem bloco próprio no fim (ver CursoModulos).
  //
  // ⚠️ A conta é feita UMA VEZ aqui, e não dentro de cada linha:
  // um filter por aula percorreria a lista inteira de exercícios a
  // cada aula desenhada.
  // ------------------------------------------------------------
  const exerciciosPorAula = {}
  for (const ex of exercicios) {
    if (!ex.aula_id) continue
    if (!exerciciosPorAula[ex.aula_id]) exerciciosPorAula[ex.aula_id] = []
    exerciciosPorAula[ex.aula_id].push(ex)
  }

  // O que toda LinhaDeAula precisa pra desenhar os exercícios dela.
  const exerciciosDa = (aulaId) => ({
    exercicios: exerciciosPorAula[aulaId] ?? [],
    aoVerNotas,
    aoEditarExercicio,
  })

  // ------------------------------------------------------------
  // O ARRASTAR.
  //
  // `pegou` é o que está na mão: { tipo: 'aula'|'disciplina', id }.
  // `alvo` é onde vai cair, só pra desenhar a marca de "solta
  // aqui" — sem essa marca a pessoa solta no escuro e não entende
  // por que a aula foi parar onde foi.
  //
  // ⚠️ O LÁPIS CONTINUA FUNCIONANDO. Arrastar é atalho: em tela de
  // toque o arrastar do navegador não funciona direito, e se ele
  // fosse o único caminho a pessoa ficaria sem jeito de organizar.
  // ------------------------------------------------------------
  const [pegou, setPegou] = useState(null)
  const [alvo, setAlvo] = useState(null)

  // Monta o plano que o servidor espera a partir do que está na
  // tela AGORA — e é sempre o módulo inteiro, nunca um pedaço.
  function planoAtual() {
    return {
      disciplinas: disciplinas.map((d) => ({
        id: d.id,
        aulas: aulas.filter((a) => a.disciplina_id === d.id).map((a) => a.id),
      })),
      soltas: soltas.map((a) => a.id),
    }
  }

  // Tira um id de todas as listas do plano (é o "levantar" da aula).
  function tirar(plano, aulaId) {
    return {
      disciplinas: plano.disciplinas.map((d) => ({
        id: d.id,
        aulas: d.aulas.filter((x) => x !== aulaId),
      })),
      soltas: plano.soltas.filter((x) => x !== aulaId),
    }
  }

  // Solta a aula numa disciplina (ou nas soltas, com destino null).
  // `antesDe` = cai na frente daquela aula; null = vai pro fim.
  function soltarAula(aulaId, destinoDisciplinaId, antesDe = null) {
    const plano = tirar(planoAtual(), aulaId)

    const lista =
      destinoDisciplinaId === null
        ? plano.soltas
        : plano.disciplinas.find((d) => d.id === destinoDisciplinaId)?.aulas

    if (!lista) return

    const onde = antesDe !== null ? lista.indexOf(antesDe) : -1
    if (onde >= 0) lista.splice(onde, 0, aulaId)
    else lista.push(aulaId)

    aoReorganizar(plano)
  }

  // Solta a disciplina antes de outra (é o reordenar).
  function soltarDisciplina(discId, antesDe) {
    if (discId === antesDe) return

    const plano = planoAtual()
    const i = plano.disciplinas.findIndex((d) => d.id === discId)
    if (i < 0) return

    const [movida] = plano.disciplinas.splice(i, 1)
    const j = plano.disciplinas.findIndex((d) => d.id === antesDe)
    if (j >= 0) plano.disciplinas.splice(j, 0, movida)
    else plano.disciplinas.push(movida)

    aoReorganizar(plano)
  }

  function largar() {
    setPegou(null)
    setAlvo(null)
  }

  // O que vai em toda linha/caixa que aceita ser arrastada.
  const daPraArrastar = (tipo, id) => ({
    draggable: true,
    onDragStart: (e) => {
      // Sem isto o Firefox não começa o arrasto.
      e.dataTransfer.setData('text/plain', String(id))
      e.dataTransfer.effectAllowed = 'move'
      setPegou({ tipo, id })
    },
    onDragEnd: largar,
  })

  // --- O módulo antigo: a lista simples, como sempre foi ---
  //
  // Sem disciplina não há para onde arrastar, então aqui o
  // arrastar só muda a ordem das aulas entre elas.
  if (disciplinas.length === 0) {
    return (
      <div>
        {aulas.length === 0 ? (
          <p className="admin-vazio" style={{ padding: '24px 20px' }}>
            Nenhuma aula neste módulo ainda.
          </p>
        ) : (
          aulas.map((aula, i) => (
            <LinhaDeAula
              key={aula.id}
              aula={aula}
              {...exerciciosDa(aula.id)}
              numero={i + 1}
              podeApagar={podeApagar}
              aoEditar={aoEditarAula}
              aoApagar={aoApagarAula}
              arrastavel={daPraArrastar('aula', aula.id)}
              ehAlvo={alvo === 'aula-' + aula.id}
              aoPassarPorCima={(e) => {
                if (pegou?.tipo !== 'aula' || pegou.id === aula.id) return
                e.preventDefault()
                setAlvo('aula-' + aula.id)
              }}
              aoSoltar={(e) => {
                if (pegou?.tipo !== 'aula') return
                e.preventDefault()
                soltarAula(pegou.id, null, aula.id)
                largar()
              }}
            />
          ))
        )}
      </div>
    )
  }

  // --- O módulo organizado: uma caixa por disciplina ---
  return (
    <div>
      {disciplinas.map((d, iDisc) => {
        const dela = aulas.filter((a) => a.disciplina_id === d.id)
        return (
          <div
            className={
              'exercicios-do-modulo' + (alvo === 'disc-' + d.id ? ' solta-aqui' : '')
            }
            key={d.id}
            // A caixa inteira aceita receber aula: soltar em
            // qualquer lugar dela põe a aula no fim da lista. É o
            // que a pessoa espera ao arrastar pra dentro de uma
            // caixa que está vazia.
            onDragOver={(e) => {
              // Arrastar a disciplina POR CIMA DELA MESMA não marca
              // nada: destacar a caixa que já está na mão só
              // confunde quem está procurando onde soltar.
              if (!pegou || (pegou.tipo === 'disciplina' && pegou.id === d.id)) return
              e.preventDefault()
              setAlvo('disc-' + d.id)
            }}
            onDrop={(e) => {
              if (!pegou) return
              e.preventDefault()
              if (pegou.tipo === 'aula') soltarAula(pegou.id, d.id)
              else soltarDisciplina(pegou.id, d.id)
              largar()
            }}
          >
            <div
              style={{
                display: 'flex',
                alignItems: 'center',
                justifyContent: 'space-between',
                gap: 8,
              }}
              // O cabeçalho é a "alça" da disciplina: é por ele que
              // se arrasta a disciplina inteira pra mudar a ordem.
              {...daPraArrastar('disciplina', d.id)}
            >
              <div
                className="exercicios-do-modulo__titulo"
                style={{ display: 'flex', alignItems: 'center', gap: 6, cursor: 'grab' }}
                title="Arraste para mudar a ordem das disciplinas"
              >
                <Icone nome="arrastar" tamanho={14} />
                {/* O número vem da POSIÇÃO, não de um campo: é a
                    ordem que manda no cadeado, e mostrar os dois
                    números diferentes confundiria. */}
                Disciplina {iDisc + 1} — {d.titulo}
                {/* 📌 09/09/2026 — quem responde as dúvidas desta
                    disciplina, à vista na lista. Igual ao prazo do
                    módulo: quem cadastra precisa enxergar o
                    conjunto sem abrir uma janela por disciplina —
                    é assim que se percebe a que ficou sem dono. */}
                <span className="disc-dono">
                  <Icone nome="perfil" tamanho={12} />
                  {d.professor_nome ?? 'dúvidas com a coordenação'}
                </span>
              </div>

              <div className="linha__acoes" style={{ paddingRight: 12 }}>
                <button
                  className="acao"
                  onClick={() => aoNovaAula(d.id)}
                  aria-label={'Nova aula na disciplina ' + d.titulo}
                  title="Nova aula nesta disciplina"
                >
                  <Icone nome="mais" tamanho={18} />
                </button>
                <button
                  className="acao"
                  onClick={() => aoEditarDisciplina(d)}
                  aria-label={'Editar a disciplina ' + d.titulo}
                  title="Editar disciplina"
                >
                  <Icone nome="lapis" tamanho={18} />
                </button>
                {podeApagar && (
                  <button
                    className="acao acao--perigo"
                    onClick={() => aoApagarDisciplina(d)}
                    aria-label={'Apagar a disciplina ' + d.titulo}
                    title="Apagar disciplina"
                  >
                    <Icone nome="lixo" tamanho={18} />
                  </button>
                )}
              </div>
            </div>

            {dela.length === 0 ? (
              <p className="admin-vazio" style={{ padding: '10px 20px 16px' }}>
                Nenhuma aula nesta disciplina ainda.
                {/* ⚠️ Aviso que evita um susto: disciplina vazia
                    NÃO prende o aluno — ela conta como concluída e
                    a seguinte abre normalmente. */}
                <br />
                <span className="dica">
                  Enquanto estiver vazia, ela não segura o aluno: a próxima disciplina abre
                  normalmente.
                </span>
              </p>
            ) : (
              dela.map((aula, i) => (
                <LinhaDeAula
                  key={aula.id}
                  aula={aula}
                  {...exerciciosDa(aula.id)}
                  numero={i + 1}
                  podeApagar={podeApagar}
                  aoEditar={aoEditarAula}
                  aoApagar={aoApagarAula}
                  arrastavel={daPraArrastar('aula', aula.id)}
                  ehAlvo={alvo === 'aula-' + aula.id}
                  aoPassarPorCima={(e) => {
                    if (pegou?.tipo !== 'aula' || pegou.id === aula.id) return
                    e.preventDefault()
                    e.stopPropagation()
                    setAlvo('aula-' + aula.id)
                  }}
                  aoSoltar={(e) => {
                    if (pegou?.tipo !== 'aula') return
                    e.preventDefault()
                    // stopPropagation: senão a caixa da disciplina
                    // também recebe o "soltar" e a aula iria pro fim
                    // em vez de cair na posição escolhida.
                    e.stopPropagation()
                    soltarAula(pegou.id, d.id, aula.id)
                    largar()
                  }}
                />
              ))
            )}
          </div>
        )
      })}

      {/* As que sobraram fora de qualquer disciplina. Só aparece
          quando existe alguma — num módulo já organizado esta
          caixa não existe. */}
      {soltas.length > 0 && (
        <div
          className={'exercicios-do-modulo' + (alvo === 'soltas' ? ' solta-aqui' : '')}
          onDragOver={(e) => {
            if (pegou?.tipo !== 'aula') return
            e.preventDefault()
            setAlvo('soltas')
          }}
          onDrop={(e) => {
            if (pegou?.tipo !== 'aula') return
            e.preventDefault()
            soltarAula(pegou.id, null)
            largar()
          }}
        >
          <div className="exercicios-do-modulo__titulo">
            Aulas sem disciplina ({soltas.length})
          </div>
          <p className="dica" style={{ padding: '0 20px 8px' }}>
            Estas aulas ficam soltas no módulo e abrem junto com ele.{' '}
            <strong>Arraste cada uma para dentro de uma disciplina</strong> — ou use o lápis,
            se preferir.
          </p>
          {soltas.map((aula, i) => (
            <LinhaDeAula
              key={aula.id}
              aula={aula}
              {...exerciciosDa(aula.id)}
              numero={i + 1}
              podeApagar={podeApagar}
              aoEditar={aoEditarAula}
              aoApagar={aoApagarAula}
              arrastavel={daPraArrastar('aula', aula.id)}
              ehAlvo={alvo === 'aula-' + aula.id}
              aoPassarPorCima={(e) => {
                if (pegou?.tipo !== 'aula' || pegou.id === aula.id) return
                e.preventDefault()
                e.stopPropagation()
                setAlvo('aula-' + aula.id)
              }}
              aoSoltar={(e) => {
                if (pegou?.tipo !== 'aula') return
                e.preventDefault()
                e.stopPropagation()
                soltarAula(pegou.id, null, aula.id)
                largar()
              }}
            />
          ))}
        </div>
      )}
    </div>
  )
}

// A linha de uma aula. Uma só, usada nos dois desenhos acima.
//
// 📌 03/09/2026 — ELA PASSOU A DEVOLVER MAIS DE UM ELEMENTO: a linha
// da aula e, logo abaixo, a linha de cada exercício dela.
//
// 🔑 POR QUE UM FRAGMENTO E NÃO UMA CAIXA ENVOLVENDO OS DOIS: o
// `.linha:last-child` é quem tira a borda da última linha da lista.
// Enfiar aula + exercícios dentro de uma `<div>` faria cada aula
// virar o "último filho" da própria caixa, e TODA aula perderia a
// borda de baixo. O fragmento não cria elemento nenhum no HTML, então
// as linhas continuam sendo irmãs, como sempre foram.
function LinhaDeAula({
  aula,
  numero,
  exercicios = [],
  aoVerNotas,
  aoEditarExercicio,
  podeApagar,
  aoEditar,
  aoApagar,
  arrastavel = {},
  ehAlvo = false,
  aoPassarPorCima,
  aoSoltar,
}) {
  return (
    <>
    <div
      className={'linha' + (ehAlvo ? ' solta-antes' : '')}
      style={{ gridTemplateColumns: '34px 1fr 90px 110px' }}
      {...arrastavel}
      onDragOver={aoPassarPorCima}
      onDrop={aoSoltar}
    >
      <div
        className="linha__s"
        style={{
          fontFamily: 'var(--mono)',
          display: 'flex',
          alignItems: 'center',
          gap: 4,
          cursor: 'grab',
        }}
        title="Arraste para mudar de disciplina ou de posição"
      >
        <Icone nome="arrastar" tamanho={13} />
        {numero}
      </div>

      <div style={{ minWidth: 0 }}>
        <div className="linha__t">{aula.titulo}</div>
        <div className="linha__s">
          {/* Mostra o CÓDIGO do vídeo, não o link. É o que o banco
              guarda, e é o que ajuda a conferir se colou o vídeo
              certo. */}
          {aula.video_provedor} · {aula.video_id}
        </div>
      </div>

      <div className="linha__s" style={{ fontFamily: 'var(--mono)' }}>
        {aula.duracao_seg ? formatarTempo(aula.duracao_seg) : '—'}
      </div>

      <div className="linha__acoes">
        <button
          className="acao"
          onClick={() => aoEditar(aula)}
          aria-label={'Editar a aula ' + aula.titulo}
          title="Editar aula"
        >
          <Icone nome="lapis" tamanho={18} />
        </button>
        {podeApagar && (
          <button
            className="acao acao--perigo"
            onClick={() => aoApagar(aula)}
            aria-label={'Apagar a aula ' + aula.titulo}
            title="Apagar aula"
          >
            <Icone nome="lixo" tamanho={18} />
          </button>
        )}
      </div>
    </div>

    {/* Os exercícios DESTA aula, logo abaixo dela. */}
    {exercicios.map((ex) => (
      <LinhaDeExercicio
        key={ex.id}
        exercicio={ex}
        daAula={aula}
        aoVerNotas={() => aoVerNotas(ex)}
        aoEditar={() => aoEditarExercicio(ex)}
      />
    ))}
    </>
  )
}

// ============================================================
// A LINHA DE UM EXERCÍCIO.
//
// 📌 03/09/2026 — Nasceu de um bloco solto no rodapé do módulo, que
// agora se repete em DOIS lugares: embaixo da aula dona dele e, para
// os que não têm aula, no bloco "Revisão do módulo".
//
// 🔑 É um componente só justamente porque são dois lugares. O mesmo
// motivo do ListaDeAulas: duas cópias divergem, e um dia alguém
// arruma o botão de notas num lado e esquece do outro.
//
// `daAula` — a aula dona (quando existe). Ela indenta a linha e
// entra no texto dos botões: numa tela com 30 exercícios, "Ver as
// notas de Exercício 1" não diz de qual aula é, e é justamente isso
// que o leitor de tela anuncia.
// ============================================================
function LinhaDeExercicio({ exercicio: ex, daAula = null, aoVerNotas, aoEditar }) {
  const ondeEstou = daAula ? ` (da aula ${daAula.titulo})` : ''

  return (
    // ⚠️ As colunas vêm da CLASSE, não de um style inline como no
    // resto desta tela: no celular elas precisam virar duas, e style
    // inline ganha de qualquer regra do arquivo de estilo.
    <div className={'linha linha--ex' + (daAula ? ' linha--ex-da-aula' : '')}>
      <div style={{ minWidth: 0 }}>
        <div className="linha__t linha__t--ex">
          {/* O ícone é o que faz a linha se ler como "exercício" e
              não como mais uma aula, agora que as duas moram na
              mesma lista, uma embaixo da outra. */}
          <Icone nome={ex.prova ? 'certificado' : 'exercicio'} tamanho={15} />
          {ex.titulo}
          {/* 📌 25/11/2026 — a prova do minicurso, que dá certificado. */}
          {ex.prova && <span className="selo-prova">Prova · vale certificado</span>}
        </div>
        <div className="linha__s">
          {/* Sorteando, o número que importa não é quantas perguntas
              o exercício tem (são zero, elas vivem no banco), e sim
              quantas caem por vez — e se o banco dá conta. */}
          {ex.sorteio_qtd > 0 ? (
            <>
              sorteia {ex.sorteio_qtd} de {ex.total_no_banco} do banco
              {ex.total_no_banco < ex.sorteio_qtd && (
                <strong style={{ color: 'var(--warning)' }}> · banco insuficiente</strong>
              )}
            </>
          ) : (
            <>
              {ex.total_questoes} {ex.total_questoes === 1 ? 'pergunta' : 'perguntas'}
            </>
          )}
          {/* ⚠️ Saiu daqui o "· depois de uma aula / revisão do
              módulo". Era a única pista de a quem o exercício
              pertencia, e agora o LUGAR na tela diz isso melhor:
              repetir em texto só ocupava a linha. */}
        </div>
      </div>

      {/* No celular esta coluna some (ver admin.css): entre saber
          QUAL exercício é e quantos responderam, o nome vem primeiro
          — e o número continua na tela de notas, a um clique. */}
      <div className="linha__s linha__quantos">
        {ex.alunos_responderam === 0
          ? 'ninguém respondeu ainda'
          : `${ex.alunos_responderam} ${ex.alunos_responderam === 1 ? 'aluno respondeu' : 'alunos responderam'}`}
      </div>

      <div className="linha__acoes">
        <button
          className="acao"
          onClick={aoVerNotas}
          aria-label={'Ver as notas de ' + ex.titulo + ondeEstou}
          title="Ver as notas"
        >
          <Icone nome="notas" tamanho={18} />
        </button>
        <button
          className="acao"
          onClick={aoEditar}
          aria-label={'Editar o exercício ' + ex.titulo + ondeEstou}
          title="Editar exercício"
        >
          <Icone nome="lapis" tamanho={18} />
        </button>
      </div>
    </div>
  )
}

// ============================================================
// A JANELA DE CRIAR/EDITAR DISCIPLINA
// ============================================================
function FormularioDeDisciplina({ moduloId, disciplina, aoFechar, aoSalvar }) {
  const editando = Boolean(disciplina)

  const [titulo, setTitulo] = useState(disciplina?.titulo ?? '')
  const [descricao, setDescricao] = useState(disciplina?.descricao ?? '')
  const [salvando, setSalvando] = useState(false)
  const [erro, setErro] = useState('')

  // 📌 09/09/2026 — QUEM RESPONDE AS DÚVIDAS DESTA DISCIPLINA.
  //
  // 🔑 Guardado como TEXTO por causa do vazio: '' quer dizer
  // "ninguém definido", e aí a dúvida do aluno vai para a
  // coordenação. Num state numérico o vazio vira 0 no caminho, e
  // 0 não é conta de ninguém.
  const [professor, setProfessor] = useState(
    disciplina?.professor_id ? String(disciplina.professor_id) : ''
  )
  const [equipe, setEquipe] = useState([])

  // A lista de quem pode ser dono. Vem do servidor porque é ele
  // que sabe quem está ativo e é desta unidade.
  useEffect(() => {
    api
      .get('/professores')
      .then((r) => setEquipe(r.professores ?? []))
      // Se a lista falhar, o resto do formulário continua
      // funcionando: o campo fica só com "a coordenação responde".
      .catch(() => setEquipe([]))
  }, [])

  async function salvar(e) {
    e.preventDefault()
    setSalvando(true)
    setErro('')

    try {
      const corpo = {
        titulo: titulo.trim(),
        descricao: descricao.trim(),
        // Vazio vira null: é assim que se devolve a disciplina à
        // coordenação depois de ter escolhido alguém.
        professor_id: professor === '' ? null : Number(professor),
      }
      if (editando) {
        await api.put('/disciplinas/' + disciplina.id, corpo)
      } else {
        await api.post('/disciplinas', { ...corpo, modulo_id: moduloId })
      }
      await aoSalvar()
    } catch (e2) {
      setErro(e2.message)
      setSalvando(false)
    }
  }

  return (
    <Modal
      titulo={editando ? 'Editar disciplina' : 'Nova disciplina'}
      sub="O aluno só abre uma disciplina depois de concluir a anterior."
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
          <label className="campo__label" htmlFor="disc-titulo">
            Nome da disciplina
          </label>
          <input
            id="disc-titulo"
            className="input"
            value={titulo}
            onChange={(e) => setTitulo(e.target.value)}
            placeholder="Ex.: Anatomia e Fisiologia Humana"
            required
            autoFocus
          />
        </div>

        <div className="campo">
          <label className="campo__label" htmlFor="disc-desc">
            Descrição (opcional)
          </label>
          <textarea
            id="disc-desc"
            className="input"
            rows={2}
            value={descricao}
            onChange={(e) => setDescricao(e.target.value)}
            placeholder="Uma frase sobre o que o aluno vai aprender."
          />
        </div>

        {/* 📌 09/09/2026 — O DONO DA DISCIPLINA.
            É para ele que vai a dúvida que o aluno abrir numa aula
            desta disciplina. Em branco é uma escolha válida, não
            uma pendência: a dúvida cai na coordenação. */}
        <div className="campo">
          <label className="campo__label" htmlFor="disc-prof">
            Quem responde as dúvidas
          </label>
          <select
            id="disc-prof"
            className="input"
            value={professor}
            onChange={(e) => setProfessor(e.target.value)}
          >
            <option value="">A coordenação responde</option>
            {equipe.map((p) => (
              <option key={p.id} value={p.id}>
                {p.nome} · {p.cargo}
              </option>
            ))}
          </select>
          <span className="dica">
            A dúvida que o aluno abrir numa aula desta disciplina vai direto para esta pessoa.
            Deixando em branco, ela chega à coordenação.
          </span>
        </div>

        <div className="modal__botoes">
          <button type="button" className="btn btn--outline" onClick={aoFechar}>
            Cancelar
          </button>
          <button type="submit" className="btn btn--accent" disabled={salvando}>
            {salvando ? <span className="girando" /> : null}
            {salvando ? 'Salvando…' : 'Salvar'}
          </button>
        </div>
      </form>
    </Modal>
  )
}

// ============================================================
// QUANDO ESTE MÓDULO ABRE — a linha embaixo do título (09/09/2026)
//
// 🔑 Ela mostra o número que VALE (`dias_que_valem`), mas diz
// quando esse número é o padrão da escola e não uma escolha de
// alguém. A diferença importa: "abre aos 180 dias" parece uma
// decisão tomada, e no módulo que ninguém preencheu não é.
//
// ⚠️ O AVISO DE FORA DE ORDEM. Como cada módulo conta da
// MATRÍCULA e não do módulo anterior, nada impede digitar 400 no
// 3º e 200 no 4º.
//
// 📌 09/09/2026b — desde que o módulo passou a exigir TAMBÉM o
// anterior concluído, isso deixou de abrir a trilha fora de
// ordem: o 4º espera o 3º de qualquer jeito. Mas o aviso ficou,
// e o texto mudou pra dizer a verdade nova — quem digitou 200
// achando que o módulo abriria aos 200 dias precisa saber que
// não é isso que vai acontecer.
// ============================================================
function PrazoDoModulo({ modulo, anterior, diasPadrao }) {
  const dias = modulo.dias_que_valem ?? 0
  const proprio = modulo.dias_para_abrir !== null && modulo.dias_para_abrir !== undefined

  // Fora de ordem = abre ANTES de um módulo que vem antes dele na
  // lista. Empatar é permitido de propósito: dois módulos que
  // abrem no mesmo dia é uma escolha possível, não um engano.
  const foraDeOrdem = anterior != null && dias < (anterior.dias_que_valem ?? 0)

  return (
    <div className="modulo-prazo">
      <Icone nome="relogio" tamanho={14} />
      <span>
        {dias === 0 ? (
          <>
            Abre <strong>no primeiro acesso</strong> do aluno
          </>
        ) : (
          <>
            Abre <strong>{dias} dias</strong> depois do primeiro acesso do aluno
          </>
        )}
        {/* 📌 09/09/2026b — a segunda metade da regra. Sem esta
            frase, quem cadastra digita 0 esperando que o módulo
            abra na hora, e não é isso que acontece. Só aparece a
            partir do 2º módulo: o 1º não tem anterior. */}
        {anterior != null && <> e com o Módulo {anterior.numero} concluído</>}
        {!proprio && (
          <span className="modulo-prazo__padrao">prazo padrão de {diasPadrao} dias</span>
        )}
      </span>

      {foraDeOrdem && (
        <span className="modulo-prazo__aviso">
          <Icone nome="atencao" tamanho={14} />
          Prazo menor que o do Módulo {anterior.numero}. Este vai esperar o anterior de
          qualquer jeito.
        </span>
      )}
    </div>
  )
}

// ============================================================
// A JANELA DE CRIAR/EDITAR MÓDULO
// ============================================================
function FormularioDeModulo({
  cursoId,
  modulo,
  comecaMinicurso = false,
  proximoNumero,
  diasSePadrao,
  aoFechar,
  aoSalvar,
}) {
  const editando = Boolean(modulo)

  // 📌 17/11/2026 — MINICURSO: o mesmo módulo, com a marca. Marcado,
  // somem o número e o prazo (ele é livre e não tem posição).
  const [ehMinicurso, setEhMinicurso] = useState(modulo?.minicurso ?? comecaMinicurso)

  const [numero, setNumero] = useState(modulo?.numero ?? proximoNumero)
  const [titulo, setTitulo] = useState(modulo?.titulo ?? '')
  const [descricao, setDescricao] = useState(modulo?.descricao ?? '')

  // 📌 09/09/2026 — EM QUANTOS DIAS O MÓDULO ABRE.
  //
  // 🔑 Guardado como TEXTO, não como número, e o motivo é o zero:
  // "0" quer dizer "abre no primeiro acesso" e vazio quer dizer "usa o
  // padrão da escola". Num state numérico os dois viram a mesma
  // coisa em algum ponto do caminho, e o módulo que ninguém
  // preencheu abriria pra todo mundo de uma vez.
  const [dias, setDias] = useState(
    modulo?.dias_para_abrir === null || modulo?.dias_para_abrir === undefined
      ? ''
      : String(modulo.dias_para_abrir)
  )

  // 📌 25/11/2026 — horas do minicurso, impressas no certificado.
  // Texto pelo mesmo motivo do prazo: vazio ≠ 0.
  const [carga, setCarga] = useState(
    modulo?.carga_horaria === null || modulo?.carga_horaria === undefined
      ? ''
      : String(modulo.carga_horaria),
  )

  // 📌 08/12/2026 — quem responde as dúvidas do MINICURSO (as aulas
  // dele costumam ficar soltas, sem disciplina, e sem isto a dúvida
  // caía sempre na coordenação). Texto: '' = a coordenação responde.
  const [professor, setProfessor] = useState(
    modulo?.professor_id ? String(modulo.professor_id) : ''
  )
  const [equipe, setEquipe] = useState([])
  useEffect(() => {
    if (!ehMinicurso) return
    api
      .get('/professores')
      .then((r) => setEquipe(r.professores ?? []))
      .catch(() => setEquipe([]))
  }, [ehMinicurso])

  // A primeira disciplina, criada junto com o módulo. Só na
  // criação: editar o módulo não mexe nas disciplinas dele.
  const [disciplina, setDisciplina] = useState('')

  const [salvando, setSalvando] = useState(false)
  const [erro, setErro] = useState('')

  async function salvar(e) {
    e.preventDefault()
    setSalvando(true)
    setErro('')

    try {
      const corpo = {
        titulo: titulo.trim(),
        descricao: descricao.trim(),
        numero: Number(numero),
        // Vazio vira null de propósito: é assim que se devolve o
        // módulo ao padrão da escola. `Number('')` daria 0, que
        // aqui quer dizer outra coisa — "abre no primeiro acesso".
        dias_para_abrir: ehMinicurso || dias.trim() === '' ? null : Number(dias),
        minicurso: ehMinicurso,
        // Só minicurso tem carga horária (vai no certificado).
        carga_horaria: ehMinicurso && carga.trim() !== '' ? Number(carga) : null,
        // Só minicurso tem dono das dúvidas no módulo.
        professor_id: ehMinicurso && professor !== '' ? Number(professor) : null,
      }

      if (editando) {
        await api.put('/modulos/' + modulo.id, corpo)
      } else {
        await api.post('/modulos', {
          ...corpo,
          curso_id: cursoId,
          // Vazio é aceito de propósito: o módulo nasce sem
          // disciplina e ela é criada depois. Obrigar aqui só faria
          // o professor inventar um nome pra conseguir sair da tela.
          disciplina: disciplina.trim(),
        })
      }
      await aoSalvar()
    } catch (e2) {
      setErro(e2.message)
      setSalvando(false)
    }
  }

  return (
    <Modal
      titulo={
        (editando ? 'Editar ' : 'Novo ') + (ehMinicurso ? 'minicurso' : 'módulo')
      }
      sub={
        ehMinicurso
          ? 'O minicurso abre na hora para os alunos deste curso e não conta no progresso.'
          : editando
            ? 'O número define a ordem em que o aluno percorre os módulos.'
            : 'O módulo abre no prazo que você cadastrar, com o anterior concluído.'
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

        <label className="campo" style={{ flexDirection: 'row', alignItems: 'center', gap: 8 }}>
          <input
            type="checkbox"
            checked={ehMinicurso}
            onChange={(e) => setEhMinicurso(e.target.checked)}
          />
          <span className="campo__label" style={{ margin: 0 }}>
            É um minicurso
          </span>
        </label>
        <span className="dica" style={{ marginTop: -8 }}>
          O minicurso aparece para o aluno num cartão separado, embaixo dos módulos. Abre na
          hora, sem prazo, e não entra no progresso do curso.
        </span>

        {!ehMinicurso && (
        <div className="campo">
          <label className="campo__label" htmlFor="mod-numero">
            Número do módulo
          </label>
          <input
            id="mod-numero"
            className="input"
            type="number"
            min={1}
            value={numero}
            onChange={(e) => setNumero(e.target.value)}
            style={{ maxWidth: 120 }}
            required
          />
          <span className="dica">É ele que manda na ordem, não a data de criação.</span>
        </div>
        )}

        <div className="campo">
          <label className="campo__label" htmlFor="mod-titulo">
            Título
          </label>
          <input
            id="mod-titulo"
            className="input"
            value={titulo}
            onChange={(e) => setTitulo(e.target.value)}
            placeholder="Ex.: Rotinas de Escritório"
            required
            autoFocus
          />
        </div>

        <div className="campo">
          {/* 📌 01/09/2026f — deixou de ser opcional, por decisão da
              direção. É o texto que o aluno lê pra saber o que vem
              pela frente; sem ele o módulo chegava na tela dele
              como um título solto.
              ⚠️ O `required` aqui é conveniência — quem segura de
              verdade é o servidor, que recusa descrição vazia. */}
          <label className="campo__label" htmlFor="mod-desc">
            Descrição
          </label>
          <textarea
            id="mod-desc"
            className="input"
            rows={2}
            value={descricao}
            onChange={(e) => setDescricao(e.target.value)}
            placeholder="Uma frase sobre o que o aluno vai aprender."
            required
          />
          <span className="dica">
            O aluno lê isto antes de abrir o módulo. Módulo antigo que ainda esteja sem descrição
            vai pedir uma na primeira vez que você editar.
          </span>
        </div>

        {/* 📌 25/11/2026 — a carga horária do certificado. */}
        {ehMinicurso && (
          <div className="campo">
            <label className="campo__label" htmlFor="mod-carga">
              Carga horária (horas)
            </label>
            <input
              id="mod-carga"
              className="input"
              type="number"
              min={1}
              max={999}
              value={carga}
              onChange={(e) => setCarga(e.target.value)}
              placeholder="Ex.: 8"
              style={{ maxWidth: 140 }}
            />
            <span className="dica">
              Sai impressa no certificado de quem passar na prova do minicurso. Em branco, o
              certificado sai sem carga horária.
            </span>
          </div>
        )}

        {/* 📌 08/12/2026 — quem responde as dúvidas do minicurso. */}
        {ehMinicurso && (
          <div className="campo">
            <label className="campo__label" htmlFor="mod-prof">
              Quem responde as dúvidas
            </label>
            <select
              id="mod-prof"
              className="input"
              value={professor}
              onChange={(e) => setProfessor(e.target.value)}
            >
              <option value="">A coordenação responde</option>
              {equipe.map((p) => (
                <option key={p.id} value={p.id}>
                  {p.nome} · {p.cargo}
                </option>
              ))}
            </select>
            <span className="dica">
              A dúvida que o aluno abrir numa aula deste minicurso vai direto para esta pessoa.
              Deixando em branco, ela chega à coordenação.
            </span>
          </div>
        )}

        {/* 📌 09/09/2026 — O PRAZO DO MÓDULO.
            A conta é sempre a partir da MATRÍCULA do aluno, nunca
            do módulo anterior: mexer aqui não empurra os outros
            módulos, e é isso que permite dar tempos diferentes a
            módulos diferentes sem refazer o curso inteiro. */}
        {!ehMinicurso && (
        <div className="campo">
          <label className="campo__label" htmlFor="mod-dias">
            Abre quantos dias depois do primeiro acesso do aluno
          </label>
          <input
            id="mod-dias"
            className="input"
            type="number"
            min={0}
            max={3650}
            value={dias}
            onChange={(e) => setDias(e.target.value)}
            placeholder={String(diasSePadrao ?? 0)}
            style={{ maxWidth: 140 }}
          />
          <span className="dica">
            Conta sempre do primeiro acesso do aluno, não do módulo anterior: <strong>0</strong>{' '}
            abre no dia do primeiro acesso, <strong>180</strong> abre seis meses depois dele. Em
            branco usa o padrão desta posição, {diasSePadrao ?? 0} dias.
          </span>
          {/* 📌 09/09/2026b — o prazo é o PISO, não o suficiente.
              Precisa estar escrito junto do campo: quem digita 0
              aqui está esperando que o módulo abra na hora. */}
          <span className="dica">
            O prazo é a data mais cedo em que o módulo pode abrir. Além dele, o aluno precisa
            ter concluído o módulo anterior — quem não concluir não avança, mesmo depois do
            prazo.
          </span>
        </div>
        )}

        {/* A primeira disciplina, só quando o módulo é novo.
            Editar um módulo que já existe não mexe nas disciplinas
            dele — elas têm os próprios botões na lista. */}
        {!editando && (
          <div className="campo">
            <label className="campo__label" htmlFor="mod-disc">
              Primeira disciplina
            </label>
            <input
              id="mod-disc"
              className="input"
              value={disciplina}
              onChange={(e) => setDisciplina(e.target.value)}
              placeholder="Ex.: Anatomia e Fisiologia Humana"
            />
            <span className="dica">
              As aulas ficam dentro das disciplinas, e o aluno percorre uma de cada vez. Pode
              deixar em branco e criar depois.
            </span>
          </div>
        )}

        <div className="modal__botoes">
          <button type="button" className="btn btn--outline" onClick={aoFechar}>
            Cancelar
          </button>
          <button type="submit" className="btn btn--accent" disabled={salvando}>
            {salvando ? <span className="girando" /> : null}
            {salvando ? 'Salvando…' : 'Salvar'}
          </button>
        </div>
      </form>
    </Modal>
  )
}

function formatarTempo(segundos) {
  const t = Math.max(0, Math.floor(segundos))
  const h = Math.floor(t / 3600)
  const m = Math.floor((t % 3600) / 60)
  const s = t % 60
  const dd = (n) => String(n).padStart(2, '0')
  return h > 0 ? `${h}:${dd(m)}:${dd(s)}` : `${dd(m)}:${dd(s)}`
}
