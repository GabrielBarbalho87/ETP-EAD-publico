// ============================================================
// vite.config.js — as instruções de montagem do site.
//
// O Vite é quem monta o site enquanto a gente trabalha (npm run
// dev) e quem gera a pasta pronta pra subir no servidor
// (npm run build).
// ============================================================

import { defineConfig } from 'vite'
import react from '@vitejs/plugin-react'

export default defineConfig({
  plugins: [react()],

  server: {
    port: 5173,

    // ----------------------------------------------------------
    // O TÚNEL PRA API.
    //
    // No seu computador o site roda na porta 5173 e a API na 8000.
    // São "endereços" diferentes, e o navegador não deixa um falar
    // com o outro à toa (é uma proteção dele, chamada CORS).
    //
    // Este túnel resolve isso: quando o site pedir algo que comece
    // com /api, o Vite pega o pedido e entrega na porta 8000 por
    // baixo dos panos. Pro navegador, parece tudo o mesmo lugar.
    //
    // 🔑 E é assim que vai ser em produção DE VERDADE: o site e a
    // API vão morar no mesmo endereço, e o .htaccess manda o /api
    // pro PHP. Ou seja: o código não muda na hora de subir.
    // ----------------------------------------------------------
    proxy: {
      '/api': {
        target: 'http://localhost:8000',
        changeOrigin: true,
      },
    },
  },

  build: {
    // A pasta pronta pra subir no servidor.
    outDir: 'dist',
  },
})
