param([switch]$HiddenProbeOnly)
Set-StrictMode -Version Latest
$ErrorActionPreference = 'Stop'
$sourcePath = Join-Path (Split-Path $PSScriptRoot -Parent) 'store-smtp-secret-recovery.ps1'
$source = [IO.File]::ReadAllText($sourcePath)
$tokens = $null; $parseErrors = $null
$ast = [Management.Automation.Language.Parser]::ParseFile($sourcePath, [ref]$tokens, [ref]$parseErrors)
if ($parseErrors.Count) { throw 'RECOVERY_SYNTAX_FAILED' }
$functions = @($ast.FindAll({param($node) $node -is [Management.Automation.Language.FunctionDefinitionAst]}, $false))
if ($functions.Count -ne 4) { throw 'RECOVERY_FUNCTION_SET_CHANGED' }
foreach ($function in $functions) { . ([ScriptBlock]::Create($function.Extent.Text)) }
$script:checks = 0
function Assert-OroStorageTest([bool]$Condition) {
    if (-not $Condition) { throw 'SYNTHETIC_STORAGE_ASSERTION_FAILED' }
    $script:checks++
}

if ($HiddenProbeOnly) {
    # Actual host interaction with FICTIONAL input only; never calls storage main.
    $a = $null; $b = $null; $one = $null; $two = $null
    try {
        $a = Read-Host 'SYNTHETIC ONLY: enter TestOnly12345678 at this hidden prompt' -AsSecureString
        $b = Read-Host 'SYNTHETIC ONLY: enter the same fictional input again' -AsSecureString
        $one = ConvertTo-OroSmtpBytes $a; $two = ConvertTo-OroSmtpBytes $b
        Assert-OroStorageTest ($a -is [Security.SecureString] -and $b -is [Security.SecureString])
        $expected = [Text.Encoding]::ASCII.GetBytes('TestOnly12345678')
        $difference = 0
        for ($i=0; $i -lt 16; $i++) { $difference = $difference -bor ($one[$i] -bxor $expected[$i]) -bor ($two[$i] -bxor $expected[$i]) }
        Assert-OroStorageTest ($difference -eq 0)
        Write-Output 'SYNTHETIC_REAL_HIDDEN_HOST_PASS_NO_STORAGE'
        exit 0
    } finally {
        if ($null -ne $a) { $a.Dispose() }; if ($null -ne $b) { $b.Dispose() }
        if ($null -ne $one) { [Array]::Clear($one,0,$one.Length) }
        if ($null -ne $two) { [Array]::Clear($two,0,$two.Length) }
    }
}

foreach ($separator in @([char]32,[char]0xA0,[char]0x2009,[char]0x202F)) {
    $secure = ConvertTo-SecureString ('Test'+$separator+'Only'+$separator+'1234'+$separator+'5678') -AsPlainText -Force
    $bytes = $null
    try {
        $bytes = ConvertTo-OroSmtpBytes $secure
        Assert-OroStorageTest ($bytes -is [byte[]] -and $bytes.Length -eq 16)
        Assert-OroStorageTest ([Text.Encoding]::ASCII.GetString($bytes) -ceq 'TestOnly12345678')
    } finally { $secure.Dispose(); if ($null -ne $bytes) { [Array]::Clear($bytes,0,$bytes.Length) } }
}
foreach ($bad in @('short','TestOnly123456789',('a'*65),('TestOnly1234567'+[char]0x200B),('TestOnly1234567'+[char]0x00E9),"TestOnly1234567`n",'TestOnly1234567!')) {
    $secure = ConvertTo-SecureString $bad -AsPlainText -Force
    $refused = $false
    try { $ignored = ConvertTo-OroSmtpBytes $secure }
    catch { $refused = $_.Exception.Message -in @('SMTP_INPUT_LENGTH_INVALID','SMTP_INPUT_INVALID_CHARACTER') }
    finally { $secure.Dispose() }
    Assert-OroStorageTest $refused
}

# Full scripts run only with explicitly retargeted disposable workspace paths
# and a fake hidden-input provider. Original/recovery scripts remain unchanged.
$fixtureRoot = Join-Path 'C:\xampp\htdocs\oroconnect\.codex-tmp' ('smtp-recovery-test-' + [Guid]::NewGuid().ToString('N'))
[void](New-Item -ItemType Directory -Path $fixtureRoot -ErrorAction Stop)
$ownedFiles = @(); $ownedDirectories = @()
try {
    foreach ($mode in @('first_bad','second_bad','mismatch','prompt_failure','unicode_success','existing')) {
        $target = Join-Path $fixtureRoot ('private-'+$mode)
        $fixturePath = Join-Path $fixtureRoot ($mode+'.ps1')
        $targetFile = Join-Path $target 'smtp-app-password.txt'
        if ($mode -eq 'existing') {
            [void](New-Item -ItemType Directory -Path $target -ErrorAction Stop)
            $ownedDirectories += $target
            [IO.File]::WriteAllText($targetFile,'UNCHANGED_SYNTHETIC_SENTINEL')
            $ownedFiles += $targetFile
        }
        $prelude = @'
$script:syntheticReadCount=0
function Read-OroSyntheticInput {
    param([string]$Prompt,[switch]$AsSecureString)
    $script:syntheticReadCount++
    if ($syntheticMode -eq 'prompt_failure') { throw 'SYNTHETIC_PRIVATE_ERROR_DO_NOT_PRINT' }
    $text='TestOnly12345678'
    if ($syntheticMode -eq 'first_bad' -and $script:syntheticReadCount -eq 1) { $text='short' }
    if ($syntheticMode -eq 'second_bad' -and $script:syntheticReadCount -eq 2) { $text='TestOnly1234567'+[char]0x200B }
    if ($syntheticMode -eq 'mismatch' -and $script:syntheticReadCount -eq 2) { $text='TestOnly87654321' }
    if ($syntheticMode -eq 'unicode_success' -and $script:syntheticReadCount -eq 1) { $text='Test'+[char]0xA0+'Only'+[char]0x202F+'1234'+[char]0x2009+'5678' }
    ConvertTo-SecureString $text -AsPlainText -Force
}
'@
        $needle = "    `$directory = Join-Path `$base 'oroconnect-unified-registration-mail'"
        Assert-OroStorageTest ($source.Contains($needle))
        $fixture = $source.Replace($needle, "    `$directory = '$target'")
        Assert-OroStorageTest (-not $fixture.Contains($needle))
        $fixture = $fixture.Replace('Read-Host ', 'Read-OroSyntheticInput ')
        $fixture = $fixture.Replace('param([switch]$CheckOnly)',('param([switch]$CheckOnly)' + "`n`$syntheticMode='$mode'`n" + $prelude))
        [IO.File]::WriteAllText($fixturePath,$fixture,[Text.UTF8Encoding]::new($false))
        $ownedFiles += $fixturePath
        $output = @(& powershell.exe -NoProfile -NonInteractive -ExecutionPolicy RemoteSigned -File $fixturePath 2>&1)
        $actualCode = $LASTEXITCODE
        $text = $output -join "`n"
        Assert-OroStorageTest (-not $text.Contains('TestOnly12345678') -and -not $text.Contains('TestOnly87654321') -and -not $text.Contains('SYNTHETIC_PRIVATE_ERROR_DO_NOT_PRINT'))
        if ($mode -eq 'unicode_success') {
            $ownedDirectories += $target; $ownedFiles += $targetFile
            Assert-OroStorageTest ($actualCode -eq 0 -and $text.Contains('PRIVATE_SMTP_PASSWORD_STORED_ACL_VERIFIED_NO_EMAIL'))
            Assert-OroStorageTest ([Text.Encoding]::ASCII.GetString([IO.File]::ReadAllBytes($targetFile)) -ceq 'TestOnly12345678')
            $sid=[Security.Principal.WindowsIdentity]::GetCurrent().User
            Assert-OroSmtpPrivateAcl ([IO.DirectoryInfo]::new($target)) $sid
            Assert-OroSmtpPrivateAcl ([IO.FileInfo]::new($targetFile)) $sid
            Assert-OroStorageTest $true
        } else {
            Assert-OroStorageTest ($actualCode -eq 1)
            $expected = switch ($mode) {
                'first_bad' { 'phase=FIRST_INPUT_VALIDATION code=SMTP_INPUT_LENGTH_INVALID' }
                'second_bad' { 'phase=SECOND_INPUT_VALIDATION code=SMTP_INPUT_INVALID_CHARACTER' }
                'mismatch' { 'phase=CONFIRMATION_MATCH code=SMTP_INPUT_MISMATCH' }
                'prompt_failure' { 'phase=FIRST_HIDDEN_PROMPT code=SMTP_HIDDEN_PROMPT_FAILED' }
                'existing' { 'phase=PREFLIGHT code=SMTP_DESTINATION_ALREADY_EXISTS_STOP' }
            }
            Assert-OroStorageTest $text.Contains($expected)
            if ($mode -eq 'existing') {
                Assert-OroStorageTest ([IO.File]::ReadAllText($targetFile) -ceq 'UNCHANGED_SYNTHETIC_SENTINEL')
            } else { Assert-OroStorageTest (-not (Test-Path -LiteralPath $target)) }
        }
    }
    [ordered]@{status='PASS';checks=$script:checks;synthetic_only=$true;actual_password_read=$false;actual_destination_written=$false;smtp_calls=0} | ConvertTo-Json -Compress
} finally {
    $resolved = [IO.Path]::GetFullPath($fixtureRoot)
    if (-not $resolved.StartsWith('C:\xampp\htdocs\oroconnect\.codex-tmp\smtp-recovery-test-', [StringComparison]::OrdinalIgnoreCase)) { throw 'SYNTHETIC_CLEANUP_REFUSED' }
    foreach ($path in $ownedFiles) { if (Test-Path -LiteralPath $path) { Remove-Item -LiteralPath $path -ErrorAction Stop } }
    foreach ($path in $ownedDirectories) { if (Test-Path -LiteralPath $path) { Remove-Item -LiteralPath $path -ErrorAction Stop } }
    Remove-Item -LiteralPath $fixtureRoot -ErrorAction Stop
}
