<?php
// ============================================================
// unidades.example.php — MODELO de configuração das unidades.
// ------------------------------------------------------------
// COPIE este arquivo para "unidades.php" e preencha com os
// CodigoCliente + Token REAIS de cada unidade no Sponte.
// O arquivo "unidades.php" NÃO vai para o Git (está no .gitignore).
//
// Cada unidade da ETP é uma conta separada no Sponte, com seu
// próprio par CodigoCliente + Token.
// ============================================================

return [
    // A chave (ex: 'Vitória') deve ser IGUAL ao nome exibido no
    // seletor de unidade do login do frontend (LoginPage.jsx).
    'Vitória' => [
        'codigo_cliente' => 00000,          // número da conta no Sponte
        'token'          => 'TOKEN_AQUI',   // chave de acesso da API
    ],
    'Candeias' => [
        'codigo_cliente' => 00000,
        'token'          => 'TOKEN_AQUI',
    ],
    'Gravatá' => [
        'codigo_cliente' => 00000,
        'token'          => 'TOKEN_AQUI',
    ],
];
