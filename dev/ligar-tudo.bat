@echo off
REM ============================================================
REM ligar-tudo.bat — LIGA O AMBIENTE DE DESENVOLVIMENTO.
REM
REM Da dois cliques aqui antes de comecar a trabalhar.
REM Ele liga as tres pecas, cada uma na sua janela:
REM
REM   1. O BANCO DE DADOS (MariaDB do XAMPP)
REM   2. A API (o PHP que responde em /api)
REM   3. O SITE (o React, que abre em localhost:5173)
REM
REM Pra desligar, e so fechar as janelas que abriram.
REM ============================================================

echo.
echo  ====================================================
echo   LIGANDO O AMBIENTE DO EAD
echo  ====================================================
echo.

REM ---------- 1. O BANCO ----------
REM Se ja estiver rodando, nao liga de novo (dois bancos no mesmo
REM lugar brigam pelos arquivos e um deles cai).
tasklist /FI "IMAGENAME eq mysqld.exe" 2>NUL | find /I "mysqld.exe" >NUL
if %ERRORLEVEL%==0 (
    echo  [1/3] Banco de dados: JA ESTAVA LIGADO
) else (
    echo  [1/3] Banco de dados: ligando...
    start "BANCO - EAD" /MIN C:\xampp\mysql\bin\mysqld.exe --defaults-file=C:\xampp\mysql\bin\my.ini --standalone
    REM Da um tempinho pro banco terminar de subir antes da API
    REM tentar falar com ele.
    timeout /t 4 /nobreak >NUL
)

REM ---------- 2. A API ----------
echo  [2/3] API: ligando em http://localhost:8000
start "API - EAD" cmd /k "cd /d %~dp0..\backend && C:\xampp\php\php.exe -S localhost:8000 -t public public/index.php"

timeout /t 2 /nobreak >NUL

REM ---------- 3. O SITE ----------
echo  [3/3] Site: ligando em http://localhost:5173
start "SITE - EAD" cmd /k "cd /d %~dp0..\frontend && npm run dev"

echo.
echo  ====================================================
echo   PRONTO. Espere alguns segundos e abra:
echo.
echo     Site do aluno/escola ...  http://localhost:5173
echo.
echo   Pra entrar como ALUNO de teste, de dois cliques em:
echo     abrir-como-aluno.bat
echo.
echo   Pra entrar como ESCOLA, use no proprio site:
echo     usuario: admin
echo  ====================================================
echo.
pause
