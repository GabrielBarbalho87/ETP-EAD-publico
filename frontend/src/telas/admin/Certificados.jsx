// ============================================================
// Certificados.jsx — 🎓 OS CERTIFICADOS DOS MINICURSOS (25/11/2026).
//
// Duas coisas numa tela só:
//   1. A ASSINATURA DA DIREÇÃO, que sai em todo certificado (uma só
//      para as 3 unidades — decisão dela). Só o super-admin troca.
//   2. A LISTA dos certificados emitidos na unidade, com o código de
//      autenticidade e um botão para baixar o PDF de novo (o aluno
//      que perdeu o arquivo pede na secretaria).
//
// O certificado nasce quando o aluno APROVADO clica em "Baixar
// certificado" pela primeira vez — por isso aprovado que nunca
// baixou ainda não aparece aqui.
// ============================================================

import { useEffect, useRef, useState } from 'react'
import { api } from '../../lib/api'
import { useSessao } from '../../lib/sessao'
import { LayoutAdmin } from '../../componentes/LayoutAdmin'
import { Icone } from '../../componentes/Icone'
import '../../estilos/certificado.css'

export function Certificados() {
  const { usuario } = useSessao()
  const ehSuper = usuario?.adminRole === 'super'

  const [lista, setLista] = useState(null)
  const [erro, setErro] = useState('')
  const [busca, setBusca] = useState('')

  useEffect(() => {
    let vivo = true
    api
      .get('/certificados')
      .then((r) => vivo && setLista(r.certificados ?? []))
      .catch((e) => vivo && setErro(e.message))
    return () => {
      vivo = false
    }
  }, [])

  const termo = busca.trim().toLowerCase()
  const filtrada = (lista ?? []).filter(
    (c) =>
      !termo ||
      c.aluno.toLowerCase().includes(termo) ||
      String(c.matricula).includes(termo) ||
      c.minicurso.toLowerCase().includes(termo) ||
      c.codigo.toLowerCase().includes(termo),
  )

  async function baixar(codigo) {
    try {
      const r = await api.get('/certificados/' + codigo + '/link')
      window.location.href = r.url
    } catch (e) {
      setErro(e.message)
    }
  }

  return (
    <LayoutAdmin titulo="Certificados" caminho="Minicursos">
      {erro && (
        <div className="recado-erro" role="alert">
          <Icone nome="atencao" tamanho={18} />
          <span>{erro}</span>
        </div>
      )}

      <Assinatura podeTrocar={ehSuper} />

      <section className="card">
        <div className="card__head">
          <span className="card__title">Certificados emitidos</span>
          {lista && <span className="linha__s">{lista.length} nesta unidade</span>}
        </div>
        <div className="card__body" style={{ display: 'grid', gap: 14 }}>
          <p className="dica" style={{ margin: 0 }}>
            O aluno recebe o certificado quando assiste todas as aulas do minicurso e tira 6 ou
            mais na prova. Ele aparece aqui na primeira vez que o aluno baixa.
          </p>

          {lista === null && !erro && (
            <div className="carregando-centro">
              <span className="girando" />
            </div>
          )}

          {lista && lista.length > 0 && (
            <>
              <input
                className="input"
                value={busca}
                onChange={(e) => setBusca(e.target.value)}
                placeholder="Buscar por aluno, matrícula, minicurso ou código"
                aria-label="Buscar certificado"
              />
              <div className="cert-lista__rolagem">
                <table className="cert-lista">
                  <thead>
                    <tr>
                      <th>Aluno</th>
                      <th>Minicurso</th>
                      <th>Nota</th>
                      <th>Concluído</th>
                      <th>Código</th>
                      <th />
                    </tr>
                  </thead>
                  <tbody>
                    {filtrada.map((c) => (
                      <tr key={c.codigo}>
                        <td>
                          <strong>{c.aluno}</strong>
                          <div className="dica">Matrícula {c.matricula}</div>
                        </td>
                        <td>
                          {c.minicurso}
                          <div className="dica">
                            {c.curso}
                            {c.carga_horaria ? ` · ${c.carga_horaria} h` : ''}
                          </div>
                        </td>
                        <td>{String(c.nota).replace('.', ',')}</td>
                        <td>{formatarData(c.aprovado_em)}</td>
                        <td className="prova-mini__codigo">{c.codigo}</td>
                        <td>
                          <button
                            type="button"
                            className="btn btn--outline btn--sm"
                            onClick={() => baixar(c.codigo)}
                          >
                            <Icone nome="baixar" tamanho={14} />
                            PDF
                          </button>
                        </td>
                      </tr>
                    ))}
                  </tbody>
                </table>
              </div>
              {filtrada.length === 0 && (
                <p className="dica" style={{ margin: 0 }}>Nenhum certificado com essa busca.</p>
              )}
            </>
          )}

          {lista && lista.length === 0 && (
            <p className="admin-vazio">Nenhum certificado emitido nesta unidade ainda.</p>
          )}
        </div>
      </section>
    </LayoutAdmin>
  )
}

// ------------------------------------------------------------
// A ASSINATURA DA DIREÇÃO.
//
// 🔑 A imagem é convertida AQUI, no navegador, para JPEG de fundo
// branco antes de subir: o servidor pode não ter a extensão de
// imagem do PHP, e o PDF lê JPEG por dentro, sem converter nada.
// Assim qualquer foto ou PNG (inclusive com fundo transparente)
// funciona.
// ------------------------------------------------------------
function Assinatura({ podeTrocar }) {
  const [imagem, setImagem] = useState(null)
  const [carregando, setCarregando] = useState(true)
  const [enviando, setEnviando] = useState(false)
  const [erro, setErro] = useState('')
  const [recado, setRecado] = useState('')
  const campo = useRef(null)

  function carregar() {
    return api
      .get('/certificados/assinatura')
      .then((r) => setImagem(r.imagem ?? null))
      .catch((e) => setErro(e.message))
      .finally(() => setCarregando(false))
  }

  useEffect(() => {
    carregar()
  }, [])

  async function escolher(e) {
    const arquivo = e.target.files?.[0]
    e.target.value = ''
    if (!arquivo) return

    setErro('')
    setRecado('')
    if (!arquivo.type.startsWith('image/')) {
      setErro('Escolha uma imagem (foto, PNG ou JPG) da assinatura.')
      return
    }

    setEnviando(true)
    try {
      const jpeg = await paraJpegDeFundoBranco(arquivo)
      const corpo = new FormData()
      corpo.append('arquivo', jpeg, 'assinatura.jpg')
      await api.post('/certificados/assinatura', corpo)
      await carregar()
      setRecado('Assinatura guardada. Ela já sai nos próximos certificados baixados.')
    } catch (e2) {
      setErro(e2.message)
    } finally {
      setEnviando(false)
    }
  }

  return (
    <section className="card">
      <div className="card__head">
        <span className="card__title">Assinatura da direção</span>
      </div>
      <div className="card__body assinatura-caixa">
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

        <div className="assinatura-previa">
          {carregando ? (
            <span className="girando" />
          ) : (
            <div style={{ display: 'grid', justifyItems: 'center', gap: 4 }}>
              {imagem ? (
                <img src={imagem} alt="Assinatura da direção" />
              ) : (
                <span className="dica">Nenhuma assinatura enviada ainda.</span>
              )}
              <div className="assinatura-previa__linha">Direção</div>
            </div>
          )}
        </div>

        <p className="dica" style={{ margin: 0 }}>
          É assim que ela aparece no certificado, acima da palavra “Direção”. Vale para as três
          unidades. Use uma foto ou imagem da assinatura em fundo branco, de preferência recortada
          rente ao traço.
          {!imagem && !carregando && ' Sem assinatura, o certificado sai só com a linha e “Direção”.'}
        </p>

        {podeTrocar ? (
          <div>
            <input
              ref={campo}
              type="file"
              accept="image/*"
              onChange={escolher}
              style={{ display: 'none' }}
            />
            <button
              type="button"
              className="btn btn--primary btn--sm"
              onClick={() => campo.current?.click()}
              disabled={enviando}
            >
              {enviando ? <span className="girando" /> : <Icone nome="lapis" tamanho={16} />}
              {enviando ? 'Enviando…' : imagem ? 'Trocar assinatura' : 'Enviar assinatura'}
            </button>
          </div>
        ) : (
          <p className="dica" style={{ margin: 0 }}>Só o administrador geral troca a assinatura.</p>
        )}
      </div>
    </section>
  )
}

// Desenha a imagem num quadro branco (o transparente vira branco) e
// devolve um JPEG de no máximo 1200 px de largura.
function paraJpegDeFundoBranco(arquivo) {
  return new Promise((resolver, recusar) => {
    const url = URL.createObjectURL(arquivo)
    const img = new Image()
    img.onload = () => {
      const escala = Math.min(1, 1200 / img.naturalWidth)
      const w = Math.max(1, Math.round(img.naturalWidth * escala))
      const h = Math.max(1, Math.round(img.naturalHeight * escala))
      const quadro = document.createElement('canvas')
      quadro.width = w
      quadro.height = h
      const ctx = quadro.getContext('2d')
      ctx.fillStyle = '#FFFFFF'
      ctx.fillRect(0, 0, w, h)
      ctx.drawImage(img, 0, 0, w, h)
      URL.revokeObjectURL(url)
      quadro.toBlob(
        (blob) => (blob ? resolver(blob) : recusar(new Error('Não consegui preparar a imagem.'))),
        'image/jpeg',
        0.92,
      )
    }
    img.onerror = () => {
      URL.revokeObjectURL(url)
      recusar(new Error('Não consegui abrir esta imagem. Tente outra (PNG ou JPG).'))
    }
    img.src = url
  })
}

function formatarData(iso) {
  if (!iso) return '—'
  const [a, m, d] = String(iso).slice(0, 10).split('-')
  return `${d}/${m}/${a}`
}
