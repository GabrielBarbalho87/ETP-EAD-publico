// ============================================================
// unidades.js — AS TRÊS UNIDADES DA ETP, EM UM LUGAR SÓ.
//
// Lista fixa de propósito: o servidor não tem rota pública que
// liste unidades, e nem deveria ter — isso contaria pra qualquer
// estranho como a escola é organizada.
//
// ⚠️ Os nomes precisam bater LETRA POR LETRA com a coluna `nome`
// da tabela `unidades` no banco, acento incluído: é por esse
// nome que o servidor encontra a unidade.
//
// Está aqui, e não dentro de uma tela, porque DUAS telas usam a
// mesma lista: o login do aluno e o seletor do super-admin no
// painel. Duas cópias viram duas verdades no dia em que abrir
// uma quarta unidade.
// ============================================================

export const UNIDADES = ['Vitória', 'Candeias', 'Gravatá']
