// ============================================================
// main.jsx — O BOTÃO DE LIGAR.
//
// É o primeiro arquivo que o navegador roda. Ele faz só uma
// coisa: pega o App e desenha dentro daquela caixa vazia
// <div id="root"> que está no index.html.
// ============================================================

import { StrictMode } from 'react'
import { createRoot } from 'react-dom/client'
import { App } from './App'

// A ORDEM DOS ESTILOS IMPORTA: quando duas regras brigam, vence
// a última. Então vem primeiro o global (as cores da marca) e
// depois as peças, que podem ajustar detalhes.
import './estilos/global.css'
import './estilos/componentes.css'

createRoot(document.getElementById('root')).render(
  // StrictMode é um "fiscal" que só roda enquanto a gente
  // desenvolve. Ele avisa no console sobre coisas que ainda
  // funcionam hoje mas vão dar problema amanhã. Some sozinho no
  // site publicado.
  <StrictMode>
    <App />
  </StrictMode>,
)
