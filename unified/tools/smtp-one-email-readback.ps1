# Read ONLY the three sanitized receipts. No transport, credential, or service access.
$ErrorActionPreference = 'Stop'
try {
    $expected = 'd1d5c8d7a9b8430c2285b61fce37b024'
    $pin = 'a14c6ebfd80ea2d4fe1fd4752aee86219012a2536c35039642fe93655cbcd797'
    $me = [Security.Principal.WindowsIdentity]::GetCurrent()
    if ($me.User.Value -ne 'S-1-5-21-525161491-3375695521-667585846-1001') { throw 'OWNER_CONTEXT_REQUIRED' }
    $base = 'C:\Users\USER\AppData\Local\oroconnect-unified-registration-mail\one-email-test-20261206'
    foreach ($folder in @('C:\Users\USER\AppData\Local\oroconnect-unified-registration-mail', $base)) {
        $item = Get-Item -LiteralPath $folder -Force
        if (-not $item.PSIsContainer -or ($item.Attributes -band [IO.FileAttributes]::ReparsePoint)) { throw 'RECEIPT_PATH_REFUSED' }
    }
    $records = @{}
    foreach ($name in @('ATTEMPT.json','RESULT.json','WRAPPER-RESULT.json')) {
        $path = Join-Path $base $name
        $item = Get-Item -LiteralPath $path -Force
        if ($item.PSIsContainer -or ($item.Attributes -band [IO.FileAttributes]::ReparsePoint) -or $item.Length -lt 2 -or $item.Length -gt 8192) { throw 'RECEIPT_SHAPE_REFUSED' }
        $stream = [IO.FileStream]::new($path,[IO.FileMode]::Open,[IO.FileAccess]::Read,[IO.FileShare]::Read)
        try {
            if ($stream.Length -ne $item.Length) { throw 'RECEIPT_CHANGED' }
            $reader = [IO.StreamReader]::new($stream,[Text.UTF8Encoding]::new($false,$true),$true,1024,$true)
            try { $record = $reader.ReadToEnd() | ConvertFrom-Json } finally { $reader.Dispose() }
        } finally { $stream.Dispose() }
        if ($record.manifest_sha256 -cne $pin) { throw 'RECEIPT_MANIFEST_MISMATCH' }
        $records[$name] = $record
    }
    $a = $records['ATTEMPT.json']; $r = $records['RESULT.json']; $w = $records['WRAPPER-RESULT.json']
    if ($a.test_reference -cne $expected -or $r.test_reference -cne $expected) { throw 'TEST_REFERENCE_MISMATCH' }
    if ($a.status -cne 'ONE_ATTEMPT_RESERVED_BEFORE_DISPATCH' -or $a.max_messages -ne 1 -or $a.automatic_retry -isnot [bool] -or $a.automatic_retry) { throw 'ATTEMPT_SCOPE_MISMATCH' }
    foreach ($key in @('tls_confirmed','smtp_authentication_confirmed','smtp_data_acceptance_confirmed','transport_returned_success')) {
        if ($r.$key -isnot [bool] -or $r.$key -ne $true) { throw 'SMTP_SUCCESS_NOT_CONFIRMED' }
    }
    foreach ($key in @('connection_attempts','authentication_attempts','message_data_attempts')) {
        if ($r.$key -ne 1) { throw 'ATTEMPT_COUNT_MISMATCH' }
    }
    if ($r.status -cne 'SMTP_ACCEPTED_NOT_INBOX_CONFIRMED' -or $r.data_outcome_uncertain -isnot [bool] -or $r.data_outcome_uncertain -or
        $w.status -cne 'SMTP_ACCEPTED_NOT_INBOX_CONFIRMED' -or $w.child_exit_code -ne 0 -or
        $w.timed_out -isnot [bool] -or $w.timed_out -or $w.automatic_retry -isnot [bool] -or $w.automatic_retry) { throw 'WRAPPER_OR_TRANSPORT_NOT_CONFIRMED' }
    [ordered]@{
        test_reference = $expected; manifest_sha256 = $pin; reference_matches_both_receipts = $true
        tls_confirmed = $true; smtp_authentication_confirmed = $true; smtp_data_acceptance_confirmed = $true
        connection_attempts = 1; authentication_attempts = 1; message_data_attempts = 1
        child_exit_code = 0; timed_out = $false; automatic_retry = $false
        inbox_delivery = 'OWNER_CONFIRMED_SEPARATELY'; registration_otp_verification = 'NOT_RUN'
    } | ConvertTo-Json -Compress
    Write-Output 'SMTP_SAVED_RECEIPTS_MATCH_OWNER_REFERENCE_NO_EMAIL'
    exit 0
} catch {
    # Never echo arbitrary exception messages, JSON fields, credentials or mail content.
    $known = @('OWNER_CONTEXT_REQUIRED','RECEIPT_PATH_REFUSED','RECEIPT_SHAPE_REFUSED','RECEIPT_CHANGED',
        'RECEIPT_MANIFEST_MISMATCH','TEST_REFERENCE_MISMATCH','ATTEMPT_SCOPE_MISMATCH',
        'SMTP_SUCCESS_NOT_CONFIRMED','ATTEMPT_COUNT_MISMATCH','WRAPPER_OR_TRANSPORT_NOT_CONFIRMED')
    $code = if ($known -ccontains $_.Exception.Message) { $_.Exception.Message } else { 'RECEIPT_READ_OR_PARSE_FAILED' }
    Write-Output ('SMTP_RECEIPT_READBACK_STOP code='+$code)
    exit 1
}
