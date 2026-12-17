// ============================================================
// Perfil.jsx — A ABA "PERFIL" DO ALUNO.
//
// Três coisas, nesta ordem:
//   1. quem ele é (nome, matrícula, unidade, curso) — serve pra
//      ele conferir que entrou na conta certa;
//   2. onde fica a senha dele (não é mais aqui — ver o comentário
//      da seção lá embaixo);
//   3. sair.
//
// ⚠️ Os dados NÃO são editáveis aqui, e isso é de propósito: nome,
// matrícula e curso moram no Sponte, que é o sistema da
// secretaria. Se o aluno pudesse mudar por aqui, os dois sistemas
// discordariam no dia seguinte. Por isso a tela diz, em vez de
// esconder, que quem corrige isso é a secretaria.
// ============================================================

import { useNavigate } from 'react-router-dom'
import { useSessao } from '../../lib/sessao'
import { LayoutAluno } from '../../componentes/LayoutAluno'
import { Icone } from '../../componentes/Icone'
import '../../estilos/aluno-perfil.css'

export function Perfil() {
  const { usuario, sair } = useSessao()
  const navegar = useNavigate()

  // Sair daqui e deixar o endereço em "/perfil" funciona (qualquer
  // endereço sem crachá cai na tela de entrada do aluno), mas
  // deixa a barra do navegador dizendo uma coisa e a tela
  // mostrando outra. Manda pra "/" e pronto.
  function aoSair() {
    sair()
    navegar('/', { replace: true })
  }

  return (
    <LayoutAluno titulo="Meu perfil" sub={usuario?.unidade}>
      {/* ---------- QUEM SOU EU ---------- */}
      <section className="card">
        <div className="card__body perfil-cabeca">
          <div className="perfil-avatar">{iniciais(usuario?.nome)}</div>
          <div style={{ minWidth: 0 }}>
            <div className="perfil-nome">{usuario?.nome}</div>
            <div className="perfil-curso">{usuario?.curso ?? 'Curso não identificado'}</div>
          </div>
        </div>

        <div>
          <Dado rotulo="Matrícula" valor={usuario?.matricula} mono />
          <Dado rotulo="Unidade" valor={usuario?.unidade} />
          <Dado rotulo="Curso" valor={usuario?.curso ?? '—'} />
        </div>

        <div className="card__body">
          <span className="dica">
            Nome, matrícula e curso vêm da secretaria. Se algo aqui estiver errado, fale com ela —
            corrigindo lá, muda aqui sozinho.
          </span>
        </div>
      </section>

      {/* ---------- A SENHA ----------
          ⚠️ Aqui existia um formulário de trocar senha. Saiu em
          27/08/2026, junto com o login próprio deste sistema.

          🔑 O MOTIVO: o aluno tinha DUAS senhas, uma aqui e uma no
          Minhas Apostilas, e trocar uma não mexia na outra — sem
          nenhum aviso na tela. Agora a senha é uma só, a de lá.
          Deixar o formulário seria pior que tirar: ele trocaria
          uma senha que não abre mais nada, e depois reclamaria que
          "trocou a senha e não entra". */}
      <section className="card">
        <div className="card__head">
          <span className="card__title">Minha senha</span>
        </div>

        <div className="card__body">
          <span className="dica">
            Sua senha é a mesma do Minhas Apostilas — é por lá que você entra nas aulas.
            Para trocá-la, abra o Minhas Apostilas e vá em Perfil.
          </span>
        </div>
      </section>

      {/* ---------- SAIR ---------- */}
      <button className="btn btn--outline btn--bloco perfil-sair" onClick={aoSair}>
        <Icone nome="sair" tamanho={18} />
        Sair da minha conta
      </button>
    </LayoutAluno>
  )
}

function Dado({ rotulo, valor, mono = false }) {
  return (
    <div className="perfil-dado">
      <span className="perfil-dado__r">{rotulo}</span>
      <span className="perfil-dado__v" style={mono ? { fontFamily: 'var(--mono)' } : undefined}>
        {valor ?? '—'}
      </span>
    </div>
  )
}

// "Maria Souza" vira "MS".
function iniciais(nome) {
  return (nome || '?')
    .split(' ')
    .filter(Boolean)
    .slice(0, 2)
    .map((p) => p[0])
    .join('')
    .toUpperCase()
}
