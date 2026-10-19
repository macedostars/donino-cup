# O ferramentas/subir-ecossistema.bat EXECUTADO no cmd.exe de um Windows de
# verdade — o runner windows-latest do GitHub.
#
# POR QUE ISTO EXISTE
#
# tests/arranque_wine_test.sh executa o .bat no cmd do Wine, que e uma
# reimplementacao: o Wine 9.0 do Ubuntu roda "a && b" mesmo com a falhando,
# nao tem findstr /R, intercepta o choice e devolve a hora como "2:16 PM".
# Aqui os mesmos cenarios rodam no cmd.exe da Microsoft, com o mesmo
# simulado (tests/arranque-wine/simulado.c, compilado como .exe) no lugar de
# docker, curl, npm, ngrok e Docker Desktop. Duas conferencias so existem
# aqui: o relogio do Windows tem que sair em numeros, e a linha APP_DOCKER
# tem que apontar para o Program Files de verdade (cenario C2).
#
# Cada cenario e cronometrado de fora, e a tabela do fim diz quanto o .bat
# inteiro levou com os servicos respondendo na hora — o custo do proprio
# script. O tempo de subir Docker Desktop, MySQL e WhatsApp so existe no PC
# do dono, e o .bat agora escreve esse numero no fim da conferencia.
#
# Uso (no runner): pwsh tests/arranque-windows/cenarios.ps1 -Simulado simulado.exe

param([Parameter(Mandatory = $true)][string]$Simulado)

$Raiz = (Resolve-Path (Join-Path $PSScriptRoot '..\..')).Path
$BatReal = Join-Path $Raiz 'ferramentas\subir-ecossistema.bat'
$Simulado = (Resolve-Path $Simulado).Path
$Temp = if ($env:RUNNER_TEMP) { $env:RUNNER_TEMP } else { [IO.Path]::GetTempPath() }
$Area = Join-Path $Temp 'bancada-bat'
Remove-Item -Recurse -Force $Area -ErrorAction SilentlyContinue

$E = Join-Path $Area 'estado'
$Perfil = Join-Path $Area 'perfil'
$DockerDir = Join-Path $Perfil 'Downloads\polaris-2026-09-16-completo-v3'
$NgrokDir = Join-Path $Perfil 'Downloads\ngrok-v3-stable-windows-amd64'
$Bin = Join-Path $Area 'bin'
$BinChoice = Join-Path $Area 'bin-choice'
$Pf = Join-Path $Area 'pf'
$Sonda = Join-Path $Area 'sonda'
foreach ($d in $Bin, $BinChoice, $E, $DockerDir, (Join-Path $Perfil 'openWA'), $NgrokDir, (Join-Path $Pf 'Docker\Docker'), $Sonda) {
    New-Item -ItemType Directory -Force -Path $d | Out-Null
}
foreach ($n in 'docker', 'curl', 'npm', 'where', 'timeout') { Copy-Item $Simulado (Join-Path $Bin "$n.exe") }
Copy-Item $Simulado (Join-Path $BinChoice 'choice.exe')
Copy-Item $Simulado (Join-Path $NgrokDir 'ngrok.exe')
Copy-Item $Simulado (Join-Path $Pf 'Docker\Docker\Docker Desktop.exe')

# O mundo do .bat: o perfil aponta para a bancada, e os simulados vem antes
# de tudo no PATH (o runner tem docker, curl e npm de verdade, que nao podem
# ser chamados aqui). O Program Files da bancada entra pelo proprio cmd, com
# "set" antes do "call", como na bancada do Wine; o C2 roda sem ele.
$env:SIMULADO_ESTADO = "$E\"
$env:USERPROFILE = $Perfil
$env:PATH = "$Bin;$env:PATH"

$script:Checks = 0
$script:Falhas = 0
$script:Rodada = 0
$script:Tempos = New-Object System.Collections.Generic.List[object]
$script:Resumo = New-Object System.Collections.Generic.List[string]

function Check([string]$Rotulo, $Esperado, $Obtido) {
    $script:Checks++
    if ("$Esperado" -ne "$Obtido") {
        $script:Falhas++
        Write-Host "FALHA: $Rotulo (esperado='$Esperado' obtido='$Obtido')"
        # Na primeira falha de cada rodada, tudo o que a rodada deixou: sem
        # isso, o log do GitHub so diz QUE falhou, e nao por que.
        if (-not $script:Mostrou) {
            $script:Mostrou = $true
            Write-Host "::group::Tela, chamadas e linha do tempo da rodada '$script:Cenario'"
            Write-Host $script:Tela
            Write-Host '--- chamadas ---'
            Write-Host $script:Chamadas
            Write-Host '--- linha do tempo: hora de cada chamada e a linha de comando crua ---'
            Write-Host $script:Linhas
            Write-Host '--- o que ainda estava aberto no fim da rodada, e foi fechado ---'
            Write-Host $script:Fechadas
            Write-Host '::endgroup::'
        }
    } else {
        Write-Host "  ok  - $Rotulo"
    }
}

function Escrever([string]$Arquivo, [string]$Texto) { [IO.File]::WriteAllText($Arquivo, $Texto) }

function Mundo {
    Remove-Item -Recurse -Force $E -ErrorAction SilentlyContinue
    New-Item -ItemType Directory -Force -Path $E | Out-Null
    Remove-Item -Recurse -Force (Join-Path $DockerDir 'node_modules') -ErrorAction SilentlyContinue
    # .env sem quebra de linha no fim: a variavel nova nao pode grudar nele.
    Escrever (Join-Path $DockerDir '.env') "DB_HOST=db`nDB_NAME=polaris"
    Escrever (Join-Path $DockerDir '.env.example') "DB_HOST=db`n"
    Escrever (Join-Path $DockerDir 'docker-compose.yml') "version: `"3.8`"`nservices:`n  app:`n    image: php:8.2-apache`n"
    # Os cinco conteineres da foto de 18/10: o Redis e o OpenWA do Docker parados.
    Escrever (Join-Path $E 'ps') "app running`ndb running`nredis exited`ncalls running`nopenwa exited`n"
}

function Marca([string[]]$Nomes) { foreach ($n in $Nomes) { New-Item -ItemType File -Force -Path (Join-Path $E $n) | Out-Null } }

# Uma copia do .bat real com so aquelas linhas trocadas.
function Variante([string[]]$Trocas) {
    $s = [IO.File]::ReadAllText($BatReal)
    foreach ($t in $Trocas) {
        if ($t -eq 'pergunta-simulada') {
            $a = 'choice /C SN /N /M "'
            if (([regex]::Matches($s, [regex]::Escape($a))).Count -ne 1) { throw "pergunta nao encontrada" }
            $s = $s.Replace($a, '"' + (Join-Path $BinChoice 'choice.exe') + '" /C SN /N /M "')
            continue
        }
        $k, $v = $t.Split('=', 2)
        $re = '(?m)^set "' + [regex]::Escape($k) + '=.*"\r$'
        if (([regex]::Matches($s, $re)).Count -ne 1) { throw "linha set $k nao encontrada" }
        $s = [regex]::Replace($s, $re, ('set "' + $k + '=' + $v + '"' + "`r"))
    }
    $destino = Join-Path $Area "variante-$($script:Rodada + 1).bat"
    Escrever $destino $s
    return $destino
}

# As janelas que o .bat abre com "start" herdam a entrada e a saida da rodada,
# e as de "cmd /k" ficam esperando teclado. Fecha essas e qualquer simulado
# que ainda esteja de pe, espera cada um sair de verdade e devolve a lista.
function Fechar {
    $alvos = @(Get-CimInstance Win32_Process | Where-Object {
        ($_.Name -eq 'cmd.exe' -and $_.CommandLine -match '/k\s+(npm|ngrok)') -or
        ($_.ExecutablePath -and $_.ExecutablePath.StartsWith($Area, [StringComparison]::OrdinalIgnoreCase))
    })
    foreach ($a in $alvos) { Stop-Process -Id $a.ProcessId -Force -ErrorAction SilentlyContinue }
    foreach ($a in $alvos) { Wait-Process -Id $a.ProcessId -Timeout 10 -ErrorAction SilentlyContinue }
    ($alvos | ForEach-Object { "$($_.ProcessId) $($_.Name): $($_.CommandLine)" }) -join "`n"
}

function Rodar([string]$Nome, [string]$Bat = $BatReal, [switch]$ProgramFilesDeVerdade) {
    $script:Rodada++
    $n = $script:Rodada
    $script:Cenario = $Nome
    $script:Mostrou = $false
    # Arquivos novos a cada rodada: uma janela da rodada anterior pode segurar
    # os dela por um instante depois de fechada.
    $Log = Join-Path $Area "chamadas-$n.log"
    $env:SIMULADO_LOG = $Log
    $Tempo = Join-Path $Area "linhas-$n.txt"
    $env:SIMULADO_LINHA = $Tempo
    $entrada = Join-Path $Area "entrada-$n.txt"; Escrever $entrada ''
    $tela = Join-Path $Area "tela-$n.txt"; $erro = Join-Path $Area "erro-$n.txt"
    $pf = if ($ProgramFilesDeVerdade) { '' } else { "set `"ProgramFiles=$Pf`"& " }
    $cron = [Diagnostics.Stopwatch]::StartNew()
    $p = Start-Process -FilePath "$env:SystemRoot\System32\cmd.exe" -ArgumentList "/d /s /c `"${pf}call `"$Bat`"`"" `
        -RedirectStandardInput $entrada -RedirectStandardOutput $tela -RedirectStandardError $erro -NoNewWindow -PassThru
    if (-not $p.WaitForExit(240000)) {
        Stop-Process -Id $p.Id -Force -ErrorAction SilentlyContinue
        Write-Host "FALHA: o cenario '$Nome' passou de 4 minutos"
        $script:Falhas++
    }
    $cron.Stop()
    $script:Fechadas = Fechar
    Remove-Item Env:SIMULADO_LINHA
    $script:Linhas = [string](Get-Content -Raw $Tempo -ErrorAction SilentlyContinue)
    $script:Tela = ([string](Get-Content -Raw $tela -ErrorAction SilentlyContinue)) + ([string](Get-Content -Raw $erro -ErrorAction SilentlyContinue))
    $script:Chamadas = [string](Get-Content -Raw $Log -ErrorAction SilentlyContinue)
    $disse = [regex]::Match($script:Tela, 'Tempo ate a conferencia: (\d+) s')
    $script:Tempos.Add([pscustomobject]@{
        Cenario = $Nome
        Segundos = [math]::Round($cron.Elapsed.TotalSeconds, 1)
        BatDisse = if ($disse.Success) { "$($disse.Groups[1].Value) s" } else { '-' }
    })
}

function NaTela([string]$Texto) { ([regex]::Matches($script:Tela, [regex]::Escape($Texto))).Count }
function NasChamadas([string]$Re) { ([regex]::Matches($script:Chamadas, '(?m)' + $Re)).Count }
function NoEnv([string]$Re) { ([regex]::Matches([IO.File]::ReadAllText((Join-Path $DockerDir '.env')), '(?m)' + $Re)).Count }

# --- Duas sondas do cmd.exe, antes dos cenarios ----------------------------
# Nao sao conferencias: dizem como este Windows trata duas coisas de que a
# bancada depende. Explicam a primeira rodada daqui, em 19/10, em que o
# cenario A nao viu o Docker Desktop simulado ligar o motor.
Write-Host ""
Write-Host "=== Sondas do cmd.exe ==="
# 1) Um ProgramFiles trocado no PowerShell chega ao cmd filho?
$antes = $env:ProgramFiles
$env:ProgramFiles = 'X:\sonda-do-program-files'
$saida = Join-Path $Sonda 'program-files.txt'
Start-Process -FilePath "$env:SystemRoot\System32\cmd.exe" -ArgumentList '/d /c echo %ProgramFiles%' `
    -RedirectStandardOutput $saida -NoNewWindow -Wait
$env:ProgramFiles = $antes
$visto = ([string](Get-Content -Raw $saida -ErrorAction SilentlyContinue)).Trim()
$s1 = "sonda 1: ProgramFiles trocado no PowerShell para X:\sonda-do-program-files; o cmd filho viu: $visto"
Write-Host $s1; $script:Resumo.Add($s1)
# 2) Que linha de comando o 'start "" "...\Docker Desktop.exe"' do .bat
#    entrega ao programa? O simulado anota a linha crua em SIMULADO_LINHA.
$linha = Join-Path $Sonda 'linha.txt'
$desktopSonda = Join-Path $Sonda 'Docker Desktop.exe'
Copy-Item $Simulado $desktopSonda
$env:SIMULADO_LINHA = $linha
$env:SIMULADO_LOG = Join-Path $Sonda 'chamadas.log'
Start-Process -FilePath "$env:SystemRoot\System32\cmd.exe" -ArgumentList "/d /s /c `"start `"`" `"$desktopSonda`"`"" -NoNewWindow -Wait
for ($i = 0; $i -lt 100 -and -not (Test-Path $linha); $i++) { Start-Sleep -Milliseconds 100 }
Remove-Item Env:SIMULADO_LINHA
$recebida = if (Test-Path $linha) { ([string](Get-Content -Raw $linha)).Trim() } else { '(nada: o programa nao rodou em 10 s)' }
$s2 = "sonda 2: start `"`" `"$desktopSonda`" entregou ao programa a linha -> $recebida"
Write-Host $s2; $script:Resumo.Add($s2)
$null = Fechar

Write-Host ""
Write-Host "=== A: o dia da foto - motor do Docker desligado, nada de pe ==="
Mundo; Rodar 'A: motor desligado, nada de pe'
Check 'abre o Docker Desktop' 1 (NasChamadas '^docker desktop')
Check 'espera o motor e segue' 1 (NaTela 'o motor do Docker respondeu.')
Check 'o compose roda na pasta do Docker' 1 (NasChamadas '^docker compose up -d --build \| pasta=.*polaris-2026-09-16-completo-v3\r?$')
Check 'explica o aviso da linha version' 1 (NaTela 'ainda tem a linha "version:"')
Check 'os jogos sobem na pasta deles' 1 (NasChamadas '^npm run dev \| pasta=.*polaris-2026-09-16-completo-v3\r?$')
Check 'o OpenWA sobe na pasta dele' 1 (NasChamadas '^npm start \| pasta=.*openWA\r?$')
Check 'o Ngrok sobe na pasta dele' 1 (NasChamadas '^ngrok http 2785 \| pasta=.*ngrok-v3-stable-windows-amd64\r?$')
Check 'a ultima linha do .env nao ganhou nada grudado' 1 (NoEnv '^DB_NAME=polaris\r?$')
Check 'POLARIS_PHP_URL entrou numa linha propria' 1 (NoEnv '^POLARIS_PHP_URL=http://localhost/api/polaris\.php\r?$')
Check 'PORT nao entrou no .env' 0 (NoEnv '^PORT=')
Check 'as chamadas sao conferidas pela recusa sem login' 1 (NaTela '[ok]   Chamadas na 2785 - recusou sem login, como deve')
Check 'o Redis parado aparece como FORA' 1 (NaTela '[FORA] conteiner redis - exited')
Check 'a conta de problemas bate' 1 (NaTela 'Linhas com problema: 2')
Check 'nenhuma mensagem saiu mutilada' 0 (NaTela '[]')
# So o Windows responde esta: o relogio de verdade tem que virar numero.
Check 'o relogio do Windows e lido: o tempo sai em numeros' 1 `
    ([regex]::Matches($script:Tela, '(?m)^  Tempo ate a conferencia: \d+ s - Docker \d+ s, jogos \d+ s, OpenWA \d+ s, tunel \d+ s\r?$')).Count
Check 'e nenhum erro de numero na tela' 0 ([regex]::Matches($script:Tela, 'Invalid number|Missing operand|inv.lido')).Count

Write-Host ""
Write-Host "=== B: rodar de novo, com tudo de pe ==="
Rodar 'B: rodar de novo, tudo de pe'
Check 'nao abre outro servidor de jogos' 0 (NasChamadas '^npm run dev')
Check 'nao abre outro OpenWA' 0 (NasChamadas '^npm start')
Check 'nao abre outro tunel' 0 (NasChamadas '^ngrok')
Check 'nao duplica variavel no .env' 1 (NoEnv '^POLARIS_PHP_URL=')
Check 'nao espera por jogos que ja estavam de pe' 0 (NaTela 'ainda nao atendem na porta')

Write-Host ""
Write-Host "=== C: o motor do Docker nunca liga ==="
Mundo; Marca 'motor_nao_liga'; Rodar 'C: o motor nunca liga'
Check 'abre o Docker Desktop' 1 (NasChamadas '^docker desktop')
Check 'avisa que o motor nao respondeu' 1 (NaTela 'o motor do Docker nao respondeu em 3 minutos')
Check 'nao chama o compose sem motor' 0 (NasChamadas '^docker compose up')
Check 'o resto sobe assim mesmo' 1 (NasChamadas '^npm start')
Check 'a conferencia diz que o Docker ficou fora' 1 (NaTela '[FORA] Docker - o motor nao respondeu')

Write-Host ""
Write-Host "=== C2: o Docker Desktop nao esta onde o .bat procura ==="
# O .bat sem a bancada no Program Files: a linha APP_DOCKER tem que apontar
# para onde o instalador poe o Docker Desktop, e o aviso tem que mostrar
# esse caminho inteiro.
$DesktopDeVerdade = Join-Path ([Environment]::GetFolderPath('ProgramFiles')) 'Docker\Docker\Docker Desktop.exe'
if (Test-Path $DesktopDeVerdade) {
    Write-Host "  --  pulado: este runner tem um Docker Desktop de verdade em $DesktopDeVerdade, e a bancada nao abre programa de verdade"
} else {
    Mundo; Rodar 'C2: Docker Desktop fora do lugar' -ProgramFilesDeVerdade
    Check 'diz que nao achou o Docker Desktop' 1 (NaTela 'nao achei o Docker Desktop em:')
    Check 'e mostra o caminho inteiro, no Program Files de verdade' 1 `
        ([regex]::Matches($script:Tela, '(?m)^\s+' + [regex]::Escape($DesktopDeVerdade) + '\r?$')).Count
    Check 'pede para abrir pelo menu Iniciar' 1 (NaTela 'Abra o Docker Desktop pelo menu Iniciar - eu espero.')
    Check 'nao abre nada no lugar' 0 (NasChamadas '^docker desktop')
    Check 'e segue sem o motor' 1 (NaTela 'o motor do Docker nao respondeu em 3 minutos')
}

Write-Host ""
Write-Host "=== D: o que a rota de chamadas responde ==="
Mundo; Marca 'motor'; Escrever (Join-Path $E 'codigo_chamadas') '200'; Rodar 'D1: chamadas abertas sem login'
Check '200 sem login e ERRO' 1 (NaTela '[ERRO] Chamadas na 2785 - entregou a lista de pessoas SEM login')
Mundo; Marca 'motor'; Escrever (Join-Path $E 'codigo_chamadas') '404'; Rodar 'D2: OpenWA sem a rota'
Check '404 e OpenWA sem a rota' 1 (NaTela '[FORA] Chamadas na 2785 - o OpenWA atende, mas sem a rota de chamadas')

Write-Host ""
Write-Host "=== E: SERVICOS com so o que tem uso ==="
Mundo; Marca 'motor'; Rodar 'E: SERVICOS preenchido' (Variante @('SERVICOS=app db calls'))
Check 'o compose sobe so a lista' 1 (NasChamadas '^docker compose up -d --build app db calls \|')
Check 'o que ficou fora da lista nao conta como problema' 1 (NaTela '[--]   conteiner redis - exited, fora da lista SERVICOS')
Check 'sem problema, a tela diz isso' 1 (NaTela 'Nenhuma linha [FORA] ou [ERRO] nesta medicao.')

Write-Host ""
Write-Host "=== F: RECRIAR=1 - so o S derruba ==="
foreach ($caso in @(@('S', 1, 'S'), @('N', 0, 'N'), @('X0', 0, 'Ctrl+C (0)'), @('X255', 0, 'erro do choice (255)'))) {
    Mundo; Marca 'motor'; Escrever (Join-Path $E 'resposta_choice') $caso[0]
    Rodar "F: RECRIAR=1, resposta $($caso[2])" (Variante @('RECRIAR=1', 'pergunta-simulada'))
    Check "resposta $($caso[2]): down rodou $($caso[1]) vez(es)" $caso[1] (NasChamadas '^docker compose down')
}
Check 'sem volume nomeado, avisa que o banco volta vazio' 1 (NaTela 'banco aparece VAZIO')

Write-Host ""
Write-Host "=== G: a construcao das imagens falha ==="
Mundo; Marca 'motor', 'compose_falha_build'; Rodar 'G: construcao falha'
Check 'tenta de novo sem reconstruir' 1 (NasChamadas '^docker compose up -d \|')
Check 'e o site sobe na segunda' 1 (NaTela '[ok]   Site PHP+Apache na 80')

Write-Host ""
Write-Host "=== H: falta o comando docker ==="
Mundo; Marca 'sem_docker'; Rodar 'H: falta o docker'
Check 'diz o que falta' 1 (NaTela '[x] nao achei o comando docker')
Check 'e nao sobe nada' 0 (NasChamadas '^(npm|ngrok|docker compose)')

Write-Host ""
Write-Host "=== I: TUNEL=0 ==="
Mundo; Marca 'motor'; Rodar 'I: TUNEL=0' (Variante @('TUNEL=0'))
Check 'nao abre o Ngrok' 0 (NasChamadas '^ngrok')
Check 'a conferencia diz que esta fechado de proposito' 1 (NaTela '[--]   Tunel Ngrok - fechado, TUNEL=0 no topo')
Check 'e nao manda olhar uma janela que nao existe' 0 (NaTela 'A URL publica do tunel esta na janela')

Write-Host ""
Write-Host "=== J: so os jogos estavam fora - a conferencia espera por eles ==="
# Com o OpenWA e o tunel ja de pe, os passos 3 e 4 pulam, e a conferencia
# perguntava a 3000 logo depois de abrir a janela dos jogos: [FORA] num Node
# que ainda estava subindo. Foi o que o cenario E mostrou aqui em 19/10.
# O simulado so atende a 3000 a partir do 4o pedido.
Mundo; Marca 'motor', 'openwa', 'tunel', 'jogos_lentos'; Rodar 'J: so os jogos fora'
Check 'espera os jogos antes da conferencia' 1 (NaTela 'ainda nao atendem na porta 3000')
Check 'e diz quando eles respondem' 1 (NaTela 'os jogos responderam.')
Check 'a conferencia mede os jogos de pe' 1 (NaTela '[ok]   Jogos na 3000 - respondeu HTTP 200')
Check 'so os dois conteineres parados contam' 1 (NaTela 'Linhas com problema: 2')

Write-Host ""
Write-Host "=== Quanto o .bat inteiro levou, no cmd.exe do Windows, com os servicos simulados ==="
$script:Tempos | Format-Table -AutoSize | Out-String | Write-Host
if ($env:GITHUB_STEP_SUMMARY) {
    $linhas = @('## O .bat no cmd.exe do Windows', '')
    foreach ($r in $script:Resumo) { $linhas += "- $r" }
    $linhas += @('', '| Cenario | Tempo do .bat inteiro | O que o .bat escreveu |', '|---|---:|---:|')
    foreach ($t in $script:Tempos) { $linhas += "| $($t.Cenario) | $($t.Segundos) s | $($t.BatDisse) |" }
    $linhas += ''
    $linhas += "Servicos simulados respondendo na hora: o tempo e o custo do proprio script. $script:Checks conferencias, $script:Falhas falha(s)."
    $linhas | Out-File -Append -Encoding utf8 $env:GITHUB_STEP_SUMMARY
}

Write-Host ""
if ($script:Falhas -eq 0) {
    Write-Host "PASS - Arranque no cmd.exe do Windows (Total: $script:Checks checks, 0 failed.)"
    exit 0
}
Write-Host "FALHOU - Arranque no cmd.exe do Windows (Total: $script:Checks checks, $script:Falhas failed.)"
exit 1
