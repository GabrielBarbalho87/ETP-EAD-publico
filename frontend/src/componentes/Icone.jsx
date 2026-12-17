// ============================================================
// Icone.jsx — OS DESENHINHOS DA INTERFACE.
//
// ⚠️ REGRA DO PROJETO: ícone aqui é SEMPRE desenho em traço.
// Nada de emoji (🔒 ▶ ✓ ‹) fazendo papel de ícone. Emoji muda de
// cara em cada celular, não aceita a cor da marca, e a Iasmim já
// disse que dá "cara de IA".
//
// COMO FUNCIONA
// Os 30 desenhos ficam guardados UMA vez só, escondidos no canto
// da página (o <SpriteDeIcones/>, lá no App). Depois, cada lugar
// que precisa de um ícone só aponta pro desenho guardado, com
// <Icone nome="cadeado" />. É como um álbum de figurinhas: a
// figurinha está colada num lugar só, e o resto é referência.
//
// Por que não copiar o desenho toda vez? Porque o mesmo cadeado
// aparece em dezenas de lugares — copiar deixaria a página
// gigante à toa.
//
// A COR vem sozinha do texto ao redor (currentColor). Ou seja:
// ícone dentro de texto branco fica branco. Não precisa dizer.
// ============================================================

export function Icone({ nome, tamanho = 18, className = '', titulo }) {
  return (
    <svg
      className={'i ' + className}
      width={tamanho}
      height={tamanho}
      aria-hidden={titulo ? undefined : 'true'}
      role={titulo ? 'img' : undefined}
      focusable="false"
    >
      {/* Se o ícone estiver sozinho num botão (sem palavra do
          lado), quem usa leitor de tela precisa ouvir o que ele
          significa. É pra isso que serve o <title>. */}
      {titulo && <title>{titulo}</title>}
      <use href={'#ic-' + nome} />
    </svg>
  )
}

// ============================================================
// O ÁLBUM DE FIGURINHAS.
//
// Isto entra UMA vez, no topo do App. Fica invisível (largura e
// altura zero) — é só o depósito dos desenhos.
//
// Os desenhos abaixo são cópia exata do mockup aprovado.
// ============================================================
export function SpriteDeIcones() {
  return (
    <svg className="sprite" aria-hidden="true">
      <symbol id="ic-cadeado" viewBox="0 0 24 24">
        <rect x="4.5" y="10.5" width="15" height="10" rx="2.4" />
        <path d="M8.3 10.5V7.5a3.7 3.7 0 0 1 7.4 0v3" />
        <path d="M12 14.6v2.2" />
      </symbol>
      <symbol id="ic-cadeado-aberto" viewBox="0 0 24 24">
        <rect x="4.5" y="10.5" width="15" height="10" rx="2.4" />
        <path d="M8.3 10.5V7.5a3.7 3.7 0 0 1 7-1.7" />
        <path d="M12 14.6v2.2" />
      </symbol>
      <symbol id="ic-check" viewBox="0 0 24 24">
        <path d="M4.8 12.6l5 5 9.6-10.4" />
      </symbol>
      <symbol id="ic-x" viewBox="0 0 24 24">
        <path d="M6.6 6.6l10.8 10.8M17.4 6.6L6.6 17.4" />
      </symbol>
      <symbol id="ic-voltar" viewBox="0 0 24 24">
        <path d="M14.6 5L7.4 12l7.2 7" />
      </symbol>
      <symbol id="ic-curso" viewBox="0 0 24 24">
        <rect x="2.8" y="4" width="18.4" height="13" rx="2.6" />
        <path d="M8.5 21h7M12 17v4" />
        <path d="M10.6 8.2l4.2 2.4-4.2 2.4z" />
      </symbol>
      <symbol id="ic-exercicio" viewBox="0 0 24 24">
        <rect x="3.4" y="3.4" width="17.2" height="17.2" rx="3.6" />
        <path d="M8.4 11.9l2.6 2.6 4.6-5.4" />
      </symbol>
      <symbol id="ic-perfil" viewBox="0 0 24 24">
        <circle cx="12" cy="8.4" r="3.6" />
        <path d="M4.8 20c0-3.5 3.2-5.8 7.2-5.8s7.2 2.3 7.2 5.8" />
      </symbol>
      <symbol id="ic-modulos" viewBox="0 0 24 24">
        <path d="M12 3.4l8.4 4.4L12 12.2 3.6 7.8z" />
        <path d="M3.6 12.3l8.4 4.4 8.4-4.4" />
        <path d="M3.6 16.7l8.4 4.4 8.4-4.4" />
      </symbol>
      <symbol id="ic-aula" viewBox="0 0 24 24">
        <rect x="2.8" y="5.6" width="12.8" height="12.8" rx="2.8" />
        <path d="M15.8 10.5l5.4-3v9l-5.4-3z" />
      </symbol>
      <symbol id="ic-notas" viewBox="0 0 24 24">
        <path d="M4.4 20V13M9.6 20V5.6M14.8 20v-8.4M20 20v-4.6" />
      </symbol>
      <symbol id="ic-alunos" viewBox="0 0 24 24">
        <circle cx="9" cy="8.4" r="3.4" />
        <path d="M2.8 19.6c0-3.2 2.8-5.3 6.2-5.3s6.2 2.1 6.2 5.3" />
        <path d="M16.6 5.6a3.3 3.3 0 0 1 0 6.2M17.8 14.8c2.1.5 3.4 2.1 3.4 4.8" />
      </symbol>
      <symbol id="ic-sincronizar" viewBox="0 0 24 24">
        <path d="M20 11.4a8 8 0 1 0-1.7 5.4" />
        <path d="M20.4 5v6.2h-6.2" />
      </symbol>
      <symbol id="ic-mais" viewBox="0 0 24 24">
        <path d="M12 5.2v13.6M5.2 12h13.6" />
      </symbol>
      <symbol id="ic-lapis" viewBox="0 0 24 24">
        <path d="M16.2 4.6l3.2 3.2L9 18.2H5.8v-3.2z" />
      </symbol>
      <symbol id="ic-lixo" viewBox="0 0 24 24">
        <path d="M4.4 7h15.2" />
        <path d="M9.4 7V4.8h5.2V7" />
        <path d="M6.4 7l1 12.2h9.2L17.6 7" />
      </symbol>
      <symbol id="ic-relogio" viewBox="0 0 24 24">
        <circle cx="12" cy="12" r="8.3" />
        <path d="M12 7.4v4.9l3.2 1.9" />
      </symbol>
      <symbol id="ic-link" viewBox="0 0 24 24">
        <path d="M10.2 13.4a3.9 3.9 0 0 0 5.6.4l2.3-2.3a3.9 3.9 0 0 0-5.5-5.5l-1.3 1.3" />
        <path d="M13.8 10.6a3.9 3.9 0 0 0-5.6-.4L5.9 12.5a3.9 3.9 0 0 0 5.5 5.5l1.3-1.3" />
      </symbol>
      <symbol id="ic-busca" viewBox="0 0 24 24">
        <circle cx="10.8" cy="10.8" r="6" />
        <path d="M19.6 19.6L15.2 15.2" />
      </symbol>
      <symbol id="ic-sair" viewBox="0 0 24 24">
        <path d="M15.4 16.6L20 12l-4.6-4.6" />
        <path d="M20 12H9.4" />
        <path d="M12 4.6H6.8a2.2 2.2 0 0 0-2.2 2.2v10.4a2.2 2.2 0 0 0 2.2 2.2H12" />
      </symbol>
      <symbol id="ic-seta-baixo" viewBox="0 0 24 24">
        <path d="M6.4 9.4L12 15l5.6-5.6" />
      </symbol>
      <symbol id="ic-atencao" viewBox="0 0 24 24">
        <path d="M12 4.6l8.4 14.8H3.6z" />
        <path d="M12 10.2v3.6" />
        <path d="M12 16.6v.2" />
      </symbol>
      <symbol id="ic-arrastar" viewBox="0 0 24 24">
        <path
          d="M9 6.6v.1M9 12v.1M9 17.4v.1M15 6.6v.1M15 12v.1M15 17.4v.1"
          strokeWidth="3"
        />
      </symbol>
      <symbol id="ic-play" viewBox="0 0 24 24">
        <path d="M7.6 4.8v14.4L20 12z" fill="currentColor" stroke="none" />
      </symbol>
      <symbol id="ic-arquivo" viewBox="0 0 24 24">
        <path d="M13.4 3.4H7a2.4 2.4 0 0 0-2.4 2.4v12.4A2.4 2.4 0 0 0 7 20.6h10a2.4 2.4 0 0 0 2.4-2.4V9.4z" />
        <path d="M13.4 3.4v6h6" />
      </symbol>
      {/* Copiar para outra unidade: duas folhas, uma atrás da
          outra. É o desenho que todo mundo já conhece de "copiar"
          — e como a de trás fica visível só por um canto, dá pra
          ver que são DUAS mesmo num ícone de 18px. */}
      <symbol id="ic-copiar" viewBox="0 0 24 24">
        <rect x="9" y="9" width="11" height="11" rx="2" />
        <path d="M5.6 15H5a1.6 1.6 0 0 1-1.6-1.6V5A1.6 1.6 0 0 1 5 3.4h8.4A1.6 1.6 0 0 1 15 5v.6" />
      </symbol>
      <symbol id="ic-abrir" viewBox="0 0 24 24">
        <path d="M14 4.6h5.4V10" />
        <path d="M19.4 4.6L11 13" />
        <path d="M17 14v4.4a1.6 1.6 0 0 1-1.6 1.6H5.6A1.6 1.6 0 0 1 4 18.4V8.6A1.6 1.6 0 0 1 5.6 7H10" />
      </symbol>
      <symbol id="ic-baixar" viewBox="0 0 24 24">
        <path d="M12 4.4v10.2" />
        <path d="M7.6 10.6L12 15l4.4-4.4" />
        <path d="M4.6 19.4h14.8" />
      </symbol>
      {/* 📌 09/09/2026 — O OLHO, pro botão "Ver" do material de
          apoio. É o desenho que todo mundo já lê como "espiar
          antes", e ele precisa ser DIFERENTE do `abrir` (a seta
          saindo da caixa), que já significa "vai pra outro site"
          nos links do professor. Dois desenhos parecidos lado a
          lado fariam o aluno clicar no errado. */}
      <symbol id="ic-olho" viewBox="0 0 24 24">
        <path d="M2.6 12S6.4 5.4 12 5.4 21.4 12 21.4 12 17.6 18.6 12 18.6 2.6 12 2.6 12z" />
        <circle cx="12" cy="12" r="3.1" />
      </symbol>
      {/* 📌 10/09/2026 — O BALÃO DE CONVERSA, pras dúvidas (a aba
          nova do aluno e o "Dúvidas" do painel). Antes o painel
          usava o `aula` (a câmera), que diz "vídeo" e não
          "conversa". As duas linhas dentro são o texto: sem elas o
          balão vazio pode ser lido como "comentário" ou "aviso". */}
      <symbol id="ic-balao" viewBox="0 0 24 24">
        <path d="M6.8 4.4h10.4a2.4 2.4 0 0 1 2.4 2.4v7.4a2.4 2.4 0 0 1-2.4 2.4H11.2l-4.4 3.4v-3.4a2.4 2.4 0 0 1-2.4-2.4V6.8a2.4 2.4 0 0 1 2.4-2.4z" />
        <path d="M8.6 9.2h6.8M8.6 12.2h4.2" />
      </symbol>
      {/* 📌 02/10/2026 — O CLIPE, pro "Anexar arquivo" do chat de
          dúvidas. É o desenho que todo app de mensagem usa pra
          anexo; o `arquivo` (a folha) fica pro arquivo JÁ anexado. */}
      <symbol id="ic-clipe" viewBox="0 0 24 24">
        <path d="M19.2 11.6l-7.1 7.1a4.6 4.6 0 0 1-6.5-6.5l7.4-7.4a3 3 0 0 1 4.3 4.3l-7.3 7.3a1.5 1.5 0 0 1-2.1-2.1l6.6-6.6" />
      </symbol>
      {/* 📌 25/11/2026 — A MEDALHA, pro certificado do minicurso
          ("Baixar certificado" do aluno e "Certificados" do painel).
          A fita embaixo é o que separa de um simples círculo/alvo. */}
      <symbol id="ic-certificado" viewBox="0 0 24 24">
        <circle cx="12" cy="9" r="5.4" />
        <path d="M9.6 9.1l1.7 1.7 3.2-3.3" />
        <path d="M8.6 13.4L7 20.2l5-2.4 5 2.4-1.6-6.8" />
      </symbol>
    </svg>
  )
}
