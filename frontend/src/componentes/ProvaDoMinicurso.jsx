// ============================================================
// ProvaDoMinicurso.jsx — A PROVA E O CERTIFICADO (25/11/2026).
//
// Pedido dela: "nos minicursos colocar provas para o aluno ser
// aprovado e já receber seu certificado na própria plataforma".
//
// Quem decide aprovado/reprovado é o SERVIDOR (lib/Certificados.php);
// estas peças só desenham o 'estado' que ele mandou:
//   assistir   → falta aula: a prova está trancada
//   disponivel → pode fazer (ou refazer)
//   aprovado   → nota >= 6: botão "Baixar certificado"
//   reprovado  → usou as 2 tentativas sem chegar a 6 (de vez)
// ============================================================

import { useState } from 'react'
import { api } from '../lib/api'
import { Icone } from './Icone'
import '../estilos/certificado.css'

// ------------------------------------------------------------
// O BOTÃO. Pede ao servidor (que confere a aprovação e, na 1ª vez,
// emite o certificado) e segue o link com selo de 10 minutos. O PDF
// vem como "attachment": o navegador baixa e a tela fica onde está.
// ------------------------------------------------------------
export function BotaoBaixarCertificado({ moduloId, classe = 'btn btn--accent' }) {
  const [baixando, setBaixando] = useState(false)
  const [erro, setErro] = useState('')

  async function baixar() {
    setBaixando(true)
    setErro('')
    try {
      const r = await api.post('/aluno/minicursos/' + moduloId + '/certificado')
      window.location.href = r.url
    } catch (e) {
      setErro(e.message)
    } finally {
      // Um respiro: o download começa um instante depois do clique.
      setTimeout(() => setBaixando(false), 1200)
    }
  }

  return (
    <>
      <button type="button" className={classe} onClick={baixar} disabled={baixando}>
        {baixando ? <span className="girando" /> : <Icone nome="certificado" tamanho={18} />}
        {baixando ? 'Preparando…' : 'Baixar certificado'}
      </button>
      {erro && (
        <div className="recado-erro" role="alert" style={{ flexBasis: '100%' }}>
          <Icone nome="atencao" tamanho={18} />
          <span>{erro}</span>
        </div>
      )}
    </>
  )
}

// ------------------------------------------------------------
// O CARTÃO DA PROVA, em cima das aulas do minicurso.
// ------------------------------------------------------------
export function CartaoDaProva({ minicurso, aoFazerProva }) {
  const c = minicurso.certificado
  if (!c) return null

  const nota = (n) => (n === null || n === undefined ? '—' : String(Number(n).toFixed(1)).replace('.', ',').replace(',0', ''))
  const minima = nota(c.nota_minima)
  const assistiuTudo = c.aulas_feitas >= c.total_aulas

  // ---------- APROVADO ----------
  if (c.estado === 'aprovado') {
    return (
      <div className="card">
        <div className="card__body prova-mini prova-mini--aprovado">
          <div className="prova-mini__topo">
            <span className="prova-mini__icone">
              <Icone nome="certificado" tamanho={22} />
            </span>
            <div>
              <div className="prova-mini__t">Parabéns, você passou na prova!</div>
              <div className="prova-mini__s">
                Sua nota na prova: {nota(c.melhor_nota)}. O certificado deste minicurso já está
                liberado.
              </div>
            </div>
          </div>
          <div className="prova-mini__acoes">
            <BotaoBaixarCertificado moduloId={minicurso.id} />
          </div>
          {c.codigo && (
            <p className="dica" style={{ margin: 0 }}>
              Código de autenticidade: <span className="prova-mini__codigo">{c.codigo}</span>
            </p>
          )}
        </div>
      </div>
    )
  }

  // ---------- REPROVADO (de vez) ----------
  if (c.estado === 'reprovado') {
    return (
      <div className="card">
        <div className="card__body prova-mini prova-mini--reprovado">
          <div className="prova-mini__topo">
            <span className="prova-mini__icone">
              <Icone nome="x" tamanho={22} />
            </span>
            <div>
              <div className="prova-mini__t">Você não atingiu a nota mínima</div>
              <div className="prova-mini__s">
                Sua melhor nota foi {nota(c.melhor_nota)}, e a mínima para o certificado é {minima}.
                As {c.tentativas_max} tentativas da prova já foram usadas.
              </div>
            </div>
          </div>
        </div>
      </div>
    )
  }

  // ---------- ASSISTIR / DISPONÍVEL ----------
  const trancada = c.estado === 'assistir'
  const ultima = c.restantes === 1 && c.tentativas > 0

  return (
    <div className="card">
      <div className="card__body prova-mini">
        <div className="prova-mini__topo">
          <span className="prova-mini__icone">
            <Icone nome={trancada ? 'cadeado' : 'exercicio'} tamanho={22} />
          </span>
          <div>
            <div className="prova-mini__t">Prova do minicurso</div>
            <div className="prova-mini__s">
              Passe na prova para receber o certificado
              {minicurso.carga_horaria ? ` de ${minicurso.carga_horaria} h` : ''}.
            </div>
          </div>
        </div>

        <ul className="prova-mini__regras">
          <li className={assistiuTudo ? '' : 'pendente'}>
            <Icone nome={assistiuTudo ? 'check' : 'cadeado'} tamanho={16} />
            Assistir todas as aulas ({c.aulas_feitas} de {c.total_aulas})
          </li>
          <li>
            <Icone nome="check" tamanho={16} />
            Nota mínima {minima}
          </li>
          <li>
            <Icone nome="check" tamanho={16} />
            {c.tentativas_max} tentativas
            {c.tentativas > 0 && ` · você já fez ${c.tentativas}, melhor nota ${nota(c.melhor_nota)}`}
          </li>
        </ul>

        {trancada ? (
          <div className="trava">
            <div className="trava__icone">
              <Icone nome="cadeado" tamanho={20} />
            </div>
            <div>
              <div className="trava__t">A prova abre quando você assistir todas as aulas</div>
              <div className="trava__s">
                {c.total_aulas - c.aulas_feitas === 1
                  ? 'Falta 1 aula.'
                  : `Faltam ${c.total_aulas - c.aulas_feitas} aulas.`}
              </div>
            </div>
          </div>
        ) : (
          <div className="prova-mini__acoes">
            <button type="button" className="btn btn--accent" onClick={() => aoFazerProva(c.exercicio_id)}>
              <Icone nome="exercicio" tamanho={18} />
              {c.tentativas > 0 ? 'Refazer a prova' : 'Fazer a prova'}
            </button>
            {ultima && (
              <p className="dica" style={{ margin: 0, alignSelf: 'center' }}>
                <strong>Esta é a sua última tentativa.</strong>
              </p>
            )}
          </div>
        )}
      </div>
    </div>
  )
}
