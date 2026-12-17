// ============================================================
// Aula.jsx — A TELA DE ASSISTIR.
//
// Pedido dela: "no mobile na parte da aula eu não quero muitas
// informações". Então ficou ENXUTA, com três coisas nesta ordem:
//
//   1. o VÍDEO
//   2. o MATERIAL DE APOIO (o "espaço do professor")
//   3. o EXERCÍCIO
//
// A lista "próxima aula" foi REMOVIDA de propósito: ela já está
// na tela do curso, a um toque no voltar.
//
// 💻 26/08/2026 — NO COMPUTADOR ISSO GANHOU UMA EXCEÇÃO.
// Pedido dela: "quero que ao lado direito da tela apareça o
// acompanhamento dos módulos, as caixinhas de cada módulo e as
// aulas igual tem na aba aulas".
//
// A lateral só existe em tela LARGA, onde ela cabe ao lado do
// vídeo sem roubar espaço dele. No celular a tela continua
// exatamente como estava — lá o pedido antigo ("não quero muitas
// informações") continua valendo, e uma lista embaixo do vídeo
// empurraria o exercício pra fora da tela.
// ============================================================

import { useEffect, useState, useCallback, useRef } from 'react'
import { useParams, useNavigate } from 'react-router-dom'
import { api } from '../../lib/api'
import { LayoutAluno } from '../../componentes/LayoutAluno'
import { PlayerYouTube } from '../../componentes/PlayerYouTube'
import { TrilhaDoCurso } from '../../componentes/TrilhaDoCurso'
import { Icone } from '../../componentes/Icone'
import { DuvidasDaAula } from '../../componentes/DuvidasDaAula'
import '../../estilos/aula.css'

// A largura a partir da qual a lateral aparece. É a MESMA conta
// do aula.css lá embaixo — se um dia mudar, muda nos dois, senão
// a tela busca dados que não vai desenhar (ou o contrário).
const TELA_LARGA = '(min-width: 1200px)'

export function Aula() {
  // O número da aula vem do endereço: /aula/42
  const { id } = useParams()
  const navegar = useNavigate()

  const [aula, setAula] = useState(null)
  const [erro, setErro] = useState(null)
  const [carregando, setCarregando] = useState(true)

  // Vira true quando ESTA sessão de estudo terminou o módulo.
  // É o gatilho do aviso "módulo seguinte liberado".
  const [destravou, setDestravou] = useState(false)

  // ---- A lateral (só no computador) ----
  const [temEspaco, setTemEspaco] = useState(
    // A pergunta é feita ANTES do primeiro desenho: começar com
    // "false" faria a lateral piscar entrando na tela toda vez.
    () => typeof window !== 'undefined' && window.matchMedia(TELA_LARGA).matches,
  )
  const [trilha, setTrilha] = useState(null)

  // Sobe de 1 quando a lateral precisa ser buscada de novo (o
  // aluno concluiu a aula, ou destravou o módulo — a lateral tem
  // que passar a mostrar isso).
  const [versaoDaTrilha, setVersaoDaTrilha] = useState(0)
  const jaPediDeNovoRef = useRef(false)

  // ----------------------------------------------------------
  // Busca a aula.
  // ----------------------------------------------------------
  useEffect(() => {
    let cancelado = false

    // Volta tudo à estaca zero ao trocar de aula — senão o vídeo
    // antigo apareceria por um instante no lugar do novo.
    setCarregando(true)
    setErro(null)
    setDestravou(false)
    jaPediDeNovoRef.current = false

    api
      .get('/aluno/aulas/' + id)
      .then((r) => {
        if (!cancelado) setAula(r)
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
  // A TELA ENCOLHEU / CRESCEU?
  //
  // Quem redimensiona a janela no computador (ou gira um tablet)
  // muda de lado da linha. Sem escutar isso, a lateral só
  // apareceria depois de recarregar a página.
  // ----------------------------------------------------------
  useEffect(() => {
    const consulta = window.matchMedia(TELA_LARGA)
    const aoMudar = (e) => setTemEspaco(e.matches)

    consulta.addEventListener('change', aoMudar)
    return () => consulta.removeEventListener('change', aoMudar)
  }, [])

  // ----------------------------------------------------------
  // Busca a trilha do curso (a lateral).
  //
  // ⚠️ Só em tela larga: no celular seria um pedido a mais na
  // internet do aluno pra desenhar algo que nem vai aparecer.
  //
  // E de propósito NÃO depende do "id": trocar de aula não muda
  // a trilha do curso, e buscar de novo faria a lista piscar a
  // cada aula aberta. Quem marca a aula de agora é o id passado
  // lá embaixo, não uma busca nova.
  // ----------------------------------------------------------
  useEffect(() => {
    if (!temEspaco) return

    let cancelado = false

    api
      .get('/aluno/curso')
      .then((r) => {
        if (!cancelado) setTrilha(r)
      })
      // Se a trilha falhar, a tela de assistir NÃO pode quebrar:
      // o vídeo é o que o aluno veio fazer. A lateral só não
      // aparece.
      .catch(() => {})

    return () => {
      cancelado = true
    }
  }, [temEspaco, versaoDaTrilha])

  // ----------------------------------------------------------
  // A BATIDA DO PLAYER.
  //
  // O useCallback segura a MESMA função entre os desenhos da
  // tela. Sem ele, uma função nova a cada desenho faria o player
  // remontar — e o vídeo voltaria pro começo sozinho.
  // ----------------------------------------------------------
  const aoBater = useCallback(
    async (segundosNovos, posicao, duracao, segundosDeVideo) => {
      const r = await api.post('/aluno/aulas/' + id + '/visto', {
        // ⚠️ Vai o PEDACINHO novo, nunca o total. O servidor
        // recusa qualquer pedaço maior que o tempo de relógio
        // que passou de verdade.
        segundos: segundosNovos,

        // O que conta como progresso: segundos de VÍDEO, que em
        // 2x são o dobro dos de relógio. O servidor ainda corta
        // pelo relógio (no máximo o dobro dele), então acelerar
        // ajuda e arrastar a bolinha não.
        segundos_video: segundosDeVideo,

        posicao,
        duracao,
      })

      // O servidor avisa quando esta batida foi a que fechou o
      // módulo. A liberação do próximo é automática e na hora —
      // decisão dela, "pra não atrapalhar os estudos do aluno".
      if (r.modulo_concluido) setDestravou(true)

      // Fechou a aula (ou o módulo)? A lateral está desatualizada:
      // falta o "Assistida" nesta aula e, se destravou, o cadeado
      // do módulo seguinte tem que sumir.
      //
      // O ref segura isso em UMA vez por aula: a batida acontece
      // de 15 em 15 segundos e "concluida" continua true até o
      // fim do vídeo — sem ele, seria um pedido novo a cada 15s.
      if ((r.concluida || r.modulo_concluido) && !jaPediDeNovoRef.current) {
        jaPediDeNovoRef.current = true
        setVersaoDaTrilha((v) => v + 1)
      }

      return r
    },
    [id],
  )

  // ---- Enquanto busca ----
  if (carregando) {
    return (
      <LayoutAluno titulo="Aula" voltarPara="/curso" semNav>
        {/* A lateral fica NA TELA enquanto a próxima aula carrega.
            Se ela sumisse e voltasse a cada clique, a lista
            piscaria justo onde o aluno acabou de clicar — e a
            marca verde já pula pra aula nova na hora, que é o que
            responde "cliquei, deu certo". */}
        <div className="aula-grade">
          <div className="aula-principal">
            <div className="carregando-centro">
              <span className="girando" />
              <span className="so-leitor">Carregando a aula…</span>
            </div>
          </div>

          {temEspaco && (
            <LateralDoCurso
              trilha={trilha}
              aulaAtualId={Number(id)}
              aoAbrirAula={(outraAula) => navegar('/aula/' + outraAula)}
              aoAbrirExercicio={(exercicio) => navegar('/exercicio/' + exercicio)}
            />
          )}
        </div>
      </LayoutAluno>
    )
  }

  // ---- Módulo trancado (o servidor respondeu 423) ----
  // Não é erro: é a trava funcionando. Acontece se o aluno voltar
  // num endereço antigo ou tentar chutar o número da aula.
  if (erro?.status === 423) {
    return (
      <LayoutAluno titulo="Módulo bloqueado" voltarPara="/curso">
        <div className="trava">
          <div className="trava__icone">
            <Icone nome="cadeado" tamanho={20} />
          </div>
          <div>
            <div className="trava__t">Esta aula ainda não abriu</div>
            <div className="trava__s">{erro.message}</div>
          </div>
        </div>
        <button className="btn btn--primary" onClick={() => navegar('/curso')}>
          Voltar para o curso
        </button>
      </LayoutAluno>
    )
  }

  // ---- Qualquer outro erro ----
  if (erro) {
    return (
      <LayoutAluno titulo="Aula" voltarPara="/curso">
        <div className="recado-erro" role="alert">
          <Icone nome="atencao" tamanho={18} />
          <span>{erro.message}</span>
        </div>
      </LayoutAluno>
    )
  }

  return (
    <div className="aula-tela">
      <LayoutAluno titulo={aula.titulo} sub={aula.modulo.titulo} voltarPara="/curso" semNav>
        {/* A grade de duas colunas SÓ existe no computador. No
            celular ela é uma coluna só, e a lateral nem é
            desenhada — ou seja, a tela continua a mesma. */}
        <div className="aula-grade">
        <div className="aula-principal">
        {/* ---------- 1. O VÍDEO ---------- */}
        <div className="player">
          <div style={{ position: 'relative' }}>
            {/* Só aparece no celular, flutuando por cima do vídeo:
                lá o cabeçalho some pra o vídeo tomar o topo. */}
            <button
              className="aula-voltar-flutuante"
              onClick={() => navegar('/curso')}
              aria-label="Voltar para o curso"
            >
              <Icone nome="voltar" tamanho={18} />
            </button>

            <PlayerYouTube
              videoId={aula.video_id}
              comecarEm={aula.progresso.posicao_seg}
              aoBater={aoBater}
            />
          </div>

          <div className="player__info">
            <h1 className="player__titulo">{aula.titulo}</h1>
            <div className="player__linha">
              <span>{aula.modulo.titulo}</span>
              {aula.duracao_seg ? (
                <span className="player__dur">{formatarTempo(aula.duracao_seg)}</span>
              ) : null}
              {aula.progresso.concluida && (
                <span className="badge badge--ok">
                  <Icone nome="check" tamanho={14} />
                  Assistida
                </span>
              )}
            </div>
            {aula.descricao && <p className="dica" style={{ margin: 0 }}>{aula.descricao}</p>}
          </div>
        </div>

        <div className="aula-conteudo">
          {/* ---------- O aviso de módulo destravado ---------- */}
          {destravou && (
            <div className="destravou" role="status">
              <div className="destravou__icone">
                <Icone nome="cadeado-aberto" tamanho={20} />
              </div>
              <div>
                <div className="destravou__t">Módulo concluído!</div>
                <div className="destravou__s">O próximo módulo já está liberado pra você.</div>
              </div>
            </div>
          )}

          {/* ---------- 2. O MATERIAL DE APOIO ---------- */}
          {/* Se o professor não cadastrou nada, o bloco nem
              aparece — em vez de um card vazio dizendo "nenhum
              material", que só ocuparia espaço. */}
          {aula.materiais?.length > 0 && (
            <section className="card">
              <div className="card__head">
                <span className="card__title" style={{ fontSize: 14 }}>
                  Material de apoio
                </span>
              </div>
              <div className="card__body" style={{ padding: '14px 16px' }}>
                {aula.materiais.map((m) => (
                  <ItemDeApoio key={m.id} material={m} />
                ))}
              </div>
            </section>
          )}

          {/* ---------- 3. AS DÚVIDAS DESTA AULA ----------
              📌 09/09/2026. Fica DEPOIS do material e ANTES do
              exercício de propósito: a dúvida nasce enquanto o
              aluno ainda está na aula, e não depois de ele
              tropeçar no exercício. */}
          <DuvidasDaAula aulaId={Number(id)} />

          {/* ---------- 4. O EXERCÍCIO ---------- */}
          {aula.exercicios?.map((ex) => (
            <section className="card" key={ex.id}>
              <div className="card__body">
                <div className="exercicio">
                  <div className="exercicio__icone">
                    <Icone nome="exercicio" tamanho={22} />
                  </div>
                  <div className="exercicio__txt">
                    <div className="exercicio__t">{ex.titulo}</div>
                    <div className="exercicio__s">
                      {ex.minha_melhor_nota !== null
                        ? `Sua melhor nota: ${formatarNota(ex.minha_melhor_nota)} de ${formatarNota(ex.nota_maxima)}`
                        : 'Você ainda não fez este exercício'}
                      {/* 2 tentativas por exercício (direção,
                          27/08/2026). Dizer que acabou aqui evita
                          o aluno procurar um botão que sumiu. */}
                      {ex.pode_refazer === false && ' · você usou suas tentativas'}
                    </div>

                    {/* 🔒 01/09/2026: o exercício passou a segurar o
                        que vem depois. Dito ANTES de o aluno sair da
                        tela, senão ele descobre a trava lá na frente,
                        num cadeado, sem entender de onde veio.

                        A frase evita prometer "a próxima AULA":
                        quando este é o último exercício da
                        disciplina, o que ele destrava é a disciplina
                        seguinte. "Seguir adiante" é verdade nos dois
                        casos. */}
                    {ex.minhas_tentativas === 0 && (
                      <div className="exercicio__trava">
                        <Icone nome="cadeado" tamanho={14} />
                        <span>Responda para seguir adiante no curso.</span>
                      </div>
                    )}
                  </div>
                  {/* O botão só aparece enquanto ele pode. Quem
                      recusa de verdade é o servidor; isto evita
                      oferecer um caminho que termina em erro. */}
                  {ex.pode_refazer !== false && (
                    <button
                      className="btn btn--accent btn--sm"
                      onClick={() => navegar('/exercicio/' + ex.id)}
                    >
                      {ex.minha_melhor_nota !== null ? 'Refazer' : 'Fazer'}
                    </button>
                  )}
                </div>
              </div>
            </section>
          ))}

          {/* ---------- 4. O CADERNO DELE (02/09/2026) ----------
              Vem DEPOIS do exercício, por decisão dela. A caixa
              é alta, e acima do exercício ela empurraria o botão
              "Responder" pra fora da tela no celular — que é
              exatamente o motivo de a lista de próximas aulas ter
              saído daqui. */}
          <CadernoDoAluno aulaId={Number(id)} inicial={aula.anotacao ?? ''} />
        </div>
        </div>

          {/* ---------- A LATERAL: a trilha do curso ---------- */}
          {temEspaco && (
            <LateralDoCurso
              trilha={trilha}
              aulaAtualId={Number(id)}
              aoAbrirAula={(outraAula) => navegar('/aula/' + outraAula)}
              aoAbrirExercicio={(exercicio) => navegar('/exercicio/' + exercicio)}
            />
          )}
        </div>
      </LayoutAluno>
    </div>
  )
}

// ============================================================
// A COLUNA DA DIREITA — "o acompanhamento dos módulos".
//
// É a MESMA trilha da aba Aulas (o componente é o mesmo), só que
// estreita e com a aula que está tocando em destaque. Ela rola
// por dentro, sem levar a página junto: o vídeo fica parado no
// lugar enquanto o aluno procura a próxima aula.
//
// Enquanto a busca não volta, não desenha esqueleto nenhum — um
// bloco cinza piscando ao lado do vídeo chamaria mais atenção
// que o próprio vídeo.
// ============================================================
function LateralDoCurso({ trilha, aulaAtualId, aoAbrirAula, aoAbrirExercicio }) {
  if (!trilha?.curso) return null

  // 📌 17/11/2026 — AULA DE MINICURSO: a lateral mostra só aquele
  // minicurso, sem a barrinha do curso (ele fica fora do progresso).
  const doMinicurso = (trilha.minicursos ?? []).find((m) =>
    (m.aulas ?? []).some((a) => String(a.id) === String(aulaAtualId)),
  )
  if (doMinicurso) {
    return (
      <aside className="aula-lado" data-rola aria-label="Aulas do minicurso">
        <div className="lado-cab">
          <div className="lado-cab__t">Minicurso</div>
          <div className="lado-cab__s">{doMinicurso.titulo}</div>
        </div>
        <TrilhaDoCurso
          modulos={[doMinicurso]}
          aulaAtualId={aulaAtualId}
          aoAbrirAula={aoAbrirAula}
          aoAbrirExercicio={aoAbrirExercicio}
          compacta
        />
      </aside>
    )
  }

  // 📌 08/12/2026 — AULA DE OUTRO CURSO do aluno (ele tem mais de um
  // curso vigente): a lateral mostra os módulos daquele curso, com o
  // nome dele, sem a barrinha (o progresso é o do curso principal).
  const doOutroCurso = (trilha.outros_cursos ?? []).find((c) =>
    (c.modulos ?? []).some((m) =>
      (m.aulas ?? []).some((a) => String(a.id) === String(aulaAtualId)),
    ),
  )
  if (doOutroCurso) {
    return (
      <aside className="aula-lado" data-rola aria-label="Aulas do curso">
        <div className="lado-cab">
          <div className="lado-cab__t">{doOutroCurso.curso.nome}</div>
        </div>
        <TrilhaDoCurso
          modulos={doOutroCurso.modulos}
          aulaAtualId={aulaAtualId}
          aoAbrirAula={aoAbrirAula}
          aoAbrirExercicio={aoAbrirExercicio}
          compacta
        />
      </aside>
    )
  }

  if (!trilha.modulos?.length) return null

  const { curso, progresso, modulos } = trilha

  return (
    // O data-rola é o endereço que a trilha procura pra saber
    // qual caixa rolar até a aula de agora (ver TrilhaDoCurso).
    <aside className="aula-lado" data-rola aria-label="Aulas do curso">
      <div className="lado-cab">
        <div className="lado-cab__t">{curso.nome}</div>
        <div className="lado-cab__s">
          {progresso.aulas_feitas} de {progresso.aulas_total} aulas · {progresso.porcentagem}%
        </div>

        <div
          className="barra"
          role="progressbar"
          aria-valuenow={progresso.porcentagem}
          aria-valuemin={0}
          aria-valuemax={100}
          aria-label="Progresso no curso"
        >
          <div
            className={'barra__fill' + (progresso.porcentagem >= 100 ? ' barra__fill--full' : '')}
            style={{ width: progresso.porcentagem + '%' }}
          />
        </div>
      </div>

      <TrilhaDoCurso
        modulos={modulos}
        aulaAtualId={aulaAtualId}
        aoAbrirAula={aoAbrirAula}
        aoAbrirExercicio={aoAbrirExercicio}
        compacta
      />
    </aside>
  )
}

// ============================================================
// UM ITEM DO MATERIAL DE APOIO.
//
// Três casos, e cada um se comporta diferente de propósito:
//   • LINK      → abre o site em outra aba;
//   • PDF       → ABRE O PDF em outra aba pra ele LER, e traz um
//                 botão separado de baixar (📌 09/09/2026);
//   • outro     → baixa direto, como sempre foi.
//
// 📌 09/09/2026 — POR QUE O PDF MUDOU. Pedido da direção: clicar
// no material baixava na hora, e o aluno não conseguia espiar o
// arquivo antes. Agora o clique ABRE, no leitor de PDF que o
// próprio navegador já tem — com zoom, busca, impressão e o botão
// de salvar dele.
//
// 🔑 O "baixar" NÃO SUMIU, virou um botão ao lado. Quem já sabe o
// que quer não é obrigado a abrir o arquivo pra depois salvar; e
// em PDF grande, no celular, abrir é justamente o que ele NÃO
// quer fazer.
//
// ⚠️ Quem diz se dá pra ver é o SERVIDOR (o campo `ver` só vem
// quando o arquivo é PDF de verdade). A tela não adivinha pela
// extensão do nome.
//
// 🔒 Tudo continua sendo <a>, não <button>: assim o aluno pode
// segurar o dedo pra copiar o endereço, e o navegador trata como
// link de verdade.
// ============================================================
function ItemDeApoio({ material }) {
  const ehLink = material.tipo === 'link'
  const podeVer = !ehLink && Boolean(material.ver)

  const legenda = ehLink
    ? // Mostra o domínio, pra ele saber PRA ONDE vai antes de tocar.
      (material.dominio ?? material.url)
    : `Arquivo${material.tamanho_bytes ? ' · ' + formatarTamanho(material.tamanho_bytes) : ''}`

  const miolo = (
    <>
      <div className={'apoio__icone' + (ehLink ? '' : ' apoio__icone--pdf')}>
        <Icone nome={ehLink ? 'link' : 'arquivo'} tamanho={20} />
      </div>

      <div className="apoio__txt">
        <div className="apoio__t">{material.titulo}</div>
        <div className="apoio__s">{legenda}</div>
      </div>
    </>
  )

  // ---------- PDF: duas ações na mesma linha ----------
  // 🪤 A linha VIRA UM <div> aqui, e os <a> ficam dentro dele. Um
  // <a> dentro de outro <a> é HTML inválido — o navegador desmonta
  // a linha sozinho e o resultado é imprevisível.
  //
  // 📌 09/09/2026b — OS DOIS BOTÕES GANHARAM A PALAVRA ESCRITA.
  //
  // 🔑 Antes só o "baixar" era um botão, e quem quisesse VER
  // tocava no nome do arquivo. Isso não se enxerga: ela mesma
  // clicou no ícone de baixar procurando ver o arquivo, e o
  // arquivo baixou — o sistema fez o certo, mas a tela não tinha
  // contado que abrir era uma opção.
  //
  // Agora as duas ações são botões, lado a lado, com o nome
  // escrito. Ícone sozinho obriga a adivinhar; palavra não.
  //
  // O nome do arquivo CONTINUA abrindo, pra quem já pegou o jeito
  // — mas agora ele é um atalho, não a única porta.
  if (podeVer) {
    return (
      <div className="apoio__item apoio__item--duplo">
        <a
          className="apoio__abrir"
          href={material.ver}
          target="_blank"
          // 🔒 noopener/noreferrer: sem isso, a página aberta ganha
          // uma referência à nossa e pode mexer no endereço dela
          // (o golpe de trocar a página por uma cópia falsa de
          // login).
          rel="noopener noreferrer"
        >
          {miolo}
        </a>

        <div className="apoio__acoes">
          <a
            className="apoio__botao"
            href={material.ver}
            target="_blank"
            rel="noopener noreferrer"
            title={'Abrir ' + material.titulo + ' para ler'}
          >
            <Icone nome="olho" tamanho={17} />
            Ver
          </a>

          <a
            className="apoio__botao"
            href={material.download}
            // `download` pede pro navegador salvar em vez de abrir.
            // Quem manda de verdade continua sendo o servidor, que
            // nesse endereço (sem o `ver`) responde "attachment".
            download
            title={'Baixar ' + material.titulo}
          >
            <Icone nome="baixar" tamanho={17} />
            Baixar
          </a>
        </div>
      </div>
    )
  }

  // ---------- Link, e arquivo que não dá pra ver ----------
  return (
    <a
      className="apoio__item"
      href={ehLink ? material.url : material.download}
      // Link externo abre em aba nova: o aluno consulta e volta,
      // sem perder o vídeo que estava assistindo.
      target={ehLink ? '_blank' : undefined}
      rel={ehLink ? 'noopener noreferrer' : undefined}
    >
      {miolo}

      <div className="apoio__seta">
        <Icone nome={ehLink ? 'abrir' : 'baixar'} tamanho={20} />
      </div>
    </a>
  )
}

// ------------------------------------------------------------
// Ajudantes de formatação
// ------------------------------------------------------------

function formatarTempo(segundos) {
  const total = Math.max(0, Math.floor(segundos))
  const h = Math.floor(total / 3600)
  const m = Math.floor((total % 3600) / 60)
  const s = total % 60
  const dd = (n) => String(n).padStart(2, '0')

  return h > 0 ? `${h}:${dd(m)}:${dd(s)}` : `${dd(m)}:${dd(s)}`
}

// 1,5 vira "1,5" e 10 vira "10" — vírgula, como se escreve nota
// no Brasil, e sem o ",0" inútil.
function formatarNota(n) {
  return Number(n).toFixed(1).replace('.', ',').replace(',0', '')
}

function formatarTamanho(bytes) {
  if (bytes < 1024) return bytes + ' B'
  if (bytes < 1024 * 1024) return Math.round(bytes / 1024) + ' KB'
  return (bytes / (1024 * 1024)).toFixed(1).replace('.', ',') + ' MB'
}

// ============================================================
// CadernoDoAluno — a caixa de anotação da aula (02/09/2026).
//
// Pedido dela: "em cada aula eu quero um espaço de anotação para
// o aluno, uma caixa para o aluno fazer a anotação da aula".
//
// 🔒 PRIVADA. Só o próprio aluno vê a dele. Não existe tela de
// professor pra isto, de propósito: caderno que alguém pode ler
// deixa de ser caderno.
//
// 💾 SALVA SOZINHA (decisão dela, entre as duas que mostrei): dois
// segundos depois que ele para de digitar. O motivo é duro — o
// aluno que esquece de clicar em "salvar" e fecha a aba perde o
// que escreveu, e conclui que o sistema apagou a anotação dele.
// ============================================================
function CadernoDoAluno({ aulaId, inicial }) {
  const [texto, setTexto] = useState(inicial)
  const [estado, setEstado] = useState('parado') // parado | digitando | salvando | salvo | erro
  const [erro, setErro] = useState('')

  // O que já está gravado no servidor. É a régua pra não gravar
  // de novo o que não mudou — sem isto, clicar na caixa e sair
  // dispararia uma gravação idêntica.
  const salvoRef = useRef(inicial)
  const prazoRef = useRef(null)

  // Trocar de aula reaproveita este mesmo componente. Sem isto, a
  // caixa continuaria mostrando a anotação da aula anterior.
  useEffect(() => {
    setTexto(inicial)
    salvoRef.current = inicial
    setEstado('parado')
    setErro('')
  }, [aulaId, inicial])

  const gravar = useCallback(
    async (valor) => {
      if (valor === salvoRef.current) return

      setEstado('salvando')
      try {
        await api.put('/aluno/aulas/' + aulaId + '/anotacao', { texto: valor })
        salvoRef.current = valor
        setEstado('salvo')
        setErro('')
      } catch (e) {
        // ⚠️ NÃO mexe no texto da caixa quando dá erro. O que ele
        // escreveu continua na tela pra ele copiar se quiser — e a
        // próxima pausa na digitação tenta de novo sozinha.
        setEstado('erro')
        setErro(e.message)
      }
    },
    [aulaId],
  )

  function digitou(valor) {
    setTexto(valor)
    setEstado('digitando')

    clearTimeout(prazoRef.current)
    prazoRef.current = setTimeout(() => gravar(valor), 2000)
  }

  // 🔑 SAIR DA CAIXA GRAVA NA HORA, sem esperar os 2 segundos. É o
  // gesto de quem terminou de escrever — e é o instante em que
  // mais gente fecha a aba.
  function saiu() {
    clearTimeout(prazoRef.current)
    gravar(texto)
  }

  // Fechar a tela (trocar de aula, voltar) não pode levar embora
  // o que ainda não subiu.
  useEffect(() => {
    return () => clearTimeout(prazoRef.current)
  }, [])

  const recado = {
    parado: '',
    digitando: 'digitando…',
    salvando: 'salvando…',
    salvo: 'salvo',
    erro: 'não consegui salvar — vou tentar de novo',
  }[estado]

  const perto = texto.length > 18000

  return (
    <section className="card caderno">
      <div className="card__head">
        <span className="card__title" style={{ fontSize: 14 }}>
          Minhas anotações
        </span>
        <span className={'caderno__estado caderno__estado--' + estado}>{recado}</span>
      </div>

      <div className="card__body">
        <textarea
          className="input caderno__caixa"
          value={texto}
          onChange={(e) => digitou(e.target.value)}
          onBlur={saiu}
          rows={6}
          maxLength={20000}
          placeholder="Escreva aqui o que quiser lembrar desta aula."
          aria-label="Minhas anotações desta aula"
        />

        <p className="caderno__dica">
          {/* Dizer que é privado NÃO é detalhe: se o aluno achar
              que o professor lê, ele escreve o que fica bem em vez
              do que precisa lembrar. */}
          Só você vê estas anotações. Elas salvam sozinhas enquanto você escreve.
          {perto && (
            <>
              {' '}
              <strong>{(20000 - texto.length).toLocaleString('pt-BR')} caracteres restantes.</strong>
            </>
          )}
        </p>

        {estado === 'erro' && (
          <div className="recado-erro" role="alert" style={{ marginTop: 10 }}>
            <Icone nome="atencao" tamanho={18} />
            <span>{erro} — não feche a página até aparecer “salvo”.</span>
          </div>
        )}
      </div>
    </section>
  )
}
