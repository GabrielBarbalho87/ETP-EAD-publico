// ============================================================
// LayoutAdmin.jsx — A MOLDURA DO PAINEL DA ESCOLA.
//
// Menu navy na esquerda, cabeçalho branco em cima, conteúdo no
// meio. Igual em toda tela do painel.
// ============================================================

import { useEffect, useState } from 'react'
import { NavLink, useNavigate } from 'react-router-dom'
import { useSessao } from '../lib/sessao'
import { api, lerUnidadeEscolhida, definirUnidadeEscolhida } from '../lib/api'
import { usarAvisoDeDuvidas, textoDaBolinha } from '../lib/avisos'
import { usarEnderecoDasApostilas } from '../lib/apostilas'
import { Icone } from './Icone'
import logoEtpBranca from '../assets/logo-etp-white.png'
import '../estilos/admin.css'

export function LayoutAdmin({ titulo, caminho, acoes, children }) {
  const { usuario, sair } = useSessao()
  const navegar = useNavigate()

  // ------------------------------------------------------------
  // SAIR PELA PORTA CERTA.
  //
  // ⚠️ MUDOU EM 27/08/2026. Antes, sair levava pra "/admin/login".
  // Hoje esse endereço é a CHAVE RESERVA do super — uma porta que
  // não deve aparecer pra ninguém. Se a saída continuasse indo pra
  // lá, toda coordenação que clicasse em "Sair" descobriria a
  // porta escondida na primeira semana, e o esconderijo acabaria.
  //
  // Então a saída leva pra "/", a tela que explica que a entrada é
  // pelo Minhas Apostilas — que é, de verdade, por onde a pessoa
  // vai voltar.
  //
  // replace: true porque o "voltar" do navegador não deve trazer
  // de volta uma tela do painel de quem acabou de sair.
  // ------------------------------------------------------------
  function aoSair() {
    sair()
    navegar('/', { replace: true })
  }

  // Só usado no celular: a gaveta do menu está aberta?
  const [menuAberto, setMenuAberto] = useState(false)

  // 🔔 (10/09/2026) Quantas dúvidas estão esperando resposta — a
  // bolinha do "Dúvidas". Professor conta só as dele (o servidor
  // decide).
  const aguardando = usarAvisoDeDuvidas('/duvidas/avisos', 'aguardando')

  // O endereço do Minhas Apostilas, pro botão de voltar (10/09/2026).
  const urlApostilas = usarEnderecoDasApostilas()

  // ---- A UNIDADE QUE O PAINEL ESTÁ MOSTRANDO ----
  //
  // O admin DE UNIDADE não escolhe nada: a unidade dele vem no
  // crachá e o servidor ignora qualquer outra coisa que o
  // navegador mandar. Já o super-admin ('admin') não é preso a
  // nenhuma — e sem escolher uma, TODA tela do painel responde
  // 400 "Selecione a unidade que deseja gerenciar".
  //
  // Por isso este seletor não é enfeite: é ele que faz o painel
  // abrir. A escolha fica guardada e viaja em toda chamada no
  // cabeçalho X-Unidade (ver lib/api.js).
  const ehSuper = usuario.adminRole === 'super'
  // 📌 08/12/2026 — o coordenador escolhe entre as unidades DELE
  // (o servidor só devolve essas em /unidades).
  const ehCoordenador = usuario.adminRole === 'coordenador'
  const escolheUnidade = ehSuper || (ehCoordenador && (usuario.unidades ?? []).length > 1)
  const unidadeEscolhida = lerUnidadeEscolhida()

  // A lista das unidades vem do servidor, com o NÚMERO de cada
  // uma. É o número que viaja nas chamadas (nome com acento se
  // corrompe no caminho — ver lib/api.js).
  const [unidades, setUnidades] = useState([])

  useEffect(() => {
    if (!escolheUnidade) return
    let cancelado = false
    api
      .get('/unidades')
      .then((r) => {
        if (!cancelado) setUnidades(r.unidades ?? [])
      })
      // Se falhar, o seletor fica vazio e as telas seguem
      // mostrando o erro delas. Não vale derrubar a moldura.
      .catch(() => {})
    return () => {
      cancelado = true
    }
  }, [escolheUnidade])

  // Trocar de unidade RECARREGA a página de propósito. As telas
  // já carregaram cursos, módulos e notas da unidade anterior;
  // recarregar é a única forma honesta de garantir que não
  // sobrou nada de uma unidade na tela da outra. E volta pra
  // lista de cursos porque o curso que estava aberto pertence à
  // unidade que acabou de sair de cena.
  function trocarUnidade(id) {
    const numero = Number(id)
    if (!numero || numero === unidadeEscolhida?.id) return

    const escolhida = unidades.find((u) => u.id === numero)
    if (!escolhida) return

    definirUnidadeEscolhida(escolhida)
    window.location.assign('/')
  }

  // As iniciais pro quadradinho verde. "Maria Souza" vira "MS".
  const iniciais = (usuario.nome || '?')
    .split(' ')
    .filter(Boolean)
    .slice(0, 2)
    .map((p) => p[0])
    .join('')
    .toUpperCase()

  return (
    <div className="admin-shell">
      {/* A sombra escura por trás da gaveta. Tocar nela fecha o
          menu — é o que todo mundo tenta fazer por instinto. */}
      {menuAberto && (
        <div className="side-fundo" onClick={() => setMenuAberto(false)} aria-hidden="true" />
      )}

      <aside className={'side' + (menuAberto ? ' side--aberta' : '')}>
        <div className="side__logo">
          {/* A versão BRANCA da logo: o menu é navy cheio, e a
              colorida sumiria no fundo escuro. */}
          <img src={logoEtpBranca} alt="ETP" className="side__logo-img" />
          <span className="side__version">AULAS</span>
        </div>

        <div className="side__user">
          <div className="side__avatar">{iniciais}</div>
          <div style={{ minWidth: 0 }}>
            <div className="side__name">{usuario.nome}</div>
            <div className="side__role">{nomeDoCargo(usuario.adminRole)}</div>
          </div>
        </div>

        <nav className="side__nav" onClick={() => setMenuAberto(false)}>
          {!ehCoordenador && (
            <>
              <div className="side__section">Conteúdo</div>
              <ItemDoMenu para="/" icone="curso" texto="Cursos" fim />
            </>
          )}

          {/* 💬 As dúvidas dos alunos (09/09/2026). Fica no topo,
              sozinha, e antes de "Turma": é a única tela do painel
              em que alguém está ESPERANDO uma resposta com prazo
              correndo. Enterrada no meio do menu, ela seria aberta
              quando sobrasse tempo. */}
          <div className="side__section">Atendimento</div>
          <ItemDoMenu para="/duvidas" icone="balao" texto="Dúvidas" aviso={aguardando} />

          <div className="side__section">Turma</div>
          <ItemDoMenu para="/notas" icone="notas" texto="Notas" />
          {/* O boletim (01/09/2026c). Fica logo abaixo de "Notas"
              de propósito: "Notas" é a nota de UM exercício, esta
              é a da turma inteira por módulo e disciplina. Quem
              procura nota vai olhar as duas linhas juntas. */}
          <ItemDoMenu para="/relatorio" icone="arquivo" texto="Relatório" />
          {/* Onde a secretaria diz de quando conta o prazo de cada
              aluno (01/09/2026). Fica em "Turma" porque é sobre as
              pessoas, não sobre o conteúdo. */}
          <ItemDoMenu para="/alunos" icone="alunos" texto="Alunos" />
          {/* 🎓 Os certificados dos minicursos (25/11/2026). Em
              "Turma": é sobre o que cada aluno conquistou. */}
          {!ehCoordenador && (
            <ItemDoMenu para="/certificados" icone="certificado" texto="Certificados" />
          )}

          {/* "Acessos" virou tela de manutenção em 27/08/2026 (as
              contas moram no Minhas Apostilas), e por isso só o
              administrador geral a enxerga. Pra coordenação ela não
              teria nada de útil — e o servidor recusaria tudo. */}
          {usuario?.adminRole === 'super' && (
            <>
              <div className="side__section">Escola</div>
              <ItemDoMenu para="/acessos" icone="alunos" texto="Acessos" />
              {/* 📜 Quem mudou o quê (02/10/2026). Só do super, como
                  o "Acessos" — escolha dela. */}
              <ItemDoMenu para="/historico" icone="relogio" texto="Histórico" />
            </>
          )}
        </nav>

        <div className="side__foot">
          {/* 📌 10/09/2026 — VOLTAR PRO MINHAS APOSTILAS, pedido
              dela ("o voltar para apostila também no portal de
              admin"). Fica no pé, junto do "Sair", e não entre os
              itens de cima: os dois SAEM do EAD, e os de cima andam
              aqui dentro.

              🔑 Leva pro /admin de lá, e não pra raiz: a raiz do
              Minhas Apostilas é a porta do ALUNO. */}
          {urlApostilas && !ehCoordenador && (
            <a
              className="side__logout side__apostilas"
              href={urlApostilas + '/admin'}
              title="Voltar para o painel do Minhas Apostilas"
            >
              <Icone nome="abrir" tamanho={18} />
              Voltar para Apostilas
            </a>
          )}
          <button className="side__logout" onClick={aoSair}>
            <Icone nome="sair" tamanho={18} />
            Sair
          </button>
        </div>
      </aside>

      <div className="main">
        <header className="top">
          <div style={{ display: 'flex', alignItems: 'center', gap: 12, minWidth: 0 }}>
            <button
              className="abrir-menu"
              onClick={() => setMenuAberto(true)}
              aria-label="Abrir menu"
            >
              <Icone nome="modulos" tamanho={20} />
            </button>

            <div style={{ minWidth: 0 }}>
              <div className="top__title">{titulo}</div>
              {caminho && <div className="top__crumb">{caminho}</div>}
            </div>
          </div>

          <div className="top__right">
            {/* O super-admin escolhe a unidade aqui; quem é de uma
                unidade só vê o nome da dele, sem poder trocar. */}
            {escolheUnidade ? (
              <label className="unidade-troca">
                <span className="unidade-troca__rot">Unidade</span>
                <select
                  className="unidade-troca__select"
                  value={unidadeEscolhida?.id ?? ''}
                  onChange={(e) => trocarUnidade(e.target.value)}
                  aria-label="Unidade que você está gerenciando"
                >
                  {ehSuper && <option value="">Escolha…</option>}
                  {unidades.map((u) => (
                    <option key={u.id} value={u.id}>
                      {u.nome}
                    </option>
                  ))}
                </select>
              </label>
            ) : (
              (lerUnidadeEscolhida()?.nome ?? usuario.unidade) && (
                <span className="unidade-fixa">
                  {ehCoordenador ? (lerUnidadeEscolhida()?.nome ?? usuario.unidade) : usuario.unidade}
                </span>
              )
            )}

            {/* Cada tela põe aqui os seus botões (novo módulo,
                atualizar pelo Sponte…). */}
            {acoes}
          </div>
        </header>

        <main className="page">{children}</main>
      </div>
    </div>
  )
}

function ItemDoMenu({ para, icone, texto, fim = false, aviso = 0 }) {
  return (
    <NavLink
      to={para}
      end={fim}
      className={({ isActive }) => 'side__item' + (isActive ? ' side__item--active' : '')}
    >
      <Icone nome={icone} tamanho={18} />
      {texto}
      {/* 🔔 A bolinha (10/09/2026). Só aparece com número: um "0"
          aceso seria alarme sem motivo. */}
      {aviso > 0 && (
        <span className="side__aviso">
          {textoDaBolinha(aviso)}
          <span className="so-leitor"> esperando resposta</span>
        </span>
      )}
    </NavLink>
  )
}

// O papel da pessoa, escrito como gente fala.
function nomeDoCargo(role) {
  if (role === 'super') return 'Administrador geral'
  if (role === 'unidade') return 'Coordenação'
  if (role === 'professor') return 'Professor'
  if (role === 'coordenador') return 'Coordenador'
  return 'Escola'
}
