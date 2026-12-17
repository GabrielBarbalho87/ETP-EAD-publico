// ============================================================
// Exercicios.jsx — A ABA "EXERCÍCIOS" DO ALUNO.
//
// A lista do que ele tem pra fazer, agrupada por módulo e, dentro
// dele, POR AULA — na mesma ordem da trilha.
//
// 📌 03/09/2026 — A AULA ENTROU NO AGRUPAMENTO. Pedido da direção:
// "os exercícios abaixo de cada aula, para saber de qual exercício
// é". Antes o agrupamento parava no módulo, e um módulo com três
// exercícios virava três títulos parecidos, sem nada dizendo a qual
// aula cada um pertencia.
//
// 🔑 A ORDEM E O NOME DA AULA VÊM PRONTOS DO SERVIDOR (o campo
// `aula` de cada exercício). Esta tela não ordena nada: quem sabe
// pôr as disciplinas na ordem e as aulas soltas no fim é a trilha,
// e é dela que a rota tira a ordem. Ordenar aqui de novo faria esta
// aba discordar da aba Aulas sobre o que vem antes.
//
// O exercício de um módulo TRANCADO aparece assim mesmo, com
// cadeado e o motivo. Esconder seria pior: o aluno olharia a
// lista, veria três exercícios, faria os três e acharia que
// acabou o curso — sem saber que existem mais seis à frente.
// ============================================================

import { Fragment, useEffect, useState } from 'react'
import { useNavigate } from 'react-router-dom'
import { api } from '../../lib/api'
import { LayoutAluno } from '../../componentes/LayoutAluno'
import { Icone } from '../../componentes/Icone'
import '../../estilos/aluno-listas.css'

export function Exercicios() {
  const navegar = useNavigate()

  const [dados, setDados] = useState(null)
  const [carregando, setCarregando] = useState(true)
  const [erro, setErro] = useState('')

  useEffect(() => {
    let cancelado = false

    api
      .get('/aluno/exercicios')
      .then((r) => {
        if (!cancelado) setDados(r)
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

  if (carregando) {
    return (
      <LayoutAluno titulo="Exercícios">
        <div className="carregando-centro">
          <span className="girando" />
        </div>
      </LayoutAluno>
    )
  }

  const lista = dados?.exercicios ?? []
  const resumo = dados?.resumo

  // ------------------------------------------------------------
  // Agrupa por MÓDULO e, dentro dele, por AULA — mantendo a ordem
  // que veio do servidor, que já é a ordem da trilha.
  //
  // 🔑 É agrupamento por VIZINHANÇA (olha só o grupo anterior), e
  // não um mapa por id, justamente porque a ordem já está certa: um
  // mapa jogaria fora essa ordem e obrigaria a reordenar aqui.
  //
  // A revisão do módulo (exercício sem aula) cai num grupo de
  // `aula: null`, e o servidor já a manda no fim de cada módulo.
  // ------------------------------------------------------------
  const porModulo = []
  for (const ex of lista) {
    let bloco = porModulo[porModulo.length - 1]
    if (!bloco || bloco.modulo.id !== ex.modulo.id) {
      bloco = { modulo: ex.modulo, grupos: [] }
      porModulo.push(bloco)
    }

    // 🪤 A chave cai pro `aula_id` cru quando o servidor não achou a
    // aula: é o exercício de uma aula DESATIVADA. Sem esta parte ele
    // cairia no mesmo grupo da revisão do módulo (os dois têm
    // `aula` nulo) e a tela diria que ele "não é de nenhuma aula" —
    // o que é falso: ele é de uma aula que saiu do ar.
    // 📌 25/11/2026 — a prova do minicurso tem grupo próprio ("Prova"),
    // senão cairia junto da revisão do módulo.
    const chave = ex.prova ? 'prova' : (ex.aula?.id ?? ex.aula_id ?? null)

    let grupo = bloco.grupos[bloco.grupos.length - 1]
    if (!grupo || grupo.chave !== chave) {
      grupo = {
        chave,
        prova: Boolean(ex.prova),
        aula: ex.aula ?? null,
        // Tinha aula, mas ela não está mais na trilha.
        aulaForaDoAr: Boolean(ex.aula_id) && !ex.aula,
        exercicios: [],
      }
      bloco.grupos.push(grupo)
    }
    grupo.exercicios.push(ex)
  }

  return (
    <LayoutAluno
      titulo="Exercícios"
      sub={
        resumo?.pendentes > 0
          ? `${resumo.pendentes} pra fazer`
          : resumo?.total > 0
            ? 'você respondeu todos os que estão abertos'
            : undefined
      }
    >
      {erro && (
        <div className="recado-erro" role="alert">
          <Icone nome="atencao" tamanho={18} />
          <span>{erro}</span>
        </div>
      )}

      {lista.length === 0 && (
        <section className="card">
          <div className="card__body">
            <p className="admin-vazio" style={{ padding: '26px 10px' }}>
              Seu curso ainda não tem exercícios.
              <br />
              Quando o professor publicar um, ele aparece aqui.
            </p>
          </div>
        </section>
      )}

      {porModulo.map((bloco) => (
        <section className="card" key={bloco.modulo.id}>
          <div className="card__head">
            <span className="card__title">
              Módulo {bloco.modulo.numero} — {bloco.modulo.titulo}
            </span>
          </div>

          <div>
            {bloco.grupos.map((grupo) => (
              // ⚠️ Fragment e NÃO uma <div> por grupo: quem tira a
              // borda da última linha da lista é o `.item:last-child`.
              // Uma div por grupo faria o último exercício de CADA
              // aula virar "último filho" e perder a borda no meio da
              // lista. O fragmento não cria elemento no HTML.
              <Fragment key={grupo.chave ?? 'revisao-do-modulo'}>
                <div className="grupo-aula">
                  <span className="grupo-aula__r">
                    {grupo.prova ? 'Prova' : grupo.aula ? 'Aula' : grupo.aulaForaDoAr ? 'Aula' : 'Revisão'}
                  </span>
                  <span className="grupo-aula__t">
                    {grupo.prova
                      ? 'Prova do minicurso'
                      : grupo.aula
                        ? grupo.aula.titulo
                        : grupo.aulaForaDoAr
                          ? 'Aula fora do ar'
                          : 'Revisão do módulo'}
                  </span>
                  {grupo.prova && (
                    <span className="grupo-aula__s">nota mínima 6 · vale certificado</span>
                  )}

                  {/* A disciplina só aparece quando existe: módulo
                      antigo tem as aulas soltas, e um "·" sozinho
                      no fim da linha só faria procurar o que sumiu. */}
                  {grupo.aula?.disciplina && (
                    <span className="grupo-aula__s">{grupo.aula.disciplina}</span>
                  )}

                  {!grupo.aula && !grupo.prova && (
                    <span className="grupo-aula__s">
                      {grupo.aulaForaDoAr
                        ? 'a aula saiu do ar — fale com a coordenação'
                        : 'não é de nenhuma aula'}
                    </span>
                  )}
                </div>

                {grupo.exercicios.map((ex) => (
                  <ItemDeExercicio
                    key={ex.id}
                    exercicio={ex}
                    aoAbrir={() => navegar('/exercicio/' + ex.id)}
                  />
                ))}
              </Fragment>
            ))}
          </div>
        </section>
      ))}
    </LayoutAluno>
  )
}

function ItemDeExercicio({ exercicio: ex, aoAbrir }) {
  const respondido = ex.minha_melhor_nota !== null

  // ⚠️ Regra da direção desde 27/08/2026: 2 tentativas por
  // exercício. Quando acabam, o item deixa de ser clicável — do
  // mesmo jeito que um exercício trancado — e o motivo fica
  // escrito. Um botão que leva a um erro é pior que um botão que
  // não está lá.
  //
  // O `pode_refazer` vem do servidor pronto: quem decide é ele, e
  // esta tela só obedece. (`tentativas_max` 0 = sem limite, que é
  // o que os exercícios antigos guardavam.)
  const acabou = respondido && ex.pode_refazer === false

  if (acabou) {
    return (
      <div className="item item--travado">
        <span className="item__icone item__icone--ok">
          <Icone nome="check" tamanho={18} />
        </span>
        <div style={{ minWidth: 0 }}>
          <div className="item__t">{ex.titulo}</div>
          <div className="item__s">
            Você usou suas {ex.tentativas_max} tentativas · sua nota:{' '}
            {formatarNota(ex.minha_melhor_nota)} de {formatarNota(ex.nota_maxima)}
          </div>
        </div>
      </div>
    )
  }

  // Trancado não é clicável — e o motivo fica escrito, não é só o
  // cadeado. "Está trancado" sem dizer por quê vira reclamação na
  // secretaria.
  if (!ex.liberado) {
    return (
      <div className="item item--travado">
        <span className="item__icone">
          <Icone nome="cadeado" tamanho={18} />
        </span>
        <div style={{ minWidth: 0 }}>
          <div className="item__t">{ex.titulo}</div>
          <div className="item__s">{ex.motivo ?? 'Ainda não liberado.'}</div>
        </div>
      </div>
    )
  }

  return (
    <button className="item item--clicavel" onClick={aoAbrir}>
      <span className={'item__icone' + (respondido ? ' item__icone--ok' : '')}>
        <Icone nome={respondido ? 'check' : 'exercicio'} tamanho={18} />
      </span>

      <div style={{ minWidth: 0 }}>
        <div className="item__t">{ex.titulo}</div>
        <div className="item__s">
          {ex.total_questoes} {ex.total_questoes === 1 ? 'pergunta' : 'perguntas'}
          {respondido
            ? ` · você tirou ${formatarNota(ex.minha_melhor_nota)} de ${formatarNota(ex.nota_maxima)}`
            : ` · vale até ${formatarNota(ex.nota_maxima)}`}
          {/* Quantas sobram, dito ANTES do clique. Com só 2
              chances, o aluno tem que poder escolher a hora. */}
          {respondido && ex.tentativas_max > 0 && (
            <> · resta {ex.tentativas_max - ex.minhas_tentativas} de {ex.tentativas_max}</>
          )}
        </div>
      </div>

      <span className={'etiqueta' + (respondido ? ' etiqueta--ok' : '')}>
        {respondido ? 'refazer' : 'fazer'}
      </span>
    </button>
  )
}

// 7 vira "7", 7.5 vira "7,5" — como se escreve nota no Brasil.
export function formatarNota(n) {
  if (n === null || n === undefined) return '—'
  return String(Math.round(n * 10) / 10).replace('.', ',')
}
