// ============================================================
// RelatorioDeNotas.jsx — O BOLETIM DA TURMA.
//
// 📌 Nasceu em 01/09/2026c, a pedido dela: ver as notas por
// TURMA, por MÓDULO e por DISCIPLINA, e imprimir em PDF.
//
// Até aqui, nota no EAD era sempre nota DE UM EXERCÍCIO: pra
// saber como o aluno estava no módulo, alguém abria os
// exercícios um por um e somava na mão.
//
// 🔑 A REGRA QUE MAIS SURPREENDE QUEM LÊ (decisão dela):
// exercício não respondido conta como ZERO. Quem fez 1 de 5 e
// tirou 10 aparece com 2,0. Por isso a tela mostra sempre o
// "(feitos/total)" do lado da média — sem ele, um 2,0 pareceria
// que o aluno errou tudo, quando na verdade ele não entregou.
//
// 🖨️ A IMPRESSÃO NÃO É UMA TELA SEPARADA. É esta mesma, com um
// `@media print` no CSS que esconde menu, botões e seletores. Por
// isso o que você vê é exatamente o que sai no papel — não existe
// uma segunda versão do relatório pra ficar desatualizada.
// ============================================================

import { useEffect, useState } from 'react'
import { api } from '../../lib/api'
import { LayoutAdmin } from '../../componentes/LayoutAdmin'
import { Icone } from '../../componentes/Icone'
import logoEtp from '../../assets/logo-etp.png'
import '../../estilos/admin-relatorio.css'

export function RelatorioDeNotas() {
  const [cursos, setCursos] = useState([])
  const [cursoId, setCursoId] = useState('')

  const [turmas, setTurmas] = useState([])
  const [turmaId, setTurmaId] = useState('')

  // 📌 01/09/2026d — o corte por ALUNO. Vazio = a turma inteira.
  const [matricula, setMatricula] = useState('')

  const [dados, setDados] = useState(null)
  const [boletim, setBoletim] = useState(null)

  const [carregando, setCarregando] = useState(true)
  const [carregandoNotas, setCarregandoNotas] = useState(false)
  const [erro, setErro] = useState('')

  // ---- Os cursos que têm conteúdo montado ----
  // Os 67 do catálogo do Sponte no seletor tornariam a escolha
  // impossível, e curso sem módulo não tem nota nenhuma pra dar.
  useEffect(() => {
    api
      .get('/cursos')
      .then((r) => {
        const comConteudo = (r.cursos ?? []).filter((c) => c.total_modulos > 0)
        setCursos(comConteudo)
        if (comConteudo.length === 1) setCursoId(String(comConteudo[0].id))
      })
      .catch((e) => setErro(e.message))
      .finally(() => setCarregando(false))
  }, [])

  // ---- As turmas daquele curso ----
  useEffect(() => {
    setTurmas([])
    setTurmaId('')
    setMatricula('')
    setDados(null)
    if (!cursoId) return

    api
      .get('/relatorios/turmas?curso_id=' + cursoId)
      .then((r) => setTurmas(r.turmas ?? []))
      .catch((e) => setErro(e.message))
  }, [cursoId])

  // ---- O boletim ----
  useEffect(() => {
    if (!cursoId) return

    let cancelado = false
    setCarregandoNotas(true)

    const url =
      '/relatorios/notas?curso_id=' + cursoId + (turmaId !== '' ? '&turma_id=' + turmaId : '')

    api
      .get(url)
      .then((r) => {
        if (!cancelado) {
          setDados(r)
          setErro('')
        }
      })
      .catch((e) => {
        if (!cancelado) setErro(e.message)
      })
      .finally(() => {
        if (!cancelado) setCarregandoNotas(false)
      })

    return () => {
      cancelado = true
    }
  }, [cursoId, turmaId])

  // ---- O boletim de UM aluno ----
  //
  // 🔑 A lista da turma continua sendo buscada mesmo com um aluno
  // escolhido: é dela que sai o seletor de alunos. Se ela parasse
  // de vir, trocar de aluno exigiria voltar pra "todos" antes.
  useEffect(() => {
    if (!cursoId || matricula === '') {
      setBoletim(null)
      return
    }

    let cancelado = false
    setCarregandoNotas(true)

    api
      .get('/relatorios/aluno?curso_id=' + cursoId + '&matricula=' + encodeURIComponent(matricula))
      .then((r) => {
        if (!cancelado) {
          setBoletim(r)
          setErro('')
        }
      })
      .catch((e) => {
        if (!cancelado) setErro(e.message)
      })
      .finally(() => {
        if (!cancelado) setCarregandoNotas(false)
      })

    return () => {
      cancelado = true
    }
  }, [cursoId, matricula])

  // ------------------------------------------------------------
  // 🖨️ A ORIENTAÇÃO DO PAPEL.
  //
  // ⚠️ ISTO NÃO PODE MORAR NO CSS, e a tentativa de pôr lá foi um
  // bug de verdade. A regra `@page` vale para o DOCUMENTO INTEIRO,
  // não para o que está na tela — e esta tela tem duas folhas com
  // necessidades opostas:
  //
  //   • a da TURMA é larga (uma coluna por módulo) → paisagem;
  //   • a de UM ALUNO corre pra baixo               → retrato.
  //
  // Com as duas escritas no CSS, a última simplesmente ganharia
  // sempre, e uma das folhas sairia errada — sem erro nenhum na
  // tela, só papel torto na mão da secretaria.
  //
  // 🔑 Então existe UMA regra só, mantida aqui em sincronia com a
  // folha aberta. E como ela vive no documento (e não num
  // manipulador de clique), vale também pro Ctrl+P e pra prévia de
  // impressão do navegador — não só pro nosso botão.
  // ------------------------------------------------------------
  useEffect(() => {
    const deitada = boletim === null   // a folha da turma
    const el = document.createElement('style')
    el.textContent =
      '@page { size: A4 ' + (deitada ? 'landscape' : 'portrait') + '; margin: 12mm 10mm; }'
    document.head.appendChild(el)

    // Sai da tela, sai a regra: sem isto, imprimir qualquer outra
    // tela do painel depois herdaria a orientação do relatório.
    return () => el.remove()
  }, [boletim])

  if (carregando) {
    return (
      <LayoutAdmin titulo="Relatório de notas">
        <div className="carregando-centro">
          <span className="girando" />
        </div>
      </LayoutAdmin>
    )
  }

  const alunos = dados?.alunos ?? []
  const modulos = dados?.modulos ?? []
  const disciplinas = dados?.disciplinas ?? []

  // O botão aparece quando há QUALQUER coisa impressa na tela —
  // a folha da turma ou o boletim de um aluno.
  const temFolha = (boletim !== null) || (dados !== null && alunos.length > 0)

  const acoes = temFolha && (
    <button className="btn btn--accent btn--sm" onClick={() => window.print()}>
      <Icone nome="baixar" tamanho={16} />
      Imprimir / Salvar em PDF
    </button>
  )

  return (
    <LayoutAdmin
      titulo="Relatório de notas"
      caminho="A nota da turma por módulo e por disciplina"
      acoes={acoes}
    >
      {erro && (
        <div className="recado-erro" role="alert">
          <Icone nome="atencao" tamanho={18} />
          <span>{erro}</span>
        </div>
      )}

      {/* ---------- Os seletores (somem na impressão) ---------- */}
      <section className="card so-na-tela">
        <div className="card__body rel-filtros">
          <div className="campo">
            <label className="campo__label" htmlFor="rel-curso">
              Curso
            </label>
            <select
              id="rel-curso"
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
          </div>

          <div className="campo">
            <label className="campo__label" htmlFor="rel-turma">
              Turma
            </label>
            <select
              id="rel-turma"
              className="input"
              value={turmaId}
              onChange={(e) => setTurmaId(e.target.value)}
              disabled={!cursoId}
            >
              <option value="">Todas as turmas do curso</option>
              {turmas.map((t) => (
                <option key={t.turma_id} value={t.turma_id}>
                  {t.turma_nome} ({t.alunos})
                </option>
              ))}
            </select>
            <span className="dica">
              A turma de cada aluno chega sozinha do Sponte no primeiro acesso dele.
            </span>
          </div>

          {/* 📌 01/09/2026d — o corte por aluno.
              A lista sai dos alunos que a seleção acima já trouxe:
              assim é impossível escolher alguém que não está no
              relatório que se está olhando. */}
          <div className="campo">
            <label className="campo__label" htmlFor="rel-aluno">
              Aluno
            </label>
            <select
              id="rel-aluno"
              className="input"
              value={matricula}
              onChange={(e) => setMatricula(e.target.value)}
              disabled={!cursoId || alunos.length === 0}
            >
              <option value="">Todos os alunos (relatório da turma)</option>
              {alunos.map((a) => (
                <option key={a.matricula} value={a.matricula}>
                  {a.nome ?? 'Matrícula ' + a.matricula} — {a.matricula}
                </option>
              ))}
            </select>
            <span className="dica">
              Escolhendo um aluno, a folha vira o boletim dele, com a nota de cada exercício.
            </span>
          </div>
        </div>
      </section>

      {!cursoId ? (
        <p className="admin-vazio so-na-tela" style={{ padding: '30px 10px' }}>
          Escolha um curso para ver as notas.
        </p>
      ) : carregandoNotas ? (
        <div className="carregando-centro">
          <span className="girando" />
        </div>
      ) : boletim ? (
        <BoletimDoAluno dados={boletim} />
      ) : alunos.length === 0 ? (
        <p className="admin-vazio" style={{ padding: '30px 10px' }}>
          Nenhum aluno nesta seleção. Os alunos aparecem aqui depois que abrem as aulas em vídeo
          pela primeira vez.
        </p>
      ) : (
        <>
          {/* ---------- O cabeçalho DO PAPEL ----------
              Só aparece na impressão: na tela, quem diz o curso e a
              turma são os seletores logo acima. No papel eles não
              existem, e uma folha de notas sem dizer de quem é não
              serve pra arquivo nenhum. */}
          <div className="rel-cabecalho so-no-papel">
            <CabecalhoComLogo>
              <div className="rel-cabecalho__t">Relatório de notas</div>
              <div className="rel-cabecalho__s">
                {dados.curso?.nome}
                {dados.turma ? ' · ' + dados.turma.turma_nome : ' · todas as turmas'}
                {' · '}
                {dados.unidade?.nome}
              </div>
              <div className="rel-cabecalho__d">
                {alunos.length} aluno(s) · {dados.total_exercicios} exercício(s) no curso · gerado
                em {porExtenso(dados.gerado_em)}
              </div>
            </CabecalhoComLogo>
          </div>

          {/* 📌 09/09/2026 — SAIU DAQUI a legenda que explicava o
              "(feitos/total)" entre parênteses e a regra do zero.
              Pedido dela. Os números continuam iguais na tabela; o
              que sumiu foi a explicação em cima deles. */}

          {/* ---------- 1. Por MÓDULO ---------- */}
          <section className="card rel-bloco">
            <div className="card__head">
              <span className="card__title">Por módulo</span>
            </div>
            <div className="rel-rolagem">
              <Tabela
                alunos={alunos}
                colunas={modulos.map((m) => ({
                  id: m.id,
                  titulo: m.ordem + 'º módulo',
                  sub: m.titulo,
                  exercicios: m.exercicios,
                }))}
                pegar={(a, id) => a.modulos[id]}
              />
            </div>
          </section>

          {/* ---------- 2. Por DISCIPLINA ---------- */}
          <section className="card rel-bloco">
            <div className="card__head">
              <span className="card__title">Por disciplina</span>
            </div>

            {disciplinas.length === 0 ? (
              <p className="admin-vazio" style={{ padding: '20px 10px' }}>
                Nenhum exercício deste curso está preso a uma aula de disciplina. As notas aparecem
                só no quadro por módulo, acima.
              </p>
            ) : (
              <div className="rel-rolagem">
                <Tabela
                  alunos={alunos}
                  colunas={disciplinas.map((d) => ({
                    id: d.id,
                    titulo: d.titulo,
                    sub: tituloDoModulo(modulos, d.modulo_id),
                    exercicios: d.exercicios,
                  }))}
                  pegar={(a, id) => a.disciplinas[id]}
                />
              </div>
            )}

            {/* Os exercícios que não estão em disciplina nenhuma.
                Eles CONTAM na média do módulo, então esconder eles
                aqui faria as contas não fecharem para quem confere
                somando as disciplinas. */}
            {modulos.some((m) => m.soltos > 0) && (
              <div className="rel-soltos">
                <div className="rel-soltos__t">Exercícios do módulo, fora de disciplina</div>
                <div className="rel-rolagem">
                  <Tabela
                    alunos={alunos}
                    colunas={modulos
                      .filter((m) => m.soltos > 0)
                      .map((m) => ({
                        id: m.id,
                        titulo: m.ordem + 'º módulo',
                        sub: m.titulo,
                        exercicios: m.soltos,
                      }))}
                    pegar={(a, id) => a.soltos[id]}
                    semGeral
                  />
                </div>
              </div>
            )}
          </section>
        </>
      )}
    </LayoutAdmin>
  )
}

// ============================================================
// BoletimDoAluno — A FOLHA DE UM ALUNO SÓ (01/09/2026d).
//
// 🔑 POR QUE ESTA FOLHA MOSTRA CADA EXERCÍCIO E A DA TURMA NÃO:
// no relatório da turma ela escolheu só a média, e o motivo era
// largura — 20 exercícios virariam 20 colunas. Com um aluno só
// esse problema não existe, a folha corre pra baixo e sobra
// espaço.
//
// E aqui o detalhe é o que mais importa, porque a regra do zero
// torna a média sozinha ambígua: um 3,33 pode ser "errou quase
// tudo" ou "deixou dois em branco". A lista responde qual dos
// dois, exercício por exercício.
// ============================================================
// ============================================================
// O CABEÇALHO COM A LOGO — 📌 09/09/2026, pedido dela.
//
// A folha sai da escola e vai pra pasta do aluno ou pra
// coordenação. Sem marca nenhuma, ela é uma tabela solta que
// podia ter vindo de qualquer lugar.
//
// 🔑 É UM COMPONENTE, e não dois blocos parecidos: existem dois
// cabeçalhos de relatório (o da turma e o do boletim de um aluno
// só) e os dois são impressos. Em cópias separadas, um ganharia a
// logo e o outro ficaria pra trás na próxima mexida — é o motivo
// de sempre neste projeto.
//
// ⚠️ `<img>` e não background no CSS: navegador não imprime
// imagem de fundo por padrão, e a logo sumiria justamente no
// papel, que é onde ela foi pedida.
// ============================================================
function CabecalhoComLogo({ children }) {
  return (
    <div className="rel-cabecalho__topo">
      <img className="rel-logo" src={logoEtp} alt="ETP Educacional" />
      <div className="rel-cabecalho__texto">{children}</div>
    </div>
  )
}

function BoletimDoAluno({ dados }) {
  const a = dados.aluno

  return (
    <>
      <div className="rel-cabecalho bol-cabecalho">
        <CabecalhoComLogo>
          <div className="rel-cabecalho__t">Boletim do aluno</div>
          <div className="bol-nome">{a.nome ?? 'Matrícula ' + a.matricula}</div>
          <div className="rel-cabecalho__s">
            mat. {a.matricula} · {dados.curso?.nome}
            {a.turma ? ' · ' + a.turma : ''}
          </div>
          <div className="rel-cabecalho__d">
            {dados.unidade?.nome} · {dados.total_exercicios} exercício(s) no curso · gerado em{' '}
            {porExtenso(dados.gerado_em)}
          </div>
        </CabecalhoComLogo>
      </div>

      <p className="rel-legenda">
        Nota de 0 a {formatar(dados.escala)}. <strong>Exercício não respondido conta como zero</strong>{' '}
        na média — por isso cada bloco mostra quantos foram feitos, e a lista diz exatamente quais
        ficaram em branco.
      </p>

      {dados.modulos.map((m) => (
        <section className="card bol-modulo" key={m.id}>
          <div className="card__head bol-modulo__head">
            <span className="card__title">
              {m.ordem}º módulo — {m.titulo}
            </span>
            <MediaDoBloco bloco={m.media} />
          </div>

          <div className="card__body bol-corpo">
            {m.media.total === 0 ? (
              <p className="admin-vazio" style={{ padding: '10px 0' }}>
                Este módulo ainda não tem exercício cadastrado.
              </p>
            ) : (
              <>
                {m.disciplinas.map((d) => (
                  <Bloco key={d.id} titulo={d.titulo} bloco={d.media} exercicios={d.exercicios} />
                ))}

                {/* Os exercícios do módulo que não estão presos a
                    disciplina nenhuma. Eles CONTAM na média do
                    módulo — escondê-los faria as contas não
                    fecharem pra quem confere somando as
                    disciplinas. */}
                {m.soltos.exercicios.length > 0 && (
                  <Bloco
                    titulo="Exercícios do módulo"
                    bloco={m.soltos.media}
                    exercicios={m.soltos.exercicios}
                  />
                )}
              </>
            )}
          </div>
        </section>
      ))}

      <div className="bol-geral">
        <span className="bol-geral__r">Média geral do curso</span>
        <MediaDoBloco bloco={dados.geral} grande />
      </div>
    </>
  )
}

// Um bloco do boletim: a disciplina (ou "exercícios do módulo"),
// a média dela e os exercícios por baixo.
function Bloco({ titulo, bloco, exercicios }) {
  return (
    <div className="bol-bloco">
      <div className="bol-bloco__head">
        <span className="bol-bloco__t">{titulo}</span>
        <MediaDoBloco bloco={bloco} />
      </div>

      <ul className="bol-lista">
        {exercicios.map((e) => (
          <li className={'bol-item' + (e.respondeu ? '' : ' bol-item--branco')} key={e.id}>
            <span className="bol-item__t">{e.titulo}</span>
            <span className="bol-item__n">
              {e.respondeu ? (
                <>
                  {formatar(e.nota)}
                  {/* A máxima só aparece quando NÃO é 10. Escrever
                      "de 10" em toda linha viraria ruído, mas
                      esconder "de 5" faria o leitor achar que o
                      aluno tirou 4 numa prova de 10. */}
                  {Number(e.nota_maxima) !== 10 && (
                    <span className="bol-item__max"> de {formatar(e.nota_maxima)}</span>
                  )}
                </>
              ) : (
                <span className="bol-item__branco">não fez</span>
              )}
            </span>
          </li>
        ))}
      </ul>
    </div>
  )
}

// A média de um bloco, com o "(feitos/total)" colado — mesmo par
// da tabela da turma, pela mesma razão.
function MediaDoBloco({ bloco, grande = false }) {
  if (!bloco || bloco.total === 0) {
    return <span className="rel-nota rel-nota--vazia">—</span>
  }

  return (
    <span className={'rel-nota ' + (grande ? 'rel-nota--geral ' : '') + classeDaNota(bloco.media)}>
      <span className="rel-nota__n">{formatar(bloco.media)}</span>
      <span className="rel-nota__f">
        ({bloco.feitos}/{bloco.total})
      </span>
    </span>
  )
}

// ============================================================
// A tabela do boletim: um aluno por linha, uma coluna por bloco.
//
// A mesma para os três quadros — se fossem três tabelas
// diferentes, uma mudança de formatação pegaria só uma delas e o
// papel sairia desalinhado.
// ============================================================
function Tabela({ alunos, colunas, pegar, semGeral = false }) {
  return (
    <table className="rel-tabela">
      <thead>
        <tr>
          <th className="rel-tabela__aluno">Aluno</th>
          {colunas.map((c) => (
            <th key={c.id}>
              <div className="rel-th__t">{c.titulo}</div>
              {c.sub && <div className="rel-th__s">{c.sub}</div>}
              <div className="rel-th__n">
                {c.exercicios} exerc.
              </div>
            </th>
          ))}
          {!semGeral && <th className="rel-tabela__geral">Média geral</th>}
        </tr>
      </thead>

      <tbody>
        {alunos.map((a) => (
          <tr key={a.matricula}>
            <td className="rel-tabela__aluno">
              <div className="rel-aluno__n">{a.nome ?? 'Matrícula ' + a.matricula}</div>
              <div className="rel-aluno__m">mat. {a.matricula}</div>
            </td>

            {colunas.map((c) => (
              <td key={c.id}>
                <Nota bloco={pegar(a, c.id)} />
              </td>
            ))}

            {!semGeral && (
              <td className="rel-tabela__geral">
                <Nota bloco={a.geral} destaque />
              </td>
            )}
          </tr>
        ))}
      </tbody>
    </table>
  )
}

// ------------------------------------------------------------
// Uma célula de nota.
//
// 🔑 O "(feitos/total)" anda SEMPRE junto do número. É ele que
// separa "o aluno foi mal" de "o aluno não entregou" — e como o
// não respondido conta zero, os dois casos produzem a mesma média
// baixa. Sem esse par, o boletim mentiria por omissão.
// ------------------------------------------------------------
function Nota({ bloco, destaque = false }) {
  // Bloco sem exercício nenhum: não há o que medir. Zero aqui
  // diria que o aluno foi mal num lugar onde não existe prova.
  if (!bloco || bloco.total === 0) {
    return <span className="rel-nota rel-nota--vazia">—</span>
  }

  const { media, feitos, total } = bloco

  return (
    <span className={'rel-nota ' + (destaque ? 'rel-nota--geral ' : '') + classeDaNota(media)}>
      <span className="rel-nota__n">{formatar(media)}</span>
      <span className="rel-nota__f">
        ({feitos}/{total})
      </span>
    </span>
  )
}

// A cor é REFORÇO, nunca a informação sozinha: o número está
// sempre escrito do lado, pra quem não distingue verde de
// vermelho — e porque no papel preto e branco a cor some.
function classeDaNota(media) {
  if (media === null) return ''
  if (media >= 7) return 'rel-nota--alta'
  if (media >= 5) return 'rel-nota--media'
  return 'rel-nota--baixa'
}

// "8" em vez de "8,00"; "7,5" em vez de "7,50". Vírgula, não
// ponto — é assim que a escola escreve nota.
function formatar(n) {
  if (n === null || n === undefined) return '—'
  return Number(n)
    .toFixed(2)
    .replace(/\.?0+$/, '')
    .replace('.', ',')
}

function tituloDoModulo(modulos, moduloId) {
  const m = modulos.find((x) => x.id === moduloId)
  return m ? m.ordem + 'º módulo' : ''
}

// "2026-09-01" vira "01/09/2026".
//
// ⚠️ Feito na mão, sem new Date(): o navegador lê "2026-09-01"
// como meia-noite em Londres, e no Brasil isso volta um dia.
function porExtenso(iso) {
  if (!iso) return ''
  const [a, m, d] = String(iso).slice(0, 10).split('-')
  return d && m && a ? `${d}/${m}/${a}` : String(iso)
}
