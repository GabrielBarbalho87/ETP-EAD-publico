// ============================================================
// Historico.jsx — 📜 QUEM MUDOU O QUÊ NO PAINEL.
//
// 📌 02/10/2026, pedido dela: "um log para cada alteração que o
// usuário de administrador fizer". As escolhas dela:
//   • registra todos do painel (super, coordenação, professor);
//   • SÓ O SUPER-ADMIN vê esta tela (o servidor recusa os outros,
//     e o menu nem mostra o item);
//   • quem, quando, o quê e onde;
//   • guarda 1 ano.
//
// 🔑 A UNIDADE AQUI É UM FILTRO DA TELA, não o seletor do painel:
// o histórico é justamente o lugar de olhar as três unidades
// juntas. Por isso começa em "Todas".
// ============================================================

import { useEffect, useState } from 'react'
import { api } from '../../lib/api'
import { LayoutAdmin } from '../../componentes/LayoutAdmin'
import { Icone } from '../../componentes/Icone'
import '../../estilos/admin-historico.css'

const FILTRO_VAZIO = { unidade: '', pessoa: '', de: '', ate: '' }

export function Historico() {
  const [dados, setDados] = useState(null)
  const [unidades, setUnidades] = useState([])
  const [filtro, setFiltro] = useState(FILTRO_VAZIO)
  const [pagina, setPagina] = useState(1)
  const [carregando, setCarregando] = useState(true)
  const [erro, setErro] = useState('')

  useEffect(() => {
    api
      .get('/unidades')
      .then((r) => setUnidades(r.unidades ?? []))
      .catch(() => {})
  }, [])

  useEffect(() => {
    let vivo = true
    setCarregando(true)

    const q = new URLSearchParams({ pagina: String(pagina) })
    Object.entries(filtro).forEach(([k, v]) => v && q.set(k, v))

    api
      .get('/registro?' + q.toString())
      .then((r) => {
        if (!vivo) return
        setDados(r)
        setErro('')
      })
      .catch((e) => vivo && setErro(e.message))
      .finally(() => vivo && setCarregando(false))

    return () => {
      vivo = false
    }
  }, [filtro, pagina])

  // Mudar qualquer filtro volta pra página 1: ficar na página 7
  // de uma lista que agora tem 2 páginas mostraria vazio.
  function mudar(campo, valor) {
    setFiltro((f) => ({ ...f, [campo]: valor }))
    setPagina(1)
  }

  const temFiltro = Object.values(filtro).some(Boolean)
  const total = dados?.total ?? 0
  const porPagina = dados?.por_pagina ?? 50
  const paginas = Math.max(1, Math.ceil(total / porPagina))

  return (
    <LayoutAdmin titulo="Histórico" caminho="Quem mudou o quê no painel">
      {erro && (
        <div className="recado-erro" role="alert">
          <Icone nome="atencao" tamanho={18} />
          <span>{erro}</span>
        </div>
      )}

      <section className="card">
        <div className="card__head">
          <span className="card__title">Alterações feitas no painel</span>
          {dados && <span className="linha__s">{total} registro(s)</span>}
        </div>

        <div className="card__body">
          <p className="hist-explica">
            Toda alteração feita por quem entra no painel — super-admin, coordenação e
            professores — fica registrada aqui por{' '}
            <strong>{dados?.meses_guardados ?? 12} meses</strong>. Depois disso, o registro é
            apagado sozinho.
          </p>

          <div className="hist-filtros">
            <div className="campo">
              <label className="campo__label" htmlFor="hist-unidade">Unidade</label>
              <select
                id="hist-unidade"
                className="input"
                value={filtro.unidade}
                onChange={(e) => mudar('unidade', e.target.value)}
              >
                <option value="">Todas</option>
                {unidades.map((u) => (
                  <option key={u.id} value={u.id}>{u.nome}</option>
                ))}
              </select>
            </div>

            <div className="campo">
              <label className="campo__label" htmlFor="hist-pessoa">Pessoa</label>
              <select
                id="hist-pessoa"
                className="input"
                value={filtro.pessoa}
                onChange={(e) => mudar('pessoa', e.target.value)}
              >
                <option value="">Todas</option>
                {(dados?.pessoas ?? []).map((p) => (
                  <option key={p.id} value={p.id}>{p.nome}</option>
                ))}
              </select>
            </div>

            <div className="campo">
              <label className="campo__label" htmlFor="hist-de">De</label>
              <input
                id="hist-de"
                type="date"
                className="input"
                value={filtro.de}
                onChange={(e) => mudar('de', e.target.value)}
              />
            </div>

            <div className="campo">
              <label className="campo__label" htmlFor="hist-ate">Até</label>
              <input
                id="hist-ate"
                type="date"
                className="input"
                value={filtro.ate}
                onChange={(e) => mudar('ate', e.target.value)}
              />
            </div>

            {temFiltro && (
              <button
                type="button"
                className="btn btn--sm btn--outline hist-limpar"
                onClick={() => {
                  setFiltro(FILTRO_VAZIO)
                  setPagina(1)
                }}
              >
                Limpar filtros
              </button>
            )}
          </div>
        </div>

        {carregando && !dados ? (
          <div className="carregando-centro">
            <span className="girando" />
          </div>
        ) : (dados?.registros ?? []).length === 0 ? (
          <p className="admin-vazio" style={{ padding: '30px 10px' }}>
            {temFiltro
              ? 'Nenhuma alteração com esses filtros.'
              : 'Nenhuma alteração registrada ainda. A partir de agora, tudo o que for mudado no painel aparece aqui.'}
          </p>
        ) : (
          <div className={carregando ? 'hist-lista hist-lista--carregando' : 'hist-lista'}>
            {dados.registros.map((r, i) => {
              const dia = diaDe(r.quando)
              const mudouDia = i === 0 || diaDe(dados.registros[i - 1].quando) !== dia
              return (
                <div key={r.id}>
                  {/* O dia aparece UMA vez, em cima do grupo: repetir a
                      data em toda linha encheria a tela de número. */}
                  {mudouDia && <div className="hist-dia">{dia}</div>}

                  <div className="hist-linha">
                    <div className="hist-hora">{horaDe(r.quando)}</div>
                    <div className="hist-txt">
                      <div className="hist-acao">
                        {r.acao}
                        {r.item && <strong> “{r.item}”</strong>}
                      </div>
                      {r.detalhe && <div className="hist-detalhe">{r.detalhe}</div>}
                      <div className="hist-quem">
                        <Icone nome="perfil" tamanho={13} />
                        {r.pessoa ?? 'Conta sem nome'} · {r.cargo}
                        {r.unidade && <> · {r.unidade}</>}
                      </div>
                    </div>
                  </div>
                </div>
              )
            })}
          </div>
        )}

        {paginas > 1 && (
          <div className="hist-paginas">
            <button
              type="button"
              className="btn btn--sm btn--outline"
              disabled={pagina <= 1 || carregando}
              onClick={() => setPagina((p) => p - 1)}
            >
              Mais recentes
            </button>
            <span className="linha__s">
              Página {pagina} de {paginas}
            </span>
            <button
              type="button"
              className="btn btn--sm btn--outline"
              disabled={pagina >= paginas || carregando}
              onClick={() => setPagina((p) => p + 1)}
            >
              Mais antigos
            </button>
          </div>
        )}
      </section>
    </LayoutAdmin>
  )
}

// "2026-10-02 14:32:05" → "02/10/2026" e "14:32"
function diaDe(quando) {
  const [d] = String(quando ?? '').split(' ')
  const [a, m, dd] = d.split('-')
  return dd ? `${dd}/${m}/${a}` : ''
}

function horaDe(quando) {
  return String(quando ?? '').split(' ')[1]?.slice(0, 5) ?? ''
}
