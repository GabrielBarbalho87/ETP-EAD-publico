// ============================================================
// Duvidas.jsx — A FILA DE DÚVIDAS, PARA QUEM RESPONDE.
//
// 📌 Nasceu em 09/09/2026 com a 26ª entrega: o aluno tira dúvida
// da aula sem sair da plataforma.
//
// QUEM VÊ O QUÊ (a regra mora no servidor, aqui é só a tela):
//   • PROFESSOR   → as dúvidas das disciplinas dele;
//   • COORDENAÇÃO → todas as da unidade, porque é ela que cobra o
//     que está atrasado — e não dá pra cobrar o que não se vê.
//
// 🔑 A ORDEM DA LISTA É A DA COBRANÇA, não a da chegada: primeiro
// o que ainda não foi respondido, e dentro disso o mais perto de
// vencer em cima. Uma lista ordenada pela chegada esconderia
// justamente a dúvida esquecida — que é a que precisa aparecer.
// ============================================================

import { useEffect, useState } from 'react'
import { api } from '../../lib/api'
import { avisarQueAsDuvidasMudaram } from '../../lib/avisos'
import { LayoutAdmin } from '../../componentes/LayoutAdmin'
import { Icone } from '../../componentes/Icone'
import { Modal, useConfirmacao } from '../../componentes/Modal'
import { AnexoNaMensagem, EscolherAnexo, corpoComAnexo } from '../../componentes/AnexoDaDuvida'
// ⚠️ Os DOIS: as classes das mensagens moram no arquivo do
// aluno, e as duas telas desenham a mesma conversa de propósito.
// O import explícito é o que impede alguém de apagar aquele
// arquivo achando que só o aluno usava.
import '../../estilos/duvidas-aluno.css'
import '../../estilos/admin-duvidas.css'

export function Duvidas() {
  const [duvidas, setDuvidas] = useState([])
  const [resumo, setResumo] = useState(null)
  const [soMinhas, setSoMinhas] = useState(false)
  const [prazoDias, setPrazoDias] = useState(5)

  // 'abertas' = o que ainda está na mesa. 'todas' inclui o que já
  // foi encerrado — serve pra procurar uma conversa antiga.
  const [situacao, setSituacao] = useState('abertas')

  const [carregando, setCarregando] = useState(true)
  const [erro, setErro] = useState('')
  const [recado, setRecado] = useState('')

  // Qual conversa está aberta.
  const [abrindo, setAbrindo] = useState(null)

  async function carregar(qual = situacao) {
    try {
      const r = await api.get('/duvidas?situacao=' + qual)
      setDuvidas(r.duvidas ?? [])
      setResumo(r.resumo ?? null)
      setSoMinhas(Boolean(r.so_minhas))
      setPrazoDias(r.dias_para_responder ?? 5)
      setErro('')
    } catch (e) {
      setErro(e.message)
    } finally {
      setCarregando(false)
    }
  }

  useEffect(() => {
    carregar(situacao)
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, [situacao])

  if (carregando) {
    return (
      <LayoutAdmin titulo="Dúvidas">
        <div className="carregando-centro">
          <span className="girando" />
        </div>
      </LayoutAdmin>
    )
  }

  return (
    <LayoutAdmin titulo="Dúvidas" caminho="As perguntas dos alunos sobre as aulas">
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

      <section className="card">
        <div className="card__head">
          <span className="card__title">
            {soMinhas ? 'Dúvidas das suas disciplinas' : 'Dúvidas da unidade'}
          </span>

          <div className="duv-filtro">
            <button
              className={'btn btn--sm' + (situacao === 'abertas' ? '' : ' btn--outline')}
              onClick={() => setSituacao('abertas')}
            >
              Em aberto
            </button>
            <button
              className={'btn btn--sm' + (situacao === 'todas' ? '' : ' btn--outline')}
              onClick={() => setSituacao('todas')}
            >
              Todas
            </button>
          </div>
        </div>

        <div className="card__body">
          <p className="duv-explica">
            A dúvida vai para quem responde pela disciplina da aula. O prazo de resposta é de{' '}
            <strong>{prazoDias} dias úteis</strong> — passou disso, ela aparece marcada aqui em
            cima.
          </p>

          {/* Os dois números que servem pra cobrar. Ficam juntos e
              grandes: é o que a coordenação abre a tela pra ver. */}
          {resumo && (
            <div className="duv-resumo">
              <div className="duv-resumo__cx">
                <div className="duv-resumo__n">{resumo.abertas}</div>
                <div className="duv-resumo__t">em aberto</div>
              </div>
              <div className={'duv-resumo__cx' + (resumo.vencidas > 0 ? ' duv-resumo__cx--mal' : '')}>
                <div className="duv-resumo__n">{resumo.vencidas}</div>
                <div className="duv-resumo__t">
                  passaram dos {prazoDias} dias
                </div>
              </div>
            </div>
          )}
        </div>

        {duvidas.length === 0 ? (
          <p className="admin-vazio" style={{ padding: '30px 10px' }}>
            {situacao === 'abertas'
              ? 'Nenhuma dúvida em aberto. Quando um aluno perguntar, ela aparece aqui.'
              : 'Nenhuma dúvida ainda.'}
          </p>
        ) : (
          <div>
            {duvidas.map((d) => (
              <button className="linha duv-linha" key={d.id} onClick={() => setAbrindo(d.id)}>
                <div style={{ minWidth: 0 }}>
                  <div className="duv-linha__topo">
                    {/* 🔑 O estado vem ANTES do assunto. Quem abre
                        esta tela está procurando o que está
                        atrasado, não lendo a lista inteira. */}
                    <Selo duvida={d} />
                    <span className="linha__t">{d.assunto}</span>
                  </div>

                  <div className="linha__s">
                    {d.aluno ?? 'Matrícula ' + d.matricula}
                    {' · '}
                    {caminho(d)}
                  </div>

                  <div className="duv-linha__pe">
                    <span>
                      <Icone nome="relogio" tamanho={13} />
                      {quando(d.criada_em)}
                    </span>
                    {/* Só quem vê a unidade inteira precisa saber de
                        quem é a dúvida — o professor já sabe que
                        toda a lista dele é dele. */}
                    {!soMinhas && (
                      <span className={d.sem_dono ? 'duv-sem-dono' : ''}>
                        <Icone nome="perfil" tamanho={13} />
                        {d.sem_dono ? 'sem professor definido' : d.professor}
                      </span>
                    )}
                    {d.mensagens > 1 && (
                      <span>
                        <Icone nome="balao" tamanho={13} />
                        {d.mensagens} mensagens
                      </span>
                    )}
                  </div>
                </div>

                <div className="apoio__seta">
                  <Icone nome="seta-baixo" tamanho={18} className="duv-seta" />
                </div>
              </button>
            ))}
          </div>
        )}
      </section>

      {abrindo && (
        <Conversa
          id={abrindo}
          aoFechar={() => setAbrindo(null)}
          aoMudar={async (texto) => {
            setRecado(texto)
            await carregar(situacao)
            // 🔔 Respondeu ou encerrou: a bolinha do menu tem que
            // baixar agora, não daqui a um minuto.
            avisarQueAsDuvidasMudaram()
          }}
        />
      )}
    </LayoutAdmin>
  )
}

// ------------------------------------------------------------
// O selo de estado. Três, e só três:
//   ATRASADA  → passou do prazo e ninguém respondeu
//   AGUARDA   → dentro do prazo, esperando resposta
//   (nada)    → já respondida ou encerrada
// ------------------------------------------------------------
function Selo({ duvida }) {
  if (duvida.atrasada) {
    return (
      <span className="duv-selo duv-selo--mal">
        <Icone nome="atencao" tamanho={12} />
        Atrasada
      </span>
    )
  }
  if (duvida.fechada_em) {
    // 📌 10/09/2026 — o aluno também encerra. Dizer QUEM encerrou
    // evita a coordenação achar que alguém da equipe varreu uma
    // pergunta sem responder.
    return (
      <span className="duv-selo duv-selo--fim">
        {duvida.fechada_por === 'aluno' ? 'Encerrada pelo aluno' : 'Encerrada'}
      </span>
    )
  }
  if (!duvida.respondida_em) {
    return <span className="duv-selo duv-selo--espera">Aguardando resposta</span>
  }
  return (
    <span className="duv-selo duv-selo--ok">
      <Icone nome="check" tamanho={12} />
      Respondida
    </span>
  )
}

// ============================================================
// A CONVERSA — a janela onde se lê e se responde.
// ============================================================
function Conversa({ id, aoFechar, aoMudar }) {
  const [dados, setDados] = useState(null)
  const [texto, setTexto] = useState('')
  const [arquivo, setArquivo] = useState(null)
  const [enviando, setEnviando] = useState(false)
  const [erro, setErro] = useState('')

  const confirmar = useConfirmacao()

  async function carregar() {
    try {
      setDados(await api.get('/duvidas/' + id))
      setErro('')
    } catch (e) {
      setErro(e.message)
    }
  }

  useEffect(() => {
    carregar()
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, [id])

  async function responder(e) {
    e.preventDefault()
    if (texto.trim() === '' && !arquivo) return

    setEnviando(true)
    setErro('')
    try {
      await api.post(
        '/duvidas/' + id + '/mensagens',
        corpoComAnexo({ texto: texto.trim() }, arquivo),
      )
      setTexto('')
      setArquivo(null)
      await carregar()
      await aoMudar('Resposta enviada ao aluno.')
    } catch (e2) {
      setErro(e2.message)
    } finally {
      setEnviando(false)
    }
  }

  async function encerrar() {
    const ok = await confirmar.perguntar({
      titulo: 'Encerrar o assunto?',
      texto:
        'A dúvida sai da lista de abertas. Nada é apagado, e se o aluno escrever de novo ' +
        'ela volta sozinha para a fila.',
      botao: 'Encerrar',
    })
    if (!ok) return

    try {
      await api.post('/duvidas/' + id + '/fechar', {})
      await carregar()
      await aoMudar('Assunto encerrado.')
    } catch (e) {
      setErro(e.message)
    }
  }

  async function reabrir() {
    try {
      await api.post('/duvidas/' + id + '/reabrir', {})
      await carregar()
      await aoMudar('Assunto reaberto.')
    } catch (e) {
      setErro(e.message)
    }
  }

  const d = dados?.duvida

  return (
    <Modal titulo={d?.assunto ?? 'Dúvida'} sub={d ? caminho(d) : ''} aoFechar={aoFechar}>
      {erro && (
        <div className="recado-erro" role="alert">
          <Icone nome="atencao" tamanho={18} />
          <span>{erro}</span>
        </div>
      )}

      {!dados ? (
        <div className="carregando-centro">
          <span className="girando" />
        </div>
      ) : (
        <>
          <div className="duv-cab">
            <Selo duvida={d} />
            <span>
              {d.aluno ?? 'Matrícula ' + d.matricula} · mat. {d.matricula}
            </span>
            {!d.respondida_em && !d.fechada_em && (
              <span className={d.atrasada ? 'duv-sem-dono' : ''}>
                responder até {porExtenso(d.prazo_em)}
              </span>
            )}
          </div>

          <div className="duv-conversa">
            {dados.mensagens.map((m) => (
              <div
                key={m.id}
                className={'duv-msg' + (m.de === 'escola' ? ' duv-msg--escola' : '')}
              >
                <div className="duv-msg__quem">
                  {m.de === 'escola' ? (m.autor ?? 'Equipe') : (m.autor ?? 'Aluno')}
                  <span className="duv-msg__hora">{quando(m.criada_em)}</span>
                </div>
                {/* `pre-wrap` no CSS: o aluno escreve em parágrafos
                    e quebras de linha, e mostrar tudo grudado
                    tornaria a pergunta difícil de ler.
                    📎 Mensagem só com arquivo vem com texto vazio. */}
                {m.texto && <div className="duv-msg__txt">{m.texto}</div>}
                <AnexoNaMensagem anexo={m.anexo} />
              </div>
            ))}
          </div>

          <form className="form" onSubmit={responder}>
            <div className="campo">
              <label className="campo__label" htmlFor="duv-resp">
                Sua resposta
              </label>
              <textarea
                id="duv-resp"
                className="input"
                rows={4}
                value={texto}
                onChange={(e) => setTexto(e.target.value)}
                placeholder="Escreva para o aluno…"
              />
            </div>

            <EscolherAnexo
              arquivo={arquivo}
              aoEscolher={setArquivo}
              aoErro={setErro}
              desligado={enviando}
            />

            <div className="modal__botoes">
              {/* Encerrar só aparece depois de alguém ter
                  respondido — o servidor recusa antes disso, e
                  oferecer um botão que vai dar erro é pior que não
                  ter botão. */}
              {d.fechada_em ? (
                <button type="button" className="btn btn--outline" onClick={reabrir}>
                  Reabrir
                </button>
              ) : d.respondida_em ? (
                <button type="button" className="btn btn--outline" onClick={encerrar}>
                  Encerrar assunto
                </button>
              ) : (
                <span />
              )}

              <button
                type="submit"
                className="btn btn--accent"
                disabled={enviando || (texto.trim() === '' && !arquivo)}
              >
                {enviando ? <span className="girando" /> : null}
                {enviando ? 'Enviando…' : 'Responder'}
              </button>
            </div>
          </form>
        </>
      )}

      {confirmar.janela}
    </Modal>
  )
}

// ------------------------------------------------------------
// Ajudantes
// ------------------------------------------------------------

// De onde a dúvida veio, numa linha só.
// ⚠️ Cada pedaço pode ter sumido (o professor apagou a aula depois
// da pergunta): a dúvida NÃO some por isso, e a tela diz o que
// falta em vez de mostrar uma linha vazia.
function caminho(d) {
  const partes = [d.curso, d.modulo, d.disciplina, d.aula ?? 'aula removida']
  return partes.filter(Boolean).join(' › ')
}

// "há 2 dias", "hoje", "ontem" — o que interessa em fila é o
// TEMPO ESPERADO, não a data exata.
function quando(quandoIso) {
  if (!quandoIso) return ''
  const d = new Date(String(quandoIso).replace(' ', 'T'))
  if (Number.isNaN(d.getTime())) return ''

  const dias = Math.floor((Date.now() - d.getTime()) / 86400000)
  if (dias <= 0) return 'hoje'
  if (dias === 1) return 'ontem'
  return `há ${dias} dias`
}

function porExtenso(data) {
  if (!data) return '—'
  const [a, m, d] = String(data).slice(0, 10).split('-')
  return `${d}/${m}/${a}`
}
