// ============================================================
// AnexoDaDuvida.jsx — 📎 O ARQUIVO NO CHAT DE DÚVIDAS.
//
// 📌 02/10/2026, pedido dela: o aluno E o professor mandam arquivo
// na conversa (o print do erro, a foto do caderno, o PDF
// corrigido). As escolhas dela:
//   • PDF, Word e foto (JPG/PNG);
//   • 1 arquivo por mensagem, até 10 MB;
//   • com arquivo, o texto fica opcional.
//
// Mora num arquivo só porque as TRÊS janelas usam (perguntar,
// conversa do aluno, conversa do painel): o aluno e o professor
// têm que ver o mesmo anexo do mesmo jeito.
//
// ⚠️ A conferência daqui é só CORTESIA — avisa antes de gastar o
// 4G do aluno subindo um arquivo que vai ser recusado. Quem decide
// de verdade é o servidor, que olha o CONTEÚDO do arquivo.
// ============================================================

import { useRef } from 'react'
import { Icone } from './Icone'

export const ANEXO_MAX_MB = 10

// O que o seletor de arquivo do celular oferece. Extensão E tipo:
// alguns Androids só filtram por um dos dois.
const ACEITOS =
  '.pdf,.doc,.docx,.jpg,.jpeg,.png,application/pdf,image/jpeg,image/png,' +
  'application/msword,application/vnd.openxmlformats-officedocument.wordprocessingml.document'

const EXTENSOES = ['pdf', 'doc', 'docx', 'jpg', 'jpeg', 'png']

// Devolve a frase do problema, ou '' se o arquivo parece aceitável.
export function problemaDoAnexo(arquivo) {
  if (!arquivo) return ''
  const ext = (arquivo.name.split('.').pop() || '').toLowerCase()
  if (!EXTENSOES.includes(ext)) {
    return 'Esse tipo de arquivo não é aceito. Envie PDF, Word ou foto (JPG ou PNG).'
  }
  if (arquivo.size > ANEXO_MAX_MB * 1024 * 1024) {
    return `O arquivo passa de ${ANEXO_MAX_MB} MB. Tente um menor.`
  }
  return ''
}

// ------------------------------------------------------------
// O corpo do pedido: JSON como sempre quando não há arquivo, e
// formulário de arquivo quando há. Mensagem sem anexo segue
// exatamente o caminho de antes.
// ------------------------------------------------------------
export function corpoComAnexo(campos, arquivo) {
  if (!arquivo) return campos
  const f = new FormData()
  Object.entries(campos).forEach(([k, v]) => f.append(k, v))
  f.append('arquivo', arquivo)
  return f
}

export function formatarTamanho(bytes) {
  if (!bytes) return ''
  if (bytes < 1024) return bytes + ' B'
  if (bytes < 1024 * 1024) return Math.round(bytes / 1024) + ' KB'
  return (bytes / (1024 * 1024)).toFixed(1).replace('.', ',') + ' MB'
}

// ============================================================
// O BOTÃO "Anexar arquivo" — e, depois de escolhido, a etiqueta
// com o nome e o X pra tirar.
//
// `aoErro` recebe a frase quando o arquivo não serve; a janela
// mostra no mesmo lugar dos outros erros dela.
// ============================================================
export function EscolherAnexo({ arquivo, aoEscolher, aoErro, desligado }) {
  const campo = useRef(null)

  function escolheu(e) {
    const f = e.target.files?.[0] ?? null
    // Zera o campo: sem isso, escolher o MESMO arquivo de novo
    // (depois de tirar) não dispara nada.
    e.target.value = ''
    if (!f) return

    const problema = problemaDoAnexo(f)
    if (problema) {
      aoErro(problema)
      return
    }
    aoErro('')
    aoEscolher(f)
  }

  return (
    <div className="duv-anexar">
      <input
        ref={campo}
        type="file"
        accept={ACEITOS}
        onChange={escolheu}
        hidden
      />

      {arquivo ? (
        <span className="duv-anexar__escolhido">
          <Icone nome="arquivo" tamanho={16} />
          <span className="duv-anexar__nome">{arquivo.name}</span>
          <span className="duv-anexar__tam">{formatarTamanho(arquivo.size)}</span>
          <button
            type="button"
            className="duv-anexar__tirar"
            onClick={() => aoEscolher(null)}
            disabled={desligado}
          >
            <Icone nome="x" tamanho={14} titulo="Tirar o arquivo" />
          </button>
        </span>
      ) : (
        <button
          type="button"
          className="btn btn--sm btn--outline"
          onClick={() => campo.current?.click()}
          disabled={desligado}
        >
          <Icone nome="clipe" tamanho={16} />
          Anexar arquivo
        </button>
      )}

      <span className="duv-anexar__regra">PDF, Word ou foto · até {ANEXO_MAX_MB} MB</span>
    </div>
  )
}

// ============================================================
// O ARQUIVO DENTRO DA MENSAGEM.
//
// Mesma ideia do material de apoio: "Ver" e "Baixar" escritos, um
// do lado do outro. O "Ver" só aparece quando o SERVIDOR mandou o
// endereço de ver (PDF e foto); Word só baixa.
//
// 🔒 São <a>, com noopener: a aba nova não ganha referência à
// nossa. E o endereço leva um selo que vence em minutos — por isso
// a frase de "expirou" no servidor manda reabrir a conversa.
// ============================================================
export function AnexoNaMensagem({ anexo }) {
  if (!anexo) return null

  return (
    <div className="duv-anexo">
      <div className="duv-anexo__info">
        <Icone nome="arquivo" tamanho={18} />
        <div className="duv-anexo__txt">
          <div className="duv-anexo__nome">{anexo.nome}</div>
          {anexo.tamanho ? (
            <div className="duv-anexo__tam">{formatarTamanho(anexo.tamanho)}</div>
          ) : null}
        </div>
      </div>

      <div className="duv-anexo__acoes">
        {anexo.ver && (
          <a
            className="duv-anexo__botao"
            href={anexo.ver}
            target="_blank"
            rel="noopener noreferrer"
            title={'Abrir ' + anexo.nome}
          >
            <Icone nome="olho" tamanho={15} />
            Ver
          </a>
        )}
        <a
          className="duv-anexo__botao"
          href={anexo.baixar}
          download
          title={'Baixar ' + anexo.nome}
        >
          <Icone nome="baixar" tamanho={15} />
          Baixar
        </a>
      </div>
    </div>
  )
}
