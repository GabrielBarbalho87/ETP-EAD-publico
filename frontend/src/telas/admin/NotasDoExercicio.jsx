// ============================================================
// NotasDoExercicio.jsx — COMO A TURMA FOI NUM EXERCÍCIO.
//
// A LISTA DA TURMA — um aluno por linha, com a MELHOR nota. O
// aluno pode refazer (2 vezes, decisão da direção), então a nota
// que vale é a melhor.
//
// 📌 01/09/2026c — SAIU DAQUI O "ONDE A TURMA ERROU", o quadro de
// acerto por pergunta que ficava acima desta lista. Pedido dela.
// O servidor também parou de calcular — ver `exercicios_notas`.
// Nada foi apagado do banco: as respostas continuam guardadas.
//
// 👉 Para ver a nota da TURMA por módulo e por disciplina, o lugar
// é a tela nova `RelatorioDeNotas.jsx`. Esta aqui continua sendo
// sobre UM exercício.
// ============================================================

import { useEffect, useState } from 'react'
import { useParams, useNavigate } from 'react-router-dom'
import { api } from '../../lib/api'
import { LayoutAdmin } from '../../componentes/LayoutAdmin'
import { Icone } from '../../componentes/Icone'
import '../../estilos/admin-notas.css'

export function NotasDoExercicio() {
  const { id } = useParams()
  const navegar = useNavigate()

  const [dados, setDados] = useState(null)
  const [carregando, setCarregando] = useState(true)
  const [erro, setErro] = useState('')

  // O que foi digitado na busca da turma (01/09/2026e).
  const [busca, setBusca] = useState('')

  useEffect(() => {
    let cancelado = false
    setCarregando(true)

    api
      .get('/exercicios/' + id + '/notas')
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
  }, [id])

  if (carregando) {
    return (
      <LayoutAdmin titulo="Notas">
        <div className="carregando-centro">
          <span className="girando" />
        </div>
      </LayoutAdmin>
    )
  }

  const alunos = dados?.alunos ?? []
  const exercicio = dados?.exercicio ?? null

  // 📌 01/09/2026e — A BUSCA, a pedido dela.
  //
  // 🔑 POR QUE ELA FAZ FALTA JUSTO AQUI: esta lista sai ordenada
  // por NOTA (é o que o professor quer ver de relance). Ótimo pra
  // saber como a turma foi — péssimo pra achar UMA pessoa, porque
  // a posição dela depende da nota que tirou, que é justamente o
  // que ninguém sabe antes de procurar.
  //
  // A filtragem é AQUI, não no servidor: a lista inteira já veio
  // com a tela. Ir ao servidor a cada letra digitada só
  // acrescentaria espera.
  const achados = filtrar(alunos, busca)
  const notaMaxima = exercicio?.nota_maxima ?? 10

  // A média da turma, calculada com a melhor nota de cada um.
  const comNota = alunos.filter((a) => a.melhor_nota !== null)
  const media =
    comNota.length > 0
      ? comNota.reduce((soma, a) => soma + a.melhor_nota, 0) / comNota.length
      : null

  const acoes = (
    <button className="btn btn--outline btn--sm" onClick={() => navegar('/exercicio/' + id)}>
      <Icone nome="lapis" tamanho={16} />
      Editar o exercício
    </button>
  )

  return (
    <LayoutAdmin titulo={dados?.exercicio?.titulo ?? 'Notas'} caminho="Notas" acoes={acoes}>
      <button
        className="btn btn--outline btn--sm"
        style={{ alignSelf: 'flex-start' }}
        onClick={() => navegar('/notas')}
      >
        <Icone nome="voltar" tamanho={16} />
        Todos os exercícios
      </button>

      {erro && (
        <div className="recado-erro" role="alert">
          <Icone nome="atencao" tamanho={18} />
          <span>{erro}</span>
        </div>
      )}

      {/* ---------- O resumo ---------- */}
      <div className="notas-resumo">
        <div className="notas-numero">
          <span className="notas-numero__n">{alunos.length}</span>
          <span className="notas-numero__r">
            {alunos.length === 1 ? 'aluno respondeu' : 'alunos responderam'}
          </span>
        </div>

        <div className="notas-numero">
          <span className="notas-numero__n">
            {media !== null ? formatarNota(media) : '—'}
          </span>
          <span className="notas-numero__r">média da turma (de {formatarNota(notaMaxima)})</span>
        </div>
      </div>

      {/* ---------- 2. A turma ---------- */}
      <section className="card">
        <div className="card__head">
          <span className="card__title">A turma</span>
        </div>

        <div>
          {alunos.length === 0 ? (
            <p className="admin-vazio">
              Ninguém respondeu este exercício ainda.
              <br />
              Assim que o primeiro aluno responder, a nota dele aparece aqui.
            </p>
          ) : (
            <>
              <div className="notas-busca">
                <Icone nome="busca" tamanho={18} />
                <input
                  className="input"
                  value={busca}
                  onChange={(e) => setBusca(e.target.value)}
                  placeholder="Localizar aluno por nome ou matrícula"
                  aria-label="Localizar aluno por nome ou matrícula"
                />
                {/* Some quando não há nada digitado: um "x" sempre
                    visível vira mais um botão pra ignorar. */}
                {busca !== '' && (
                  <button
                    className="acao"
                    onClick={() => setBusca('')}
                    title="Limpar a busca"
                    aria-label="Limpar a busca"
                  >
                    <Icone nome="x" tamanho={16} />
                  </button>
                )}
              </div>

              {/* Enquanto filtra, dizer de quantos estamos falando.
                  Sem isto, uma lista curta parece a turma inteira e
                  alguém conclui que "só 3 responderam". */}
              {busca !== '' && (
                <div className="notas-achados">
                  {achados.length === 0
                    ? 'Nenhum aluno com esse nome ou matrícula'
                    : `${achados.length} de ${alunos.length} aluno(s)`}
                </div>
              )}

              <div className="linha linha--cab" style={{ gridTemplateColumns: '1fr 90px 90px 110px' }}>
                <div>Aluno</div>
                <div>Nota</div>
                <div>Tentativas</div>
                <div>Última vez</div>
              </div>

              {achados.map((a) => (
                <div
                  className="linha"
                  style={{ gridTemplateColumns: '1fr 90px 90px 110px' }}
                  key={a.matricula}
                >
                  <div style={{ minWidth: 0 }}>
                    <div className="linha__t">{a.nome || 'Aluno ' + a.matricula}</div>
                    <div className="linha__s">matrícula {a.matricula}</div>
                  </div>

                  <div
                    className={'medidor-pct ' + classeDaNota(a.melhor_nota, notaMaxima)}
                    style={{ width: 'auto', textAlign: 'left' }}
                  >
                    {a.melhor_nota === null ? '—' : formatarNota(a.melhor_nota)}
                  </div>

                  <div className="linha__s" style={{ fontFamily: 'var(--mono)' }}>
                    {a.tentativas}
                  </div>

                  <div className="linha__s">{formatarData(a.ultima_vez)}</div>
                </div>
              ))}
            </>
          )}
        </div>
      </section>
    </LayoutAdmin>
  )
}

// 7 vira "7", 7.5 vira "7,5" — vírgula, como se escreve boletim
// no Brasil.
function formatarNota(n) {
  const numero = Math.round(n * 10) / 10
  return String(numero).replace('.', ',')
}

// "2026-08-18 14:32:05" vira "18/08 14:32".
// Sem new Date() de propósito: o navegador leria esse texto como
// horário de Londres e, à noite, mostraria o dia errado aqui.
function formatarData(texto) {
  if (!texto) return '—'
  const [data, hora = ''] = String(texto).split(' ')
  const [, mes, dia] = data.split('-')
  return dia && mes ? `${dia}/${mes} ${hora.slice(0, 5)}` : texto
}

// A cor é REFORÇO, nunca a informação sozinha: o número em % está
// sempre escrito do lado, pra quem não distingue verde de vermelho.
function classeDaTaxa(taxa) {
  if (taxa === null) return ''
  if (taxa >= 70) return 'pct--alto'
  if (taxa >= 50) return 'pct--medio'
  return 'pct--baixo'
}

// ------------------------------------------------------------
// filtrar — acha o aluno pelo NOME ou pela MATRÍCULA.
//
// 🔑 SEM ACENTO E SEM MAIÚSCULA, dos dois lados. Num sistema
// brasileiro isso não é capricho: quem digita "jose" não acha
// "José", quem digita "adrielly" não acha "Adrielly", e a pessoa
// conclui que o aluno não respondeu o exercício. O `normalize
// ('NFD')` separa a letra do acento e o `replace` joga o acento
// fora — "José" e "Jose" viram a mesma coisa.
//
// A matrícula entra na mesma busca de propósito: a secretaria tem
// ora o nome, ora o número à mão, e obrigá-la a escolher um campo
// antes de digitar seria uma regra a mais pra decorar.
// ------------------------------------------------------------
function semAcento(texto) {
  return String(texto ?? '')
    .normalize('NFD')
    // ̀-ͯ é a faixa dos acentos soltos que o NFD produz.
    // Escrito escapado de propósito: com os acentos literais aqui,
    // o regex depende da codificação com que o arquivo foi salvo.
    .replace(/[\u0300-\u036f]/g, '')
    .toLowerCase()
    .trim()
}

function filtrar(alunos, busca) {
  const alvo = semAcento(busca)
  if (alvo === '') return alunos

  return alunos.filter(
    (a) => semAcento(a.nome).includes(alvo) || semAcento(a.matricula).includes(alvo)
  )
}

// 📌 `corDaTaxa` saiu em 01/09/2026c junto com o "onde a turma
// errou": ela só pintava a barrinha daquele quadro.
// `classeDaTaxa` FICOU — a nota de cada aluno na lista ainda usa
// ela, através de `classeDaNota`.
function classeDaNota(nota, maxima) {
  if (nota === null || !maxima) return ''
  return classeDaTaxa(Math.round((nota * 100) / maxima))
}
