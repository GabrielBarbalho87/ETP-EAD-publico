// ============================================================
// Exercicio.jsx — O QUIZ DO ALUNO.
//
// Uma pergunta por vez, com a régua de passos em cima mostrando
// quanto falta. No fim, a nota e a revisão de tudo.
//
// AS REGRAS QUE A ESCOLA DECIDIU (não mudar sem falar com ela):
//
// 1. Só múltipla escolha com UMA resposta certa.
// 2. ⚠️ O aluno faz o exercício NO MÁXIMO 2 VEZES (mudou em
//    27/08/2026, por decisão da direção — antes era à vontade).
//    A nota que vale continua sendo a MELHOR das tentativas, e o
//    quiz continua não valendo nota de verdade: quem vale é a
//    prova presencial.
// 3. A devolutiva mostra onde errou E QUAL ERA A CERTA — vira
//    estudo, e agora importa mais ainda: com só duas chances, a
//    devolutiva é o que ele leva pra prova.
// 4. O quiz NÃO trava o módulo seguinte.
//
// 🔒 A REGRA DE OURO: o gabarito NÃO EXISTE nesta tela enquanto o
// aluno responde. O servidor manda as alternativas só com id e
// texto — não é "manda e a gente esconde", é não mandar. Quem
// corrige é o servidor. Abrir o F12 aqui não adianta nada.
// ============================================================

import { useEffect, useState } from 'react'
import { useParams, useNavigate } from 'react-router-dom'
import { api } from '../../lib/api'
import { LayoutAluno } from '../../componentes/LayoutAluno'
import { Icone } from '../../componentes/Icone'
// 📌 25/11/2026 — a prova do minicurso dá certificado.
import { BotaoBaixarCertificado } from '../../componentes/ProvaDoMinicurso'
import '../../estilos/quiz.css'

// A, B, C, D… a partir do número da alternativa.
const LETRAS = 'ABCDEFGH'

export function Exercicio() {
  const { id } = useParams()
  const navegar = useNavigate()

  const [quiz, setQuiz] = useState(null)
  const [erro, setErro] = useState(null)
  const [carregando, setCarregando] = useState(true)

  // Em qual pergunta ele está.
  const [atual, setAtual] = useState(0)

  // O que ele marcou: { idDaQuestao: idDaAlternativa }
  const [marcadas, setMarcadas] = useState({})

  // O resultado, depois de enviar. null = ainda respondendo.
  const [resultado, setResultado] = useState(null)
  const [enviando, setEnviando] = useState(false)
  const [refazendo, setRefazendo] = useState(false)

  useEffect(() => {
    let cancelado = false

    api
      .get('/aluno/exercicios/' + id)
      .then((r) => {
        if (!cancelado) setQuiz(r)
      })
      .catch((e) => {
        if (!cancelado) setErro(e)
      })
      .finally(() => {
        if (!cancelado) setCarregando(false)
      })

    return () => {
      cancelado = true
    }
  }, [id])

  // ----------------------------------------------------------
  // REFAZER — precisa PEDIR O EXERCÍCIO DE NOVO ao servidor.
  //
  // ⚠️ NÃO BASTA limpar o que ele marcou e voltar pra pergunta 1.
  // Foi assim que nasceu e estava errado por dois motivos:
  //
  // 1. As perguntas ficariam as MESMAS. Num exercício sorteado
  //    isso derruba o motivo de existir do sorteio — a pessoa
  //    tinha que recarregar a página na mão pra ver outras.
  //
  // 2. Pior: o envio quebraria. No sorteio, a "prova" dele nasce
  //    no servidor quando ele ABRE e é fechada quando ele ENVIA.
  //    Refazendo só na tela, não existe prova aberta nenhuma — e
  //    o envio seguinte voltaria 409 "esta prova expirou".
  //
  // Pedir de novo resolve os dois: vem sorteio novo e nasce a
  // prova nova no servidor. Em exercício de lista fixa a chamada
  // devolve as mesmas perguntas, então não muda nada pra ele.
  // ----------------------------------------------------------
  async function refazer() {
    setRefazendo(true)
    try {
      const r = await api.get('/aluno/exercicios/' + id)
      setQuiz(r)
      setResultado(null)
      setMarcadas({})
      setAtual(0)
      window.scrollTo({ top: 0, behavior: 'smooth' })
    } catch (e) {
      setErro(e)
    } finally {
      setRefazendo(false)
    }
  }

  // ---- Enquanto busca ----
  if (carregando) {
    return (
      <LayoutAluno titulo="Exercício" voltarPara="/curso">
        <div className="carregando-centro">
          <span className="girando" />
          <span className="so-leitor">Carregando o exercício…</span>
        </div>
      </LayoutAluno>
    )
  }

  // ---- Módulo trancado ----
  if (erro?.status === 423) {
    return (
      <LayoutAluno titulo="Módulo bloqueado" voltarPara="/curso">
        <div className="trava">
          <div className="trava__icone">
            <Icone nome="cadeado" tamanho={20} />
          </div>
          <div>
            <div className="trava__t">Este exercício ainda não abriu</div>
            <div className="trava__s">{erro.message}</div>
          </div>
        </div>
      </LayoutAluno>
    )
  }

  if (erro) {
    return (
      <LayoutAluno titulo="Exercício" voltarPara="/curso">
        <div className="recado-erro" role="alert">
          <Icone nome="atencao" tamanho={18} />
          <span>{erro.message}</span>
        </div>
      </LayoutAluno>
    )
  }

  // ---- Quiz sem pergunta cadastrada ----
  if (!quiz.questoes?.length) {
    return (
      <LayoutAluno titulo={quiz.titulo} voltarPara="/curso">
        <p className="aviso-vazio">Este exercício ainda não tem perguntas.</p>
      </LayoutAluno>
    )
  }

  // ============================================================
  // JÁ RESPONDEU: mostra a nota e a revisão.
  // ============================================================
  if (resultado) {
    return (
      <TelaDeResultado
        quiz={quiz}
        resultado={resultado}
        aoRefazer={refazer}
        refazendo={refazendo}
        aoVoltar={() =>
          // A prova volta pro minicurso (onde está o certificado).
          quiz.prova ? navegar('/curso?modulo=' + quiz.prova.modulo_id) : navegar(-1)
        }
      />
    )
  }

  // ============================================================
  // RESPONDENDO
  // ============================================================
  const questao = quiz.questoes[atual]
  const total = quiz.questoes.length
  const marcadaAqui = marcadas[questao.id]
  const ehUltima = atual === total - 1

  // Só deixa enviar quando TODAS foram respondidas. Sem isso, um
  // toque errado no "Enviar" zeraria as que ele nem viu.
  const faltando = quiz.questoes.filter((q) => !marcadas[q.id]).length

  function marcar(alternativaId) {
    setMarcadas((antes) => ({ ...antes, [questao.id]: alternativaId }))
  }

  async function enviar() {
    setEnviando(true)
    try {
      const r = await api.post('/aluno/exercicios/' + id + '/responder', {
        respostas: marcadas,
      })
      setResultado(r)

      // Sobe a tela: a nota aparece no topo, e sem isso a pessoa
      // continuaria olhando o meio da página antiga.
      window.scrollTo({ top: 0, behavior: 'instant' })
    } catch (e) {
      setErro(e)
    } finally {
      setEnviando(false)
    }
  }

  return (
    <LayoutAluno
      titulo={quiz.titulo}
      sub={`Pergunta ${atual + 1} de ${total}`}
      voltarPara="/curso"
    >
      {/* 📌 25/11/2026 — PROVA DO MINICURSO: as regras ANTES de
          responder (nota mínima e quantas chances sobram). */}
      {quiz.prova && (
        <div className="recado-ok" style={{ alignItems: 'flex-start' }}>
          <Icone nome="certificado" tamanho={18} />
          <span>
            Prova do minicurso: com nota {formatarNota(quiz.prova.nota_minima)} ou mais você recebe o
            certificado.{' '}
            {quiz.meu_historico.restantes === 1
              ? 'Esta é a sua última tentativa.'
              : `Você tem ${quiz.meu_historico.restantes ?? quiz.meu_historico.maximo} tentativas.`}
          </span>
        </div>
      )}

      <div className="card">
        <div className="card__body">
          {/* A régua de passos */}
          <div className="passos" aria-hidden="true">
            {quiz.questoes.map((q, i) => (
              <i
                key={q.id}
                className={marcadas[q.id] ? 'done' : i === atual ? 'on' : ''}
              />
            ))}
          </div>

          <p className="quiz-contador" style={{ marginTop: 14 }}>
            Pergunta {atual + 1} de {total}
          </p>

          <h2 className="quiz-pergunta">{questao.enunciado}</h2>

          {/* As alternativas */}
          <div role="radiogroup" aria-label={questao.enunciado}>
            {questao.alternativas.map((alt, i) => {
              const marcada = marcadaAqui === alt.id
              return (
                <button
                  key={alt.id}
                  className={'op' + (marcada ? ' op--marcada' : '')}
                  onClick={() => marcar(alt.id)}
                  // role/aria-checked fazem o leitor de tela
                  // anunciar isto como uma opção marcável, e não
                  // como um botão qualquer.
                  role="radio"
                  aria-checked={marcada}
                >
                  <span className="op__letra">{LETRAS[i]}</span>
                  <span>{alt.texto}</span>
                  {marcada && (
                    <span className="op__marca">
                      <Icone nome="check" tamanho={18} />
                    </span>
                  )}
                </button>
              )
            })}
          </div>

          {/* Os botões de andar */}
          <div className="quiz-rodape" style={{ marginTop: 16 }}>
            {atual > 0 && (
              <button
                className="btn btn--outline"
                onClick={() => setAtual((n) => n - 1)}
              >
                Voltar
              </button>
            )}

            {!ehUltima ? (
              <button
                className="btn btn--primary"
                onClick={() => setAtual((n) => n + 1)}
                disabled={!marcadaAqui}
              >
                Próxima
              </button>
            ) : (
              <button
                className="btn btn--accent"
                onClick={enviar}
                disabled={faltando > 0 || enviando}
              >
                {enviando ? (
                  <>
                    <span className="girando" />
                    Enviando…
                  </>
                ) : (
                  'Enviar respostas'
                )}
              </button>
            )}
          </div>

          {/* Diz QUANTAS faltam, e não só "não pode enviar" — o
              aluno precisa saber o que fazer pra destravar. */}
          {ehUltima && faltando > 0 && (
            <p className="dica" style={{ marginTop: 10 }}>
              {faltando === 1
                ? 'Falta 1 pergunta sem resposta.'
                : `Faltam ${faltando} perguntas sem resposta.`}
            </p>
          )}
        </div>
      </div>

      {/* O histórico dele neste quiz */}
      {quiz.meu_historico.tentativas > 0 && (
        <p className="dica" style={{ textAlign: 'center' }}>
          Você já fez este exercício {quiz.meu_historico.tentativas}{' '}
          {quiz.meu_historico.tentativas === 1 ? 'vez' : 'vezes'}. Melhor nota:{' '}
          {formatarNota(quiz.meu_historico.melhor_nota)}.
          {/* ⚠️ O AVISO DA ÚLTIMA CHANCE, e ele vem ANTES de o aluno
              responder de propósito (regra da direção, 27/08/2026:
              no máximo 2 vezes). Descobrir que era a última só
              depois de enviar seria cruel — e o aluno teria
              respondido com menos cuidado do que teria escolhido. */}
          {quiz.meu_historico.restantes === 1 && (
            <strong> Esta é a sua última tentativa.</strong>
          )}
          {/* Ele está vendo perguntas diferentes das da vez
              passada. Dizer isso evita o "sumiram minhas
              perguntas" — e, principalmente, faz ele entender que
              vale a pena refazer. */}
          {quiz.sorteado && ' Estas perguntas são diferentes das da última vez.'}
        </p>
      )}
    </LayoutAluno>
  )
}

// ============================================================
// A TELA DE RESULTADO
// ============================================================
function TelaDeResultado({ quiz, resultado, aoRefazer, refazendo, aoVoltar }) {
  const porcentagem =
    resultado.nota_maxima > 0 ? (resultado.nota / resultado.nota_maxima) * 100 : 0

  // A prova do minicurso (null = exercício comum).
  const prova = resultado.prova ?? null
  // Aprovado não precisa refazer: a nota já vale o certificado.
  const podeRefazer = resultado.pode_refazer && prova?.estado !== 'aprovado'

  return (
    <LayoutAluno titulo={quiz.titulo} sub="Resultado" voltarPara="/curso">
      {/* ---------- A nota ---------- */}
      <div className="card">
        <div className="card__body">
          <div className="resultado">
            <div className="resultado__nota">{formatarNota(resultado.nota)}</div>
            <div className="resultado__de">de {formatarNota(resultado.nota_maxima)}</div>

            <div className="barra" style={{ marginTop: 16 }}>
              <div
                className={'barra__fill' + (porcentagem >= 100 ? ' barra__fill--full' : '')}
                style={{ width: porcentagem + '%' }}
              />
            </div>

            <p className="resultado__frase">
              Você acertou {resultado.acertos} de {resultado.total}.
            </p>

            {/* 📌 25/11/2026 — A PROVA DO MINICURSO: aprovado, ainda
                com chance, ou reprovado de vez. A conta é do servidor
                (melhor nota >= 6). */}
            {prova && <ResultadoDaProva prova={prova} />}

            {/* ⚠️ Este recado importa: sem ele o aluno acha que a
                nota do quiz conta pra passar, e se desespera com
                um 4,0. A escola decidiu que quem vale é a prova
                presencial.

                ⚠️ MUDOU EM 27/08/2026: antes dizia "pode refazer
                quantas vezes quiser". Agora são 2 tentativas, e o
                texto tem que contar QUANTAS SOBRAM — o aluno que
                descobre o limite só ao clicar acha que quebrou.

                🔑 tentativas_max = 0 significa SEM LIMITE (é o que
                o exercício guarda quando a regra está desligada).
                Sem este caso, a tela escreveria "3 de 0 vezes". */}
            {!prova && (
            <p className="dica" style={{ marginTop: 8 }}>
              Este exercício é para você estudar.{' '}
              {resultado.tentativas_max <= 0
                ? `Você já fez ${resultado.tentativas_usadas} ${resultado.tentativas_usadas === 1 ? 'vez' : 'vezes'}.`
                : resultado.pode_refazer
                  ? `Você já fez ${resultado.tentativas_usadas} de ${resultado.tentativas_max} vezes — ainda pode refazer.`
                  : `Você usou suas ${resultado.tentativas_max} tentativas. Vale a sua melhor nota.`}
              {/* Sem este aviso, o aluno que refaz e vê outras
                  perguntas acha que o sistema perdeu as dele. */}
              {quiz.sorteado && resultado.pode_refazer && ' Se refizer, as perguntas serão outras.'}
            </p>
            )}
          </div>
        </div>
      </div>

      {/* ---------- A revisão ---------- */}
      <section className="card">
        <div className="card__head">
          <span className="card__title" style={{ fontSize: 14 }}>
            Revisão das respostas
          </span>
        </div>
        <div className="card__body">
          {resultado.questoes.map((q, i) => (
            <div className="revisao__item" key={q.questao_id}>
              <div className="revisao__cab">
                <span
                  className={
                    'revisao__selo ' +
                    (q.acertou ? 'revisao__selo--ok' : 'revisao__selo--nao')
                  }
                >
                  <Icone nome={q.acertou ? 'check' : 'x'} tamanho={14} />
                </span>
                <div>
                  <p className="quiz-contador" style={{ margin: 0 }}>
                    Pergunta {i + 1} · {q.acertou ? 'Você acertou' : 'Você errou'}
                  </p>
                  <p className="quiz-pergunta" style={{ margin: '4px 0 0' }}>
                    {q.enunciado}
                  </p>
                </div>
              </div>

              {/* O que ele marcou — só aparece se errou, porque se
                  acertou a resposta certa já diz tudo. */}
              {!q.acertou && (
                <div className="op op--errada op--travada">
                  <span className="op__letra">
                    <Icone nome="x" tamanho={14} />
                  </span>
                  <span>
                    {q.marcada_texto ?? 'Você não respondeu esta pergunta.'}
                  </span>
                  <span className="op__marca">Sua resposta</span>
                </div>
              )}

              {/* A resposta certa. A escola pediu pra mostrar
                  justamente porque ele pode refazer — vira estudo.
                  📌 25/11/2026 — na PROVA do minicurso ela só vem
                  quando a prova termina (o servidor não manda antes:
                  na 2ª tentativa seria cola). Acertou → a marcada é a
                  certa, então mostra a dele. */}
              {(q.correta_texto ?? (q.acertou ? q.marcada_texto : null)) !== null && (
                <div className="op op--certa op--travada">
                  <span className="op__letra">
                    <Icone nome="check" tamanho={14} />
                  </span>
                  <span>{q.correta_texto ?? q.marcada_texto}</span>
                  <span className="op__marca">
                    {q.correta_texto !== null && q.correta_texto !== undefined ? 'Resposta certa' : 'Sua resposta'}
                  </span>
                </div>
              )}
            </div>
          ))}
        </div>
      </section>

      <div className="quiz-rodape">
        <button className="btn btn--outline" onClick={aoVoltar}>
          {prova ? 'Voltar ao minicurso' : 'Voltar para a aula'}
        </button>
        {/* 🔒 O botão SOME quando as tentativas acabam, em vez de
            ficar cinza e clicável: botão desabilitado dá vontade de
            insistir. Quem manda de verdade é o servidor (ele recusa
            o envio), isto aqui só evita a frustração de tentar. */}
        {podeRefazer && (
          <button className="btn btn--accent" onClick={aoRefazer} disabled={refazendo}>
            {refazendo && <span className="girando" />}
            {/* Sorteando, o botão AVISA que vem coisa nova. Senão o
                aluno aperta "Refazer", vê outras perguntas e acha
                que abriu o exercício errado. */}
            {refazendo ? 'Preparando…' : quiz.sorteado ? 'Refazer com outras perguntas' : 'Refazer'}
          </button>
        )}
      </div>
    </LayoutAluno>
  )
}

// ------------------------------------------------------------
// 📌 25/11/2026 — o resultado da PROVA do minicurso, embaixo da nota.
// ------------------------------------------------------------
function ResultadoDaProva({ prova }) {
  if (prova.estado === 'aprovado') {
    return (
      <div className="prova-resultado">
        <span className="prova-resultado__selo prova-resultado__selo--aprovado">
          <Icone nome="check" tamanho={14} />
          Aprovado
        </span>
        <p className="dica" style={{ margin: 0 }}>
          Você passou na prova. O certificado do minicurso já está liberado.
        </p>
        <BotaoBaixarCertificado moduloId={prova.modulo_id} />
      </div>
    )
  }

  if (prova.estado === 'reprovado') {
    return (
      <div className="prova-resultado">
        <span className="prova-resultado__selo prova-resultado__selo--reprovado">
          <Icone nome="x" tamanho={14} />
          Não aprovado
        </span>
        <p className="dica" style={{ margin: 0 }}>
          Sua melhor nota foi {formatarNota(prova.melhor_nota)}, e a mínima para o certificado é{' '}
          {formatarNota(prova.nota_minima)}. As {prova.tentativas_max} tentativas da prova foram
          usadas.
        </p>
      </div>
    )
  }

  return (
    <div className="prova-resultado">
      <span className="prova-resultado__selo prova-resultado__selo--refazer">
        <Icone nome="atencao" tamanho={14} />
        Ainda não foi desta vez
      </span>
      <p className="dica" style={{ margin: 0 }}>
        A nota mínima para o certificado é {formatarNota(prova.nota_minima)}.{' '}
        {prova.restantes === 1
          ? 'Você ainda tem 1 tentativa, e ela é a última.'
          : `Você ainda tem ${prova.restantes} tentativas.`}{' '}
        A resposta certa de cada pergunta aparece quando a prova terminar.
      </p>
    </div>
  )
}

function formatarNota(n) {
  if (n === null || n === undefined) return '—'
  return Number(n).toFixed(1).replace('.', ',').replace(',0', '')
}
