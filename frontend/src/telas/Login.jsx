// ============================================================
// Login.jsx — A CHAVE RESERVA.
//
// ⚠️ ESTA TELA MUDOU DE FUNÇÃO EM 27/08/2026.
//
// Ela já foi a portaria do sistema inteiro: tinha a porta do
// aluno (unidade + matrícula + senha) e a da escola. As duas
// saíram. Hoje aluno e escola entram pelo Minhas Apostilas, e
// esta tela existe pra UM caso só:
//
//   destravar o sistema quando a ponte com o Minhas Apostilas
//   estiver quebrada — e só pro SUPER-ADMIN.
//
// 🔑 POR QUE ELA PRECISA EXISTIR: se o segredo da ponte sair
// errado, ou o outro servidor cair, ou um upload deixar um
// arquivo com a permissão trocada, NINGUÉM entraria aqui pra
// consertar. Isso não é hipótese: em 21/08/2026 a API ficou 15
// minutos fora do ar por causa de permissão de arquivo.
//
// 🔒 POR QUE ELA É ESCONDIDA: não existe link, botão ou menção a
// este endereço em lugar nenhum do site. Quem é da escola recebe
// o endereço da escola. Um link visível numa tela vista por
// centenas de alunos é convite pra tentativa de invasão.
//
// E a tranca de verdade não é o esconderijo: mesmo quem descobrir
// o endereço só entra se for super E souber a senha. Quem não é
// super recebe do servidor um recado dizendo pra entrar pelo
// Minhas Apostilas.
// ============================================================

import { useState } from 'react'
import { useSessao } from '../lib/sessao'
import { Icone } from '../componentes/Icone'
import logoEtp from '../assets/logo-etp.png'
import '../estilos/login.css'

export function Login() {
  const { entrar } = useSessao()

  const [usuario, setUsuario] = useState('')
  const [senha, setSenha] = useState('')

  const [erro, setErro] = useState('')
  const [entrando, setEntrando] = useState(false)

  // ⚠️ NÃO EXISTE "lembrar meus dados" aqui, e isso é de propósito.
  // Esta é a conta com poder sobre as três unidades; deixar a senha
  // dela guardada num navegador é exatamente o que não se deve
  // fazer com uma chave reserva.

  async function aoEnviar(evento) {
    // Sem isto o navegador recarrega a página inteira e perde tudo.
    evento.preventDefault()

    setErro('')
    setEntrando(true)

    try {
      await entrar({ usuario: usuario.trim(), senha })
      // Deu certo: quem troca a tela é o App, que está de olho em
      // quem está logado. Esta tela não precisa fazer mais nada.
    } catch (e) {
      setErro(e.message)

      // Limpa só a senha, nunca o usuário. Quem errou a senha não
      // quer digitar o nome de usuário de novo.
      setSenha('')
    } finally {
      setEntrando(false)
    }
  }

  return (
    <div className="login-tela">
      <form className="login-card" onSubmit={aoEnviar}>
        <div className="login-card__topo">
          <img src={logoEtp} alt="ETP — Escola Técnica Particular" className="login-card__logo" />

          <h1 className="login-card__t">Painel da escola</h1>
          <p className="login-card__s">
            Entrada de emergência, só para o administrador geral. No dia a dia, o painel
            abre pelo Minhas Apostilas.
          </p>
        </div>

        <div className="form">
          {erro && (
            // role="alert" faz o leitor de tela ANUNCIAR o erro na
            // hora. Sem isso, quem não enxerga a tela continuaria
            // esperando, sem saber que deu errado.
            <div className="recado-erro" role="alert">
              <Icone nome="atencao" tamanho={18} />
              <span>{erro}</span>
            </div>
          )}

          <div className="campo">
            <label className="campo__label" htmlFor="campo-usuario">
              Usuário
            </label>
            <input
              id="campo-usuario"
              className="input"
              value={usuario}
              onChange={(e) => setUsuario(e.target.value)}
              disabled={entrando}
              autoComplete="username"
              // O celular gosta de deixar a primeira letra
              // maiúscula. Em nome de usuário isso atrapalha.
              autoCapitalize="none"
              autoCorrect="off"
              required
            />
          </div>

          <div className="campo">
            <label className="campo__label" htmlFor="campo-senha">
              Senha
            </label>
            <input
              id="campo-senha"
              className="input"
              type="password"
              value={senha}
              onChange={(e) => setSenha(e.target.value)}
              disabled={entrando}
              autoComplete="current-password"
              required
            />
          </div>

          <button className="btn btn--accent btn--bloco" type="submit" disabled={entrando}>
            {entrando ? (
              <>
                <span className="girando" />
                Entrando…
              </>
            ) : (
              'Entrar'
            )}
          </button>
        </div>
      </form>
    </div>
  )
}
