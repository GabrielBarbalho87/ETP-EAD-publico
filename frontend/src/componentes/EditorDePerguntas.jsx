// ============================================================
// EditorDePerguntas.jsx — A LISTA DE PERGUNTAS QUE O PROFESSOR
// DIGITA. Usada em DOIS lugares:
//
//   • MontarExercicio  → as perguntas fixas de um quiz;
//   • BancoDeQuestoes  → o banco do módulo, de onde os
//                        exercícios sorteiam.
//
// É a mesma tela nos dois, então mora aqui e não copiada em cada
// um. Duas cópias iam divergir na primeira correção — e a pessoa
// veria a mesma coisa se comportando de dois jeitos.
//
// A regra da bolinha: marcar uma DESMARCA as outras. A escola
// escolheu quiz de resposta única, e o servidor recusa pergunta
// com duas certas. Fazer isso aqui evita o professor descobrir o
// problema só na hora de salvar, com tudo digitado.
// ============================================================

import { Icone } from './Icone'

/**
 * Confere na tela o mesmo que o servidor confere.
 * Não é desconfiança do professor: é pra ele ler "falta marcar a
 * resposta certa da pergunta 3" em vez de perder o que digitou
 * numa resposta de erro genérica.
 *
 * Devolve { indice, queixa } do PRIMEIRO problema, ou null se
 * está tudo certo.
 *
 * ⚠️ POR QUE DEVOLVE O ÍNDICE, E NÃO A FRASE PRONTA:
 * quem chama é que sabe como a pergunta se chama NA TELA DELE.
 * Na tela do quiz ela é "a pergunta 3"; na tela do banco, que
 * separa por aula e ESCONDE os blocos, ela é "a pergunta 2 da
 * aula 4" — e o bloco dela precisa ser aberto, senão o professor
 * lê um erro sobre uma pergunta que ele não está enxergando.
 */
export function acharProblemaNasPerguntas(questoes) {
  for (let i = 0; i < questoes.length; i++) {
    const q = questoes[i]

    if (!q.enunciado.trim()) return { indice: i, queixa: 'está sem enunciado' }

    const comTexto = q.alternativas.filter((a) => a.texto.trim())
    if (comTexto.length < 2)
      return { indice: i, queixa: 'precisa de pelo menos 2 alternativas' }
    if (q.alternativas.some((a) => !a.texto.trim()))
      return { indice: i, queixa: 'tem alternativa em branco — preencha ou tire ela' }
    if (!q.alternativas.some((a) => a.correta))
      return { indice: i, queixa: 'está sem a resposta certa marcada' }
  }
  return null
}

/** A mesma conferência, já virada frase, para telas de lista única. */
export function primeiroProblemaNasPerguntas(questoes) {
  const p = acharProblemaNasPerguntas(questoes)
  return p ? `A pergunta ${p.indice + 1} ${p.queixa}.` : null
}

/** Uma pergunta em branco, já com as duas alternativas mínimas. */
export function perguntaEmBranco(aulaId = null) {
  return {
    id: null,
    enunciado: '',
    assunto: '',
    // De qual aula ela é. Nulo = geral do módulo.
    aula_id: aulaId,
    peso: 1,
    // Já nasce com duas alternativas: é o mínimo que o servidor
    // aceita, e poupa dois cliques em toda pergunta.
    alternativas: [
      { id: null, texto: '', correta: true },
      { id: null, texto: '', correta: false },
    ],
  }
}

/** Traduz o que veio do servidor para o formato da tela. */
export function perguntasDoServidor(lista) {
  return (lista ?? []).map((q) => ({
    id: q.id,
    enunciado: q.enunciado ?? '',
    assunto: q.assunto ?? '',
    aula_id: q.aula_id ?? null,
    peso: q.peso ?? 1,
    alternativas: (q.alternativas ?? []).map((a) => ({
      id: a.id,
      texto: a.texto,
      correta: Boolean(a.correta),
    })),
  }))
}

/** E o caminho de volta, para mandar ao servidor. */
export function perguntasParaOServidor(questoes) {
  return questoes.map((q) => ({
    id: q.id ?? undefined,
    enunciado: q.enunciado.trim(),
    assunto: (q.assunto ?? '').trim(),
    aula_id: q.aula_id ?? 0,
    peso: q.peso || 1,
    alternativas: q.alternativas.map((a) => ({
      id: a.id ?? undefined,
      texto: a.texto.trim(),
      correta: Boolean(a.correta),
    })),
  }))
}

export function EditorDePerguntas({
  questoes,
  setQuestoes,
  confirmar,
  // O banco do módulo mostra o campo "assunto" (pra ele saber de
  // que parte da matéria é a pergunta). O quiz de lista fixa não
  // precisa: as perguntas dele já estão todas juntas no mesmo quiz.
  comAssunto = false,
  // As aulas do módulo. Quando vêm, cada pergunta ganha um seletor
  // "de qual aula ela é" — é o que permite mover uma pergunta de
  // aula sem apagar e digitar de novo.
  aulas = null,
  // Como chamar a pergunta na hora de tirar ("sai do quiz" x
  // "sai do banco").
  ondeElaSai = 'quiz',
  // Prefixo do "name" das bolinhas. Precisa ser único na página,
  // senão dois editores na mesma tela brigariam pelo mesmo grupo.
  grupo = 'certa',
  // ⚠️ QUAIS perguntas da lista este editor mostra (posições na
  // lista inteira). É o que deixa a tela do banco quebrar as
  // perguntas em blocos por aula CONTINUANDO com uma lista só —
  // uma lista por bloco daria ids repetidos e salvamentos
  // atropelando uns aos outros. Nulo = mostra todas.
  indices = null,
}) {
  // As posições que este editor governa, na ordem em que aparecem.
  const posicoes = indices ?? questoes.map((_, i) => i)

  function mudarPergunta(indice, campo, valor) {
    setQuestoes((antes) => antes.map((q, i) => (i === indice ? { ...q, [campo]: valor } : q)))
  }

  async function apagarPergunta(indice) {
    const q = questoes[indice]
    // Pergunta em branco que a pessoa acabou de abrir some sem
    // cerimônia. Só o que tem conteúdo merece um "tem certeza?".
    if (q.enunciado.trim() || q.alternativas.some((a) => a.texto.trim())) {
      const ok = await confirmar.perguntar({
        titulo: 'Tirar esta pergunta?',
        texto: `A pergunta ${indice + 1} sai do ${ondeElaSai} quando você salvar.`,
        botao: 'Tirar a pergunta',
        perigo: true,
      })
      if (!ok) return
    }
    setQuestoes((antes) => antes.filter((_, i) => i !== indice))
  }

  // Trocar de lugar com a de cima ou a de baixo — DENTRO DO
  // BLOCO. Numa tela dividida por aula, "subir" tem que trocar
  // com a pergunta de cima DA MESMA AULA; se andasse uma posição
  // na lista inteira, a pergunta pularia pra outra aula.
  function moverPergunta(posicaoNoBloco, passo) {
    const destinoNoBloco = posicaoNoBloco + passo
    if (destinoNoBloco < 0 || destinoNoBloco >= posicoes.length) return

    const de = posicoes[posicaoNoBloco]
    const para = posicoes[destinoNoBloco]

    setQuestoes((antes) => {
      const copia = [...antes]
      const guardada = copia[de]
      copia[de] = copia[para]
      copia[para] = guardada
      return copia
    })
  }

  function novaAlternativa(iQuestao) {
    setQuestoes((antes) =>
      antes.map((q, i) =>
        i === iQuestao
          ? { ...q, alternativas: [...q.alternativas, { id: null, texto: '', correta: false }] }
          : q,
      ),
    )
  }

  function mudarAlternativa(iQuestao, iAlt, texto) {
    setQuestoes((antes) =>
      antes.map((q, i) =>
        i === iQuestao
          ? { ...q, alternativas: q.alternativas.map((a, j) => (j === iAlt ? { ...a, texto } : a)) }
          : q,
      ),
    )
  }

  function marcarCerta(iQuestao, iAlt) {
    setQuestoes((antes) =>
      antes.map((q, i) =>
        i === iQuestao
          ? { ...q, alternativas: q.alternativas.map((a, j) => ({ ...a, correta: j === iAlt })) }
          : q,
      ),
    )
  }

  function tirarAlternativa(iQuestao, iAlt) {
    setQuestoes((antes) =>
      antes.map((q, i) => {
        if (i !== iQuestao) return q
        const sobraram = q.alternativas.filter((_, j) => j !== iAlt)
        // Se a que saiu era a certa, a primeira que sobrou assume.
        // Pergunta sem resposta certa o servidor recusa.
        if (!sobraram.some((a) => a.correta) && sobraram.length > 0) {
          sobraram[0] = { ...sobraram[0], correta: true }
        }
        return { ...q, alternativas: sobraram }
      }),
    )
  }

  return (
    <>
      {posicoes.map((i, posicaoNoBloco) => {
        const q = questoes[i]
        if (!q) return null
        const n = posicaoNoBloco + 1

        return (
        <section className="card pergunta" key={q.id ?? 'nova-' + i}>
          <div className="card__head">
            <span className="card__title">Pergunta {n}</span>

            <div className="linha__acoes">
              <button
                type="button"
                className="acao"
                onClick={() => moverPergunta(posicaoNoBloco, -1)}
                disabled={posicaoNoBloco === 0}
                aria-label={'Subir a pergunta ' + n}
                title="Subir"
              >
                <Icone nome="seta-baixo" tamanho={18} className="seta-pra-cima" />
              </button>
              <button
                type="button"
                className="acao"
                onClick={() => moverPergunta(posicaoNoBloco, 1)}
                disabled={posicaoNoBloco === posicoes.length - 1}
                aria-label={'Descer a pergunta ' + n}
                title="Descer"
              >
                <Icone nome="seta-baixo" tamanho={18} />
              </button>
              <button
                type="button"
                className="acao acao--perigo"
                onClick={() => apagarPergunta(i)}
                aria-label={'Tirar a pergunta ' + n}
                title="Tirar a pergunta"
              >
                <Icone nome="lixo" tamanho={18} />
              </button>
            </div>
          </div>

          <div className="card__body form">
            <div className="campo">
              <label className="campo__label" htmlFor={grupo + '-q-' + i}>
                O que você quer perguntar?
              </label>
              <textarea
                id={grupo + '-q-' + i}
                className="input"
                rows={2}
                value={q.enunciado}
                onChange={(ev) => mudarPergunta(i, 'enunciado', ev.target.value)}
                placeholder="Ex.: Qual é a primeira coisa a fazer ao atender um cliente?"
              />
            </div>

            {/* De qual AULA é a pergunta. Aparece só no banco, e
                serve principalmente pra MOVER uma pergunta que
                foi parar na aula errada — sem ele, a saída seria
                apagar e digitar tudo de novo. */}
            {aulas && (
              <div className="campo">
                <label className="campo__label" htmlFor={grupo + '-aula-' + i}>
                  Esta pergunta é de qual aula?
                </label>
                <select
                  id={grupo + '-aula-' + i}
                  className="input"
                  value={q.aula_id ?? ''}
                  onChange={(ev) =>
                    mudarPergunta(i, 'aula_id', ev.target.value ? Number(ev.target.value) : null)
                  }
                >
                  <option value="">Geral do módulo (só cai na revisão)</option>
                  {aulas.map((a) => (
                    <option key={a.id} value={a.id}>
                      Aula {a.ordem}: {a.titulo}
                    </option>
                  ))}
                </select>
              </div>
            )}

            {comAssunto && (
              <div className="campo">
                <label className="campo__label" htmlFor={grupo + '-assunto-' + i}>
                  Assunto (opcional)
                </label>
                <input
                  id={grupo + '-assunto-' + i}
                  className="input"
                  value={q.assunto ?? ''}
                  onChange={(ev) => mudarPergunta(i, 'assunto', ev.target.value)}
                  placeholder="Ex.: Sinais vitais"
                />
                <span className="dica">
                  Só pra você se achar no meio de muitas perguntas. O aluno não vê.
                </span>
              </div>
            )}

            <div className="campo">
              <span className="campo__label">
                Alternativas — clique na bolinha da que está CERTA
              </span>

              {q.alternativas.map((a, j) => (
                <div
                  className={'alternativa' + (a.correta ? ' alternativa--certa' : '')}
                  key={a.id ?? 'nova-' + j}
                >
                  {/* O name junta as bolinhas da MESMA pergunta:
                      é o que faz marcar uma desmarcar a outra,
                      inclusive pra quem navega por teclado. */}
                  <input
                    type="radio"
                    className="alternativa__radio"
                    name={grupo + '-' + i}
                    checked={a.correta}
                    onChange={() => marcarCerta(i, j)}
                    aria-label={'A alternativa ' + (j + 1) + ' é a certa'}
                  />

                  <input
                    className="input"
                    value={a.texto}
                    onChange={(ev) => mudarAlternativa(i, j, ev.target.value)}
                    placeholder={'Alternativa ' + (j + 1)}
                  />

                  <button
                    type="button"
                    className="acao acao--perigo"
                    onClick={() => tirarAlternativa(i, j)}
                    disabled={q.alternativas.length <= 2}
                    aria-label={'Tirar a alternativa ' + (j + 1)}
                    title={
                      q.alternativas.length <= 2
                        ? 'Toda pergunta precisa de pelo menos 2 alternativas'
                        : 'Tirar a alternativa'
                    }
                  >
                    <Icone nome="x" tamanho={16} />
                  </button>
                </div>
              ))}

              <button
                type="button"
                className="btn btn--outline btn--sm"
                style={{ alignSelf: 'flex-start', marginTop: 4 }}
                onClick={() => novaAlternativa(i)}
              >
                <Icone nome="mais" tamanho={16} />
                Mais uma alternativa
              </button>
            </div>
          </div>
        </section>
        )
      })}
    </>
  )
}
