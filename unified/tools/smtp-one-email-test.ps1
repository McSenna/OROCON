param(
    [Parameter(Mandatory=$true)][ValidatePattern('^[a-f0-9]{64}$')][string]$ManifestSha256,
    [switch]$ExecuteApprovedOneEmail
)
Set-StrictMode -Version Latest
$ErrorActionPreference='Stop'
$phase='SOURCE_PREFLIGHT'
$attemptCreated=$false
$process=$null
try {
    $root=Split-Path $PSScriptRoot -Parent
    $manifestPath=Join-Path $root 'docs\SMTP-ONE-EMAIL-MANIFEST.json'
    if ((Get-FileHash -LiteralPath $manifestPath -Algorithm SHA256).Hash -ine $ManifestSha256) { throw 'SOURCE_PIN_REQUIRED' }
    $manifest=Get-Content -LiteralPath $manifestPath -Raw | ConvertFrom-Json
    if ($manifest.scope -ne 'one-owner-operated-smtp-diagnostic-no-registration-proof' -or $manifest.max_messages -ne 1) { throw 'SCOPE_INVALID' }
    foreach($entry in $manifest.files) {
        if ($entry.path.Contains('..') -or $entry.path.Contains(':') -or $entry.path.StartsWith('/')) { throw 'SOURCE_PATH_INVALID' }
        if ((Get-FileHash -LiteralPath (Join-Path $root $entry.path) -Algorithm SHA256).Hash -ine $entry.sha256) { throw 'SOURCE_CHANGED' }
    }
    foreach($entry in @(@('php','C:\xampp\php\php.exe'),@('ca','C:\xampp\apache\bin\curl-ca-bundle.crt'))) {
        if ((Get-FileHash -LiteralPath $entry[1] -Algorithm SHA256).Hash -ine $manifest.external_sha256.($entry[0])) { throw 'PHP_OR_CA_CHANGED' }
    }
    $phase='PRIVATE_METADATA_ONLY'
    $me=[Security.Principal.WindowsIdentity]::GetCurrent()
    if ($me.User.Value -ne 'S-1-5-21-525161491-3375695521-667585846-1001' -or $me.Owner.Value -ne $me.User.Value -or
        ([Security.Principal.WindowsPrincipal]::new($me)).IsInRole([Security.Principal.WindowsBuiltInRole]::Administrator)) { throw 'NORMAL_USER_SESSION_REQUIRED' }
    # Reuse the pinned storage helper's ACL/path functions, NEVER its main/input code.
    $helper=Join-Path $PSScriptRoot 'store-smtp-secret-recovery.ps1'
    $tokens=$null; $parseErrors=$null
    $ast=[Management.Automation.Language.Parser]::ParseFile($helper,[ref]$tokens,[ref]$parseErrors)
    if ($parseErrors.Count) { throw 'ACL_FUNCTION_SOURCE_INVALID' }
    $functions=@($ast.FindAll({param($node) $node -is [Management.Automation.Language.FunctionDefinitionAst]},$false))
    if ($functions.Count -ne 4) { throw 'ACL_FUNCTION_SET_CHANGED' }
    foreach($function in $functions) { . ([ScriptBlock]::Create($function.Extent.Text)) }
    $private='C:\Users\USER\AppData\Local\oroconnect-unified-registration-mail'
    $password=Join-Path $private 'smtp-app-password.txt'
    $attempt=Join-Path $private 'one-email-test-20261206'
    Assert-OroSmtpNoReparse $private
    Assert-OroSmtpPrivateAcl ([IO.DirectoryInfo]::new($private)) $me.User
    Assert-OroSmtpPrivateAcl ([IO.FileInfo]::new($password)) $me.User
    if ((Get-Item -LiteralPath $password -Force).Length -ne 16 -or (Test-Path -LiteralPath $attempt)) { throw 'PRIVATE_BINDING_OR_ATTEMPT_STATE_INVALID' }
    Write-Output 'SMTP_PRIVATE_BINDING_METADATA_VERIFIED_NO_SECRET_READ'

    $php='C:\xampp\php\php.exe'
    $script=Join-Path $PSScriptRoot 'smtp-one-email-test.php'
    $phpArguments='-n -d extension_dir=C:\xampp\php\ext -d extension=openssl -d display_errors=0 -d log_errors=0 -d zend.exception_ignore_args=1 -d disable_functions=mail,curl_exec,curl_multi_exec,exec,shell_exec,system,passthru,popen,proc_open "'+$script+'" '
    # Static mode never reads the password or constructs an SMTP client.
    $static=@(& $php -n -d extension_dir=C:\xampp\php\ext -d extension=openssl -d display_errors=0 -d log_errors=0 -d zend.exception_ignore_args=1 -d disable_functions=mail,curl_exec,curl_multi_exec,exec,shell_exec,system,passthru,popen,proc_open $script --check-only $ManifestSha256)
    $staticExit=$LASTEXITCODE
    if ($staticExit -ne 0) { throw 'STATIC_PHP_CHECK_FAILED' }
    $staticRecord=($static -join "`n") | ConvertFrom-Json
    if ($staticRecord.status -ne 'SMTP_STATIC_CHECK_PASS_NO_EMAIL' -or $staticRecord.credential_metadata -ne 'PASS') { throw 'STATIC_PHP_RESULT_INVALID' }
    if (-not $ExecuteApprovedOneEmail) {
        Write-Output 'SMTP_ONE_EMAIL_PREFLIGHT_PASS_NO_NETWORK_NO_ATTEMPT'
        exit 0
    }

    $phase='EXCLUSIVE_ATTEMPT_RESERVATION'
    $item=New-Item -ItemType Directory -Path $attempt -ErrorAction Stop
    $attemptCreated=$true
    Set-OroSmtpPrivateAcl $item $me.User
    Assert-OroSmtpPrivateAcl $item $me.User
    Assert-OroSmtpNoReparse $attempt
    $phase='ONE_APPROVED_SMTP_CHILD'
    $start=[Diagnostics.ProcessStartInfo]::new()
    $start.FileName=$php
    $start.Arguments=$phpArguments+'--execute-approved-one-email '+$ManifestSha256
    $start.WorkingDirectory=$root
    $start.UseShellExecute=$false; $start.CreateNoWindow=$true
    $start.RedirectStandardOutput=$true; $start.RedirectStandardError=$true
    $process=[Diagnostics.Process]::Start($start)
    $stdout=$process.StandardOutput.ReadToEndAsync()
    $stderr=$process.StandardError.ReadToEndAsync()
    $timedOut=-not $process.WaitForExit(90000)
    if ($timedOut) {
        # Only this exact owned Process object; never PID guessing or service stops.
        if (-not $process.HasExited) { $process.Kill() }
        if (-not $process.WaitForExit(5000)) { throw 'OWNED_SMTP_CHILD_STOP_UNCONFIRMED' }
    }
    $childExit=$process.ExitCode
    $safeStatus='SMTP_CHILD_STOP_UNCONFIRMED_DO_NOT_RETRY'
    if (-not $timedOut -and $childExit -eq 0 -and $stdout.Result.Length -lt 8192) {
        $observed=$stdout.Result | ConvertFrom-Json
        if ($observed.status -eq 'SMTP_ACCEPTED_NOT_INBOX_CONFIRMED' -and $observed.smtp_authentication_confirmed -eq $true -and
            $observed.tls_confirmed -eq $true -and $observed.smtp_data_acceptance_confirmed -eq $true -and
            $observed.connection_attempts -eq 1 -and $observed.authentication_attempts -eq 1 -and $observed.message_data_attempts -eq 1) {
            $safeStatus='SMTP_ACCEPTED_NOT_INBOX_CONFIRMED'
        }
    }
    $receipt=[ordered]@{status=$safeStatus;child_exit_code=$childExit;timed_out=$timedOut;manifest_sha256=$ManifestSha256;inbox_receipt='NOT_OBSERVED';registration_otp_verification='NOT_RUN';automatic_retry=$false;stderr_present=($stderr.Result.Length -gt 0)}
    $encoded=[Text.UTF8Encoding]::new($false).GetBytes(($receipt | ConvertTo-Json -Compress)+"`n")
    $file=[IO.FileStream]::new((Join-Path $attempt 'WRAPPER-RESULT.json'),[IO.FileMode]::CreateNew,[IO.FileAccess]::Write,[IO.FileShare]::None)
    try { $file.Write($encoded,0,$encoded.Length); $file.Flush($true) } finally { $file.Dispose() }
    # Never echo captured child stdout/stderr, exception messages or SMTP replies.
    $receipt | ConvertTo-Json -Compress
    if ($safeStatus -ne 'SMTP_ACCEPTED_NOT_INBOX_CONFIRMED') { exit 1 }
    Write-Output 'SMTP_ONE_EMAIL_ACCEPTED_REQUIRE_OWNER_INBOX_CONFIRMATION'
    exit 0
} catch {
    $safeCodes=@('SOURCE_PIN_REQUIRED','SCOPE_INVALID','SOURCE_PATH_INVALID','SOURCE_CHANGED','PHP_OR_CA_CHANGED',
        'NORMAL_USER_SESSION_REQUIRED','ACL_FUNCTION_SOURCE_INVALID','ACL_FUNCTION_SET_CHANGED',
        'PRIVATE_BINDING_OR_ATTEMPT_STATE_INVALID','STATIC_PHP_CHECK_FAILED','STATIC_PHP_RESULT_INVALID',
        'OWNED_SMTP_CHILD_STOP_UNCONFIRMED','SMTP_REPARSE_PATH_REFUSED','SMTP_PRIVATE_ITEM_REQUIRED',
        'SMTP_PRIVATE_ACL_REQUIRED','SMTP_PRIVATE_INHERITANCE_REQUIRED','SMTP_PRIVATE_OWNER_REQUIRED')
    $safeCode=if($safeCodes -ccontains $_.Exception.Message){$_.Exception.Message}else{'METADATA_OR_RUNTIME_OPERATION_FAILED'}
    Write-Output ('SMTP_ONE_EMAIL_STOP_PRESERVE_STATE_NO_RETRY phase='+$phase+' code='+$safeCode+' error_class='+$_.Exception.GetType().Name+' attempt_reserved='+$attemptCreated)
    exit 1
} finally { if ($null -ne $process) { $process.Dispose() } }
