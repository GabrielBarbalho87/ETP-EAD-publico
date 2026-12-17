// ============================================================
// LayoutAluno.jsx — A MOLDURA DAS TELAS DO ALUNO.
//
// O cabeçalho e o menu são iguais em toda tela do aluno. Em vez
// de copiar isso em cada uma (e elas irem ficando diferentes com
// o tempo), a moldura mora aqui e cada tela só entrega o miolo.
//
// ⚠️ O MENU APARECE EM DOIS LUGARES, e não é enfeite:
//   • no CELULAR, barra embaixo — o polegar já está lá;
//   • no COMPUTADOR, faixa no cabeçalho — a barra de baixo some,
//     e sem isto o aluno ficava SEM navegação nenhuma no
//     computador (foi exatamente o que aconteceu: só a tela de
//     aulas era alcançável).
//
// Os dois usam a MESMA lista de itens, logo abaixo. Uma lista só
// é o que impede o celular e o computador terem menus diferentes.
// ============================================================

import { NavLink, useNavigate } from 'react-router-dom'
import { usarAvisoDeDuvidas, textoDaBolinha } from '../lib/avisos'
import { usarEnderecoDasApostilas } from '../lib/apostilas'
import { Icone } from './Icone'
import marcaEtp from '../assets/logo-etp-mark.png'
import '../estilos/aluno.css'

// 📌 23/11/2026 — ordem escolhida por ela. "Aulas" é a tela de
// entrada; a antiga "Início" virou "Resumo" e foi pro fim.
const ITENS = [
  { para: '/curso', icone: 'modulos', texto: 'Aulas' },
  { para: '/exercicios', icone: 'exercicio', texto: 'Exercícios' },
  { para: '/notas', icone: 'notas', texto: 'Notas' },
  // 💬 10/09/2026 — todas as dúvidas do aluno num lugar só. Nome
  // escolhido por ela: o mesmo do bloco da aula e do painel. O
  // `aviso` é o que acende a bolinha de resposta nova.
  { para: '/duvidas', icone: 'balao', texto: 'Dúvidas', aviso: true },
  { para: '/resumo', icone: 'curso', texto: 'Resumo' },
  { para: '/perfil', icone: 'perfil', texto: 'Perfil' },
]

// ============================================================
// 📌 02/09/2026 — O CAMINHO DE VOLTA PRO MINHAS APOSTILAS.
//
// Pedido dela: "do mesmo jeito que ao apertar o botão leva para o
// minhas aulas, eu quero um botão para voltar para o minhas
// apostilas quando estiver na plataforma EAD".
//
// 🔑 A VOLTA É MUITO MAIS SIMPLES QUE A IDA. Para vir pra cá, o
// Minhas Apostilas pede um passe de uso único ao servidor dele e
// redireciona — porque o EAD não conhece o aluno e não pode
// acreditar no navegador. Voltar não precisa de nada disso: a
// sessão do Minhas Apostilas continua viva no navegador do aluno,
// foi de lá que ele veio. É um link, e só.
//
// O endereço vem do SERVIDOR, pela rota `/onde-entrar` que já
// existia para a tela de "por onde eu entro". Assim ele aponta
// para o lugar certo em cada máquina — produção no servidor,
// localhost em quem desenvolve — sem ninguém ter que lembrar de
// trocar antes de publicar.
//
// Vazio = a ponte não está configurada, e aí o botão simplesmente
// não aparece. Melhor nenhum botão do que um que não leva a lugar
// nenhum.
// ============================================================

// 📌 10/09/2026 — a busca do endereço mudou-se para
// lib/apostilas.js: o painel da escola ganhou o mesmo botão e usa
// a mesma busca.

export function LayoutAluno({ titulo, sub, voltarPara, children, semNav = false }) {
  const navegar = useNavigate()
  const urlApostilas = usarEnderecoDasApostilas()

  // 🔔 Quantas respostas ele ainda não leu. Sem menu (a tela da
  // aula), não pergunta: não haveria onde mostrar.
  const novas = usarAvisoDeDuvidas(semNav ? null : '/aluno/duvidas/avisos', 'novas')

  return (
    <div className="aluno-tela">
      <header className="aluno-topo">
        {/* A seta de voltar só aparece quando existe um "atrás".
            Na tela inicial ela não faz sentido. */}
        {voltarPara && (
          <button
            className="aluno-topo__voltar"
            onClick={() => navegar(voltarPara)}
            // O ícone é um desenho: quem usa leitor de tela
            // precisa da palavra.
            aria-label="Voltar"
          >
            <Icone nome="voltar" tamanho={16} />
          </button>
        )}

        {/* Só o símbolo da marca, e só quando não tem seta de
            voltar: no celular os dois lado a lado espremeriam o
            título, que é a informação mais útil do cabeçalho. */}
        {!voltarPara && <img src={marcaEtp} alt="ETP" className="aluno-topo__marca" />}

        <div style={{ minWidth: 0 }}>
          <div className="aluno-topo__t">{titulo}</div>
          {sub && <div className="aluno-topo__c">{sub}</div>}
        </div>

        {/* ---- Voltar pro Minhas Apostilas (02/09/2026) ----
            Fica no cabeçalho, e não na barra de baixo, porque ele
            NÃO é uma tela deste sistema: misturar "sair daqui" com
            "andar aqui dentro" faria o aluno tocar nele achando
            que é mais uma aba do EAD.

            📌 10/09/2026 — A FRASE APARECE NO CELULAR TAMBÉM, e
            virou "Voltar" em vez de "Ir". Pedido dela: "para que o
            aluno saiba o que faz se clicar aí". Antes o celular
            mostrava só o ícone, e ícone sozinho obriga a adivinhar
            (a mesma lição do botão "Ver" do material de apoio).
            Pra caber sem espremer o título da tela, no celular a
            frase quebra em duas linhas — ver aluno.css. "Voltar"
            porque é isso que acontece: o aluno VEIO de lá.

            🔑 02/09/2026 — O ÍCONE É O DE "ABRIR EM OUTRO LUGAR"
            (a janelinha com a seta saindo), e NÃO uma folha de
            papel. A folha desenha o DESTINO ("apostila"); a seta
            desenha o QUE ACONTECE AO CLICAR (você sai daqui). Como
            no celular sobra só o ícone, é o segundo que precisa
            estar desenhado — a folha em branco sozinha não conta
            história nenhuma. */}
        {urlApostilas && (
          <a
            className="aluno-topo__apostilas"
            // 📌 19/11/2026 — leva pro /dashboard (o início do aluno
            // lá), e NÃO pra raiz: a raiz do Minhas Apostilas sempre
            // manda pro /login, mesmo com o aluno logado. No
            // /dashboard, logado vê o início; sessão vencida, o
            // próprio Apostilas manda pro login.
            href={urlApostilas + '/dashboard'}
            title="Voltar para o Minhas Apostilas"
          >
            <Icone nome="abrir" tamanho={16} />
            <span>Voltar para Apostilas</span>
          </a>
        )}

        {/* O menu do computador. No celular ele some e quem manda
            é a barra de baixo. */}
        {!semNav && (
          <nav className="aluno-menu">
            {ITENS.map((i) => (
              <NavLink
                key={i.para}
                to={i.para}
                end={i.fim}
                className={({ isActive }) =>
                  'aluno-menu__item' + (isActive ? ' aluno-menu__item--on' : '')
                }
              >
                <Icone nome={i.icone} tamanho={16} />
                {i.texto}
                {i.aviso && novas > 0 && <Bolinha n={novas} />}
              </NavLink>
            ))}
          </nav>
        )}
      </header>

      <main className="aluno-corpo">{children}</main>

      {/* A tela da aula esconde o menu: o vídeo é dono da tela,
          e a barra roubaria altura justamente onde ela faz falta. */}
      {!semNav && <BarraDeBaixo novas={novas} />}
    </div>
  )
}

// 🔔 A bolinha de resposta nova (10/09/2026). O número é pra quem
// vê; quem usa leitor de tela ouve a frase inteira.
function Bolinha({ n }) {
  return (
    <span className="aviso-bolinha">
      {textoDaBolinha(n)}
      <span className="so-leitor">{n === 1 ? ' resposta nova' : ' respostas novas'}</span>
    </span>
  )
}

function BarraDeBaixo({ novas }) {
  return (
    <nav className="aluno-nav">
      {ITENS.map((i) => (
        <NavLink
          key={i.para}
          to={i.para}
          // O NavLink sabe sozinho se a pessoa está NESTA tela, e
          // avisa aqui pelo "isActive". É o que acende a bolinha
          // verde no botão certo.
          //
          // "end" faz o botão Início acender só na tela inicial.
          // Sem isso ele ficaria aceso em TODAS as telas, porque
          // toda rota começa com "/".
          end={i.fim}
          className={({ isActive }) =>
            'aluno-nav__item' + (isActive ? ' aluno-nav__item--on' : '')
          }
        >
          <span className="aluno-nav__bola">
            <Icone nome={i.icone} tamanho={20} />
            {i.aviso && novas > 0 && <Bolinha n={novas} />}
          </span>
          {i.texto}
        </NavLink>
      ))}
    </nav>
  )
}
