// ============================================================
// Acessos.jsx — AS CONTAS DESTE SISTEMA.
//
// ⚠️ ESTA TELA ENCOLHEU MUITO EM 27/08/2026, e o motivo é bom: as
// contas não moram mais aqui. Quem cadastra gente é o Minhas
// Apostilas, e a pessoa entra no painel de lá. A conta daqui virou
// só o ESPELHO dela, criado sozinho na primeira entrada.
//
// O QUE SAIU, E POR QUÊ:
//   • "Nova conta"       → criaria uma conta incapaz de entrar em
//     lugar nenhum. Botão que não funciona é pior que botão que
//     não existe.
//   • a busca de aluno + "senha padrão" → o aluno não tem mais
//     senha neste sistema. Ele entra pelo Minhas Apostilas, e é lá
//     que a senha dele é resetada.
//
// O QUE FICOU, E POR QUÊ:
//   • a lista → é como se confere se o espelhamento funcionou.
//   • trocar a senha de uma conta → é o que mantém viva a CHAVE
//     RESERVA (o /admin/login escondido, só pro super). Sem isto,
//     mexer nessa senha exigiria abrir o banco pelo cPanel.
//   • apagar conta → pra limpar conta antiga que não corresponde
//     mais a ninguém do Minhas Apostilas.
//
// 🔒 Tela só do super-admin: o servidor recusa qualquer um dos
// pedidos daqui pra quem não for, e o menu não mostra o item.
// ============================================================

import { useEffect, useState } from 'react'
import { api } from '../../lib/api'
import { LayoutAdmin } from '../../componentes/LayoutAdmin'
import { Icone } from '../../componentes/Icone'
import { Modal, useConfirmacao } from '../../componentes/Modal'
import '../../estilos/admin-acessos.css'

export function Acessos() {
  const [equipe, setEquipe] = useState([])

  const [carregando, setCarregando] = useState(true)
  const [erro, setErro] = useState('')
  const [recado, setRecado] = useState('')

  const [trocandoSenhaDe, setTrocandoSenhaDe] = useState(null)

  const confirmar = useConfirmacao()

  async function carregar() {
    try {
      const r = await api.get('/usuarios')
      setEquipe(r.equipe ?? [])
      setErro('')
    } catch (e) {
      setErro(e.message)
    } finally {
      setCarregando(false)
    }
  }

  useEffect(() => {
    carregar()
  }, [])

  async function apagarConta(pessoa) {
    const ok = await confirmar.perguntar({
      titulo: 'Apagar esta conta?',
      texto:
        `A conta de ${pessoa.nome} sai deste sistema. O conteúdo que essa pessoa ` +
        'cadastrou continua no lugar. ⚠️ Isto NÃO tira o acesso dela: se ela ainda ' +
        'estiver ativa no Minhas Apostilas, uma conta nova nasce na próxima vez que ' +
        'ela entrar. Para tirar o acesso de verdade, desative a pessoa lá.',
      botao: 'Apagar a conta',
      perigo: true,
    })
    if (!ok) return

    try {
      const r = await api.delete('/usuarios/equipe/' + pessoa.id)
      setRecado(r.mensagem)
      await carregar()
    } catch (e) {
      setErro(e.message)
    }
  }

  if (carregando) {
    return (
      <LayoutAdmin titulo="Acessos">
        <div className="carregando-centro">
          <span className="girando" />
        </div>
      </LayoutAdmin>
    )
  }

  return (
    <LayoutAdmin titulo="Acessos" caminho="As contas deste sistema">
      {erro && (
        <div className="recado-erro" role="alert">
          <Icone nome="atencao" tamanho={18} />
          <span>{erro}</span>
        </div>
      )}

      {recado && (
        <div className="recado-ok" role="status">
          <Icone nome="check" tamanho={18} />
          <span>{recado}</span>
        </div>
      )}

      <section className="card">
        <div className="card__head">
          <span className="card__title">Contas deste sistema</span>
          <span className="linha__s">{equipe.length} conta(s)</span>
        </div>

        <div className="card__body">
          <p className="acessos-explica">
            Ninguém é cadastrado aqui. Quem cria e desativa pessoas é o{' '}
            <strong>Minhas Apostilas</strong> — a conta abaixo nasce sozinha na primeira vez
            que a pessoa entra no painel de aulas por lá.
          </p>
        </div>

        <div>
          <div className="linha linha--cab acessos-linha">
            <div>Nome</div>
            <div>Usuário</div>
            <div>Cargo</div>
            <div>Unidade</div>
            <div />
          </div>

          {equipe.map((p) => (
            <div className="linha acessos-linha" key={p.id}>
              <div className="linha__t">
                {p.nome}
                {/* Uma conta "ainda não ligada" NÃO é erro: é conta
                    de antes da mudança, esperando a pessoa entrar
                    pelo Minhas Apostilas com o mesmo usuário pra
                    ser reconhecida. O aviso existe pra ninguém
                    achar que sumiu alguém. */}
                {!p.ligada && (
                  <span className="linha__s" style={{ display: 'block' }}>
                    ainda não ligada ao Minhas Apostilas
                  </span>
                )}
              </div>

              <div className="linha__s" style={{ fontFamily: 'var(--mono)' }}>
                {p.usuario}
              </div>

              <div>
                <span className={'cargo cargo--' + p.role}>{nomeDoCargo(p.role)}</span>
              </div>

              <div className="linha__s">{p.unidade ?? 'as três'}</div>

              <div className="linha__acoes">
                <button
                  className="acao"
                  onClick={() => setTrocandoSenhaDe(p)}
                  aria-label={'Trocar a senha de ' + p.nome}
                  title="Trocar a senha (entrada de emergência)"
                >
                  <Icone nome="cadeado" tamanho={18} />
                </button>
                <button
                  className="acao acao--perigo"
                  onClick={() => apagarConta(p)}
                  aria-label={'Apagar a conta de ' + p.nome}
                  title="Apagar a conta"
                >
                  <Icone nome="lixo" tamanho={18} />
                </button>
              </div>
            </div>
          ))}
        </div>
      </section>

      {trocandoSenhaDe && (
        <FormularioDeSenha
          pessoa={trocandoSenhaDe}
          aoFechar={() => setTrocandoSenhaDe(null)}
          aoSalvar={(mensagem) => {
            setTrocandoSenhaDe(null)
            setRecado(mensagem)
          }}
        />
      )}

      {confirmar.janela}
    </LayoutAdmin>
  )
}

// ============================================================
// A JANELA DE TROCAR A SENHA DE UMA CONTA
//
// 🔑 PRA QUE ISSO SERVE HOJE: pra entrada de emergência. No dia a
// dia ninguém digita senha neste sistema — entra-se pelo Minhas
// Apostilas. Mas se a ponte entre os dois quebrar, o
// administrador geral precisa de uma senha que funcione aqui pra
// destravar tudo. É esta janela que dá essa senha a ele.
//
// ⚠️ Ninguém LÊ a senha de ninguém, nem o administrador geral: o
// que está guardado é embaralhado e não tem volta. O que dá pra
// fazer é pôr uma nova e avisar a pessoa.
// ============================================================
function FormularioDeSenha({ pessoa, aoFechar, aoSalvar }) {
  const [senha, setSenha] = useState('')
  const [salvando, setSalvando] = useState(false)
  const [erro, setErro] = useState('')

  async function salvar(e) {
    e.preventDefault()
    setSalvando(true)
    setErro('')

    try {
      const r = await api.put('/usuarios/equipe/' + pessoa.id + '/senha', { senha })
      aoSalvar(r.mensagem ?? 'Senha trocada.')
    } catch (e2) {
      setErro(e2.message)
      setSalvando(false)
    }
  }

  return (
    <Modal
      titulo={'Nova senha para ' + pessoa.nome}
      sub="Serve só para a entrada de emergência, quando o Minhas Apostilas estiver fora do ar."
      aoFechar={aoFechar}
    >
      <form className="form" onSubmit={salvar}>
        {erro && (
          <div className="recado-erro" role="alert">
            <Icone nome="atencao" tamanho={18} />
            <span>{erro}</span>
          </div>
        )}

        <div className="campo">
          <label className="campo__label" htmlFor="senha-nova">
            Senha nova
          </label>
          <input
            id="senha-nova"
            className="input"
            type="text"
            value={senha}
            onChange={(e) => setSenha(e.target.value)}
            placeholder="Pelo menos 8 caracteres"
            required
            autoFocus
          />
          <span className="dica">Anote e guarde em lugar seguro — ela é a chave reserva.</span>
        </div>

        <div className="modal__botoes">
          <button type="button" className="btn btn--outline" onClick={aoFechar}>
            Cancelar
          </button>
          <button type="submit" className="btn btn--accent" disabled={salvando}>
            {salvando ? <span className="girando" /> : null}
            {salvando ? 'Trocando…' : 'Trocar a senha'}
          </button>
        </div>
      </form>
    </Modal>
  )
}

function nomeDoCargo(role) {
  if (role === 'super') return 'Administrador geral'
  if (role === 'unidade') return 'Coordenação'
  if (role === 'professor') return 'Professor'
  return role
}
