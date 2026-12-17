// ============================================================
// Duvidas.jsx (aluno) — 💬 A ABA "DÚVIDAS".
//
// 📌 10/09/2026, pedido dela: "um espaço para que toda dúvida que
// o aluno pergunte vá para esse lugar". O nome também foi escolha
// dela: "Dúvidas", o mesmo do bloco da aula e do painel da escola.
//
// 🔑 A PERGUNTA CONTINUA NASCENDO NA AULA, e esta tela não tem
// botão de perguntar. É a decisão de 09/09: a dúvida vem presa à
// aula, e quem responde já sabe de qual aula ela é sem o aluno
// explicar. Esta aba é o lugar de ACHAR as conversas — as de todas
// as aulas juntas —, sem ele ter que lembrar em qual aula
// perguntou. A tela vazia diz onde se pergunta.
//
// A conversa é a MESMA janela da aula (JanelaDaConversa), e a
// frase de estado é a mesma (LinhaDeSituacao): venha de onde vier,
// o aluno vê a dúvida do mesmo jeito.
//
// A ordem vem pronta do servidor: as abertas primeiro, as mais
// novas em cima.
// ============================================================

import { useEffect, useState } from 'react'
import { api } from '../../lib/api'
import { LayoutAluno } from '../../componentes/LayoutAluno'
import { Icone } from '../../componentes/Icone'
import { JanelaDaConversa, LinhaDeSituacao } from '../../componentes/DuvidasDaAula'
import '../../estilos/aluno-listas.css'
import '../../estilos/duvidas-aluno.css'

export function DuvidasDoAluno() {
  const [dados, setDados] = useState(null)
  const [carregando, setCarregando] = useState(true)
  const [erro, setErro] = useState('')

  // Qual conversa está aberta.
  const [abrindo, setAbrindo] = useState(null)

  async function carregar() {
    try {
      setDados(await api.get('/aluno/duvidas'))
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

  if (carregando) {
    return (
      <LayoutAluno titulo="Dúvidas">
        <div className="carregando-centro">
          <span className="girando" />
        </div>
      </LayoutAluno>
    )
  }

  const lista = dados?.duvidas ?? []
  const prazoDias = dados?.dias_para_responder ?? 5
  const novas = dados?.novas ?? 0
  const esperando = dados?.sem_resposta ?? 0

  // O subtítulo diz a coisa mais importante primeiro: resposta pra
  // ler vale mais que pergunta esperando.
  const sub =
    novas > 0
      ? novas === 1
        ? '1 resposta nova'
        : `${novas} respostas novas`
      : esperando > 0
        ? esperando === 1
          ? '1 esperando resposta'
          : `${esperando} esperando resposta`
        : undefined

  return (
    <LayoutAluno titulo="Dúvidas" sub={sub}>
      {erro && (
        <div className="recado-erro" role="alert">
          <Icone nome="atencao" tamanho={18} />
          <span>{erro}</span>
        </div>
      )}

      {lista.length === 0 ? (
        <section className="card">
          <div className="card__body">
            <p className="admin-vazio" style={{ padding: '26px 10px' }}>
              Você ainda não fez nenhuma pergunta.
              <br />
              <br />
              Para perguntar, abra uma aula e use o botão <strong>Perguntar</strong>, embaixo do
              vídeo. A dúvida vai para o professor da disciplina, e a resposta aparece aqui.
            </p>
          </div>
        </section>
      ) : (
        <section className="card">
          <div className="card__head">
            <span className="card__title">Suas dúvidas</span>
          </div>

          <div>
            {lista.map((d) => (
              <button className="item item--clicavel" key={d.id} onClick={() => setAbrindo(d.id)}>
                <span className="item__icone">
                  <Icone nome="balao" tamanho={18} />
                </span>

                <div style={{ minWidth: 0 }}>
                  <div className="item__t">{d.assunto}</div>
                  <div className="item__s">{deOnde(d)}</div>
                  <LinhaDeSituacao duvida={d} prazoDias={prazoDias} />
                </div>

                {d.nova_resposta && <span className="duv-nova">nova</span>}
              </button>
            ))}
          </div>
        </section>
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
    </LayoutAluno>
  )
}

// De qual aula a dúvida veio. Aula apagada não some com a dúvida:
// o título vem vazio, e a linha diz isso em vez de ficar em branco.
function deOnde(d) {
  if (!d.aula) return 'A aula desta dúvida saiu do ar'
  return [d.disciplina, d.aula].filter(Boolean).join(' · ')
}
