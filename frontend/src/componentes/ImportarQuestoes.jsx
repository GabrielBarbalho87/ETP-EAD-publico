// ============================================================
// ImportarQuestoes.jsx — A JANELA DE SUBIR AS QUESTÕES DO WORD.
//
// POR QUE ELA EXISTE (pedido da direção, 21/08/2026)
// --------------------------------------------------
// "Em vez de criar as questões dentro da plataforma, o professor
// sobe o arquivo do Word com as questões e elas já ficam prontas
// pro aluno responder."
//
// Digitar 40 questões uma a uma na tela é o que fazia o professor
// desistir do banco de questões. A prova dele já existe, pronta,
// num arquivo — o sistema é que tinha que ir buscar lá.
//
// 🔑 O DESENHO QUE SUSTENTA TUDO: ELA NÃO SALVA NADA.
// Ela lê o arquivo, mostra o que entendeu, e as perguntas entram
// na TELA — do lado das que já existiam, dentro dos mesmos
// blocos por aula. Salvar continua sendo um clique consciente no
// "Salvar banco", com as mesmas conferências de sempre.
//
// Isso não é excesso de zelo: nenhum leitor de documento acerta
// 100%. Se a importação gravasse direto, uma pergunta lida torta
// entraria no banco e o primeiro a descobrir seria o ALUNO, na
// hora da prova. Aqui o professor vê antes.
// ============================================================

import { useRef, useState } from 'react'
import { api } from '../lib/api'
import { Modal } from './Modal'
import { Icone } from './Icone'

/** Quantos avisos aparecem antes de virar "e mais N". Uma lista
 *  de 40 avisos não é lida por ninguém — vira parede de texto. */
const AVISOS_NA_TELA = 12

export function ImportarQuestoes({ moduloId, aulas, aoFechar, aoAdicionar, jaNaTela = [] }) {
  const campoArquivo = useRef(null)

  const [arquivo, setArquivo] = useState(null)
  const [aulaId, setAulaId] = useState('')
  const [lendo, setLendo] = useState(false)
  const [erro, setErro] = useState('')
  const [lido, setLido] = useState(null)   // o que o servidor entendeu
  const [todosAvisos, setTodosAvisos] = useState(false)

  async function ler(e) {
    e.preventDefault()

    if (!arquivo) {
      setErro('Escolha o arquivo do Word com as questões.')
      return
    }

    setLendo(true)
    setErro('')

    try {
      // FormData é o jeito de mandar arquivo. O api.js já sabe
      // lidar com ele (não escreve o Content-Type na mão, senão o
      // PHP não consegue separar o arquivo do resto).
      const pacote = new FormData()
      pacote.append('arquivo', arquivo)
      if (aulaId) pacote.append('aula_id', aulaId)

      // 📌 02/09/2026 — o que JA ESTA NA TELA vai junto.
      //
      // O servidor sozinho so enxerga o banco SALVO. Se o
      // professor importar o mesmo arquivo duas vezes seguidas
      // sem salvar no meio, nao ha nada no banco pra comparar — e
      // as perguntas duplicariam na cara dele.
      //
      // Vai o enunciado E A AULA de cada uma: a repeticao e por
      // aula, e a mesma pergunta pode existir de proposito em duas
      // aulas diferentes do modulo.
      //
      // 🔑 A tela NAO compara nada: ela so entrega o que tem. A
      // regra de "e a mesma pergunta?" mora num lugar so, no
      // servidor (Banco::chaveNaAula). Se cada lado tivesse a sua,
      // elas divergiriam com o tempo.
      pacote.append('ja_na_tela', JSON.stringify(jaNaTela))

      const r = await api.post('/modulos/' + moduloId + '/banco/importar', pacote)
      setLido(r)
    } catch (e2) {
      setErro(e2.message)
    } finally {
      setLendo(false)
    }
  }

  function usarAsQuestoes() {
    aoAdicionar(lido.questoes, lido.avisos ?? [])
  }

  function recomecar() {
    setLido(null)
    setArquivo(null)
    setErro('')
    setTodosAvisos(false)
    if (campoArquivo.current) campoArquivo.current.value = ''
  }

  function nomeDaAula(id) {
    if (id === null || id === undefined) return 'Gerais do módulo'
    const a = aulas.find((x) => x.id === id)
    return a ? 'Aula ' + a.ordem + ': ' + a.titulo : 'Aula ' + id
  }

  // ------------------------------------------------------------
  // PASSO 2 — O QUE O SISTEMA ENTENDEU
  // ------------------------------------------------------------
  if (lido) {
    // Quantas o importador LEU do arquivo.
    const total = lido.resumo?.total ?? 0
    // 📌 02/09/2026 — quantas realmente VAO ENTRAR. O servidor ja
    // tirou as repetidas de `questoes`, entao este e o numero que
    // o botao tem que dizer: prometer 20 e trazer 0 seria pior do
    // que barrar nada.
    const novas = lido.questoes?.length ?? 0
    const repetidas = lido.repetidas ?? 0
    const semResposta = lido.resumo?.sem_resposta ?? 0
    const avisos = lido.avisos ?? []
    const mostrados = todosAvisos ? avisos : avisos.slice(0, AVISOS_NA_TELA)
    const porAula = Object.entries(lido.resumo?.por_aula ?? {})

    return (
      <Modal
        largo
        titulo="Confira o que eu entendi do arquivo"
        sub="Nada foi salvo ainda."
        aoFechar={aoFechar}
      >
        {/* 🪤 O 'nao achei nenhuma' so vale quando o arquivo veio
            mesmo vazio. Se ele tinha perguntas e TODAS ja estavam
            no banco, dizer isso seria mentira — e o professor iria
            procurar defeito no arquivo dele. */}
        {total === 0 ? (
          <div className="recado-erro" role="alert">
            <Icone nome="atencao" tamanho={18} />
            <span>Não achei nenhuma pergunta neste arquivo.</span>
          </div>
        ) : novas === 0 ? (
          <div className="importar-placar">
            <div className="importar-placar__numero">{total}</div>
            <div>
              <strong>{total === 1 ? 'pergunta lida' : 'perguntas lidas'}</strong>
              <p className="dica" style={{ margin: '2px 0 0' }}>
                Todas já estavam no banco desta aula. Não há nada novo para trazer — o
                arquivo já tinha sido importado antes.
              </p>
            </div>
          </div>
        ) : (
          <div className="importar-placar">
            <div className="importar-placar__numero">{total}</div>
            <div>
              <strong>{total === 1 ? 'pergunta lida' : 'perguntas lidas'}</strong>
              <p className="dica" style={{ margin: '2px 0 0' }}>
                {repetidas > 0 && (
                  <>
                    <strong>
                      {novas === 1 ? '1 é nova' : `${novas} são novas`} — o resto já estava no banco.
                    </strong>{' '}
                  </>
                )}
                {semResposta === 0
                  ? 'Todas vieram com a resposta certa marcada.'
                  : `${semResposta} ${
                      semResposta === 1 ? 'ficou' : 'ficaram'
                    } sem resposta certa — você marca na tela, antes de salvar.`}
              </p>
            </div>
          </div>
        )}

        {/* 📌 02/09/2026 — O QUE FOI BARRADO POR JA EXISTIR.
            Dizer o NUMERO nao basta: o professor sabe quantas
            perguntas o arquivo dele tem, e ver um numero menor
            sem explicacao o faria procurar o que 'sumiu'.
            Por isso vem tambem o comeco dos enunciados. */}
        {lido.repetidas > 0 && (
          <div className="importar-repetidas">
            <div className="importar-avisos__cabeca">
              <Icone nome="check" tamanho={18} />
              <strong>
                {lido.repetidas === 1
                  ? '1 pergunta já estava no banco e não entrou de novo'
                  : `${lido.repetidas} perguntas já estavam no banco e não entraram de novo`}
              </strong>
            </div>
            <p className="dica" style={{ margin: '4px 0 0' }}>
              Isso é o esperado quando o mesmo arquivo é enviado outra vez — nada foi
              perdido, e o banco não fica com perguntas em dobro.
            </p>
            {lido.repetidas_quais?.length > 0 && (
              <ul className="importar-repetidas__lista">
                {lido.repetidas_quais.map((texto, i) => (
                  <li key={i}>{texto}</li>
                ))}
                {lido.repetidas > lido.repetidas_quais.length && (
                  <li className="dica">
                    e mais {lido.repetidas - lido.repetidas_quais.length}…
                  </li>
                )}
              </ul>
            )}
          </div>
        )}

        {porAula.length > 0 && (
          <ul className="importar-aulas">
            {porAula.map(([chave, quantas]) => (
              <li key={chave}>
                <span>{chave === 'geral' ? 'Gerais do módulo' : nomeDaAula(Number(chave))}</span>
                <strong>{quantas}</strong>
              </li>
            ))}
          </ul>
        )}

        {/* Os avisos são o coração desta tela: é aqui que o
            professor descobre o que precisa de olho humano. */}
        {avisos.length > 0 && (
          <div className="importar-avisos">
            <div className="importar-avisos__cabeca">
              <Icone nome="atencao" tamanho={18} />
              <strong>
                {avisos.length === 1 ? 'Um ponto pra conferir' : `${avisos.length} pontos pra conferir`}
              </strong>
            </div>
            <ul>
              {mostrados.map((a, i) => (
                <li key={i}>{a}</li>
              ))}
            </ul>
            {avisos.length > mostrados.length && (
              <button
                type="button"
                className="btn btn--outline btn--sm"
                onClick={() => setTodosAvisos(true)}
              >
                Ver os outros {avisos.length - mostrados.length}
              </button>
            )}
          </div>
        )}

        {/* Uma espiada nas primeiras, pra dar confiança de que o
            arquivo foi lido direito antes de aceitar 40 de uma vez. */}
        {total > 0 && (
          <div className="importar-espiada">
            <span className="campo__label">
              As {Math.min(3, total)} primeiras, do jeito que ficaram:
            </span>
            {lido.questoes.slice(0, 3).map((q, i) => (
              <div className="importar-espiada__item" key={i}>
                <p className="importar-espiada__enunciado">{q.enunciado || '(sem enunciado)'}</p>
                <ul>
                  {q.alternativas.map((a, j) => (
                    <li key={j} className={a.correta ? 'importar-espiada__certa' : ''}>
                      {a.correta && <Icone nome="check" tamanho={14} />}
                      {a.texto}
                    </li>
                  ))}
                </ul>
              </div>
            ))}
          </div>
        )}

        <div className="modal__botoes">
          <button type="button" className="btn btn--outline" onClick={recomecar}>
            <Icone nome="voltar" tamanho={16} />
            Escolher outro arquivo
          </button>
          <button
            type="button"
            className="btn btn--accent"
            onClick={usarAsQuestoes}
            disabled={novas === 0}
          >
            <Icone nome="mais" tamanho={16} />
            Trazer {novas === 1 ? 'a pergunta' : `as ${novas} perguntas`} para a tela
          </button>
        </div>
      </Modal>
    )
  }

  // ------------------------------------------------------------
  // PASSO 1 — ESCOLHER O ARQUIVO
  // ------------------------------------------------------------
  return (
    <Modal
      largo
      titulo="Subir questões de um arquivo do Word"
      sub="O professor escreve no Word como já faz, e o sistema traz as perguntas pra cá."
      aoFechar={aoFechar}
    >
      <form className="form" onSubmit={ler}>
        {erro && (
          <div className="recado-erro" role="alert">
            <Icone nome="atencao" tamanho={18} />
            <span>{erro}</span>
          </div>
        )}

        {/* O modelo vem PRIMEIRO de propósito: quem segue o modelo
            tem uma leitura quase perfeita, e quem manda um arquivo
            de qualquer jeito vai ter trabalho corrigindo na tela. */}
        <div className="importar-modelo">
          <div>
            <strong>Primeira vez?</strong>
            <p className="dica" style={{ margin: '2px 0 0' }}>
              Baixe o modelo, escreva as questões por cima dele e mande de volta. É o que faz o
              sistema acertar a leitura.
            </p>
          </div>
          <a
            className="btn btn--outline btn--sm"
            href="/modelo-questoes-etp.docx"
            download="modelo-questoes-etp.docx"
          >
            <Icone nome="baixar" tamanho={16} />
            Baixar o modelo
          </a>
        </div>

        <div className="campo">
          <label className="campo__label" htmlFor="importar-arquivo">
            O arquivo com as questões
          </label>
          <input
            id="importar-arquivo"
            ref={campoArquivo}
            className="input"
            type="file"
            accept=".docx,application/vnd.openxmlformats-officedocument.wordprocessingml.document"
            onChange={(ev) => {
              setArquivo(ev.target.files?.[0] ?? null)
              setErro('')
            }}
          />
          <span className="dica">
            Só arquivo do Word (.docx). Se o seu for .doc antigo ou PDF, abra no Word e use
            “Salvar como” escolhendo “Documento do Word (.docx)”.
          </span>
        </div>

        <div className="campo">
          <label className="campo__label" htmlFor="importar-aula">
            Estas perguntas são de qual aula?
          </label>
          <select
            id="importar-aula"
            className="input"
            value={aulaId}
            onChange={(ev) => setAulaId(ev.target.value)}
          >
            <option value="">Gerais do módulo (só caem na revisão)</option>
            {aulas.map((a) => (
              <option key={a.id} value={a.id}>
                Aula {a.ordem}: {a.titulo}
              </option>
            ))}
          </select>
          <span className="dica">
            Se o arquivo tiver linhas escritas <strong>Aula 1</strong>, <strong>Aula 2</strong> etc.,
            elas mandam — e esta escolha vale só pro que vier antes da primeira delas.
          </span>
        </div>

        <div className="modal__botoes">
          <button type="button" className="btn btn--outline" onClick={aoFechar}>
            Cancelar
          </button>
          <button type="submit" className="btn btn--accent" disabled={lendo}>
            {lendo ? <span className="girando" /> : <Icone nome="arquivo" tamanho={16} />}
            {lendo ? 'Lendo o arquivo…' : 'Ler o arquivo'}
          </button>
        </div>
      </form>
    </Modal>
  )
}
