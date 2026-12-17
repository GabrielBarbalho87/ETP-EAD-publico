// ============================================================
// Curso.jsx — A TELA INICIAL DO ALUNO.
//
// É a tela que ele abre todo dia. Ela responde, nesta ordem, as
// três perguntas que ele tem na cabeça:
//   1. quanto já andei?          → a barrinha de progresso
//   2. onde eu parei?            → o botão "Continuar"
//   3. o que vem depois?         → a trilha, módulo por módulo
//
// Os dados vêm todos de uma vez do GET /aluno/curso. Quem decide
// o que está trancado é o SERVIDOR (a lib Trilha.php) — esta tela
// só desenha o que ele mandou. Isso é de propósito: se a regra
// morasse nos dois lugares, um dia elas discordariam e a tela
// mostraria cadeado numa aula que abre (ou o contrário).
// ============================================================

import { useEffect, useState } from 'react'
import { useNavigate, useSearchParams } from 'react-router-dom'
import { api } from '../../lib/api'
import { useSessao } from '../../lib/sessao'
import { LayoutAluno } from '../../componentes/LayoutAluno'
import { Icone } from '../../componentes/Icone'
// ⚠️ Os cartões de módulo + a trilha saíram DAQUI e viraram
// componente em 26/08/2026, porque a tela de assistir passou a
// mostrar a mesma trilha na lateral. Duas cópias divergiriam.
import { TrilhaDoCurso } from '../../componentes/TrilhaDoCurso'
// 📌 25/11/2026 — a prova e o certificado do minicurso.
import { CartaoDaProva } from '../../componentes/ProvaDoMinicurso'
import '../../estilos/aluno-modulos.css'
// 📌 17/11/2026 — a logo branca de fundo na capa, igual às apostilas.
import logoEtpBranca from '../../assets/logo-etp-white.png'

// ------------------------------------------------------------
// 📌 06/11/2026 — A ABA "AULAS" PASSOU A ABRIR EM DOIS NÍVEIS,
// igual à tela de Apostilas do Minhas Apostilas.
//   Nível 1: os MÓDULOS, como cartões (número grande na capa azul).
//   Nível 2: ao clicar num módulo, a trilha de aulas DAQUELE módulo,
//            exatamente como ela já aparecia antes desta data.
//
// 🔑 O módulo aberto fica no endereço (?modulo=ID). Assim, quando
// o aluno abre uma aula e aperta "voltar", ele cai de novo DENTRO
// do módulo — e não lá na lista de cartões, tendo que achar tudo
// outra vez.
// ------------------------------------------------------------
export function Curso() {
  const { usuario } = useSessao()
  const navegar = useNavigate()
  const [parametros, setParametros] = useSearchParams()
  const moduloAbertoId = parametros.get('modulo')

  const [dados, setDados] = useState(null)
  const [erro, setErro] = useState('')
  const [carregando, setCarregando] = useState(true)

  useEffect(() => {
    let cancelado = false

    api
      .get('/aluno/curso')
      .then((resposta) => {
        if (!cancelado) setDados(resposta)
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

  // ---- Enquanto busca ----
  if (carregando) {
    return (
      <LayoutAluno titulo="Minhas aulas">
        <div className="carregando-centro">
          <span className="girando" />
          <span className="so-leitor">Carregando suas aulas…</span>
        </div>
      </LayoutAluno>
    )
  }

  // ---- Se deu errado ----
  if (erro) {
    return (
      <LayoutAluno titulo="Minhas aulas">
        <div className="recado-erro" role="alert">
          <Icone nome="atencao" tamanho={18} />
          <span>{erro}</span>
        </div>
      </LayoutAluno>
    )
  }

  // ---- Curso ainda sem aulas cadastradas ----
  // Não é erro do aluno nem bug: é conteúdo que a escola ainda
  // não montou. Por isso a mensagem diz o que FAZER.
  if (!dados?.curso) {
    return (
      <LayoutAluno titulo="Minhas aulas" sub={usuario.unidade}>
        <div className="card">
          <div className="card__body">
            <p className="aviso-vazio" style={{ padding: '20px 0' }}>
              {dados?.aviso ?? 'Seu curso ainda não tem aulas disponíveis.'}
            </p>
          </div>
        </div>
      </LayoutAluno>
    )
  }

  const { curso, progresso, onde_parei: ondeParei, modulos } = dados
  // 📌 17/11/2026 — os minicursos vêm numa lista à parte (livres e
  // fora do progresso). `?? []` cobre o servidor antigo, sem a lista.
  const minicursos = dados.minicursos ?? []
  // 📌 08/12/2026 — aluno com mais de um curso vigente: os módulos
  // comuns dos outros cursos vêm aqui, cada bloco com o nome do curso.
  const outrosCursos = dados.outros_cursos ?? []
  const modulosDosOutros = outrosCursos.flatMap((c) => c.modulos ?? [])

  const sub = `${usuario.unidade} · ${progresso.aulas_feitas} de ${progresso.aulas_total} aulas`

  // Um ?modulo= que não existe mais (módulo apagado, link velho)
  // cai na lista de cartões em vez de mostrar uma tela vazia.
  // O minicurso abre pelo mesmo ?modulo=, então procura nas duas.
  const moduloAberto =
    moduloAbertoId !== null
      ? ([...modulos, ...modulosDosOutros, ...minicursos].find((m) => String(m.id) === moduloAbertoId) ?? null)
      : null

  const abrirModulo = (id) => {
    setParametros({ modulo: String(id) })
    window.scrollTo(0, 0)
  }
  const voltarAosModulos = () => {
    setParametros({})
    window.scrollTo(0, 0)
  }

  // ============================================================
  // NÍVEL 2 — as aulas do módulo escolhido (o desenho de sempre)
  // ============================================================
  if (moduloAberto) {
    return (
      <LayoutAluno titulo={curso.nome} sub={sub}>
        <div className="modulo-aberto__topo">
          <button type="button" className="btn btn--outline btn--sm" onClick={voltarAosModulos}>
            <Icone nome="voltar" tamanho={14} />
            {moduloAberto.minicurso ? 'Voltar' : 'Voltar aos módulos'}
          </button>
        </div>

        <TrilhaDoCurso
          modulos={[moduloAberto]}
          aoAbrirAula={(id) => navegar('/aula/' + id)}
          aoAbrirExercicio={(id) => navegar('/exercicio/' + id)}
        />

        {/* 📌 25/11/2026 — a prova do minicurso e o certificado vêm
            DEPOIS das aulas: é a ordem em que o aluno faz (assiste
            tudo, depois a prova). Minicurso sem prova não mostra nada. */}
        {moduloAberto.minicurso && moduloAberto.certificado && (
          <CartaoDaProva
            minicurso={moduloAberto}
            aoFazerProva={(id) => navegar('/exercicio/' + id)}
          />
        )}
      </LayoutAluno>
    )
  }

  // ============================================================
  // NÍVEL 1 — progresso + os cartões de módulo
  // ============================================================
  return (
    <LayoutAluno titulo={curso.nome} sub={sub}>
      {/* ---------- Progresso + "continuar de onde parou" ---------- */}
      <div className="card">
        <div className="card__body" style={{ display: 'grid', gap: 12 }}>
          <div className="progresso-linha">
            <span>Seu progresso</span>
            <span>{progresso.porcentagem}%</span>
          </div>

          <div
            className="barra"
            // O leitor de tela anuncia "40 por cento" em vez de
            // ficar mudo — a barra é uma imagem, sozinha ela não
            // diz nada.
            role="progressbar"
            aria-valuenow={progresso.porcentagem}
            aria-valuemin={0}
            aria-valuemax={100}
            aria-label="Progresso no curso"
          >
            <div
              className={
                'barra__fill' + (progresso.porcentagem >= 100 ? ' barra__fill--full' : '')
              }
              style={{ width: progresso.porcentagem + '%' }}
            />
          </div>

          {ondeParei ? (
            <button
              className="btn btn--accent btn--bloco"
              onClick={() => navegar('/aula/' + ondeParei.aula_id)}
            >
              <Icone nome="play" tamanho={16} />
              Continuar
            </button>
          ) : (
            <p className="dica" style={{ margin: 0 }}>
              {/* 📌 23/11/2026 — curso sem aula nenhuma dizia
                  "Parabéns" com 0%. */}
              {progresso.aulas_total > 0
                ? 'Você assistiu todas as aulas disponíveis. Parabéns!'
                : 'Ainda não há aulas disponíveis.'}
            </p>
          )}

          {ondeParei && (
            <p className="dica" style={{ margin: 0 }}>
              {ondeParei.modulo_titulo} · {ondeParei.aula_titulo}
              {ondeParei.posicao_seg > 0 && (
                <> — você parou em {formatarTempo(ondeParei.posicao_seg)}</>
              )}
            </p>
          )}
        </div>
      </div>

      {/* ---------- Os módulos ---------- */}
      {modulos.length === 0 && minicursos.length === 0 && modulosDosOutros.length === 0 && (
        <p className="aviso-vazio">Este curso ainda não tem módulos cadastrados.</p>
      )}

      {modulos.length > 0 && (
        <>
          {/* 📌 17/11/2026 — o nome do curso em cima dos módulos, no
              mesmo desenho do título "Minicursos" lá embaixo. */}
          <h2 className="minicursos-titulo modulos-titulo">{curso.nome}</h2>
          <p className="modulos-dica">Escolha um módulo para ver as aulas.</p>
          <div className="modulos-grade">
            {modulos.map((m) => (
              <CartaoDeModulo key={m.id} modulo={m} aoAbrir={() => abrirModulo(m.id)} />
            ))}
          </div>
        </>
      )}

      {/* ---------- Os outros cursos do aluno (08/12/2026) ---------- */}
      {outrosCursos.map((c) => (
        <div key={c.curso.id}>
          <h2 className="minicursos-titulo">{c.curso.nome}</h2>
          <div className="modulos-grade">
            {c.modulos.map((m) => (
              <CartaoDeModulo key={m.id} modulo={m} aoAbrir={() => abrirModulo(m.id)} />
            ))}
          </div>
        </div>
      ))}

      {/* ---------- Os minicursos (17/11/2026) ----------
          Separados dos módulos, num bloco próprio embaixo. São
          livres: abrem na hora e não contam no progresso acima. */}
      {minicursos.length > 0 && (
        <>
          <h2 className="minicursos-titulo">Minicursos</h2>
          <div className="modulos-grade">
            {minicursos.map((m) => (
              <CartaoDeModulo key={m.id} modulo={m} aoAbrir={() => abrirModulo(m.id)} />
            ))}
          </div>
        </>
      )}
    </LayoutAluno>
  )
}

// ============================================================
// O CARTÃO DE UM MÓDULO — cópia do desenho do Minhas Apostilas
// (capa azul com o número grande, nome, resumo e rodapé).
//
// ⚠️ O módulo TRANCADO continua clicável: lá dentro aparece o
// cadeado com o MOTIVO escrito, que é o que o aluno precisa ler.
// Quem decide o que abre segue sendo o servidor (lib/Trilha.php).
// ============================================================
function CartaoDeModulo({ modulo, aoAbrir }) {
  const travado = !modulo.liberado
  const disciplinas = modulo.disciplinas ?? []
  const total = modulo.total_aulas ?? 0
  const feitas = modulo.aulas_feitas ?? 0

  let resumo
  if (disciplinas.length > 0) {
    resumo = `${disciplinas.length} ${disciplinas.length === 1 ? 'disciplina' : 'disciplinas'}`
  } else if (total === 0) {
    resumo = 'Sem aulas ainda'
  } else {
    resumo = `${total} ${total === 1 ? 'aula' : 'aulas'}`
  }

  let selo
  // 📌 25/11/2026 — minicurso com prova: o resultado manda no selo.
  const estadoDaProva = modulo.certificado?.estado
  if (estadoDaProva === 'aprovado') {
    selo = (
      <span className="selo-mod selo-mod--feito">
        <Icone nome="certificado" tamanho={11} />
        Certificado
      </span>
    )
  } else if (travado) {
    selo = (
      <span className="selo-mod selo-mod--travado">
        <Icone nome="cadeado" tamanho={11} />
        Bloqueado
      </span>
    )
  } else if (modulo.concluido && total > 0) {
    selo = (
      <span className="selo-mod selo-mod--feito">
        <Icone nome="check" tamanho={11} />
        Concluído
      </span>
    )
  } else if (feitas > 0) {
    selo = (
      <span className="selo-mod selo-mod--andando">
        {feitas}/{total} aulas
      </span>
    )
  } else {
    selo = <span className="selo-mod">Abrir</span>
  }

  return (
    <button
      type="button"
      className={'cartao-mod' + (travado ? ' cartao-mod--travado' : '')}
      onClick={aoAbrir}
    >
      {/* Minicurso não tem número: a capa diz MINICURSO no lugar. */}
      <span className="cartao-mod__capa">
        <img src={logoEtpBranca} alt="" className="cartao-mod__logo" />
        {modulo.minicurso ? (
          <span className="cartao-mod__numero cartao-mod__numero--palavra">Minicurso</span>
        ) : (
          <>
            <span className="cartao-mod__rotulo">Módulo</span>
            <span className="cartao-mod__numero">{modulo.numero}</span>
          </>
        )}
      </span>
      <span className="cartao-mod__corpo">
        <span className="cartao-mod__titulo">{modulo.titulo}</span>
        <span className="cartao-mod__resumo">{resumo}</span>
      </span>
      <span className="cartao-mod__pe">
        <span className="cartao-mod__conta">
          <Icone nome="aula" tamanho={14} />
          {total} {total === 1 ? 'aula' : 'aulas'}
        </span>
        {selo}
      </span>
    </button>
  )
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
