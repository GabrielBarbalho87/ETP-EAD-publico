// ============================================================
// App.jsx — O PORTEIRO DO PRÉDIO.
//
// Ele decide QUAL parte do sistema aparece:
//   - ninguém logado           → tela de login
//   - entrou como aluno        → as telas do aluno
//   - entrou como escola/admin → o painel da escola
//
// 🔒 Repare que aluno e admin são mundos SEPARADOS aqui dentro.
// Não é o menu que muda: são conjuntos de telas diferentes. Um
// aluno não tem como cair, nem por engano nem digitando o
// endereço na mão, numa tela de cadastro.
//
// (E mesmo que caísse: o servidor confere o crachá de novo em
// todo pedido. Esconder a tela é conforto, não é a tranca.)
// ============================================================

import { BrowserRouter, Routes, Route, Navigate, useLocation } from 'react-router-dom'
import { useEffect, useState } from 'react'
import { ProvedorDeSessao, useSessao } from './lib/sessao'
import { api, lerUnidadeEscolhida, definirUnidadeEscolhida } from './lib/api'
import { SpriteDeIcones } from './componentes/Icone'
import { Login } from './telas/Login'
import { EntradaPeloMinhasApostilas } from './telas/EntradaPeloMinhasApostilas'
import { EntrarPorPasse } from './telas/EntrarPorPasse'
import { ConferirCertificado } from './telas/ConferirCertificado'
import { Certificados } from './telas/admin/Certificados'
import { Inicio } from './telas/aluno/Inicio'
import { Curso } from './telas/aluno/Curso'
import { Exercicios } from './telas/aluno/Exercicios'
import { Notas as NotasDoAluno } from './telas/aluno/Notas'
import { Perfil } from './telas/aluno/Perfil'
import { DuvidasDoAluno } from './telas/aluno/Duvidas'
import { Aula } from './telas/aluno/Aula'
import { Exercicio } from './telas/aluno/Exercicio'
import { Cursos } from './telas/admin/Cursos'
import { CursoModulos } from './telas/admin/CursoModulos'
import { MontarExercicio } from './telas/admin/MontarExercicio'
import { BancoDeQuestoes } from './telas/admin/BancoDeQuestoes'
import { Notas } from './telas/admin/Notas'
import { Acessos } from './telas/admin/Acessos'
import { Historico } from './telas/admin/Historico'
import { Alunos } from './telas/admin/Alunos'
import { Duvidas } from './telas/admin/Duvidas'
import { NotasDoExercicio } from './telas/admin/NotasDoExercicio'
import { RelatorioDeNotas } from './telas/admin/RelatorioDeNotas'

export function App() {
  return (
    <ProvedorDeSessao>
      {/* O depósito de desenhos dos ícones. Entra uma vez só, aqui
          no topo, e vale pro app inteiro. */}
      <SpriteDeIcones />

      <BrowserRouter>
        <Conteudo />
      </BrowserRouter>
    </ProvedorDeSessao>
  )
}

function Conteudo() {
  const { usuario, conferindo, ehAluno } = useSessao()
  const local = useLocation()

  // ----------------------------------------------------------
  // A CHEGADA PELO MINHAS APOSTILAS vem ANTES de tudo.
  //
  // Antes até da conferida do crachá guardado, e de propósito:
  // quem chega com um passe na mão está dizendo quem é AGORA. Se
  // essa tela ficasse depois, um aluno que usasse o computador
  // depois do colega cairia na conta do colega — que ainda está
  // com o crachá guardado no navegador do laboratório.
  //
  // Quem manda é o passe que acabou de chegar, não a sessão que
  // ficou de antes.
  // ----------------------------------------------------------
  if (local.pathname === '/entrar') {
    return <EntrarPorPasse />
  }

  // 📌 25/11/2026 — A CONFERÊNCIA DO CERTIFICADO é pública: quem abre
  // é a empresa que recebeu o papel do aluno, sem conta nenhuma. Vem
  // antes da conferida do crachá pra abrir igual, logado ou não.
  if (local.pathname === '/certificado' || local.pathname.startsWith('/certificado/')) {
    return (
      <Routes>
        <Route path="/certificado" element={<ConferirCertificado />} />
        <Route path="/certificado/:codigo" element={<ConferirCertificado />} />
      </Routes>
    )
  }

  // Enquanto o app confere o crachá guardado, mostra um aviso
  // discreto. Sem isso, quem já estava logado veria a tela de
  // login piscar por um instante antes de entrar — parece bug.
  if (conferindo) {
    return (
      <div
        style={{
          minHeight: '100vh',
          display: 'grid',
          placeItems: 'center',
          color: 'var(--navy)',
        }}
      >
        <span className="girando" />
        <span className="so-leitor">Carregando…</span>
      </div>
    )
  }

  // ----------------------------------------------------------
  // NINGUÉM LOGADO.
  //
  // ⚠️ MUDOU EM 27/08/2026: este sistema não tem mais login
  // próprio. Aluno e escola entram pelo Minhas Apostilas.
  //
  // Então quem chega aqui sem crachá cai numa tela que EXPLICA
  // isso e leva pra lá — porque o endereço daqui vai continuar
  // sendo digitado por um bom tempo (favorito antigo, link salvo).
  //
  // 🔒 A única exceção é "/admin/login": a CHAVE RESERVA do
  // super-admin, pra destravar o sistema se a ponte quebrar. Ela
  // não aparece em lugar nenhum do site — nem aqui, nem na tela de
  // baixo. Quem é da escola sabe o endereço.
  // ----------------------------------------------------------
  if (!usuario) {
    return (
      <Routes>
        <Route path="/admin/login" element={<Login />} />
        <Route path="*" element={<EntradaPeloMinhasApostilas />} />
      </Routes>
    )
  }

  // Logado. Daqui pra baixo, cada mundo com as suas telas.
  return ehAluno ? <MundoDoAluno /> : <MundoDaEscola />
}

// ------------------------------------------------------------
// Estes dois são os esqueletos. As telas de verdade entram aqui
// conforme forem sendo construídas.
// ------------------------------------------------------------

function MundoDoAluno() {
  return (
    <Routes>
      {/* 📌 23/11/2026 — o aluno entra direto em AULAS (pedido
          dela). A raiz só redireciona: o passe de entrada, o Perfil
          e endereços antigos mandam pra "/" e continuam funcionando. */}
      <Route path="/" element={<Navigate to="/curso" replace />} />

      {/* A trilha do curso — a tela de entrada do aluno. */}
      <Route path="/curso" element={<Curso />} />

      {/* A antiga tela "Início", agora "Resumo" no menu. */}
      <Route path="/resumo" element={<Inicio />} />

      <Route path="/aula/:id" element={<Aula />} />

      {/* As três abas de baixo. Elas existiam na barra desde o
          começo, mas não tinham tela por trás — clicar nelas caía
          no "*" aqui embaixo e voltava pra trilha. Era por isso
          que o aluno só enxergava as aulas. */}
      <Route path="/exercicios" element={<Exercicios />} />
      <Route path="/exercicio/:id" element={<Exercicio />} />
      <Route path="/notas" element={<NotasDoAluno />} />
      <Route path="/perfil" element={<Perfil />} />
      {/* 💬 Todas as dúvidas dele num lugar só (10/09/2026). */}
      <Route path="/duvidas" element={<DuvidasDoAluno />} />

      {/* Endereço que não existe volta pro começo, em vez de
          deixar a tela em branco. */}
      <Route path="*" element={<Navigate to="/curso" replace />} />
    </Routes>
  )
}

function MundoDaEscola() {
  const { usuario } = useSessao()

  // ---- A UNIDADE DO SUPER-ADMIN ----
  //
  // O super-admin não é preso a nenhuma unidade, e o servidor
  // recusa qualquer pedido sem saber em qual delas ele está
  // trabalhando. Antes existia uma tela perguntando "de qual
  // unidade você quer cuidar?" — ela saiu por decisão dela: o
  // seletor já vive no alto de toda tela do painel, e perguntar
  // duas vezes a mesma coisa é um clique a mais todo dia.
  //
  // Então o painel abre na PRIMEIRA unidade da lista e ele troca
  // lá em cima quando quiser.
  //
  // ⚠️ Isto tem que acontecer ANTES de qualquer tela montar. As
  // telas pedem os dados assim que nascem; se a unidade ainda não
  // estivesse escolhida, todas responderiam 400 e a primeira coisa
  // que ele veria seria um erro.
  // 📌 08/12/2026 — o coordenador também escolhe (entre as DELE). Se a
  // unidade guardada no navegador não é dele (outra conta usou este
  // computador), escolhe de novo.
  const ehCoordenador = usuario.adminRole === 'coordenador'
  const escolhida = lerUnidadeEscolhida()
  const precisaEscolher =
    (usuario.adminRole === 'super' && !escolhida) ||
    (ehCoordenador && !(usuario.unidades ?? []).some((u) => u.id === escolhida?.id))
  const [pronto, setPronto] = useState(!precisaEscolher)

  useEffect(() => {
    if (pronto) return

    let cancelado = false
    api
      .get('/unidades')
      .then((r) => {
        const primeira = (r.unidades ?? [])[0]
        if (primeira) definirUnidadeEscolhida(primeira)
      })
      // Se a lista falhar, segue mesmo assim: as telas mostram o
      // erro delas, que é mais honesto do que uma tela parada
      // carregando pra sempre.
      .catch(() => {})
      .finally(() => {
        if (!cancelado) setPronto(true)
      })

    return () => {
      cancelado = true
    }
  }, [pronto])

  if (!pronto) {
    return (
      <div style={{ minHeight: '100vh', display: 'grid', placeItems: 'center', color: 'var(--navy)' }}>
        <span className="girando" />
        <span className="so-leitor">Abrindo o painel…</span>
      </div>
    )
  }

  // 📌 08/12/2026 — COORDENADOR: só dúvidas, notas, relatório e
  // alunos (decisão dela). O servidor recusa o resto de qualquer jeito
  // (Auth::barrarCoordenador); aqui é pra ele nem cair numa tela que
  // só daria erro.
  if (ehCoordenador) {
    return (
      <Routes>
        <Route path="/duvidas" element={<Duvidas />} />
        <Route path="/notas" element={<Notas />} />
        <Route path="/notas/:id" element={<NotasDoExercicio />} />
        <Route path="/relatorio" element={<RelatorioDeNotas />} />
        <Route path="/alunos" element={<Alunos />} />
        <Route path="*" element={<Navigate to="/duvidas" replace />} />
      </Routes>
    )
  }

  return (
    <Routes>
      <Route path="/" element={<Cursos />} />
      <Route path="/curso/:id" element={<CursoModulos />} />

      {/* Montar o quiz: os dois endereços caem na MESMA tela. Com
          moduloId ela nasce vazia; com o id do exercício ela abre
          o que já existe. */}
      <Route path="/modulo/:moduloId/exercicio/novo" element={<MontarExercicio />} />
      {/* O banco de questões do módulo — de onde os exercícios sorteiam. */}
      <Route path="/modulo/:moduloId/banco" element={<BancoDeQuestoes />} />
      <Route path="/exercicio/:id" element={<MontarExercicio />} />

      <Route path="/notas" element={<Notas />} />
      <Route path="/notas/:id" element={<NotasDoExercicio />} />

      {/* O boletim da turma, por módulo e por disciplina, feito
          pra imprimir (01/09/2026c). */}
      <Route path="/relatorio" element={<RelatorioDeNotas />} />

      {/* O prazo de cada aluno (01/09/2026). */}
      <Route path="/alunos" element={<Alunos />} />
      {/* 💬 A fila de dúvidas (09/09/2026). Professor e coordenação
          entram na mesma tela — quem vê o quê é decidido pelo
          servidor, não escondendo rota. */}
      <Route path="/duvidas" element={<Duvidas />} />

      {/* 🎓 Os certificados emitidos e a assinatura (25/11/2026). */}
      <Route path="/certificados" element={<Certificados />} />

      <Route path="/acessos" element={<Acessos />} />
      {/* 📜 O histórico do painel (02/10/2026), só do super. */}
      <Route path="/historico" element={<Historico />} />

      <Route path="*" element={<Navigate to="/" replace />} />
    </Routes>
  )
}
