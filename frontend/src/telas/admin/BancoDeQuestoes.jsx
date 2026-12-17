// ============================================================
// BancoDeQuestoes.jsx — O BANCO DE PERGUNTAS DO MÓDULO.
//
// POR QUE ESTA TELA EXISTE (pedido da direção, 19/08/2026)
// -------------------------------------------------------
// O aluno pode refazer o quiz quantas vezes quiser. Só que as
// perguntas eram sempre as mesmas — então na segunda vez ele não
// estudava, lembrava. Aqui o professor cadastra MUITAS perguntas
// do módulo, e os exercícios sorteiam algumas a cada vez.
//
// Endereço: /modulo/:moduloId/banco
//
// O TOM DA TELA: ela precisa deixar óbvia a relação entre o
// tamanho do banco e o tamanho da prova. "Você tem 6 perguntas e
// o exercício sorteia 10" é o erro mais provável aqui, e sem um
// aviso na cara o professor só descobriria pelo aluno reclamando.
// ============================================================

import { useEffect, useState } from 'react'
import { useParams, useNavigate, Link } from 'react-router-dom'
import { api } from '../../lib/api'
import { LayoutAdmin } from '../../componentes/LayoutAdmin'
import { Icone } from '../../componentes/Icone'
import { useConfirmacao } from '../../componentes/Modal'
import {
  EditorDePerguntas,
  acharProblemaNasPerguntas,
  perguntaEmBranco,
  perguntasDoServidor,
  perguntasParaOServidor,
} from '../../componentes/EditorDePerguntas'
import { ImportarQuestoes } from '../../componentes/ImportarQuestoes'
import '../../estilos/admin-exercicio.css'
import '../../estilos/admin-banco.css'

export function BancoDeQuestoes() {
  const { moduloId } = useParams()
  const navegar = useNavigate()
  const confirmar = useConfirmacao()

  const [modulo, setModulo] = useState(null)
  const [aulas, setAulas] = useState([])
  const [questoes, setQuestoes] = useState([])
  const [usam, setUsam] = useState([])          // exercícios que sorteiam daqui
  const [doModulo, setDoModulo] = useState([])  // TODOS os exercícios do módulo
  const [carregando, setCarregando] = useState(true)
  const [salvando, setSalvando] = useState(false)
  const [ligando, setLigando] = useState(0)     // id do exercício sendo ligado
  const [erro, setErro] = useState('')
  const [recado, setRecado] = useState('')

  // A janela de subir o arquivo do Word, e os pontos que ela
  // devolveu pra conferir. Os avisos ficam na tela DEPOIS de a
  // janela fechar: são a lista de tarefas do professor, e ele
  // precisa deles enquanto arruma as perguntas lá embaixo.
  const [importando, setImportando] = useState(false)
  const [avisosDoArquivo, setAvisosDoArquivo] = useState([])

  // ----------------------------------------------------------
  // QUAIS BLOCOS ESTÃO ABERTOS.
  //
  // Pedido dela (19/08/2026): "fica muito poluído quando lançar
  // todas as questões". Com 40 perguntas na tela, achar a da aula
  // 3 vira rolagem cega. Então TUDO NASCE FECHADO e ela abre a
  // aula em que vai mexer.
  //
  // ⚠️ Fechado é só visual: a lista de perguntas continua inteira
  // na memória e vai inteira pro servidor ao salvar. Se o bloco
  // fechado deixasse de existir, salvar apagaria as perguntas
  // escondidas — que é o pior estrago possível nesta tela.
  // ----------------------------------------------------------
  const [abertos, setAbertos] = useState(() => new Set())

  function alternarBloco(chave) {
    setAbertos((antes) => {
      const novo = new Set(antes)
      if (novo.has(chave)) novo.delete(chave)
      else novo.add(chave)
      return novo
    })
  }

  function abrirBloco(chave) {
    setAbertos((antes) => new Set(antes).add(chave))
  }

  /** Abre o bloco e rola até ele (o painel de cima usa isto). */
  function irParaBloco(chave) {
    abrirBloco(chave)
    setTimeout(() => {
      document.getElementById(chave)?.scrollIntoView({ behavior: 'smooth', block: 'start' })
    }, 60)
  }

  // ----------------------------------------------------------
  // OS BLOCOS DA TELA — um por aula, mais o "geral do módulo".
  //
  // A escola escolheu ver TUDO numa tela só, separado por aula
  // (em vez de uma tela por aula). O motivo é o que se enxerga de
  // relance: "a aula 4 está sem pergunta nenhuma". Numa tela por
  // aula, a aula esquecida simplesmente não aparece pra ninguém.
  //
  // ⚠️ A lista de perguntas continua sendo UMA SÓ. Os blocos são
  // recortes dela (guardam as POSIÇÕES). Se cada bloco tivesse
  // sua própria lista, salvar mandaria listas separadas e uma
  // apagaria as perguntas da outra.
  // ----------------------------------------------------------
  function blocosAtuais() {
    return [
      ...aulas.map((a) => ({
        chave: 'aula-' + a.id,
        aulaId: a.id,
        titulo: 'Aula ' + a.ordem + ': ' + a.titulo,
        indices: questoes.map((q, i) => (q.aula_id === a.id ? i : -1)).filter((i) => i >= 0),
      })),
      {
        chave: 'geral',
        aulaId: null,
        titulo: 'Perguntas gerais do módulo',
        ajuda:
          'Não são de nenhuma aula específica. Só caem no exercício de revisão do módulo — nunca num exercício preso a uma aula.',
        indices: questoes.map((q, i) => (!q.aula_id ? i : -1)).filter((i) => i >= 0),
      },
    ]
  }

  /** Em qual bloco esta pergunta aparece. */
  function blocoDaPergunta(q) {
    const lista = blocosAtuais()
    return lista.find((b) => b.aulaId === (q.aula_id ?? null)) ?? lista[lista.length - 1]
  }

  useEffect(() => {
    let cancelado = false

    async function abrir() {
      try {
        const r = await api.get('/modulos/' + moduloId + '/banco')
        if (cancelado) return
        setModulo(r.modulo)
        setAulas(r.aulas ?? [])
        setQuestoes(perguntasDoServidor(r.questoes))
        setUsam(r.exercicios_que_sorteiam ?? [])
        setDoModulo(r.exercicios_do_modulo ?? [])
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
  }, [moduloId])

  async function salvar(e) {
    if (e) e.preventDefault()

    // ⚠️ Se a pergunta com problema estiver num bloco FECHADO, o
    // erro sozinho não ajuda: ela leria "a pergunta 2 da aula 4
    // está sem enunciado" olhando pra uma tela onde a aula 4 nem
    // está aberta. Então abrimos o bloco e levamos ela até lá.
    const problema = acharProblemaNasPerguntas(questoes)
    if (problema) {
      const q = questoes[problema.indice]
      const bloco = blocoDaPergunta(q)
      const posicaoNoBloco = bloco.indices.indexOf(problema.indice) + 1

      setErro(`Em "${bloco.titulo}", a pergunta ${posicaoNoBloco} ${problema.queixa}.`)
      abrirBloco(bloco.chave)

      // Espera o bloco aparecer antes de rolar até ele.
      setTimeout(() => {
        document.getElementById(bloco.chave)?.scrollIntoView({ behavior: 'smooth', block: 'start' })
      }, 60)
      return
    }

    setSalvando(true)
    setErro('')
    setRecado('')

    try {
      await api.put('/modulos/' + moduloId + '/banco', {
        questoes: perguntasParaOServidor(questoes),
      })

      // Recarrega do servidor pra pegar os ids das perguntas
      // novas. Sem isso, salvar duas vezes seguidas criaria tudo
      // de novo — e a segunda gravação levaria junto o histórico
      // de quem já tinha respondido as antigas.
      const r = await api.get('/modulos/' + moduloId + '/banco')
      setQuestoes(perguntasDoServidor(r.questoes))
      setAulas(r.aulas ?? [])
      setUsam(r.exercicios_que_sorteiam ?? [])
      setDoModulo(r.exercicios_do_modulo ?? [])
      // Salvou: os pontos que o arquivo deixou já foram tratados
      // (o salvar não passa enquanto houver pergunta sem resposta
      // certa), então a lista de tarefas sai da tela.
      setAvisosDoArquivo([])
      setRecado(
        `Banco salvo — ${r.prontas} pergunta${r.prontas === 1 ? '' : 's'} pronta${
          r.prontas === 1 ? '' : 's'
        } para sortear.`,
      )
      window.scrollTo({ top: 0, behavior: 'smooth' })
    } catch (e2) {
      setErro(e2.message)
      window.scrollTo({ top: 0, behavior: 'smooth' })
    } finally {
      setSalvando(false)
    }
  }

  // ----------------------------------------------------------
  // AS PERGUNTAS QUE VIERAM DO ARQUIVO DO WORD.
  //
  // Elas entram na MESMA lista das que já estavam aqui, e nos
  // mesmos blocos por aula. Não existe "lista das importadas"
  // separada de propósito: seria um segundo lugar pra salvar, e
  // um dos dois acabaria apagando o outro.
  //
  // ⚠️ NADA É SALVO AQUI. Só depois do "Salvar banco" — com as
  // mesmas conferências de sempre, inclusive a que cobra a
  // resposta certa de cada pergunta.
  // ----------------------------------------------------------
  function receberDoArquivo(novas, avisos) {
    const prontas = (novas ?? []).map((q) => ({
      id: null,                       // ainda não existe no banco
      enunciado: q.enunciado ?? '',
      assunto: q.assunto ?? '',
      aula_id: q.aula_id ?? null,
      peso: q.peso ?? 1,
      alternativas: (q.alternativas ?? []).map((a) => ({
        id: null,
        texto: a.texto ?? '',
        correta: Boolean(a.correta),
      })),
    }))

    setQuestoes((antes) => [...antes, ...prontas])

    // Abre os blocos que receberam pergunta. Sem isto a janela
    // fecharia e a tela pareceria exatamente igual — tudo nasce
    // fechado aqui —, e a pessoa concluiria que não funcionou.
    const chaves = new Set(prontas.map((q) => (q.aula_id ? 'aula-' + q.aula_id : 'geral')))
    setAbertos((antes) => new Set([...antes, ...chaves]))

    setImportando(false)
    setAvisosDoArquivo(avisos ?? [])
    setErro('')
    setRecado(
      `${prontas.length} ${prontas.length === 1 ? 'pergunta veio' : 'perguntas vieram'} do arquivo ` +
        `e ${prontas.length === 1 ? 'está' : 'estão'} aqui na tela. ` +
        'ATENÇÃO: ainda não foi salvo — confira e clique em "Salvar banco".',
    )
    window.scrollTo({ top: 0, behavior: 'smooth' })
  }

  // ----------------------------------------------------------
  // LIGAR UM EXERCÍCIO NO BANCO, DAQUI MESMO.
  //
  // ⚠️ Isto existe por causa de um tropeço real (19/08/2026):
  // a pessoa cadastrou o banco inteiro, foi conferir como aluno,
  // e não viu nada mudar — porque cadastrar perguntas aqui NÃO
  // basta. Quem entrega pergunta pro aluno é o EXERCÍCIO, e ele
  // continua em "lista fixa" até alguém trocar. Fazer ela sair
  // desta tela, achar o exercício e mudar lá era pedir demais
  // pra uma ligação que nem estava escrita em lugar nenhum.
  // ----------------------------------------------------------
  async function ligarNoBanco(ex) {
    // Metade do banco por vez é um padrão que funciona: sobra
    // pergunta pra segunda tentativa cair diferente, que é o
    // ponto de tudo isto. Ela ajusta depois se quiser.
    const quantas = Math.max(1, Math.min(ex.total_questoes || 0, Math.floor(questoes.length / 2)) || Math.min(5, questoes.length))

    const ok = await confirmar.perguntar({
      titulo: 'Fazer este exercício sortear do banco?',
      texto:
        `"${ex.titulo}" vai passar a sortear ${quantas} das ${questoes.length} perguntas deste banco, ` +
        `diferentes a cada vez que o aluno refizer.` +
        (ex.total_questoes > 0
          ? ` As ${ex.total_questoes} perguntas fixas que ele tem hoje ficam guardadas e voltam se você desfizer.`
          : ''),
      botao: 'Sortear do banco',
    })
    if (!ok) return

    setLigando(ex.id)
    setErro('')
    try {
      await api.put('/exercicios/' + ex.id, { sorteio_qtd: quantas })
      const r = await api.get('/modulos/' + moduloId + '/banco')
      setUsam(r.exercicios_que_sorteiam ?? [])
      setDoModulo(r.exercicios_do_modulo ?? [])
      setRecado(`Pronto — "${ex.titulo}" agora sorteia ${quantas} perguntas deste banco.`)
      window.scrollTo({ top: 0, behavior: 'smooth' })
    } catch (e) {
      setErro(e.message)
    } finally {
      setLigando(0)
    }
  }

  function voltar() {
    navegar(modulo?.curso_id ? '/curso/' + modulo.curso_id : '/')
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
  const blocos = blocosAtuais()

  // Um exercício está com problema quando sorteia mais do que o
  // banco DELE tem. "Banco dele" é o da aula quando ele é de uma
  // aula — não o do módulo. É a conta que o professor não faz de
  // cabeça e que, sem este aviso, ele só descobriria pelo aluno.
  const comProblema = usam.filter((e) => e.banco_dele < e.sorteio_qtd)

  const acoes = (
    <>
      <button
        className="btn btn--outline btn--sm"
        onClick={() => setImportando(true)}
        disabled={salvando}
      >
        <Icone nome="arquivo" tamanho={16} />
        Subir do Word
      </button>
      <button className="btn btn--accent btn--sm" onClick={salvar} disabled={salvando}>
        {salvando ? <span className="girando" /> : <Icone nome="check" tamanho={16} />}
        {salvando ? 'Salvando…' : 'Salvar banco'}
      </button>
    </>
  )

  function ondeEle(ex) {
    if (!ex.aula_id) return 'revisão do módulo'
    const a = aulas.find((x) => x.id === ex.aula_id)
    return a ? 'aula ' + a.ordem : 'uma aula'
  }

  return (
    <LayoutAdmin
      titulo="Banco de questões"
      caminho={modulo?.titulo ? 'Módulo: ' + modulo.titulo : 'Módulo'}
      acoes={acoes}
    >
      <button
        className="btn btn--outline btn--sm"
        style={{ alignSelf: 'flex-start' }}
        onClick={voltar}
      >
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

      {/* ---------- OS PONTOS QUE O ARQUIVO DEIXOU PRA CONFERIR ----------
          Ficam na tela depois de a janela fechar: são a lista de
          tarefas do professor enquanto ele arruma as perguntas
          lá embaixo. Some quando ele fecha, ou quando salva. */}
      {avisosDoArquivo.length > 0 && (
        <section className="card banco-alerta">
          <div className="card__head">
            <span className="card__title">
              <Icone nome="atencao" tamanho={18} />
              {avisosDoArquivo.length === 1
                ? ' Um ponto do arquivo pra conferir'
                : ` ${avisosDoArquivo.length} pontos do arquivo pra conferir`}
            </span>
            <button
              type="button"
              className="btn btn--outline btn--sm"
              onClick={() => setAvisosDoArquivo([])}
            >
              Já conferi
            </button>
          </div>
          <div className="card__body">
            <ul className="importar-avisos__lista">
              {avisosDoArquivo.map((a, i) => (
                <li key={i}>{a}</li>
              ))}
            </ul>
          </div>
        </section>
      )}

      {/* ---------- O ATALHO DO WORD ----------
          Fica em cima, antes das perguntas: quem chega aqui com
          40 questões prontas num arquivo não pode ter que rolar a
          tela inteira pra descobrir que não precisa digitar. */}
      <section className="card banco-word">
        <div className="card__body banco-word__corpo">
          <div>
            <strong>Já tem as questões escritas no Word?</strong>
            <p className="dica" style={{ margin: '4px 0 0' }}>
              Suba o arquivo e o sistema traz as perguntas pra cá — com as alternativas e a
              resposta certa. Você confere na tela antes de salvar.
            </p>
          </div>
          <button
            type="button"
            className="btn btn--accent"
            onClick={() => setImportando(true)}
          >
            <Icone nome="arquivo" tamanho={18} />
            Subir arquivo do Word
          </button>
        </div>
      </section>

      {/* ---------- O QUE ESTA TELA É ---------- */}
      <section className="banco-explica">
        <div className="banco-explica__numero">{questoes.length}</div>
        <div className="banco-explica__texto">
          <strong>
            {questoes.length === 1 ? 'pergunta neste módulo' : 'perguntas neste módulo'}
          </strong>
          <p>
            Cada pergunta pertence a <strong>uma aula</strong>. O exercício preso a uma aula sorteia
            só as perguntas dela — assim o aluno nunca recebe pergunta de matéria que ainda não
            assistiu. O exercício de revisão do módulo sorteia de todas.
          </p>
        </div>
      </section>

      {/* ---------- QUANTAS CADA AULA TEM ----------
          É o painel que a escola escolheu ter: dá pra ver de
          relance qual aula ficou sem pergunta nenhuma. */}
      {aulas.length > 0 && (
        <section className="card">
          <div className="card__head">
            <span className="card__title">Quantas perguntas cada aula tem</span>
            <button
              type="button"
              className="btn btn--outline btn--sm"
              onClick={() =>
                setAbertos((antes) =>
                  antes.size > 0 ? new Set() : new Set(blocos.map((b) => b.chave)),
                )
              }
            >
              {abertos.size > 0 ? 'Fechar todas' : 'Abrir todas'}
            </button>
          </div>
          <div className="card__body">
            <ul className="banco-aulas">
              {blocos
                .filter((b) => b.aulaId !== null)
                .map((b) => (
                  <li key={b.chave} className={b.indices.length === 0 ? 'banco-aulas--vazia' : ''}>
                    {/* Clicar aqui ABRE o bloco e leva até ele. Um
                        link comum rolaria até um bloco fechado, e a
                        pessoa acharia que a aula sumiu. */}
                    <button type="button" onClick={() => irParaBloco(b.chave)}>
                      {b.titulo}
                    </button>
                    <span className="banco-aulas__n">
                      {b.indices.length === 0 ? 'sem pergunta' : b.indices.length}
                    </span>
                  </li>
                ))}
            </ul>
          </div>
        </section>
      )}

      {/* ---------- QUEM DEPENDE DESTE BANCO ---------- */}
      {usam.length > 0 ? (
        <section className="card">
          <div className="card__head">
            <span className="card__title">Exercícios que sorteiam daqui</span>
          </div>
          <div className="card__body">
            <ul className="banco-usam">
              {usam.map((e) => (
                <li key={e.id}>
                  <span>
                    <Link to={'/exercicio/' + e.id}>{e.titulo}</Link>
                    <span className="banco-usam__qtd">
                      {ondeEle(e)} · sorteia {e.sorteio_qtd} de {e.banco_dele}
                    </span>
                  </span>
                </li>
              ))}
            </ul>

            {comProblema.length > 0 && (
              <div className="recado-erro" role="alert" style={{ marginTop: 12 }}>
                <Icone nome="atencao" tamanho={18} />
                <span>
                  {comProblema.length === 1 ? (
                    <>
                      “{comProblema[0].titulo}” sorteia{' '}
                      <strong>{comProblema[0].sorteio_qtd}</strong> perguntas, mas{' '}
                      {comProblema[0].aula_id ? 'a aula dele' : 'o módulo'} só tem{' '}
                      <strong>{comProblema[0].banco_dele}</strong>. O aluno vai receber só{' '}
                      {comProblema[0].banco_dele}.
                    </>
                  ) : (
                    <>
                      {comProblema.length} exercícios sorteiam mais perguntas do que existe no banco
                      da aula deles. O aluno recebe só o que houver.
                    </>
                  )}
                </span>
              </div>
            )}
          </div>
        </section>
      ) : (
        /* ⚠️ O AVISO MAIS IMPORTANTE DESTA TELA.
           Cadastrar perguntas aqui não faz nada aparecer pro
           aluno — é o exercício que entrega pergunta pra ele.
           Enquanto ninguém estiver sorteando, este bloco fica
           gritando, com o botão de resolver do lado. */
        <section className="card banco-alerta">
          <div className="card__head">
            <span className="card__title">
              <Icone nome="atencao" tamanho={18} /> Ninguém está usando estas perguntas ainda
            </span>
          </div>

          <div className="card__body">
            <p className="banco-alerta__texto">
              As perguntas daqui <strong>não aparecem sozinhas para o aluno</strong>. Quem entrega
              pergunta pra ele é o <strong>exercício</strong> — e os exercícios deste módulo ainda
              estão com a lista fixa deles.
            </p>

            {doModulo.length > 0 ? (
              <>
                <p className="dica">Escolha qual exercício vai passar a sortear daqui:</p>
                <ul className="banco-usam">
                  {doModulo.map((ex) => (
                    <li key={ex.id}>
                      <span>
                        <Link to={'/exercicio/' + ex.id}>{ex.titulo}</Link>
                        <span className="banco-usam__qtd">
                          {ondeEle(ex)} · banco dele: {ex.banco_dele}{' '}
                          {ex.banco_dele === 1 ? 'pergunta' : 'perguntas'}
                        </span>
                      </span>
                      <button
                        type="button"
                        className="btn btn--accent btn--sm"
                        onClick={() => ligarNoBanco(ex)}
                        disabled={ligando === ex.id || ex.banco_dele === 0}
                        title={
                          ex.banco_dele === 0
                            ? 'Cadastre e salve perguntas nesta aula primeiro'
                            : 'Fazer este exercício sortear do banco'
                        }
                      >
                        {ligando === ex.id ? <span className="girando" /> : null}
                        Sortear do banco
                      </button>
                    </li>
                  ))}
                </ul>
                <p className="dica">
                  Botão apagado quer dizer que a aula daquele exercício ainda não tem pergunta
                  salva. Cadastre no bloco dela aqui embaixo e <strong>salve</strong> antes.
                </p>
              </>
            ) : (
              <p className="dica">
                Este módulo ainda não tem nenhum exercício. Volte ao curso e crie um — depois ele
                pode sortear daqui.
              </p>
            )}
          </div>
        </section>
      )}

      {/* ---------- AS PERGUNTAS, BLOCO POR BLOCO ---------- */}
      <form className="form" onSubmit={salvar}>
        {blocos.map((b) => {
          const aberto = abertos.has(b.chave)

          return (
            <div
              key={b.chave}
              id={b.chave}
              className={'banco-bloco' + (aberto ? ' banco-bloco--aberto' : '')}
            >
              {/* O cabeçalho INTEIRO é o botão de abrir/fechar —
                  alvo grande, que funciona no celular e no teclado.
                  Um triangulozinho de 12px seria um alvo cruel. */}
              <button
                type="button"
                className="banco-bloco__cabeca"
                onClick={() => alternarBloco(b.chave)}
                aria-expanded={aberto}
                aria-controls={b.chave + '-perguntas'}
              >
                <Icone
                  nome="seta-baixo"
                  tamanho={18}
                  className={'banco-bloco__seta' + (aberto ? ' banco-bloco__seta--aberta' : '')}
                />
                <h2 className="banco-bloco__titulo">{b.titulo}</h2>
                <span className="banco-bloco__n">
                  {b.indices.length === 0
                    ? 'nenhuma pergunta'
                    : b.indices.length + (b.indices.length === 1 ? ' pergunta' : ' perguntas')}
                </span>
              </button>

              {/* ⚠️ Fechado NÃO some da lista de perguntas — só
                  deixa de ser desenhado. As perguntas escondidas
                  continuam indo pro servidor quando ela salva. */}
              {aberto && (
                <div id={b.chave + '-perguntas'} className="banco-bloco__corpo">
                  {b.ajuda && <p className="dica">{b.ajuda}</p>}

                  <EditorDePerguntas
                    questoes={questoes}
                    setQuestoes={setQuestoes}
                    confirmar={confirmar}
                    comAssunto
                    aulas={aulas}
                    ondeElaSai="banco"
                    grupo={b.chave}
                    indices={b.indices}
                  />

                  <button
                    type="button"
                    className="btn btn--outline btn--sm"
                    style={{ alignSelf: 'flex-start' }}
                    onClick={() => setQuestoes((antes) => [...antes, perguntaEmBranco(b.aulaId)])}
                  >
                    <Icone nome="mais" tamanho={16} />
                    {b.aulaId
                      ? 'Adicionar pergunta nesta aula'
                      : 'Adicionar pergunta geral do módulo'}
                  </button>
                </div>
              )}
            </div>
          )
        })}

        <div className="ex-rodape">
          <button type="submit" className="btn btn--accent" disabled={salvando}>
            {salvando ? <span className="girando" /> : <Icone nome="check" tamanho={18} />}
            {salvando ? 'Salvando…' : 'Salvar banco'}
          </button>
        </div>
      </form>

      {importando && (
        <ImportarQuestoes
          moduloId={moduloId}
          aulas={aulas}
          aoFechar={() => setImportando(false)}
          aoAdicionar={receberDoArquivo}
          /* 📌 02/09/2026 — o que ja esta na tela vai junto, pro
             servidor barrar repetida tambem no caso de importar
             duas vezes seguidas SEM SALVAR no meio (aí não há nada
             no banco pra ele comparar). */
          jaNaTela={questoes.map((q) => ({ enunciado: q.enunciado, aula_id: q.aula_id }))}
        />
      )}

      {confirmar.janela}
    </LayoutAdmin>
  )
}
