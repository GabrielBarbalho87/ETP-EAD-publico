// ============================================================
// PlayerYouTube.jsx — O VÍDEO DA AULA.
//
// Ele faz duas coisas:
//   1. mostra o vídeo, com os controles do próprio YouTube;
//   2. CONTA quanto o aluno assistiu de verdade, e avisa o
//      servidor de tempos em tempos.
//
// ============================================================
// POR QUE OS CONTROLES SÃO DO YOUTUBE
//
// Porque o botão de tela cheia que a gente desenha NÃO FUNCIONA
// NO IPHONE: o Safari não põe em tela cheia um elemento que não
// seja um vídeo dele mesmo, e um iframe do YouTube não conta.
// Como a pergunta dela foi justamente "o aluno consegue tela
// cheia no celular?", os controles nativos ganharam.
//
// O preço é que o aluno consegue ARRASTAR a barra do vídeo. A
// defesa não é impedir o arrasto — é NÃO CONTAR o que foi
// arrastado. Ver a contagem lá embaixo.
//
// ============================================================
// COMO A CONTAGEM FUNCIONA (e por que ela é honesta)
//
// De segundo em segundo a gente pergunta ao player: "você está
// tocando agora?". Só quando a resposta é SIM o contador anda.
//
// Arrastar a bolinha de 0 pra 9:00 não faz o contador andar nem
// um segundo, porque nesse instante o vídeo não estava tocando —
// e a gente nunca soma "a diferença de posição", só o tempo em
// que ele esteve rodando.
//
// E o servidor ainda confere por cima: ele recusa qualquer
// pedaço maior que o tempo de relógio que passou de verdade.
// São duas travas, uma dentro da outra.
// ============================================================

import { useEffect, useRef, useState } from 'react'

// De quanto em quanto tempo a gente avisa o servidor.
// 15s é o meio-termo: avisa cedo o bastante pra não perder o
// progresso se a pessoa fechar o app, e raro o bastante pra não
// virar um pedido a cada respiração.
const SEGUNDOS_ENTRE_AVISOS = 15

// ------------------------------------------------------------
// A API do YouTube é um arquivo que precisa ser carregado uma
// vez só na página. Se dois players pedirem ao mesmo tempo, os
// dois esperam a MESMA promessa — em vez de baixar duas vezes.
// ------------------------------------------------------------
let promessaDaApi = null

function carregarApiDoYouTube() {
  if (promessaDaApi) return promessaDaApi

  promessaDaApi = new Promise((resolver) => {
    // Já está carregada? (acontece ao voltar pra outra aula)
    if (window.YT && window.YT.Player) {
      resolver(window.YT)
      return
    }

    // O YouTube chama esta função quando termina de carregar.
    // O nome é fixo, é ele que a biblioteca procura.
    window.onYouTubeIframeAPIReady = () => resolver(window.YT)

    const script = document.createElement('script')
    script.src = 'https://www.youtube.com/iframe_api'
    document.head.appendChild(script)
  })

  return promessaDaApi
}

export function PlayerYouTube({
  videoId,
  comecarEm = 0,
  aoBater,          // (segundosNovos, posicao, duracao, segundosDeVideo) => Promise
  aoTerminar,
}) {
  const caixaRef = useRef(null)
  const playerRef = useRef(null)

  // Segundos assistidos que ainda NÃO foram contados ao servidor.
  // Fica num ref, não num state: mudar isso não precisa redesenhar
  // a tela, e a cada segundo seria desperdício.
  const naoEnviadosRef = useRef(0)

  // Os mesmos segundos, só que medidos em VÍDEO em vez de relógio:
  // a cada segundo tocando soma a velocidade escolhida (1 em 1x,
  // 1.5 em 1.5x, 2 em 2x). É este número que vira progresso.
  // Sem ele, quem assiste acelerado assiste a aula inteira e a
  // aula nunca dá como concluída.
  const videoNaoEnviadosRef = useRef(0)

  const posicaoRef = useRef(comecarEm)
  const duracaoRef = useRef(0)

  const [pronto, setPronto] = useState(false)

  // Guarda a função mais recente do "aoBater". Sem isso, o timer
  // ficaria preso na primeira versão dela, e enviaria dados
  // velhos pro resto da aula.
  const aoBaterRef = useRef(aoBater)
  useEffect(() => {
    aoBaterRef.current = aoBater
  }, [aoBater])

  // ----------------------------------------------------------
  // MONTAR O PLAYER
  // ----------------------------------------------------------
  useEffect(() => {
    let cancelado = false
    let player = null

    carregarApiDoYouTube().then((YT) => {
      if (cancelado || !caixaRef.current) return

      player = new YT.Player(caixaRef.current, {
        videoId,

        // 🔒 O domínio "-nocookie" do YouTube: ele não instala os
        // cookies de rastreio de publicidade enquanto o aluno
        // assiste. Não muda nada na tela nem nos controles.
        //
        // Vale porque quem assiste aqui é aluno da escola, muitos
        // menores de idade, num sistema da instituição — não é
        // justo entregar o hábito de estudo deles pra publicidade
        // de terceiro sem necessidade nenhuma.
        host: 'https://www.youtube-nocookie.com',

        playerVars: {
          // Toca DENTRO da página no iPhone, em vez de abrir o
          // player do sistema em tela cheia por conta própria.
          playsinline: 1,

          fs: 1,              // mantém o botão de tela cheia
          rel: 0,             // no fim, não sugere vídeo de outro canal
          iv_load_policy: 3,  // sem aquelas bolhas de anotação
          modestbranding: 1,  // (o YouTube aposentou isso em 2023;
                              //  quem resolve mesmo é a tampa)

          // Deixa a gente conversar com o player pelo código.
          // Sem isto não dá pra saber se está tocando — e a
          // contagem de tempo inteira depende disso.
          enablejsapi: 1,

          // Retoma de onde parou.
          start: Math.max(0, Math.floor(comecarEm)),
        },
        events: {
          onReady: (evento) => {
            if (cancelado) return
            playerRef.current = evento.target
            duracaoRef.current = Math.floor(evento.target.getDuration() || 0)
            setPronto(true)
          },
          onStateChange: (evento) => {
            // 0 = acabou o vídeo.
            if (evento.data === 0 && aoTerminar) aoTerminar()
          },
        },
      })
    })

    return () => {
      cancelado = true
      // Desmonta o player junto com a tela. Sem isto, o vídeo
      // continuaria tocando escondido depois de sair da aula.
      if (player && player.destroy) player.destroy()
      playerRef.current = null
    }
    // Só remonta se trocar de vídeo. O "comecarEm" de propósito
    // não entra: ele muda a cada batida, e remontar o player no
    // meio da aula reiniciaria o vídeo do zero.
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, [videoId])

  // ----------------------------------------------------------
  // O RELÓGIO: de segundo em segundo, o vídeo está tocando?
  // ----------------------------------------------------------
  useEffect(() => {
    if (!pronto) return

    const relogio = setInterval(() => {
      const p = playerRef.current
      if (!p || !p.getPlayerState) return

      // 1 = tocando. Só este estado faz o contador andar.
      // Pausado, carregando ou parado NÃO contam — é isso que
      // impede "deixar aberto sem assistir" de valer progresso.
      const tocando = p.getPlayerState() === 1

      if (tocando) {
        naoEnviadosRef.current += 1

        // A velocidade é lida A CADA SEGUNDO, e não uma vez só:
        // o aluno pode trocar no meio da aula, e cada segundo tem
        // que valer o que valia naquele momento.
        const taxa = p.getPlaybackRate ? Number(p.getPlaybackRate()) : 1
        videoNaoEnviadosRef.current += taxa > 0 ? taxa : 1

        posicaoRef.current = Math.floor(p.getCurrentTime() || 0)

        // O player só sabe a duração depois de carregar de fato.
        if (!duracaoRef.current) {
          duracaoRef.current = Math.floor(p.getDuration() || 0)
        }
      }
    }, 1000)

    return () => clearInterval(relogio)
  }, [pronto])

  // ----------------------------------------------------------
  // A BATIDA: de 15 em 15 segundos, conta pro servidor.
  // ----------------------------------------------------------
  useEffect(() => {
    if (!pronto) return

    const bater = () => {
      const novos = naoEnviadosRef.current
      if (novos <= 0) return   // ninguém assistiu nada: não incomoda o servidor

      // Os dois contadores andam juntos e voltam juntos.
      const novosDeVideo = Math.round(videoNaoEnviadosRef.current)

      // Zera ANTES de enviar. Se zerasse depois, os segundos que
      // passassem durante a viagem do pedido seriam contados duas
      // vezes.
      naoEnviadosRef.current = 0
      videoNaoEnviadosRef.current = 0

      const enviar = aoBaterRef.current
      if (!enviar) return

      enviar(novos, posicaoRef.current, duracaoRef.current, novosDeVideo).catch(() => {
        // Deu erro de rede: devolve os segundos pro contador, pra
        // tentarem de novo na próxima batida. O aluno não pode
        // perder progresso porque a internet oscilou.
        naoEnviadosRef.current += novos
        videoNaoEnviadosRef.current += novosDeVideo
      })
    }

    const timer = setInterval(bater, SEGUNDOS_ENTRE_AVISOS * 1000)

    return () => {
      clearInterval(timer)
      // Ao sair da aula, manda o que sobrou. Sem isto, quem
      // assistisse 14 segundos e voltasse perderia os 14.
      bater()
    }
  }, [pronto])

  return (
    <div className="player__video">
      {/* A TAMPA INVISÍVEL: cobre só a faixa de cima do player,
          onde ficam o título e o logo do YouTube (que levam o
          aluno pra fora). Os controles de baixo ficam livres. */}
      <div className="player__tampa" aria-hidden="true" />

      {/* O YouTube troca esta div pelo iframe do vídeo. */}
      <div ref={caixaRef} />
    </div>
  )
}
