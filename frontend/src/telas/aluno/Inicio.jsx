// ============================================================
// Inicio.jsx — A PRIMEIRA TELA DO ALUNO.
//
// É onde ele cai ao entrar. A pergunta que esta tela responde,
// em três segundos, é: "e aí, o que eu faço agora?".
//
// A ordem das coisas na tela é a ordem da resposta:
//   1. o botão de CONTINUAR de onde parou (é o que ele quer em
//      9 de 10 visitas);
//   2. como ele está indo (progresso do curso, nota média);
//   3. os atalhos pras outras partes.
//
// O curso inteiro NÃO fica aqui: ele tem tela própria (Aulas).
// Página inicial que despeja tudo obriga a pessoa a procurar.
// ============================================================

import { useEffect, useState } from 'react'
import { useNavigate } from 'react-router-dom'
import { api } from '../../lib/api'
import { useSessao } from '../../lib/sessao'
import { usarAvisoDeDuvidas } from '../../lib/avisos'
import { LayoutAluno } from '../../componentes/LayoutAluno'
import { Icone } from '../../componentes/Icone'
import '../../estilos/aluno-inicio.css'
import '../../estilos/duvidas-aluno.css'

export function Inicio() {
  const { usuario } = useSessao()
  const navegar = useNavigate()

  // 🔔 (10/09/2026) Resposta de professor que ele ainda não abriu.
  const respostasNovas = usarAvisoDeDuvidas('/aluno/duvidas/avisos', 'novas')

  const [curso, setCurso] = useState(null)
  const [resumo, setResumo] = useState(null)
  const [carregando, setCarregando] = useState(true)
  const [erro, setErro] = useState('')

  useEffect(() => {
    let cancelado = false

    // As duas de uma vez: a trilha (pro progresso e o "continuar")
    // e o índice de exercícios (pro que falta e a média).
    Promise.all([
      api.get('/aluno/curso'),
      api.get('/aluno/exercicios').catch(() => null),
    ])
      .then(([c, e]) => {
        if (cancelado) return
        setCurso(c)
        setResumo(e?.resumo ?? null)
        setErro('')
      })
      .catch((e) => {
        if (!cancelado) setErro(e.message)
      })
      .finally(() => {
        if (!cancelado) setCarregando(false)
      })

    return () => {
      cancelado = true
    }
  }, [])

  const primeiroNome = (usuario?.nome || 'Aluno').split(' ')[0]

  if (carregando) {
    return (
      <LayoutAluno titulo="Minhas aulas">
        <div className="carregando-centro">
          <span className="girando" />
        </div>
      </LayoutAluno>
    )
  }

  const temCurso = Boolean(curso?.curso)
  const progresso = curso?.progresso
  const ondeParei = curso?.onde_parei

  // ---- O que vai escrito no cartão de destaque ----
  // O MÓDULO vem em cima e a AULA embaixo: o aluno se localiza no
  // curso ("estou no módulo 2") antes de ler o nome da aula.
  //
  // O número do módulo não vem dentro do "onde_parei", mas a trilha
  // inteira vem na MESMA resposta — então ele sai de lá, sem pedir
  // nada novo ao servidor.
  const numeroDoModulo = ondeParei
    ? curso?.modulos?.find((m) => m.id === ondeParei.modulo_id)?.numero
    : null

  // Sem "onde parei" o aluno já viu tudo que está aberto: aí o
  // cartão mostra o nome do curso, como sempre mostrou. E se o
  // módulo não tiver nome, a aula sobe pro lugar dele — melhor do
  // que um cartão com a linha de cima vazia.
  const destaqueTitulo = !ondeParei
    ? curso.curso.nome
    : ondeParei.modulo_titulo
      ? (numeroDoModulo ? 'Módulo ' + numeroDoModulo + ' — ' : '') + ondeParei.modulo_titulo
      : ondeParei.aula_titulo

  const destaqueSub = ondeParei?.modulo_titulo ? ondeParei.aula_titulo : null

  // 🔒 01/09/2026 — o "onde parei" passou a apontar também para a
  // aula JÁ ASSISTIDA cujo exercício ficou em branco: é ela que
  // está segurando o resto do curso.
  const exercicioSegurando = Boolean(
    ondeParei?.exercicio_pendente && ondeParei?.ja_assistida,
  )

  return (
    <LayoutAluno titulo={'Olá, ' + primeiroNome} sub={usuario?.curso || usuario?.unidade}>
      {erro && (
        <div className="recado-erro" role="alert">
          <Icone nome="atencao" tamanho={18} />
          <span>{erro}</span>
        </div>
      )}

      {/* ---------- 🔔 CHEGOU RESPOSTA (10/09/2026) ----------
          Pedido dela: o aluno tem que ficar sabendo que a escola
          respondeu. Fica no TOPO do Início, acima até do
          "continuar", porque é a única coisa da tela que alguém
          fez especialmente pra ele e está esperando ser lida. Some
          sozinho quando ele abre a conversa. */}
      {respostasNovas > 0 && (
        <button className="inicio-aviso" onClick={() => navegar('/duvidas')}>
          <span className="inicio-aviso__icone">
            <Icone nome="balao" tamanho={20} />
          </span>
          <span className="inicio-aviso__txt">
            <strong>
              {respostasNovas === 1
                ? 'Chegou resposta para a sua dúvida'
                : `Chegaram ${respostasNovas} respostas para as suas dúvidas`}
            </strong>
            <span>Ver agora</span>
          </span>
          <Icone nome="seta-baixo" tamanho={18} className="inicio-aviso__seta" />
        </button>
      )}

      {/* ---------- CURSO AINDA SEM AULAS ---------- */}
      {!temCurso && (
        <section className="card">
          <div className="card__body">
            <p className="admin-vazio" style={{ padding: '26px 10px' }}>
              {curso?.aviso ?? 'Seu curso ainda não tem aulas disponíveis.'}
              <br />
              <br />
              Assim que a escola publicar as aulas do seu curso, elas aparecem aqui.
            </p>
          </div>
        </section>
      )}

      {/* ---------- CONTINUAR DE ONDE PAROU ---------- */}
      {temCurso && (
        <section className="inicio-destaque">
          <div className="inicio-destaque__etiqueta">
            {!ondeParei
              ? 'Você está em dia'
              : /* Aula já assistida com exercício em branco: o que
                   falta não é assistir, é responder — e o cartão
                   precisa dizer isso, senão o aluno clica esperando
                   um vídeo e não entende por que voltou pra mesma
                   aula. */
                exercicioSegurando
                ? 'Falta responder o exercício'
                : progresso?.aulas_feitas > 0
                  ? 'Continue de onde parou'
                  : 'Comece por aqui'}
          </div>

          <div className="inicio-destaque__t">{destaqueTitulo}</div>

          {destaqueSub && <div className="inicio-destaque__s">{destaqueSub}</div>}

          {/* Sem "onde parei" quer dizer que ele assistiu tudo que
              está aberto. Aí o botão leva pra trilha, não pra uma
              aula que não existe. */}
          <button
            className="btn btn--accent btn--bloco"
            style={{ marginTop: 14 }}
            onClick={() => navegar(ondeParei?.aula_id ? '/aula/' + ondeParei.aula_id : '/curso')}
          >
            <Icone nome={exercicioSegurando ? 'exercicio' : 'play'} tamanho={18} />
            {!ondeParei
              ? 'Ver minhas aulas'
              : exercicioSegurando
                ? 'Responder o exercício'
                : progresso?.aulas_feitas > 0
                  ? 'Continuar assistindo'
                  : 'Assistir a aula'}
          </button>
        </section>
      )}

      {/* ---------- COMO ESTOU INDO ---------- */}
      {temCurso && (
        <section className="card">
          <div className="card__head">
            <span className="card__title">Como estou indo</span>
          </div>

          <div className="card__body">
            <div className="inicio-progresso">
              <span>
                {progresso.aulas_feitas} de {progresso.aulas_total} aulas assistidas
              </span>
              <strong>{progresso.porcentagem}%</strong>
            </div>

            {/* 🐛 02/09/2026 — AQUI A BARRA APARECIA VAZIA.
                O verde, a altura e o risquinho da ponta moram na
                classe `barra__fill`, e este pedaço era um `<i>` PELADO,
                só com a largura. Largura sem cor e sem altura não
                desenha nada: o texto dizia 67% e a barra ficava em
                branco.
                🔑 As outras três barras do sistema (Curso, Aula e o
                resultado do Exercício) sempre estiveram certas — era
                só esta. Mesma marcação delas, agora. */}
            <div
              className="barra"
              // A barra é um desenho: sozinha ela não diz nada para
              // quem usa leitor de tela. Isto faz anunciar "67%".
              role="progressbar"
              aria-valuenow={progresso.porcentagem}
              aria-valuemin={0}
              aria-valuemax={100}
              aria-label="Aulas assistidas no curso"
            >
              <div
                className={
                  'barra__fill' + (progresso.porcentagem >= 100 ? ' barra__fill--full' : '')
                }
                style={{ width: progresso.porcentagem + '%' }}
              />
            </div>

            <div className="inicio-numeros">
              <div className="inicio-numero">
                <span className="inicio-numero__n">{resumo?.pendentes ?? 0}</span>
                <span className="inicio-numero__r">
                  {resumo?.pendentes === 1 ? 'exercício pra fazer' : 'exercícios pra fazer'}
                </span>
              </div>

              <div className="inicio-numero">
                <span className="inicio-numero__n">
                  {resumo?.media !== null && resumo?.media !== undefined
                    ? String(resumo.media).replace('.', ',')
                    : '—'}
                </span>
                <span className="inicio-numero__r">
                  {resumo?.respondidos > 0 ? 'sua nota média' : 'nenhuma nota ainda'}
                </span>
              </div>
            </div>
          </div>
        </section>
      )}

      {/* ---------- ATALHOS ---------- */}
      <div className="atalhos">
        <Atalho
          icone="modulos"
          titulo="Minhas aulas"
          sub="a trilha do curso, módulo por módulo"
          aoClicar={() => navegar('/curso')}
        />
        <Atalho
          icone="exercicio"
          titulo="Exercícios"
          sub={
            resumo?.pendentes > 0
              ? `${resumo.pendentes} esperando por você`
              : 'os exercícios do curso'
          }
          aoClicar={() => navegar('/exercicios')}
        />
        <Atalho
          icone="notas"
          titulo="Minhas notas"
          sub="quanto você tirou em cada exercício"
          aoClicar={() => navegar('/notas')}
        />
        <Atalho
          icone="perfil"
          titulo="Meu perfil"
          sub="seus dados e sua senha"
          aoClicar={() => navegar('/perfil')}
        />
      </div>
    </LayoutAluno>
  )
}

function Atalho({ icone, titulo, sub, aoClicar }) {
  return (
    <button className="atalho" onClick={aoClicar}>
      <span className="atalho__icone">
        <Icone nome={icone} tamanho={20} />
      </span>
      <span className="atalho__texto">
        <span className="atalho__t">{titulo}</span>
        <span className="atalho__s">{sub}</span>
      </span>
      <Icone nome="abrir" tamanho={16} />
    </button>
  )
}
