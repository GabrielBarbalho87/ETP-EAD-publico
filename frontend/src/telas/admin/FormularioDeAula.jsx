// ============================================================
// FormularioDeAula.jsx — CADASTRAR / EDITAR UMA AULA.
//
// Duas partes: os dados da aula (título, vídeo, duração) e o
// MATERIAL DE APOIO — a lista de coisas que o professor citou na
// aula pro aluno consultar.
//
// 🎬 SOBRE O CAMPO DO VÍDEO
// O professor COLA O LINK do YouTube, do jeito que copiou. Ele
// nunca digita código de vídeo na mão. Quem extrai o código é o
// servidor (Conteudo::videoId), que aceita todas as formas:
// watch?v=, youtu.be/, /embed/, /live/, /shorts/ ou o código puro.
//
// Mas o banco guarda só o CÓDIGO, separado do provedor. É isso
// que vai permitir, no dia em que a escola trocar o YouTube por
// um provedor pago, mudar só o player — sem mexer em progresso,
// notas nem exercícios.
// ============================================================

import { useEffect, useState } from 'react'
import { api } from '../../lib/api'
import { Modal, useConfirmacao } from '../../componentes/Modal'
import { Icone } from '../../componentes/Icone'
import { useSessao } from '../../lib/sessao'

export function FormularioDeAula({
  moduloId,
  aula,
  // As disciplinas do módulo, pra ela escolher onde a aula entra.
  // Lista vazia = módulo sem disciplina (o conteúdo antigo), e aí
  // o campo nem aparece.
  disciplinas = [],
  // Qual já vem escolhida (quando o botão "+" da própria
  // disciplina foi usado).
  disciplinaId,
  aoFechar,
  aoSalvar,
}) {
  const editando = Boolean(aula)

  const [titulo, setTitulo] = useState(aula?.titulo ?? '')
  const [descricao, setDescricao] = useState(aula?.descricao ?? '')

  // '' = sem disciplina (aula solta no módulo). É string porque
  // vem de um <select>, e vira número só na hora de enviar.
  const [disciplina, setDisciplina] = useState(
    String(aula?.disciplina_id ?? disciplinaId ?? ''),
  )

  // Ao editar, mostra o código que já está salvo. O professor
  // pode colar um link novo por cima que o servidor entende.
  const videoOriginal = aula?.video_id ?? ''
  const [video, setVideo] = useState(videoOriginal)

  // A duração em MINUTOS na tela (o banco guarda em segundos).
  // Ninguém pensa "748 segundos" ao cadastrar uma aula.
  const minutosOriginal = aula?.duracao_seg
    ? String(Math.round(aula.duracao_seg / 60))
    : ''
  const [minutos, setMinutos] = useState(minutosOriginal)

  // Verdadeiro quando o link foi trocado e a duração antiga foi
  // tirada do campo — a tela precisa DIZER isso, senão o campo
  // esvaziando sozinho parece defeito.
  const [medirDeNovo, setMedirDeNovo] = useState(false)

  // ----------------------------------------------------------
  // TROCAR O LINK APAGA A DURAÇÃO ANTIGA.
  //
  // 🐛 01/09/2026: uma aula foi cadastrada com o vídeo errado, de
  // 22 min, e depois teve o link corrigido pro vídeo certo, de 14.
  // Como este campo vem preenchido com o que está no banco, salvar
  // devolvia "22" ao servidor sem ninguém ter digitado nada — e o
  // aluno passou a perseguir 70% de 22 minutos numa aula de 14.
  //
  // Só mexe no campo enquanto ele estiver com o valor que veio do
  // banco: duração digitada à mão é decisão da escola e fica.
  // ----------------------------------------------------------
  function trocarVideo(valor) {
    setVideo(valor)
    if (!editando || !videoOriginal) return

    // Colar o link INTEIRO do mesmo vídeo não é trocar de vídeo: o
    // código original aparece dentro da URL colada.
    const mesmoVideo = valor.trim() !== '' && valor.includes(videoOriginal)

    if (!mesmoVideo && minutos === minutosOriginal && minutosOriginal !== '') {
      setMinutos('')
      setMedirDeNovo(true)
    } else if (mesmoVideo && medirDeNovo) {
      // Desfez a troca: devolve o número que estava lá.
      setMinutos(minutosOriginal)
      setMedirDeNovo(false)
    }
  }

  // Os links de material de apoio.
  const [materiais, setMateriais] = useState([])
  const [carregandoMateriais, setCarregandoMateriais] = useState(editando)

  // O envio de arquivo em andamento (01/09/2026f).
  const [subindo, setSubindo] = useState(false)

  // ------------------------------------------------------------
  // 📌 02/09/2026 — A AULA QUE O "SALVAR" JÁ CRIOU.
  //
  // Numa aula NOVA o "Salvar" faz várias coisas em sequência:
  // cria a aula, salva os links e sobe os arquivos da fila. Se
  // algo depois do primeiro passo falhar, a aula JÁ EXISTE — e um
  // segundo clique em "Salvar" criaria uma SEGUNDA aula igual.
  // Guardando o número aqui, a tentativa seguinte edita a mesma.
  // ------------------------------------------------------------
  const [criadaId, setCriadaId] = useState(null)
  const aulaId = aula?.id ?? criadaId

  const [salvando, setSalvando] = useState(false)
  // Verdadeiro só no trecho final do "Salvar", enquanto os
  // arquivos da fila estão subindo — é o passo demorado, e o botão
  // precisa dizer que ainda tem coisa acontecendo.
  const [enviandoArquivos, setEnviandoArquivos] = useState(false)
  const [erro, setErro] = useState('')

  const confirmar = useConfirmacao()

  // ------------------------------------------------------------
  // 🔒 SÓ O ADMINISTRADOR GERAL APAGA MATERIAL (regra de 27/08/2026,
  // igual à do resto do conteúdo — o servidor exige `requireSuper`).
  //
  // O botão SOME pra quem não pode, e não fica desabilitado: botão
  // que existe e dá erro no clique é pior do que botão que não
  // existe. É o mesmo padrão de `podeApagar` em CursoModulos e
  // MontarExercicio.
  //
  // 🪤 Descobri isso pelo TESTE, não pela tela: eu tinha desenhado
  // a lixeira pra todo mundo, e a coordenação levaria um 403 seco.
  // ------------------------------------------------------------
  const { usuario } = useSessao()
  const podeApagar = usuario?.adminRole === 'super'

  // Ao editar, busca o material que já existe.
  useEffect(() => {
    if (!editando) return

    let cancelado = false
    api
      .get('/aulas/' + aula.id + '/materiais')
      .then((r) => {
        if (!cancelado) setMateriais(r.materiais ?? [])
      })
      .catch(() => {})
      .finally(() => {
        if (!cancelado) setCarregandoMateriais(false)
      })

    return () => {
      cancelado = true
    }
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, [editando, aula?.id])

  function novoLink() {
    // id null = ainda não existe no banco. O servidor entende
    // isso como "criar", e item que sumiu da lista como "apagar".
    setMateriais((antes) => [...antes, { id: null, tipo: 'link', titulo: '', url: '' }])
  }

  function mudarLink(indice, campo, valor) {
    setMateriais((antes) =>
      antes.map((m, i) => (i === indice ? { ...m, [campo]: valor } : m)),
    )
  }

  function tirarLink(indice) {
    setMateriais((antes) => antes.filter((_, i) => i !== indice))
  }

  // ------------------------------------------------------------
  // 📌 01/09/2026f — ANEXAR ARQUIVO (PDF, Word, imagem).
  // 📌 02/09/2026 — AGORA TAMBÉM NA AULA NOVA (pedido dela).
  //
  // O servidor recebe o arquivo por outro caminho (formato de
  // envio de arquivo, não JSON) e grava na hora — e pra gravar ele
  // precisa de uma aula que JÁ EXISTA. Numa aula nova ainda não há
  // onde pendurar o arquivo.
  //
  // 🔑 A SAÍDA NÃO FOI CRIAR A AULA ESCONDIDO ao escolher o
  // arquivo: quem desistisse e fechasse a janela deixaria uma aula
  // vazia no ar, e ela é a pessoa que veria isso na lista sem ter
  // pedido. O arquivo fica ESPERANDO NA TELA (uma fila) e sobe
  // sozinho logo depois que o "Salvar" cria a aula.
  //
  // ⚠️ EM AULA QUE JÁ EXISTE nada mudou: o arquivo sobe na hora, e
  // por isso também NÃO SAI pelo "Salvar" — tirar um arquivo já
  // gravado é um DELETE imediato. Se ele saísse junto com o
  // formulário, a lista de links (que o servidor sincroniza)
  // teria que carregar os arquivos junto — e um deslize ali
  // apagaria os PDFs de todas as aulas ao salvar um link.
  // ------------------------------------------------------------
  async function subirArquivo(evento) {
    const arquivo = evento.target.files?.[0]
    // Zera o campo já: sem isto, escolher o MESMO arquivo de novo
    // (depois de um erro) não dispara nada e parece travado.
    evento.target.value = ''
    if (!arquivo) return

    // ---- AULA NOVA: entra na FILA, sobe no "Salvar" ----
    // `pendente` é o que separa este item do arquivo já gravado:
    // ele não tem número no banco, carrega o arquivo em si e a
    // lixeira dele não fala com o servidor.
    if (!editando) {
      setErro('')
      setMateriais((antes) => [
        ...antes,
        {
          id: null,
          tipo: 'arquivo',
          pendente: true,
          arquivo,
          titulo: arquivo.name,
          nome_original: arquivo.name,
          tamanho_bytes: arquivo.size,
        },
      ])
      return
    }

    setSubindo(true)
    setErro('')

    try {
      const pacote = new FormData()
      pacote.append('arquivo', arquivo)

      const r = await api.post('/aulas/' + aulaId + '/materiais/arquivo', pacote)

      // 🔑 Só os ARQUIVOS vêm da resposta. Os links continuam sendo
      // os que estão na tela — se a gente trocasse a lista inteira
      // pela do servidor, um link que o professor acabou de digitar
      // e ainda não salvou sumiria na frente dele.
      //
      // ⚠️ E os PENDENTES também ficam: o servidor não sabe deles.
      const arquivos = (r.materiais ?? []).filter((m) => m.tipo === 'arquivo')
      setMateriais((antes) => [
        ...antes.filter((m) => m.tipo !== 'arquivo' || m.pendente),
        ...arquivos,
      ])
    } catch (e) {
      setErro(e.message)
    } finally {
      setSubindo(false)
    }
  }

  // ⚠️ Tirar ARQUIVO é diferente de tirar link: o link só sai da
  // lista e o "Salvar" acerta o banco; o arquivo já está gravado,
  // então sai por DELETE agora. Tratar os dois igual faria o
  // arquivo "sumir" da tela e voltar no próximo abrir.
  async function tirarArquivo(material) {
    // Arquivo da FILA: ainda não saiu do computador dela. Sai da
    // lista e acabou — não há o que apagar no servidor, e perguntar
    // "tem certeza?" pra desfazer um clique que não gravou nada só
    // atrapalharia.
    if (material.pendente) {
      setMateriais((antes) => antes.filter((m) => m !== material))
      return
    }

    const ok = await confirmar.perguntar({
      titulo: 'Tirar este arquivo?',
      texto:
        `"${material.titulo}" sai da aula e o arquivo é apagado do servidor. ` +
        'Isso vale na hora, mesmo que você cancele o formulário depois.',
      botao: 'Tirar o arquivo',
    })
    if (!ok) return

    try {
      await api.delete('/materiais/' + material.id)
      setMateriais((antes) => antes.filter((m) => m.id !== material.id))
    } catch (e) {
      setErro(e.message)
    }
  }

  async function salvar(e) {
    e.preventDefault()
    setSalvando(true)
    setErro('')

    try {
      const corpo = {
        titulo: titulo.trim(),
        descricao: descricao.trim(),
        // "video" é o campo que aceita o link colado.
        video: video.trim(),
        video_provedor: 'youtube',
      }

      // Em qual disciplina ela entra. Só manda quando o módulo TEM
      // disciplinas — num módulo antigo o campo não existe na tela,
      // e mandar 'sem disciplina' à toa seria mexer no que não foi
      // pedido. Vazio vira null, que é "aula solta no módulo".
      if (disciplinas.length > 0) {
        corpo.disciplina_id = disciplina === '' ? null : Number(disciplina)
      }

      // Só manda a duração se ela foi digitada. Se ficar em
      // branco, o próprio player aprende a duração sozinho na
      // primeira vez que um aluno assistir.
      if (minutos.trim()) {
        corpo.duracao_seg = Math.max(0, Math.round(Number(minutos) * 60))
      } else if (editando) {
        // Campo apagado ao editar quer dizer "esqueça a duração que
        // estava aí e meça de novo". Sem esta linha, apagar o campo
        // não apagava nada: o número velho continuava no banco.
        corpo.duracao_seg = null
      }

      // 🔑 `aulaId` já traz a aula criada numa tentativa anterior
      // (ver `criadaId` lá em cima). Por isso o teste aqui NÃO é
      // `editando`: se o POST passou e um arquivo falhou depois,
      // o segundo clique tem que EDITAR, não criar de novo.
      let id = aulaId
      if (id) {
        await api.put('/aulas/' + id, corpo)
      } else {
        const r = await api.post('/aulas', { ...corpo, modulo_id: moduloId })
        id = r.aula?.id ?? r.id
        setCriadaId(id)
      }

      // Salva os links. Vai a lista INTEIRA: o servidor sincroniza
      // (id que veio = atualiza, sem id = cria, sumiu = apaga).
      //
      // ⚠️ Só manda os que têm título E endereço — linha em branco
      // que o professor abriu e não preencheu seria recusada pelo
      // servidor e faria a aula inteira parecer que não salvou.
      const links = materiais
        .filter((m) => m.tipo === 'link' && m.titulo.trim() && m.url.trim())
        .map((m, i) => ({
          id: m.id,
          titulo: m.titulo.trim(),
          url: m.url.trim(),
          ordem: i + 1,
        }))

      // Só chama se havia material antes ou há agora — não faz
      // sentido incomodar o servidor com uma lista vazia numa aula
      // que nunca teve material.
      if (links.length > 0 || materiais.length > 0 || editando) {
        await api.put('/aulas/' + id + '/materiais', { materiais: links })
      }

      // ----------------------------------------------------------
      // A FILA DE ARQUIVOS DA AULA NOVA.
      //
      // Um pedido por arquivo, um de cada vez — cada um é um envio
      // próprio, e mandar todos juntos faria um arquivo grande
      // segurar os outros. Vai DEPOIS dos links de propósito: o
      // servidor numera os links de 1 em diante e o arquivo entra
      // no fim da fila, então subir antes bagunçaria a ordem que
      // o aluno vê.
      //
      // 🔑 Cada um que sobe sai da fila NA HORA. Se o terceiro
      // falhar, o segundo clique em "Salvar" manda só o que faltou
      // — e não sobe o mesmo PDF duas vezes.
      // ----------------------------------------------------------
      const fila = materiais.filter((m) => m.tipo === 'arquivo' && m.pendente)
      if (fila.length > 0) {
        setEnviandoArquivos(true)
        const falharam = []

        for (const item of fila) {
          try {
            const pacote = new FormData()
            pacote.append('arquivo', item.arquivo)
            await api.post('/aulas/' + id + '/materiais/arquivo', pacote)
            setMateriais((antes) => antes.filter((m) => m !== item))
          } catch (e3) {
            falharam.push(item.titulo + ' (' + e3.message + ')')
          }
        }

        setEnviandoArquivos(false)

        // ⚠️ A AULA JÁ ESTÁ SALVA aqui. Fechar a janela mostrando só
        // "deu erro" faria ela achar que perdeu a aula inteira por
        // causa de um PDF. Então a janela FICA ABERTA e o recado diz
        // as duas coisas: o que deu certo e o que falta.
        if (falharam.length > 0) {
          setErro(
            'A aula foi salva, mas ' +
              (falharam.length === 1
                ? 'este arquivo não subiu'
                : `estes ${falharam.length} arquivos não subiram`) +
              ': ' +
              falharam.join('; ') +
              '. Clique em “Salvar aula” de novo para tentar só o que faltou — ' +
              'a aula não vai ser criada duas vezes.',
          )
          setSalvando(false)
          return
        }
      }

      await aoSalvar()
    } catch (e2) {
      setErro(e2.message)
      setEnviandoArquivos(false)
      setSalvando(false)
    }
  }

  // ------------------------------------------------------------
  // FECHAR A JANELA.
  //
  // 🔑 Se a aula JÁ FOI CRIADA (o "Salvar" passou e só um arquivo
  // falhou), "Cancelar" não desfaz nada — a aula existe. Então tem
  // que recarregar a lista de trás, senão ela fecha a janela e a
  // aula nova não aparece na tela até recarregar a página.
  // ------------------------------------------------------------
  function fechar() {
    if (criadaId) {
      aoSalvar()
      return
    }
    aoFechar()
  }

  return (
    <Modal
      titulo={editando ? 'Editar aula' : 'Nova aula'}
      sub="Cole o link do vídeo do YouTube. O sistema entende o link inteiro."
      largo
      aoFechar={fechar}
    >
      <form className="form" onSubmit={salvar}>
        {erro && (
          <div className="recado-erro" role="alert">
            <Icone nome="atencao" tamanho={18} />
            <span>{erro}</span>
          </div>
        )}

        <div className="campo">
          <label className="campo__label" htmlFor="aula-titulo">
            Título da aula
          </label>
          <input
            id="aula-titulo"
            className="input"
            value={titulo}
            onChange={(e) => setTitulo(e.target.value)}
            placeholder="Ex.: Como organizar o arquivo"
            required
            autoFocus
          />
        </div>

        {/* Em qual disciplina ela entra. Só aparece se o módulo
            tiver disciplinas — no módulo antigo, onde as aulas são
            soltas, este campo não existe e nada muda. */}
        {disciplinas.length > 0 && (
          <div className="campo">
            <label className="campo__label" htmlFor="aula-disciplina">
              Disciplina
            </label>
            <select
              id="aula-disciplina"
              className="input"
              value={disciplina}
              onChange={(e) => setDisciplina(e.target.value)}
            >
              {disciplinas.map((d, i) => (
                <option key={d.id} value={String(d.id)}>
                  Disciplina {i + 1} — {d.titulo}
                </option>
              ))}
              <option value="">Sem disciplina (solta no módulo)</option>
            </select>
            <span className="dica">
              O aluno percorre as disciplinas em ordem: a próxima só abre quando ele termina
              esta.
            </span>
          </div>
        )}

        <div className="campo">
          <label className="campo__label" htmlFor="aula-video">
            Link do vídeo
          </label>
          <input
            id="aula-video"
            className="input"
            value={video}
            onChange={(e) => trocarVideo(e.target.value)}
            placeholder="Cole aqui: https://www.youtube.com/watch?v=..."
            required
          />
          <span className="dica">
            ⚠️ O vídeo precisa estar como <strong>Não listado</strong> no YouTube.
            Vídeo <strong>privado não toca</strong> aqui dentro.
          </span>
        </div>

        <div className="campo">
          <label className="campo__label" htmlFor="aula-min">
            Duração em minutos (opcional)
          </label>
          <input
            id="aula-min"
            className="input"
            type="number"
            min={0}
            value={minutos}
            onChange={(e) => setMinutos(e.target.value)}
            style={{ maxWidth: 140 }}
            placeholder="Ex.: 12"
          />
          {medirDeNovo ? (
            <span className="dica">
              <strong>O vídeo mudou</strong>, então a duração do vídeo anterior foi apagada: o
              sistema vai medir a nova sozinho, quando o primeiro aluno assistir. É essa duração
              que decide quando a aula conta como concluída.
            </span>
          ) : (
            <span className="dica">
              Pode deixar em branco: o sistema descobre sozinho quando o primeiro aluno assistir.
            </span>
          )}
        </div>

        <div className="campo">
          <label className="campo__label" htmlFor="aula-desc">
            Recado do professor (opcional)
          </label>
          <textarea
            id="aula-desc"
            className="input"
            rows={2}
            value={descricao}
            onChange={(e) => setDescricao(e.target.value)}
            placeholder="Uma observação que aparece embaixo do vídeo."
          />
        </div>

        {/* ---------- MATERIAL DE APOIO ---------- */}
        <div style={{ borderTop: '2px solid var(--line)', paddingTop: 16 }}>
          <div className="campo__label" style={{ marginBottom: 4 }}>
            Material de apoio (opcional)
          </div>
          <p className="dica" style={{ marginTop: 0, marginBottom: 12 }}>
            O que o aluno consulta depois da aula: um <strong>link</strong> ("segue o link da
            tabela") ou um <strong>arquivo anexado</strong> — PDF, Word, JPG ou PNG, até 20 MB
            cada. Se não cadastrar nada, o bloco nem aparece pra ele.
          </p>

          {carregandoMateriais ? (
            <span className="girando" />
          ) : (
            <>
              {materiais.map((m, i) =>
                m.tipo === 'arquivo' ? (
                  /* ---------- Um ARQUIVO ----------
                     Ele não tem campo pra editar: ou já está
                     gravado no servidor, ou está na fila esperando
                     o "Salvar". Só dá pra ver e tirar. */
                  <div className="material-arquivo" key={m.pendente ? 'p' + i : 'a' + m.id}>
                    <Icone nome="arquivo" tamanho={18} />
                    <div style={{ minWidth: 0, flex: 1 }}>
                      <div className="linha__t">{m.titulo}</div>
                      <div className="linha__s">
                        {m.nome_original}
                        {m.tamanho_bytes ? ' · ' + emKB(m.tamanho_bytes) : ''}
                        {/* Sem este aviso o arquivo da fila fica
                            idêntico ao que já subiu, e ela fecharia
                            no "Cancelar" achando que tinha salvo. */}
                        {m.pendente && ' · sobe ao salvar a aula'}
                      </div>
                    </div>

                    {/* 🔒 A lixeira do arquivo GRAVADO é só do
                        administrador geral. A do arquivo em fila é
                        de quem está preenchendo: nada foi gravado,
                        não há regra do servidor pra respeitar. */}
                    {(podeApagar || m.pendente) && (
                      <button
                        type="button"
                        className="acao acao--perigo"
                        onClick={() => tirarArquivo(m)}
                        title="Tirar este arquivo"
                        aria-label={`Tirar o arquivo ${m.titulo}`}
                      >
                        <Icone nome="lixo" tamanho={18} />
                      </button>
                    )}
                  </div>
                ) : (
                  <div
                    key={i}
                    style={{ display: 'flex', gap: 8, alignItems: 'flex-start', marginBottom: 8 }}
                  >
                    <div style={{ flex: 1, display: 'grid', gap: 6 }}>
                      <input
                        className="input"
                        style={{ boxShadow: 'none' }}
                        value={m.titulo}
                        onChange={(e) => mudarLink(i, 'titulo', e.target.value)}
                        placeholder="Nome que o aluno vê"
                        aria-label={`Nome do material ${i + 1}`}
                      />
                      <input
                        className="input"
                        style={{ boxShadow: 'none' }}
                        value={m.url ?? ''}
                        onChange={(e) => mudarLink(i, 'url', e.target.value)}
                        placeholder="https://..."
                        aria-label={`Endereço do material ${i + 1}`}
                      />
                    </div>

                    <button
                      type="button"
                      className="acao acao--perigo"
                      onClick={() => tirarLink(i)}
                      aria-label={`Tirar o material ${i + 1}`}
                    >
                      <Icone nome="lixo" tamanho={18} />
                    </button>
                  </div>
                ),
              )}

              <div className="material-botoes">
                <button type="button" className="btn btn--outline btn--sm" onClick={novoLink}>
                  <Icone nome="link" tamanho={16} />
                  Colar um link
                </button>

                {/* ---------- ANEXAR ARQUIVO ----------
                    01/09/2026f: só ao editar. 02/09/2026: TAMBÉM na
                    aula nova — lá o arquivo espera na fila e sobe
                    logo depois que o "Salvar" cria a aula. */}
                <label
                  className="btn btn--outline btn--sm"
                  style={{ cursor: subindo ? 'default' : 'pointer', opacity: subindo ? 0.6 : 1 }}
                >
                  {subindo ? <span className="girando" /> : <Icone nome="arquivo" tamanho={16} />}
                  {subindo ? 'Enviando…' : 'Anexar arquivo'}
                  <input
                    type="file"
                    hidden
                    disabled={subindo}
                    accept=".pdf,.doc,.docx,.jpg,.jpeg,.png,application/pdf,image/jpeg,image/png"
                    onChange={subirArquivo}
                  />
                </label>
              </div>

              {/* Os dois recados são OPOSTOS e podem aparecer
                  juntos numa aula que já existe: o que subiu já
                  está gravado, o que está na fila ainda não. */}
              {materiais.some((m) => m.tipo === 'arquivo' && !m.pendente) && (
                <p className="dica" style={{ marginBottom: 0 }}>
                  Os arquivos já enviados estão salvos — não dependem do botão “Salvar aula”.
                </p>
              )}
              {materiais.some((m) => m.pendente) && (
                <p className="dica" style={{ marginBottom: 0 }}>
                  Os arquivos escolhidos sobem quando você clicar em{' '}
                  <strong>“Salvar aula”</strong>. Se cancelar agora, eles não são enviados.
                </p>
              )}
            </>
          )}
        </div>

        <div className="modal__botoes">
          <button type="button" className="btn btn--outline" onClick={fechar}>
            Cancelar
          </button>
          <button type="submit" className="btn btn--accent" disabled={salvando}>
            {salvando ? <span className="girando" /> : null}
            {/* "Enviando arquivos…" porque este é o passo demorado:
                com um PDF de vários MB, "Salvando…" parado faria
                ela achar que travou e clicar de novo. */}
            {enviandoArquivos ? 'Enviando arquivos…' : salvando ? 'Salvando…' : 'Salvar aula'}
          </button>
        </div>
      </form>
      {confirmar.janela}
    </Modal>
  )
}

// ------------------------------------------------------------
// 12345678 bytes vira "12,3 MB". Em KB quando é pequeno.
//
// Serve pra pessoa reconhecer o arquivo que ela mesma anexou — e
// pra notar na hora se subiu o de 30 KB por engano no lugar do
// de 4 MB.
// ------------------------------------------------------------
function emKB(bytes) {
  const n = Number(bytes) || 0
  if (n < 1024) return n + ' B'
  if (n < 1024 * 1024) return Math.round(n / 1024) + ' KB'
  return (n / (1024 * 1024)).toFixed(1).replace('.', ',') + ' MB'
}
