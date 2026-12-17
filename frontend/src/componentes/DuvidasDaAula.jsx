// ============================================================
// DuvidasDaAula.jsx — 💬 AS DÚVIDAS, O LADO DO ALUNO.
//
// 📌 Nasceu em 09/09/2026 com a 26ª entrega, pedida pela direção:
// o aluno tira dúvida da aula com o professor sem sair da
// plataforma.
//
// Fica em arquivo próprio, e não dentro da Aula.jsx, porque são
// três telas (o bloco, a janela de perguntar e a conversa) e a
// tela de assistir já é o arquivo mais longo do projeto.
//
// 🔒 SÓ AS DÚVIDAS DELE aparecem aqui. É conversa dele com a
// escola, não um fórum: colega nenhum lê a pergunta de ninguém.
// Quem garante isso é o SERVIDOR — a matrícula sai do crachá, não
// do endereço.
//
// 🔑 O BLOCO NÃO SOME QUANDO NÃO HÁ DÚVIDA NENHUMA, ao contrário
// do material de apoio logo acima. O material vazio não tem o que
// oferecer; aqui o vazio É a oferta — se o bloco só aparecesse
// depois da primeira pergunta, o aluno nunca saberia que pode
// perguntar.
// ============================================================

import { useEffect, useState } from 'react'
import { api } from '../lib/api'
import { avisarQueAsDuvidasMudaram } from '../lib/avisos'
import { Icone } from './Icone'
import { Modal, useConfirmacao } from './Modal'
import { AnexoNaMensagem, EscolherAnexo, corpoComAnexo } from './AnexoDaDuvida'
import '../estilos/duvidas-aluno.css'

export function DuvidasDaAula({ aulaId }) {
  const [duvidas, setDuvidas] = useState([])
  const [prazoDias, setPrazoDias] = useState(5)
  const [carregando, setCarregando] = useState(true)
  const [erro, setErro] = useState('')

  const [perguntando, setPerguntando] = useState(false)
  const [abrindo, setAbrindo] = useState(null)

  async function carregar() {
    try {
      const r = await api.get('/aluno/aulas/' + aulaId + '/duvidas')
      setDuvidas(r.duvidas ?? [])
      setPrazoDias(r.dias_para_responder ?? 5)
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
  }, [aulaId])

  // Enquanto busca, o bloco não aparece: piscar uma caixa vazia
  // embaixo do vídeo a cada aula aberta seria pior que esperar.
  if (carregando) return null

  return (
    <section className="card">
      <div className="card__head">
        <span className="card__title" style={{ fontSize: 14 }}>
          Dúvidas desta aula
        </span>
        <button className="btn btn--sm" onClick={() => setPerguntando(true)}>
          <Icone nome="mais" tamanho={16} />
          Perguntar
        </button>
      </div>

      <div className="card__body" style={{ padding: '14px 16px' }}>
        {/* Se as dúvidas falharem, a tela de assistir NÃO pode
            quebrar: o vídeo é o que o aluno veio fazer. O erro
            aparece aqui dentro e o resto da aula segue. */}
        {erro && (
          <div className="recado-erro" role="alert">
            <Icone nome="atencao" tamanho={18} />
            <span>{erro}</span>
          </div>
        )}

        {duvidas.length === 0 ? (
          <p className="duv-vazio">
            Ficou com alguma dúvida? Pergunte aqui — quem responde é o professor da disciplina,
            em até <strong>{prazoDias} dias úteis</strong>.
          </p>
        ) : (
          duvidas.map((d) => (
            <button className="duv-item" key={d.id} onClick={() => setAbrindo(d.id)}>
              <div className="duv-item__txt">
                <div className="duv-item__t">{d.assunto}</div>
                <LinhaDeSituacao duvida={d} prazoDias={prazoDias} />
              </div>
              {d.nova_resposta && <span className="duv-nova">nova</span>}
              <Icone nome="seta-baixo" tamanho={18} className="duv-item__seta" />
            </button>
          ))
        )}
      </div>

      {perguntando && (
        <JanelaDePergunta
          aulaId={aulaId}
          prazoDias={prazoDias}
          aoFechar={() => setPerguntando(false)}
          aoEnviar={async () => {
            setPerguntando(false)
            await carregar()
          }}
        />
      )}

      {abrindo && (
        <JanelaDaConversa
          id={abrindo}
          // Recarrega ao fechar: abrir a conversa marcou a resposta
          // como lida, e a lista tem que parar de dizer "nova".
          aoFechar={() => {
            setAbrindo(null)
            carregar()
          }}
          aoEnviar={carregar}
        />
      )}
    </section>
  )
}

// ============================================================
// A LINHA DE ESTADO que o aluno lê embaixo do assunto.
//
// 📌 10/09/2026 — saiu de dentro da lista acima porque agora são
// DUAS listas do aluno usando: a da aula e a aba "Dúvidas". Duas
// cópias dessa frase acabariam dizendo coisas diferentes pra mesma
// dúvida.
//
// A ordem é a da importância pra ele:
//   1. resposta que ele ainda não abriu → é o que ele veio ver;
//   2. encerrada                        → não espera mais nada;
//   3. respondida                       → já leu, está em dia;
//   4. atrasada                         → a escola está devendo;
//   5. esperando, dentro do prazo.
//
// 🔑 O ALUNO VÊ O PRAZO POR ESCRITO — foi a escolha dela. Enquanto
// ninguém respondeu, ele lê até quando esperar; passado o prazo,
// lê que a coordenação já está vendo. A segunda frase não é
// enfeite: sem ela o prazo escrito viraria uma promessa quebrada
// sem explicação nenhuma, e o aluno vai cobrar.
// ============================================================
export function LinhaDeSituacao({ duvida: d, prazoDias }) {
  let texto = `Resposta em até ${prazoDias} dias úteis`
  let tom = ''

  if (d.nova_resposta) {
    texto = 'Chegou resposta — abra para ler'
    tom = 'nova'
  } else if (d.fechada_em) {
    texto = d.fechada_por === 'aluno' ? 'Você encerrou esta dúvida' : 'Encerrada'
  } else if (d.respondida) {
    texto = 'Respondida'
  } else if (d.atrasada) {
    texto = 'Passou do prazo — a coordenação já está vendo'
    tom = 'tarde'
  }

  return <div className={'duv-item__s' + (tom ? ' duv-item__s--' + tom : '')}>{texto}</div>
}

// ============================================================
// A janela de abrir uma dúvida nova.
// ============================================================
function JanelaDePergunta({ aulaId, prazoDias, aoFechar, aoEnviar }) {
  const [assunto, setAssunto] = useState('')
  const [texto, setTexto] = useState('')
  const [arquivo, setArquivo] = useState(null)
  const [enviando, setEnviando] = useState(false)
  const [erro, setErro] = useState('')

  async function enviar(e) {
    e.preventDefault()
    setEnviando(true)
    setErro('')
    try {
      await api.post(
        '/aluno/aulas/' + aulaId + '/duvidas',
        corpoComAnexo({ assunto: assunto.trim(), texto: texto.trim() }, arquivo),
      )
      await aoEnviar()
    } catch (e2) {
      setErro(e2.message)
      setEnviando(false)
    }
  }

  return (
    <Modal
      titulo="Perguntar ao professor"
      sub={'A resposta chega aqui mesmo, em até ' + prazoDias + ' dias úteis.'}
      aoFechar={aoFechar}
    >
      <form className="form" onSubmit={enviar}>
        {erro && (
          <div className="recado-erro" role="alert">
            <Icone nome="atencao" tamanho={18} />
            <span>{erro}</span>
          </div>
        )}

        {/* O assunto é separado do texto de propósito: é ele que
            aparece na fila de quem responde. Sem um título curto,
            a fila viraria uma pilha de parágrafos e o professor
            teria que abrir um por um pra saber do que se trata. */}
        <div className="campo">
          <label className="campo__label" htmlFor="duv-assunto">
            Sobre o que é a sua dúvida
          </label>
          <input
            id="duv-assunto"
            className="input"
            value={assunto}
            onChange={(e) => setAssunto(e.target.value)}
            placeholder="Ex.: a parte sobre o sistema circulatório"
            maxLength={200}
            required
            autoFocus
          />
        </div>

        <div className="campo">
          <label className="campo__label" htmlFor="duv-texto">
            Escreva a sua dúvida
          </label>
          <textarea
            id="duv-texto"
            className="input"
            rows={5}
            value={texto}
            onChange={(e) => setTexto(e.target.value)}
            placeholder="Conte com detalhe onde você travou. Quanto mais claro, melhor a resposta."
            // 📎 Com arquivo, o texto pode ficar vazio (02/10/2026).
            required={!arquivo}
          />
        </div>

        <EscolherAnexo
          arquivo={arquivo}
          aoEscolher={setArquivo}
          aoErro={setErro}
          desligado={enviando}
        />

        <div className="modal__botoes">
          <button type="button" className="btn btn--outline" onClick={aoFechar}>
            Cancelar
          </button>
          <button type="submit" className="btn btn--accent" disabled={enviando}>
            {enviando ? <span className="girando" /> : null}
            {enviando ? 'Enviando…' : 'Enviar dúvida'}
          </button>
        </div>
      </form>
    </Modal>
  )
}

// ============================================================
// A conversa, do lado do aluno.
// ============================================================
// (Exportada desde 10/09/2026: a aba "Dúvidas" abre a MESMA
// janela — a conversa tem que ser igual venha de onde vier.)
export function JanelaDaConversa({ id, aoFechar, aoEnviar }) {
  const [dados, setDados] = useState(null)
  const [texto, setTexto] = useState('')
  const [arquivo, setArquivo] = useState(null)
  const [enviando, setEnviando] = useState(false)
  const [erro, setErro] = useState('')

  const confirmar = useConfirmacao()

  async function carregar() {
    try {
      setDados(await api.get('/aluno/duvidas/' + id))
      setErro('')
      // 🔔 Abrir é LER: o servidor já apagou o "resposta nova".
      // Avisa a moldura, senão a bolinha do menu ficaria acesa
      // até o próximo minuto.
      avisarQueAsDuvidasMudaram()
    } catch (e) {
      setErro(e.message)
    }
  }

  // 📌 10/09/2026 — O ALUNO TAMBÉM ENCERRA, a qualquer hora, mesmo
  // sem resposta (a escolha dela: a pergunta é dele). Nada é
  // apagado, e escrever de novo reabre.
  async function encerrar() {
    const ok = await confirmar.perguntar({
      titulo: 'Encerrar esta dúvida?',
      texto:
        'Ela sai da lista do professor. Nada é apagado — se precisar, é só escrever de ' +
        'novo aqui que ela volta a ficar aberta.',
      botao: 'Encerrar',
    })
    if (!ok) return

    try {
      await api.post('/aluno/duvidas/' + id + '/encerrar', {})
      await carregar()
      await aoEnviar()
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
        '/aluno/duvidas/' + id + '/mensagens',
        corpoComAnexo({ texto: texto.trim() }, arquivo),
      )
      setTexto('')
      setArquivo(null)
      await carregar()
      await aoEnviar()
    } catch (e2) {
      setErro(e2.message)
    } finally {
      setEnviando(false)
    }
  }

  return (
    <Modal titulo={dados?.duvida?.assunto ?? 'Sua dúvida'} aoFechar={aoFechar}>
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
          <div className="duv-conversa">
            {dados.mensagens.map((m) => (
              <div
                key={m.id}
                className={'duv-msg' + (m.de === 'escola' ? ' duv-msg--escola' : '')}
              >
                <div className="duv-msg__quem">
                  {m.de === 'escola' ? (m.autor ?? 'Professor') : 'Você'}
                </div>
                {/* `pre-wrap` no CSS: a dúvida vem em parágrafos, e
                    sem isso o texto chegaria todo grudado.
                    📎 Mensagem só com arquivo vem com texto vazio. */}
                {m.texto && <div className="duv-msg__txt">{m.texto}</div>}
                <AnexoNaMensagem anexo={m.anexo} />
              </div>
            ))}
          </div>

          {/* Escrever de novo REABRE uma dúvida encerrada, e é o
              servidor que faz isso. Se a resposta não resolveu,
              obrigar o aluno a abrir outra pergunta jogaria fora a
              conversa toda que veio antes. */}
          <form className="form" onSubmit={responder}>
            <div className="campo">
              <label className="campo__label" htmlFor="duv-msg">
                Escrever de novo
              </label>
              <textarea
                id="duv-msg"
                className="input"
                rows={3}
                value={texto}
                onChange={(e) => setTexto(e.target.value)}
                placeholder="Se a resposta não resolveu, escreva aqui."
              />
            </div>

            <EscolherAnexo
              arquivo={arquivo}
              aoEscolher={setArquivo}
              aoErro={setErro}
              desligado={enviando}
            />

            <div className="modal__botoes">
              {/* "Encerrar dúvida" entrou no lugar do antigo "Fechar"
                  (10/09/2026): a janela já tem o X no canto, e este
                  é o mesmo lugar em que o painel põe o "Encerrar
                  assunto" — as duas pontas da conversa com o mesmo
                  desenho. */}
              {dados.duvida.fechada_em ? (
                <span className="duv-encerrada">Encerrada — escrever de novo reabre.</span>
              ) : (
                <button type="button" className="btn btn--outline" onClick={encerrar}>
                  Encerrar dúvida
                </button>
              )}
              <button
                type="submit"
                className="btn btn--accent"
                disabled={enviando || (texto.trim() === '' && !arquivo)}
              >
                {enviando ? <span className="girando" /> : null}
                {enviando ? 'Enviando…' : 'Enviar'}
              </button>
            </div>
          </form>
        </>
      )}

      {confirmar.janela}
    </Modal>
  )
}
