// ============================================================
// EntradaPeloMinhasApostilas.jsx — A TELA DE QUEM CHEGOU AQUI
// PELO CAMINHO ANTIGO.
//
// Desde 27/08/2026 este sistema não tem mais login próprio: aluno
// e escola entram pelo Minhas Apostilas. Mas o endereço daqui
// continua existindo, e vai continuar sendo digitado por um bom
// tempo — favorito salvo no celular, link colado num grupo,
// histórico do navegador.
//
// 🔑 POR QUE UMA TELA, E NÃO UM REDIRECIONAMENTO DIRETO:
// foi escolha dela, e é a certa. Quem é jogado pra outro endereço
// sem explicação acha que o site foi trocado ou que perdeu o
// acesso — e liga pra secretaria perguntando. Uma frase curta
// resolve o que uma ligação levaria cinco minutos pra resolver.
//
// 🔒 E repare no que esta tela NÃO tem: nenhum link, botão ou
// menção ao painel da escola. A chave reserva mora em
// /admin/login e continua invisível — quem é da escola sabe o
// endereço; quem não é, não precisa descobrir que ele existe.
// ============================================================

import { useEffect, useState } from 'react'
import { api } from '../lib/api'
import { Icone } from '../componentes/Icone'
import logoEtp from '../assets/logo-etp.png'
import '../estilos/login.css'

export function EntradaPeloMinhasApostilas() {
  // O endereço do Minhas Apostilas vem do servidor, não escrito
  // aqui: assim o botão aponta pro lugar certo tanto em produção
  // quanto no computador de quem desenvolve, sem ninguém ter que
  // lembrar de trocar antes de publicar.
  const [url, setUrl] = useState(null)      // null = ainda perguntando

  useEffect(() => {
    let cancelado = false

    api
      .ondeEntrar()
      .then((r) => {
        if (!cancelado) setUrl(r?.apostilas_url || '')
      })
      // Se a API não responder, a tela continua útil: ela explica o
      // que houve, só não oferece o botão. Melhor do que uma tela
      // em branco ou um botão que não leva a lugar nenhum.
      .catch(() => {
        if (!cancelado) setUrl('')
      })

    return () => {
      cancelado = true
    }
  }, [])

  return (
    <div className="login-tela">
      <div className="login-card">
        <div className="login-card__topo">
          <img src={logoEtp} alt="ETP — Escola Técnica Particular" className="login-card__logo" />

          <h1 className="login-card__t">Minhas aulas</h1>
          <p className="login-card__s">
            As aulas em vídeo agora abrem pelo <strong>Minhas Apostilas</strong>, com a mesma
            senha que você já usa. Entre lá e clique em <strong>Minhas aulas</strong>.
          </p>
        </div>

        <div className="form">
          {url === null ? (
            <button className="btn btn--accent btn--bloco" type="button" disabled>
              <span className="girando" />
              Carregando…
            </button>
          ) : url ? (
            // Link de verdade (<a>), não um botão que navega por
            // código: assim funciona o "abrir em nova aba", o
            // copiar endereço e o clique do meio — as coisas que as
            // pessoas fazem sem pensar.
            //
            // O textDecoration vai aqui em vez de virar regra no
            // arquivo de estilo de propósito: sem ele o navegador
            // sublinha o texto (é um link), e o botão fica com cara
            // de link malfeito. Mexer no CSS por causa disso
            // obrigaria a subir mais um arquivo no dia do deploy.
            <a
              className="btn btn--accent btn--bloco"
              href={url}
              style={{ textDecoration: 'none' }}
            >
              Ir para o Minhas Apostilas
            </a>
          ) : (
            <div className="recado-erro" role="alert">
              <Icone nome="atencao" tamanho={18} />
              <span>
                Não consegui abrir o caminho automaticamente. Procure a secretaria da ETP
                para receber o endereço do Minhas Apostilas.
              </span>
            </div>
          )}
        </div>
      </div>
    </div>
  )
}
