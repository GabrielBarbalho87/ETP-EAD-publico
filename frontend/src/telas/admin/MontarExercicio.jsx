// ============================================================
// MontarExercicio.jsx — ONDE O PROFESSOR MONTA O QUIZ.
//
// É uma TELA INTEIRA, e não uma janelinha por cima como o módulo
// e a aula. O motivo é simples: um quiz de 10 perguntas com 4
// alternativas cada não cabe numa janela — a pessoa passaria o
// tempo todo rolando dentro de uma caixa.
//
// 📌 02/09/2026 — ESTA TELA ENCOLHEU, e de propósito.
// Até aqui o professor escolhia entre "sempre estas perguntas"
// (uma lista digitada AQUI DENTRO) e "sortear do banco do
// módulo". Ela mandou tirar a lista fixa: **todo exercício
// sorteia**. Com isso, esta tela deixou de editar pergunta —
// ela monta o CABEÇALHO do quiz e diz de onde as perguntas vêm.
//
// 👉 Escrever pergunta agora é UM lugar só: o banco de questões
// do módulo. Antes eram dois, e a mesma pergunta acabava
// digitada duas vezes.
//
// 🔑 O servidor NÃO mudou: ele continua aceitando quiz de lista
// fixa (há bateria de regressão só pra isso). O que saiu foi a
// opção na tela — um exercício antigo que apareça de algum canto
// continua funcionando pro aluno.
//
// ⚠️ Assim que o exercício é CRIADO, esta tela passa a se
// comportar como "editando" (guarda o id novo). Sem isso, clicar
// em Salvar duas vezes criaria dois quizzes iguais.
// ============================================================

import { useEffect, useState } from 'react'
import { useParams, useNavigate, Link } from 'react-router-dom'
import { api } from '../../lib/api'
import { useSessao } from '../../lib/sessao'
import { LayoutAdmin } from '../../componentes/LayoutAdmin'
import { Icone } from '../../componentes/Icone'
import { useConfirmacao } from '../../componentes/Modal'
import '../../estilos/admin-exercicio.css'

export function MontarExercicio() {
  // Vem de um dos dois endereços:
  //   /modulo/12/exercicio/novo  → moduloId, sem id
  //   /exercicio/34              → id, sem moduloId
  const { id: idDaUrl, moduloId: moduloIdDaUrl } = useParams()
  const navegar = useNavigate()
  const confirmar = useConfirmacao()
  const { usuario } = useSessao()

  // Só o administrador geral apaga conteúdo — ver o comentário no
  // botão "Apagar", lá embaixo.
  const podeApagar = usuario?.adminRole === 'super'

  // O id do exercício. Começa nulo quando é novo e passa a valer
  // assim que o servidor devolve o id — ver o aviso lá em cima.
  const [exercicioId, setExercicioId] = useState(idDaUrl ? Number(idDaUrl) : null)
  const editando = exercicioId !== null

  const [modulo, setModulo] = useState(
    moduloIdDaUrl ? { id: Number(moduloIdDaUrl), titulo: '' } : null,
  )
  const [cursoId, setCursoId] = useState(null)

  // O cabeçalho.
  const [titulo, setTitulo] = useState('')
  const [enunciado, setEnunciado] = useState('')
  const [notaMaxima, setNotaMaxima] = useState('10')
  const [aulaId, setAulaId] = useState('')       // '' = solto no módulo

  // 📌 25/11/2026 — A PROVA DO MINICURSO (dá certificado com nota
  // >= 6). Só aparece quando o módulo É minicurso; marcada, ela fica
  // solta no minicurso (o servidor recusa prova presa a aula).
  const [ehMinicurso, setEhMinicurso] = useState(false)
  const [prova, setProva] = useState(false)

  // 🎲 QUANTAS PERGUNTAS CAEM POR VEZ.
  //
  // 📌 02/09/2026 — AQUI HAVIA UMA ESCOLHA, E ELA ACABOU.
  // Até hoje o professor escolhia entre "sempre estas perguntas"
  // (uma lista fixa digitada no próprio exercício) e "sortear do
  // banco". Ela mandou tirar a lista fixa: **todo exercício
  // sorteia**. Confirmou também que não existe nenhum exercício
  // cadastrado no formato antigo, então não houve nada a
  // converter.
  //
  // 🔑 O SERVIDOR CONTINUA ACEITANDO `sorteio_qtd = 0` de
  // propósito — não mexi nele. Quem faz um quiz de lista fixa
  // continua funcionando (há uma bateria de regressão só pra
  // isso), e um exercício antigo que apareça de algum canto — uma
  // cópia de módulo de outra unidade, por exemplo — não quebra na
  // cara do aluno. O que saiu foi a OPÇÃO na tela, não o suporte.
  //
  // Por isso 5 e não 0: um exercício novo já nasce sorteando.
  const [sorteioQtd, setSorteioQtd] = useState(5)
  const [embaralhar, setEmbaralhar] = useState(true)

  // Quantas perguntas o banco tem, POR AULA — mais o total do
  // módulo. Precisa ser por aula porque o exercício preso à aula
  // 2 só alcança as perguntas da aula 2: mostrar o total do
  // módulo aqui esconderia exatamente o problema ("liguei o
  // sorteio e o aluno não recebeu nada").
  const [bancoPorAula, setBancoPorAula] = useState({})
  const [bancoDoModulo, setBancoDoModulo] = useState(0)

  // As aulas do módulo, pra oferecer no "prende a qual aula".
  const [aulas, setAulas] = useState([])

  const [carregando, setCarregando] = useState(true)
  const [salvando, setSalvando] = useState(false)
  const [erro, setErro] = useState('')
  const [recado, setRecado] = useState('')

  // ----------------------------------------------------------
  // ABRIR A TELA
  // ----------------------------------------------------------
  useEffect(() => {
    let cancelado = false

    async function abrir() {
      try {
        let moduloDoExercicio = modulo

        if (idDaUrl) {
          const r = await api.get('/exercicios/' + idDaUrl)
          if (cancelado) return

          setTitulo(r.titulo ?? '')
          setEnunciado(r.enunciado ?? '')
          setNotaMaxima(String(r.nota_maxima ?? 10))
          setAulaId(r.aula_id ? String(r.aula_id) : '')
          // Exercicio antigo de lista fixa (sorteio_qtd = 0) cai no
          // padrao: esta tela so monta exercicio sorteado desde
          // 02/09/2026. Ela confirmou que nao existe nenhum assim.
          setSorteioQtd(r.sorteio_qtd > 0 ? r.sorteio_qtd : 5)
          setEmbaralhar(r.embaralhar_alternativas !== false)
          setProva(Boolean(r.prova))
          moduloDoExercicio = r.modulo
          setModulo(r.modulo)
        }

        // As aulas do módulo (pro seletor) e o curso (pro botão
        // de voltar saber pra onde ir).
        const listaAulas = await api.get('/aulas?modulo_id=' + moduloDoExercicio.id)
        if (cancelado) return
        setAulas(listaAulas.aulas ?? [])
        setCursoId(listaAulas.modulo?.curso_id ?? null)
        setEhMinicurso(Boolean(listaAulas.modulo?.minicurso))

        // No exercício NOVO só chegou o número do módulo pela URL.
        // O título vem daqui, pra pessoa ver em qual módulo está
        // mexendo antes de digitar qualquer coisa.
        if (listaAulas.modulo?.titulo) {
          setModulo((antes) => ({ ...antes, titulo: listaAulas.modulo.titulo }))
        }

        // Quanto tem no banco, aula por aula. Uma chamada só, aqui,
        // porque a conta muda toda vez que a pessoa troca a aula
        // no seletor — perguntar ao servidor a cada troca seria
        // uma ida à rede por clique.
        try {
          const b = await api.get('/modulos/' + moduloDoExercicio.id + '/banco')
          if (!cancelado) {
            const porAula = {}
            for (const a of b.aulas ?? []) porAula[a.id] = a.total_questoes
            setBancoPorAula(porAula)
            setBancoDoModulo(b.prontas ?? 0)
          }
        } catch {
          // Sem permissão ou módulo sem banco: a tela segue sem o
          // número. Não é motivo pra travar o cadastro.
        }

        setErro('')
      } catch (e) {
        if (!cancelado) setErro(e.message)
      } finally {
        if (!cancelado) setCarregando(false)
      }
    }

    abrir()
    return () => {
      cancelado = true
    }
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, [idDaUrl, moduloIdDaUrl])

  // De ONDE este exercício sorteia, e quantas perguntas existem lá.
  // Preso a uma aula → só o banco daquela aula. Solto → o módulo
  // inteiro (é a revisão). A conta acompanha o seletor de aula em
  // tempo real, sem ida ao servidor.
  const totalNoBanco = aulaId ? (bancoPorAula[Number(aulaId)] ?? 0) : bancoDoModulo
  const aulaEscolhida = aulaId ? aulas.find((a) => String(a.id) === String(aulaId)) : null

  // ----------------------------------------------------------
  // SALVAR
  //
  // (As perguntas não são salvas aqui: elas vivem no banco do
  // módulo desde 02/09/2026.)
  // ----------------------------------------------------------
  // 📌 02/09/2026 — so o titulo. As perguntas nao moram mais
  // nesta tela: elas vivem no BANCO DO MODULO e sao editadas la.
  function primeiroProblema() {
    if (!titulo.trim()) return 'Dê um título ao exercício.'
    return null
  }

  async function salvar(e) {
    e.preventDefault()

    const problema = primeiroProblema()
    if (problema) {
      setErro(problema)
      window.scrollTo({ top: 0, behavior: 'smooth' })
      return
    }

    setSalvando(true)
    setErro('')
    setRecado('')

    try {
      // ---- 1. O cabeçalho ----
      const corpo = {
        titulo: titulo.trim(),
        enunciado: enunciado.trim(),
        nota_maxima: Number(notaMaxima) > 0 ? Number(notaMaxima) : 10,
        aula_id: prova ? 0 : aulaId ? Number(aulaId) : 0,
        sorteio_qtd: sorteioQtd,
        embaralhar_alternativas: embaralhar,
        // Só minicurso tem prova; fora dele a marca nem vai.
        ...(ehMinicurso ? { prova } : {}),
      }

      let id = exercicioId
      if (editando) {
        await api.put('/exercicios/' + id, corpo)
      } else {
        const r = await api.post('/exercicios', { ...corpo, modulo_id: modulo.id })
        id = r.id
        // A partir daqui a tela é "edição": salvar de novo
        // atualiza este exercício em vez de criar outro.
        setExercicioId(id)
      }

      // Recarrega as contagens do banco: mudar a aula do exercício
      // muda de qual banco ele passa a sortear.
      try {
        const b = await api.get('/modulos/' + modulo.id + '/banco')
        const porAula = {}
        for (const a of b.aulas ?? []) porAula[a.id] = a.total_questoes
        setBancoPorAula(porAula)
        setBancoDoModulo(b.prontas ?? 0)
      } catch {
        /* sem banco ou sem permissão: mantém o que já tinha */
      }

      setRecado('Exercício salvo.')
    } catch (e3) {
      setErro(e3.message)
      window.scrollTo({ top: 0, behavior: 'smooth' })
    } finally {
      setSalvando(false)
    }
  }

  async function apagarExercicio() {
    const ok = await confirmar.perguntar({
      titulo: 'Apagar o exercício?',
      texto: `"${titulo}" será apagado com as perguntas e as notas de quem já respondeu. Isso não tem volta.`,
      botao: 'Apagar mesmo assim',
      perigo: true,
    })
    if (!ok) return

    try {
      await api.delete('/exercicios/' + exercicioId, { confirmar: true })
      voltar()
    } catch (e) {
      setErro(e.message)
    }
  }

  function voltar() {
    navegar(cursoId ? '/curso/' + cursoId : '/')
  }

  // ----------------------------------------------------------
  // A TELA
  // ----------------------------------------------------------
  if (carregando) {
    return (
      <LayoutAdmin titulo="Carregando…">
        <div className="carregando-centro">
          <span className="girando" />
        </div>
      </LayoutAdmin>
    )
  }

  const acoes = (
    <>
      {/* 🔒 Apagar exercício é só do administrador geral (decisão da
          direção, 27/08/2026): leva junto as notas de quem já
          respondeu. A coordenação continua montando e editando.
          A tranca de verdade é o requireSuper lá no servidor —
          isto aqui só evita oferecer um botão que daria erro. */}
      {editando && podeApagar && (
        <button className="btn btn--outline btn--sm" onClick={apagarExercicio}>
          <Icone nome="lixo" tamanho={16} />
          Apagar
        </button>
      )}
      <button className="btn btn--accent btn--sm" onClick={salvar} disabled={salvando}>
        {salvando ? <span className="girando" /> : <Icone nome="check" tamanho={16} />}
        {salvando ? 'Salvando…' : 'Salvar'}
      </button>
    </>
  )

  return (
    <LayoutAdmin
      titulo={editando ? 'Editar exercício' : 'Novo exercício'}
      caminho={modulo?.titulo ? 'Módulo: ' + modulo.titulo : 'Exercício'}
      acoes={acoes}
    >
      <button className="btn btn--outline btn--sm" style={{ alignSelf: 'flex-start' }} onClick={voltar}>
        <Icone nome="voltar" tamanho={16} />
        Voltar ao curso
      </button>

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

      <form className="form" onSubmit={salvar}>
        {/* ---------- O CABEÇALHO ---------- */}
        <section className="card">
          <div className="card__head">
            <span className="card__title">Sobre o exercício</span>
          </div>

          <div className="card__body form">
            <div className="campo">
              <label className="campo__label" htmlFor="ex-titulo">
                Título
              </label>
              <input
                id="ex-titulo"
                className="input"
                value={titulo}
                onChange={(ev) => setTitulo(ev.target.value)}
                placeholder="Ex.: Exercício do Módulo 2"
                required
              />
            </div>

            <div className="campo">
              <label className="campo__label" htmlFor="ex-enunciado">
                Instruções para o aluno (opcional)
              </label>
              <textarea
                id="ex-enunciado"
                className="input"
                rows={2}
                value={enunciado}
                onChange={(ev) => setEnunciado(ev.target.value)}
                placeholder="Ex.: Responda com base na aula sobre atendimento."
              />
            </div>

            {/* 📌 25/11/2026 — A PROVA DO MINICURSO. */}
            {ehMinicurso && (
              <label className="escolha escolha--simples">
                <input
                  type="checkbox"
                  checked={prova}
                  onChange={(ev) => {
                    setProva(ev.target.checked)
                    if (ev.target.checked) setAulaId('')
                  }}
                />
                <span>
                  <strong>É a prova do minicurso (dá certificado)</strong>
                  <span className="dica">
                    O aluno só consegue fazer depois de assistir todas as aulas do minicurso. Com
                    nota 6 ou mais (de 10), ele baixa o certificado na hora. São 2 tentativas, e vale
                    a melhor nota; quem não chegar a 6 nas duas fica sem certificado. Cada minicurso
                    tem uma prova só.
                  </span>
                </span>
              </label>
            )}

            <div className="ex-dupla">
              <div className="campo">
                <label className="campo__label" htmlFor="ex-aula">
                  Onde ele aparece
                </label>
                <select
                  id="ex-aula"
                  className="input"
                  value={prova ? '' : aulaId}
                  onChange={(ev) => setAulaId(ev.target.value)}
                  disabled={prova}
                >
                  <option value="">
                    {prova ? 'No minicurso todo (a prova)' : 'No módulo (revisão geral)'}
                  </option>
                  {aulas.map((a) => (
                    <option key={a.id} value={a.id}>
                      Depois da aula: {a.titulo}
                    </option>
                  ))}
                </select>
                <span className="dica">
                  Preso a uma aula, ele aparece embaixo do vídeo daquela aula.
                </span>
              </div>

              <div className="campo">
                <label className="campo__label" htmlFor="ex-nota">
                  Nota máxima
                </label>
                <input
                  id="ex-nota"
                  className="input"
                  type="number"
                  min={1}
                  step="0.5"
                  value={notaMaxima}
                  onChange={(ev) => setNotaMaxima(ev.target.value)}
                />
                <span className="dica">O aluno pode responder este exercício 2 vezes.</span>
              </div>
            </div>
          </div>
        </section>

        {/* ---------- DE ONDE VÊM AS PERGUNTAS ---------- */}
        <section className="card">
          <div className="card__head">
            <span className="card__title">De onde vêm as perguntas</span>
          </div>

          <div className="card__body form">
            {/* 📌 02/09/2026 — AQUI HAVIA DUAS OPÇÕES.
                Até hoje o professor escolhia entre "sempre estas
                perguntas" (uma lista digitada no próprio
                exercício) e "sortear do banco". Ela mandou tirar
                a lista fixa — todo exercício sorteia.
                Sem escolha a fazer, isto deixou de ser um seletor
                e virou um aviso: um radio sozinho, sempre marcado,
                só faria a pessoa procurar a outra opção. */}
            <p className="dica" style={{ marginTop: 0 }}>
              <strong>
                {aulaEscolhida
                  ? `As perguntas são sorteadas do banco da aula ${aulaEscolhida.ordem}.`
                  : 'As perguntas são sorteadas do banco do módulo.'}
              </strong>{' '}
              Cada vez que o aluno refaz, ele recebe perguntas diferentes — o sistema puxa
              primeiro as que ele ainda não viu. É o que impede ele de decorar as respostas.
              {aulaEscolhida
                ? ' Como este exercício fica preso a uma aula, só caem perguntas dela — nunca de matéria que o aluno ainda não assistiu.'
                : ' Como este exercício é do módulo, ele sorteia de todas as aulas: é a revisão geral.'}
            </p>

            {(
              <div className="sorteio-config">
                <div className="campo">
                  <label className="campo__label" htmlFor="ex-sorteio">
                    Quantas perguntas caem por vez
                  </label>
                  <input
                    id="ex-sorteio"
                    className="input"
                    type="number"
                    min={1}
                    step={1}
                    value={sorteioQtd}
                    onChange={(ev) => setSorteioQtd(Math.max(1, Number(ev.target.value) || 1))}
                  />
                  <span className="dica">
                    {aulaEscolhida
                      ? `A aula ${aulaEscolhida.ordem} tem `
                      : 'O módulo inteiro tem '}
                    <strong>{totalNoBanco}</strong>{' '}
                    {totalNoBanco === 1 ? 'pergunta no banco' : 'perguntas no banco'}.
                    {modulo?.id && (
                      <>
                        {' '}
                        <Link to={'/modulo/' + modulo.id + '/banco'}>Cadastrar perguntas no banco</Link>
                      </>
                    )}
                  </span>
                </div>

                {totalNoBanco > 0 && sorteioQtd > totalNoBanco && (
                  <div className="recado-erro" role="alert">
                    <Icone nome="atencao" tamanho={18} />
                    <span>
                      Você pediu {sorteioQtd} e {aulaEscolhida ? 'esta aula' : 'o módulo'} só tem{' '}
                      {totalNoBanco}. O aluno vai receber só {totalNoBanco} perguntas até você
                      cadastrar mais.
                    </span>
                  </div>
                )}

                {/* O caso mais traiçoeiro: o módulo tem perguntas,
                    mas não NESTA aula. O professor olha o banco,
                    vê "20 perguntas", liga o sorteio e o aluno abre
                    o exercício vazio — sem entender por quê. */}
                {totalNoBanco === 0 && (
                  <div className="recado-erro" role="alert">
                    <Icone nome="atencao" tamanho={18} />
                    <span>
                      {aulaEscolhida && bancoDoModulo > 0 ? (
                        <>
                          A <strong>aula {aulaEscolhida.ordem}</strong> não tem nenhuma pergunta no
                          banco — as {bancoDoModulo} do módulo são de outras aulas (ou gerais). Abra
                          o banco e diga que elas são desta aula, senão o aluno abre este exercício
                          e não encontra nada.
                        </>
                      ) : (
                        <>
                          O banco está vazio. Cadastre as perguntas lá antes, senão o aluno abre o
                          exercício e não encontra nada.
                        </>
                      )}
                    </span>
                  </div>
                )}
              </div>
            )}

            <label className="escolha escolha--simples">
              <input
                type="checkbox"
                checked={embaralhar}
                onChange={(ev) => setEmbaralhar(ev.target.checked)}
              />
              <span>
                <strong>Embaralhar a ordem das alternativas</strong>
                <span className="dica">
                  A mesma pergunta cai com as opções em ordem diferente. Impede decorar “a resposta
                  é a letra C” e passar a letra pro colega. Desligue se você escreve alternativas em
                  que a ordem importa (“todas as anteriores”, sequências numéricas).
                </span>
              </span>
            </label>
          </div>
        </section>

        {/* ---------- AS PERGUNTAS ----------
            Elas nao moram mais nesta tela. Desde 02/09/2026 todo
            exercicio sorteia, entao as perguntas vivem no BANCO
            DO MODULO e sao escritas la — num lugar so, reusadas
            por quantos exercicios a escola quiser. */}
        <section className="card">
          <div className="card__body">
            <p className="admin-vazio">
              As perguntas deste exercício vêm do{' '}
              <strong>
                {aulaEscolhida ? `banco da aula ${aulaEscolhida.ordem}` : 'banco do módulo'}
              </strong>
              .
              <br />
              {modulo?.id && (
                <Link className="btn btn--outline btn--sm" to={'/modulo/' + modulo.id + '/banco'}>
                  <Icone nome="exercicio" tamanho={16} />
                  Abrir o banco de questões
                </Link>
              )}
            </p>
          </div>
        </section>

        {/* ---------- O RODAPÉ ---------- */}
        <div className="ex-rodape">
          <button type="submit" className="btn btn--accent" disabled={salvando}>
            {salvando ? <span className="girando" /> : <Icone nome="check" tamanho={18} />}
            {salvando ? 'Salvando…' : 'Salvar exercício'}
          </button>
        </div>
      </form>

      {confirmar.janela}
    </LayoutAdmin>
  )
}
