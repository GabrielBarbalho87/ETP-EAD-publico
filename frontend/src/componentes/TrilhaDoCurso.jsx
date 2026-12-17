// ============================================================
// TrilhaDoCurso.jsx — OS CARTÕES DE MÓDULO COM A TRILHA DE AULAS.
//
// Este desenho nasceu dentro da tela "Aulas" (Curso.jsx). Em
// 26/08/2026 ela pediu a MESMA coisa na lateral da tela de
// assistir ("as caixinhas de cada módulo e as aulas igual tem na
// aba aulas").
//
// Por isso ele virou componente: são DOIS lugares mostrando a
// mesma trilha. Se cada tela tivesse a sua cópia, um dia alguém
// arruma o cadeado num lado e esquece do outro — e o aluno vê
// coisas diferentes sobre o MESMO módulo.
//
// ⚠️ Quem decide o que está trancado continua sendo o SERVIDOR
// (lib/Trilha.php). Aqui só se desenha o que ele mandou.
// ============================================================

import { useEffect, useRef } from 'react'
import { Icone } from './Icone'

// ------------------------------------------------------------
// modulos           — a lista que vem do GET /aluno/curso
// aoAbrirAula       — o que fazer quando clicam numa aula
// aoAbrirExercicio  — o que fazer quando clicam num exercício
// aulaAtualId       — na tela de assistir, a aula que está tocando.
//                     Na tela "Aulas" fica nulo, e aí o "você está
//                     aqui" é calculado (a primeira ainda não vista).
// compacta          — a versão da lateral: tudo menor, pra caber
//                     numa coluna estreita ao lado do vídeo.
// ------------------------------------------------------------
export function TrilhaDoCurso({
  modulos,
  aoAbrirAula,
  aoAbrirExercicio,
  aulaAtualId = null,
  compacta = false,
}) {
  return (
    <div className={'trilha-mods' + (compacta ? ' trilha-mods--compacta' : '')}>
      {modulos.map((modulo) => (
        <ModuloCard
          key={modulo.id}
          modulo={modulo}
          aoAbrirAula={aoAbrirAula}
          aoAbrirExercicio={aoAbrirExercicio}
          aulaAtualId={aulaAtualId}
        />
      ))}
    </div>
  )
}

// ============================================================
// UM MÓDULO — o cabeçalho com o número e, embaixo, ou a trilha
// de aulas (se estiver liberado) ou o aviso de cadeado.
// ============================================================
function ModuloCard({ modulo, aoAbrirAula, aoAbrirExercicio, aulaAtualId }) {
  const travado = !modulo.liberado

  // A "cara" do quadradinho do número muda conforme a situação.
  let corDoNumero = ''
  if (travado) corDoNumero = ' modulo-num--travado'
  else if (modulo.concluido) corDoNumero = ' modulo-num--feito'
  else corDoNumero = ' modulo-num--agora'

  // O módulo da aula que está tocando ganha uma borda mais forte:
  // numa lista comprida, é o que dá pra achar de relance.
  const ehOModuloDeAgora =
    aulaAtualId !== null && (modulo.aulas ?? []).some((a) => a.id === aulaAtualId)

  const disciplinas = modulo.disciplinas ?? []
  const soltas = (modulo.aulas ?? []).filter((a) => !a.disciplina_id)

  // ------------------------------------------------------------
  // 📌 03/09/2026 — O RESUMO DO MÓDULO PASSOU A CONTAR DISCIPLINAS.
  //
  // Pedido dela: "abaixo do título do módulo tirar o '0 de 3 aulas'
  // e contar as disciplinas: 0 de 4 disciplinas". Embaixo do nome da
  // DISCIPLINA continua contando aulas, como já estava.
  //
  // 🔑 A CONTA É EXATAMENTE A DO CHECK VERDE, e isso não é detalho:
  // a disciplina VAZIA conta como concluída na regra do cadeado (ela
  // não pode segurar a turma num lugar onde não há o que assistir),
  // mas o cabeçalho dela NÃO mostra check — mostra o número, porque
  // `d.concluida && d.total_aulas > 0`. Se este resumo contasse as
  // vazias, o módulo diria "1 de 4" com nenhum check na tela, e o
  // aluno passaria a procurar a disciplina que ele "já fez".
  // ------------------------------------------------------------
  const disciplinasFeitas = disciplinas.filter((d) => d.concluida && d.total_aulas > 0).length

  // ------------------------------------------------------------
  // 📌 03/09/2026 — O EXERCÍCIO PASSOU A APARECER NA TRILHA, embaixo
  // da aula dele.
  //
  // Pedido da direção: "os exercícios abaixo de cada aula, para
  // saber de qual exercício é". Antes desta data a trilha só dizia
  // "Exercício pendente" na aula — o aluno sabia que existia UM,
  // mas não o nome, nem a nota, nem tinha onde clicar: precisava sair
  // da tela e procurar na aba Exercícios.
  //
  // ⚠️ Em módulo TRANCADO o servidor manda a lista vazia de
  // propósito (nem o título vaza), então aqui não há o que agrupar —
  // e o cartão inteiro já cai no ramo do cadeado, mais abaixo.
  // ------------------------------------------------------------
  const exerciciosPorAula = {}
  const revisaoDoModulo = []
  for (const ex of modulo.exercicios ?? []) {
    // 🪤 SÓ o exercício SEM aula nenhuma é revisão do módulo.
    //
    // O exercício de uma aula DESATIVADA também chega aqui, com
    // aula_id preenchido e sem aula correspondente na trilha — e ele
    // NÃO pode cair na revisão: dizer ao aluno que é "revisão do
    // módulo" seria falso, e ele está trancado pra sempre de
    // qualquer jeito (o servidor não acha a aula pra liberar).
    // Ele fica de fora da trilha e continua aparecendo na aba
    // Exercícios, com o cadeado e o motivo — que é exatamente como
    // era antes desta entrega.
    if (!ex.aula_id) {
      revisaoDoModulo.push(ex)
      continue
    }
    if (!exerciciosPorAula[ex.aula_id]) exerciciosPorAula[ex.aula_id] = []
    exerciciosPorAula[ex.aula_id].push(ex)
  }

  // ------------------------------------------------------------
  // ONDE O ALUNO ESTÁ — calculado UMA VEZ, aqui, para o módulo
  // inteiro.
  //
  // ⚠️ POR QUE NÃO DEIXAR CADA LISTA DESCOBRIR SOZINHA: com o
  // módulo dividido em disciplinas existem VÁRIAS listas dentro do
  // mesmo cartão. Se cada uma acendesse a sua "primeira ainda não
  // vista", o aluno veria três "Você está aqui" no mesmo módulo e
  // não saberia qual seguir.
  //
  // A conta é sobre `modulo.aulas`, que o servidor já manda na
  // ordem certa (disciplinas na ordem, soltas no fim), e ignora o
  // que está trancado — mandar o aluno para uma aula que ele não
  // pode abrir seria pior do que não apontar nada.
  // ------------------------------------------------------------
  //
  // ⚠️ Aula ASSISTIDA com exercício pendente também é "onde ele
  // está": ela já tem o check, mas é ela que está segurando a fila.
  // Sem esta parte o "Você está aqui" pularia justamente a aula que
  // o aluno precisa reabrir.
  const destaqueId =
    aulaAtualId !== null
      ? null
      : ((modulo.aulas ?? []).find(
          (a) => a.liberada !== false && (!a.concluida || a.exercicio_pendente),
        )?.id ?? null)

  return (
    <section
      className={
        'card' +
        (travado ? ' card--travado' : '') +
        (ehOModuloDeAgora ? ' card--modulo-agora' : '')
      }
    >
      <div className="card__body">
        <div className="modulo-cab">
          {/* 📌 17/11/2026 — minicurso não tem número: vai o ícone. */}
          <div className={'modulo-num' + corDoNumero}>
            {modulo.minicurso ? <Icone nome="aula" tamanho={18} /> : modulo.numero}
          </div>
          <div>
            <div className={'modulo-t' + (travado ? ' modulo-t--travado' : '')}>
              {modulo.titulo}
            </div>
            <div className="modulo-s">
              {/* ⚠️ MÓDULO SEM DISCIPLINA CONTINUA CONTANDO AULAS.
                  É o conteúdo cadastrado antes de 29/08/2026, e ele
                  ainda existe: ali não há disciplina nenhuma pra
                  contar, e "0 de 0 disciplinas" não diria nada a
                  ninguém. */}
              {disciplinas.length > 0
                ? `${disciplinasFeitas} de ${disciplinas.length} ${
                    disciplinas.length === 1 ? 'disciplina' : 'disciplinas'
                  }`
                : modulo.total_aulas === 0
                  ? 'Sem aulas ainda'
                  : `${modulo.aulas_feitas} de ${modulo.total_aulas} aulas`}
              {/* 📌 09/09/2026 — SAIU DAQUI o "N exercícios a
                  responder". Pedido dela: o aviso passou a viver
                  num lugar só, o "Exercício pendente" ao lado da
                  AULA que tem o exercício.

                  🔑 O que se perde, e ela sabe: o módulo pode
                  mostrar "8 de 8 aulas" e mesmo assim não fechar.
                  Quem explica isso agora é o "Exercício pendente"
                  lá embaixo, na aula — o aluno tem que abrir o
                  módulo pra ver. Em troca, o mesmo recado parou de
                  aparecer três vezes na mesma tela. */}
            </div>
          </div>
        </div>

        {travado ? (
          // ⚠️ O módulo trancado NÃO some da lista, e o cadeado
          // vem com o MOTIVO escrito. Decisão dela: o aluno tem
          // que entender o que falta, não só levar um "não".
          <div className="trava">
            <div className="trava__icone">
              <Icone nome="cadeado" tamanho={20} />
            </div>
            <div>
              <div className="trava__t">Módulo bloqueado</div>
              <div className="trava__s">{modulo.motivo}</div>
            </div>
          </div>
        ) : disciplinas.length > 0 ? (
          // ---------- O módulo organizado em disciplinas ----------
          <>
            {disciplinas.map((d, i) => (
              <div className="disc" key={d.id}>
                <div className={'disc__cab' + (d.liberada ? '' : ' disc__cab--travada')}>
                  <div className="disc__n">
                    {d.concluida && d.total_aulas > 0 ? (
                      <Icone nome="check" tamanho={14} />
                    ) : !d.liberada ? (
                      <Icone nome="cadeado" tamanho={14} />
                    ) : (
                      i + 1
                    )}
                  </div>
                  <div style={{ minWidth: 0 }}>
                    <div className="disc__t">{d.titulo}</div>
                    <div className="disc__s">
                      {d.total_aulas === 0
                        ? 'Sem aulas ainda'
                        : `${d.aulas_feitas} de ${d.total_aulas} aulas`}
                      {/* 📌 09/09/2026 — o "N exercícios a responder"
                          saiu daqui pelo mesmo motivo que saiu do
                          módulo: o aviso vive na AULA agora. */}
                    </div>
                  </div>
                </div>

                {d.liberada ? (
                  <ListaDeAulas
                    aulas={d.aulas}
                    aoAbrirAula={aoAbrirAula}
                    exerciciosPorAula={exerciciosPorAula}
                    aoAbrirExercicio={aoAbrirExercicio}
                    aulaAtualId={aulaAtualId}
                    destaqueId={destaqueId}
                  />
                ) : (
                  // O motivo escrito, igual ao do módulo: o aluno
                  // precisa saber O QUE falta, não só que não pode.
                  <p className="disc__travada">{d.motivo}</p>
                )}
              </div>
            ))}

            {/* As aulas que ficaram fora de qualquer disciplina.
                Elas abrem junto com o módulo e não entram na fila
                das disciplinas — é o conteúdo antigo convivendo
                com o novo. Sem disciplina nenhuma no módulo, este
                bloco nem existe: cai no caso de baixo. */}
            {soltas.length > 0 && (
              <div className="disc">
                <div className="disc__cab">
                  <div className="disc__n">
                    <Icone nome="aula" tamanho={14} />
                  </div>
                  <div style={{ minWidth: 0 }}>
                    <div className="disc__t">Outras aulas do módulo</div>
                  </div>
                </div>
                <ListaDeAulas
                  aulas={soltas}
                  aoAbrirAula={aoAbrirAula}
                  exerciciosPorAula={exerciciosPorAula}
                  aoAbrirExercicio={aoAbrirExercicio}
                  aulaAtualId={aulaAtualId}
                  destaqueId={destaqueId}
                />
              </div>
            )}
          </>
        ) : (
          // ---------- O módulo antigo: a lista simples ----------
          <ListaDeAulas
            aulas={modulo.aulas}
            aoAbrirAula={aoAbrirAula}
            exerciciosPorAula={exerciciosPorAula}
            aoAbrirExercicio={aoAbrirExercicio}
            aulaAtualId={aulaAtualId}
            destaqueId={destaqueId}
          />
        )}

        {/* ---------- A revisão do módulo ----------
            O exercício que NÃO é de aula nenhuma. Ele não cabe
            embaixo de aula alguma, e some se não tiver lugar próprio.

            🔑 Fica no FIM porque é onde ele existe no curso: o aluno
            assiste tudo e só então revisa o conjunto. E é dito em
            texto que ele não segura a fila — senão o aluno pararia
            aqui achando que precisa fazer este antes de seguir,
            quando na verdade a regra da escola (29/08/2026) é que só
            o exercício DE AULA tranca a aula seguinte. */}
        {!travado && revisaoDoModulo.length > 0 && (
          <div className="revisao">
            <div className="revisao__cab">
              <div className="disc__n">
                <Icone nome="exercicio" tamanho={14} />
              </div>
              <div style={{ minWidth: 0 }}>
                <div className="disc__t">Revisão do módulo</div>
                <div className="disc__s">
                  {revisaoDoModulo.length === 1 ? 'Não é' : 'Não são'} de nenhuma aula
                  {' · '}
                  {revisaoDoModulo.length === 1 ? 'não segura' : 'não seguram'} as próximas aulas
                </div>
              </div>
            </div>

            <div className="trilha__exs trilha__exs--revisao">
              {revisaoDoModulo.map((ex) => (
                <LinhaDeExercicio
                  key={ex.id}
                  exercicio={ex}
                  aulaTravada={false}
                  aoAbrir={aoAbrirExercicio}
                />
              ))}
            </div>
          </div>
        )}
      </div>
    </section>
  )
}

// ============================================================
// A TRILHA DE AULAS DE UM MÓDULO.
// ============================================================
function ListaDeAulas({
  aulas,
  aoAbrirAula,
  exerciciosPorAula = {},
  aoAbrirExercicio,
  aulaAtualId,
  destaqueId = null,
}) {
  if (aulas.length === 0) {
    return <p className="dica">Nenhuma aula cadastrada aqui ainda.</p>
  }

  // Duas maneiras de saber "onde estou", e elas NÃO se misturam:
  //
  //  • na tela de assistir, é a aula que está tocando (veio o id);
  //  • na tela "Aulas", é a primeira ainda não assistida — e ela
  //    vem calculada de FORA (o ModuloCard), porque o módulo pode
  //    ter várias listas e só uma delas pode acender.
  //
  // Se as duas valessem ao mesmo tempo, a lateral acenderia duas
  // aulas — a que toca e a "próxima" — e o aluno não saberia qual
  // das duas está na tela.
  const seguindoOId = aulaAtualId !== null

  return (
    <div className="trilha">
      {aulas.map((aula, indice) => {
        const ehAgora = seguindoOId ? aula.id === aulaAtualId : aula.id === destaqueId

        // O fio ABAIXO desta bolinha fica verde quando esta aula
        // já foi assistida — é o trecho do caminho já percorrido.
        const classeItem =
          'trilha__item' +
          (aula.concluida ? ' trilha__item--feita' : '') +
          (ehAgora && seguindoOId ? ' trilha__item--tocando' : '')

        let classePonto = 'trilha__ponto'
        if (aula.concluida) classePonto += ' trilha__ponto--feita'
        // A aula trancada pelo exercício da de cima fica cinza, com
        // cadeado no lugar do número — a mesma cara que a aula de
        // módulo trancado já tinha.
        else if (aula.liberada === false) classePonto += ' trilha__ponto--travado'
        else if (ehAgora) classePonto += ' trilha__ponto--agora'

        return (
          <ItemDaTrilha
            key={aula.id}
            aula={aula}
            indice={indice}
            ehAgora={ehAgora}
            seguindoOId={seguindoOId}
            classeItem={classeItem}
            classePonto={classePonto}
            aoAbrirAula={aoAbrirAula}
            exercicios={exerciciosPorAula[aula.id] ?? []}
            aoAbrirExercicio={aoAbrirExercicio}
          />
        )
      })}
    </div>
  )
}

// ============================================================
// UMA LINHA DA TRILHA.
//
// Virou componente por um motivo só: a aula que está tocando
// precisa de um ref, pra lateral conseguir ROLAR até ela quando
// a tela abre. Sem isso, numa trilha de 40 aulas o aluno abriria
// a aula 30 e a lateral estaria mostrando a 1.
// ============================================================
function ItemDaTrilha({
  aula,
  indice,
  ehAgora,
  seguindoOId,
  classeItem,
  classePonto,
  aoAbrirAula,
  exercicios = [],
  aoAbrirExercicio,
}) {
  const meuRef = useRef(null)

  // ⚠️ `liberada` pode não vir (build antigo conversando com
  // servidor novo, ou o contrário): na dúvida a aula fica ABERTA,
  // como sempre foi. Quem recusa de verdade é o servidor — esconder
  // o botão é conforto, não segurança.
  const travada = aula.liberada === false

  useEffect(() => {
    if (!(ehAgora && seguindoOId) || !meuRef.current) return

    // Rola SÓ dentro da caixa que rola (a lateral).
    // De propósito não uso scrollIntoView: ele mexeria também na
    // rolagem da página, e a página é onde está o vídeo — o aluno
    // perderia o vídeo de vista ao abrir a aula.
    const caixa = meuRef.current.closest('[data-rola]')
    if (!caixa) return

    const folga = 24
    const topoDoItem = meuRef.current.offsetTop
    const peDoItem = topoDoItem + meuRef.current.offsetHeight
    const topoVisivel = caixa.scrollTop
    const peVisivel = topoVisivel + caixa.clientHeight

    // ⚠️ Só rola se a aula estiver FORA do que dá pra ver.
    // Centralizar sempre empurrava o nome do curso pra fora da
    // caixa em trilhas curtas — a lateral abria cortada pela
    // metade sem nenhum motivo.
    if (topoDoItem < topoVisivel + folga) {
      caixa.scrollTop = Math.max(0, topoDoItem - folga)
    } else if (peDoItem > peVisivel - folga) {
      caixa.scrollTop = peDoItem - caixa.clientHeight + folga
    }
  }, [ehAgora, seguindoOId])

  // O miolo é o mesmo nos dois casos: só muda estar dentro de um
  // botão (aula aberta) ou de uma caixa sem clique (trancada).
  const texto = (
    <div className="trilha__texto">
      {/* 📌 09/09/2026 — O PLAY NA AULA ATUAL.
          Pedido dela: o aluno precisa perceber que é ALI que ele
          clica pra começar. A linha inteira já era clicável, mas
          não parecia — nada na tela dizia "isto é um botão".

          🔑 Fica AO LADO do nome e NÃO substitui a bolinha da
          esquerda (foi a escolha dela entre as três): a bolinha
          continua com o número, o check ou o cadeado, então nada
          do que já existia sai da tela.

          Só na aula atual, e só quando ela não está travada — em
          aula trancada o play seria um convite pra um clique que
          o servidor recusa. */}
      <div className="trilha__nome">
        {ehAgora && !travada && (
          <span className="trilha__play" aria-hidden="true">
            <Icone nome="play" tamanho={11} />
          </span>
        )}
        {aula.titulo}
      </div>
      <div className="trilha__sub">
        {aula.duracao_seg ? <span className="t">{formatarTempo(aula.duracao_seg)}</span> : null}
        {ehAgora && !travada && (
          <span className="trilha__agora">
            {seguindoOId ? 'Assistindo agora' : 'Você está aqui'}
          </span>
        )}
        {aula.concluida && <span>Assistida</span>}
        {/* O aviso que mostra ONDE a fila parou. Aparece na aula
            aberta que tem exercício sem resposta — é ela que está
            segurando as de baixo. */}
        {aula.exercicio_pendente && !travada && (
          <span className="trilha__pendente">Exercício pendente</span>
        )}
      </div>
      {/* Na aula trancada, o motivo vem escrito embaixo do nome.
          Cadeado sem explicação faz o aluno ligar pra secretaria. */}
      {travada && aula.motivo && <div className="trilha__motivo">{aula.motivo}</div>}
    </div>
  )

  return (
    <div className={classeItem} ref={meuRef}>
      <div className={classePonto}>
        {aula.concluida ? (
          <Icone nome="check" tamanho={16} />
        ) : travada ? (
          <Icone nome="cadeado" tamanho={14} />
        ) : (
          indice + 1
        )}
      </div>

      {/* 📌 03/09/2026 — A SEGUNDA COLUNA VIROU UMA CAIXA com a aula
          E os exercícios dela dentro.
          🔑 Sem esta caixa o exercício seria mais um filho da grade
          de duas colunas do `.trilha__item` — ou seja, cairia embaixo
          da BOLINHA, na coluna da esquerda, e não embaixo do nome da
          aula. */}
      <div className="trilha__col">
        {travada ? (
          <div className="trilha__link trilha__link--travada">{texto}</div>
        ) : (
          <button className="trilha__link" onClick={() => aoAbrirAula(aula.id)}>
            {texto}
          </button>
        )}

        {exercicios.length > 0 && (
          <div className="trilha__exs">
            {exercicios.map((ex) => (
              <LinhaDeExercicio
                key={ex.id}
                exercicio={ex}
                // O exercício herda o cadeado da aula: se ela não
                // abriu, ele também não. O servidor já recusa, mas
                // oferecer o clique faria o aluno levar um erro seco.
                aulaTravada={travada}
                aoAbrir={aoAbrirExercicio}
              />
            ))}
          </div>
        )}
      </div>
    </div>
  )
}

// ============================================================
// A LINHA DE UM EXERCÍCIO NA TRILHA (03/09/2026)
//
// Usada em DOIS lugares — embaixo da aula dona dele e no bloco
// "Revisão do módulo" — pelo mesmo motivo de sempre neste arquivo:
// duas cópias divergiriam, e o aluno veria coisas diferentes sobre
// o MESMO exercício em dois pontos da mesma tela.
//
// 🔑 QUANDO ELE NÃO É CLICÁVEL, E POR QUÊ:
//   • a aula está trancada → o servidor recusa abrir;
//   • ele já usou as tentativas → o servidor responde 409
//     (aluno_barrar_se_acabou). Nos dois casos o motivo fica
//     ESCRITO. Um botão que leva a um erro é pior que nenhum botão.
// ============================================================
function LinhaDeExercicio({ exercicio: ex, aulaTravada, aoAbrir }) {
  const respondido = ex.minha_melhor_nota !== null && ex.minha_melhor_nota !== undefined

  // ⚠️ `pode_refazer` pode não vir (build novo conversando com
  // servidor antigo): na dúvida o exercício fica ABERTO, como era
  // antes. Quem recusa de verdade continua sendo o servidor.
  const acabaramAsTentativas = respondido && ex.pode_refazer === false
  const travado = aulaTravada || acabaramAsTentativas

  const miolo = (
    <>
      <span className={'trilha__ex-icone' + (respondido ? ' trilha__ex-icone--ok' : '')}>
        <Icone nome={respondido ? 'check' : 'exercicio'} tamanho={13} />
      </span>

      <span className="trilha__ex-texto">
        <span className="trilha__ex-nome">{ex.titulo}</span>
        <span className="trilha__ex-sub">
          {acabaramAsTentativas ? (
            <>
              você usou suas {ex.tentativas_max} tentativas · sua nota:{' '}
              {formatarNota(ex.minha_melhor_nota)} de {formatarNota(ex.nota_maxima)}
            </>
          ) : respondido ? (
            <>
              você tirou {formatarNota(ex.minha_melhor_nota)} de{' '}
              {formatarNota(ex.nota_maxima)}
            </>
          ) : aulaTravada ? (
            <>vale até {formatarNota(ex.nota_maxima)}</>
          ) : (
            // 📌 09/09/2026 — aqui dizia "a responder", em âmbar.
            // Saiu: a AULA logo acima já diz "Exercício pendente",
            // e as duas coladas repetiam o mesmo recado em duas
            // linhas seguidas. Exercício não respondido agora
            // aparece só com o nome.
            null
          )}
        </span>
      </span>
    </>
  )

  if (travado) {
    return <div className="trilha__ex trilha__ex--travado">{miolo}</div>
  }

  return (
    <button className="trilha__ex" onClick={() => aoAbrir(ex.id)}>
      {miolo}
    </button>
  )
}

// 7 vira "7", 7.5 vira "7,5" — como se escreve nota no Brasil.
function formatarNota(n) {
  if (n === null || n === undefined) return '—'
  return String(Math.round(n * 10) / 10).replace('.', ',')
}

// ------------------------------------------------------------
// Segundos viram "06:41" (ou "1:05:20" se passar de uma hora).
// ------------------------------------------------------------
function formatarTempo(segundos) {
  const total = Math.max(0, Math.floor(segundos))
  const h = Math.floor(total / 3600)
  const m = Math.floor((total % 3600) / 60)
  const s = total % 60

  // padStart põe o zero na frente: "6" vira "06".
  const doisDigitos = (n) => String(n).padStart(2, '0')

  if (h > 0) {
    return `${h}:${doisDigitos(m)}:${doisDigitos(s)}`
  }
  return `${doisDigitos(m)}:${doisDigitos(s)}`
}
