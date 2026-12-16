param()
Set-StrictMode -Version Latest
$ErrorActionPreference='Stop';$oroSecure=$null;$oroPointer=[IntPtr]::Zero;$oroPhone=$null
try {
    $oroIdentity=[Security.Principal.WindowsIdentity]::GetCurrent();$oroSid=$oroIdentity.User
    if($oroSid.Value -cne 'S-1-5-21-525161491-3375695521-667585846-1001' -or ([Security.Principal.WindowsPrincipal]::new($oroIdentity)).IsInRole([Security.Principal.WindowsBuiltInRole]::Administrator)){throw 'NORMAL_REGISTERED_OWNER_REQUIRED'}
    $oroRoot=Join-Path ([Environment]::GetFolderPath([Environment+SpecialFolder]::LocalApplicationData)) 'oroconnect-textbee-current-redmi'
    function Assert-PlanPrivate([string]$Path){
        $oroItem=Get-Item -LiteralPath $Path -Force;$oroAcl=Get-Acl -LiteralPath $Path
        if($oroItem.Attributes -band [IO.FileAttributes]::ReparsePoint -or -not $oroAcl.AreAccessRulesProtected -or $oroAcl.GetOwner([Security.Principal.SecurityIdentifier]).Value -cne $oroSid.Value){throw 'PRIVATE_OWNER_CUSTODY_REQUIRED'}
        foreach($oroRule in $oroAcl.GetAccessRules($true,$true,[Security.Principal.SecurityIdentifier])){if($oroRule.AccessControlType -eq 'Allow' -and $oroRule.IdentityReference.Value -cne $oroSid.Value){throw 'PRIVATE_OWNER_CUSTODY_REQUIRED'}}
    }
    Assert-PlanPrivate $oroRoot;$oroBinding=Join-Path $oroRoot 'binding.PRIVATE.json';Assert-PlanPrivate $oroBinding
    $oroBindingPin='4a8f3ec9e2bfe146c2906bdfaf497ae8c79476a57436c0b7a50d0766c8c9d2b3'
    if((Get-FileHash -LiteralPath $oroBinding -Algorithm SHA256).Hash.ToLowerInvariant() -cne $oroBindingPin){throw 'EXISTING_BINDING_PIN_REQUIRED'}
    $oroResult=Join-Path $oroRoot 'READONLY-RESULT.json';Assert-PlanPrivate $oroResult
    if((Get-Item -LiteralPath $oroResult).Length -gt 16384){throw 'READONLY_RESULT_BOUND_REQUIRED'}
    $oroRead=[IO.File]::ReadAllText($oroResult)|ConvertFrom-Json
    if($oroRead.status -cne 'TEXTBEE_CURRENT_DEVICE_AND_FREE_USAGE_READONLY' -or $oroRead.authentication -cne 'PASS' -or $oroRead.device_binding_matches -ne $true -or $oroRead.free_plan_verified -ne $true -or $oroRead.sms_sent -ne 0){throw 'PREVIOUS_READONLY_PASS_REQUIRED'}
    $oroPlanFile=Join-Path $oroRoot 'SMS-TEST-PLAN-r1.PRIVATE.json'
    if(Test-Path -LiteralPath $oroPlanFile){throw 'PRESERVE_PREVIOUS_TEST_PLAN'}
    $oroSecure=Read-Host 'Designated authorized SMS test number (hidden; PH mobile only)' -AsSecureString
    if($oroSecure.Length -lt 11 -or $oroSecure.Length -gt 13){throw 'PH_MOBILE_NUMBER_REQUIRED'}
    $oroPointer=[Runtime.InteropServices.Marshal]::SecureStringToBSTR($oroSecure);$oroPhone=[Runtime.InteropServices.Marshal]::PtrToStringBSTR($oroPointer)
    if($oroPhone -cmatch '\A09[0-9]{9}\z'){$oroPhone='+63'+$oroPhone.Substring(1)}elseif($oroPhone -cmatch '\A639[0-9]{9}\z'){$oroPhone='+'+$oroPhone}
    if($oroPhone -cnotmatch '\A\+639[0-9]{9}\z'){throw 'PH_MOBILE_NUMBER_REQUIRED'}
    $oroMessage='OroConnect authorized SMS delivery test. Reference ORO-SMS-TEST-20261211-01. No action or reply is required.'
    $oroPlan=[ordered]@{schema='oroconnect-single-sms-test.v1';binding_sha256=$oroBindingPin;device_id='6a6d640525b54ad14b3948a5';recipient=$oroPhone;message=$oroMessage;reference='ORO-SMS-TEST-20261211-01';expires_at=[DateTimeOffset]::UtcNow.AddHours(24).ToUnixTimeSeconds();max_sms_messages=1;automatic_retry=$false;production_enabled=$false;send_authorized=$false;requires_separate_owner_confirmation=$true}
    $oroBytes=[Text.UTF8Encoding]::new($false).GetBytes(($oroPlan|ConvertTo-Json -Compress))
    $oroFile=[IO.FileStream]::new($oroPlanFile,[IO.FileMode]::CreateNew,[IO.FileAccess]::Write,[IO.FileShare]::None)
    try{$oroFile.Write($oroBytes,0,$oroBytes.Length);$oroFile.Flush($true)}finally{$oroFile.Dispose();[Array]::Clear($oroBytes,0,$oroBytes.Length)}
    # Parent directory is already owner-only; explicitly protect the new file too.
    $oroAcl=[Security.AccessControl.FileSecurity]::new();$oroAcl.SetOwner($oroSid);$oroAcl.SetAccessRuleProtection($true,$false);$oroAcl.AddAccessRule([Security.AccessControl.FileSystemAccessRule]::new($oroSid,'FullControl','Allow'));Set-Acl -LiteralPath $oroPlanFile -AclObject $oroAcl;Assert-PlanPrivate $oroPlanFile
    [ordered]@{status='SINGLE_SMS_TEST_PREPARED_NOT_AUTHORIZED_NOT_SENT';plan_sha256=(Get-FileHash -LiteralPath $oroPlanFile -Algorithm SHA256).Hash.ToLowerInvariant();recipient_last_four=$oroPhone.Substring($oroPhone.Length-4);message=$oroMessage;message_characters=$oroMessage.Length;max_sms_messages=1;send_authorized=$false;network_requests=0;sms_sent=0;credentials_printed=$false;production_changed=$false}|ConvertTo-Json -Compress
}catch{
    $oroCode=if($_.Exception.Message -cmatch '\A[A-Z_]+\z'){$_.Exception.Message}else{'PRIVATE_TEST_PLAN_UNCONFIRMED'}
    [ordered]@{status='TEST_PREPARATION_STOP_PRESERVE';code=$oroCode;network_requests=0;sms_sent=0;credentials_printed=$false;production_changed=$false}|ConvertTo-Json -Compress;exit 1
}finally{if($oroPointer -ne [IntPtr]::Zero){[Runtime.InteropServices.Marshal]::ZeroFreeBSTR($oroPointer)};if($null -ne $oroSecure){$oroSecure.Dispose()};$oroPhone=$null;$oroPlan=$null}
