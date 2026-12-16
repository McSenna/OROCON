param([switch]$CheckOnly)

# Windows PowerShell 5.1. Owner-operated private storage only: no SMTP/runtime setup.
Set-StrictMode -Version Latest
$ErrorActionPreference = 'Stop'

function ConvertTo-OroSmtpBytes {
    param([Parameter(Mandatory=$true)][Security.SecureString]$Value)
    $pointer = [IntPtr]::Zero
    $bytes = New-Object byte[] 16
    $completed = $false
    try {
        if ($Value.Length -gt 64) { throw 'SMTP_INPUT_INVALID' }
        $pointer = [Runtime.InteropServices.Marshal]::SecureStringToBSTR($Value)
        $count = 0
        for ($i = 0; $i -lt $Value.Length; $i++) {
            $character = [Runtime.InteropServices.Marshal]::ReadInt16($pointer, 2 * $i)
            if ($character -eq 32) { continue } # Google display grouping spaces only.
            $allowed = ($character -ge 48 -and $character -le 57) -or
                ($character -ge 65 -and $character -le 90) -or
                ($character -ge 97 -and $character -le 122)
            if (-not $allowed -or $count -ge 16) { throw 'SMTP_INPUT_INVALID' }
            $bytes[$count] = [byte]$character
            $count++
        }
        if ($count -ne 16) { throw 'SMTP_INPUT_INVALID' }
        $completed = $true
        return ,$bytes
    } finally {
        if ($pointer -ne [IntPtr]::Zero) {
            [Runtime.InteropServices.Marshal]::ZeroFreeBSTR($pointer)
        }
        if (-not $completed) { [Array]::Clear($bytes, 0, $bytes.Length) }
    }
}

function Assert-OroSmtpNoReparse {
    param([Parameter(Mandatory=$true)][string]$Path)
    $cursor = [IO.DirectoryInfo]::new($Path)
    while ($null -ne $cursor) {
        if ($cursor.Exists -and (($cursor.Attributes -band [IO.FileAttributes]::ReparsePoint) -ne 0)) {
            throw 'SMTP_REPARSE_PATH_REFUSED'
        }
        $cursor = $cursor.Parent
    }
}

function Set-OroSmtpPrivateAcl {
    param([Parameter(Mandatory=$true)][IO.FileSystemInfo]$Item,
          [Parameter(Mandatory=$true)][Security.Principal.SecurityIdentifier]$Sid)
    # Do not request ownership changes or administrator privileges.
    if ($Item.GetAccessControl().GetOwner([Security.Principal.SecurityIdentifier]).Value -ne $Sid.Value) {
        throw 'SMTP_PRIVATE_OWNER_REQUIRED'
    }
    if ($Item -is [IO.DirectoryInfo]) {
        $acl = [Security.AccessControl.DirectorySecurity]::new()
        $inheritance = [Security.AccessControl.InheritanceFlags]'ContainerInherit, ObjectInherit'
    } else {
        $acl = [Security.AccessControl.FileSecurity]::new()
        $inheritance = [Security.AccessControl.InheritanceFlags]::None
    }
    $acl.SetAccessRuleProtection($true, $false)
    $rule = [Security.AccessControl.FileSystemAccessRule]::new($Sid,
        [Security.AccessControl.FileSystemRights]::FullControl, $inheritance,
        [Security.AccessControl.PropagationFlags]::None,
        [Security.AccessControl.AccessControlType]::Allow)
    [void]$acl.AddAccessRule($rule)
    $Item.SetAccessControl($acl)
}

function Assert-OroSmtpPrivateAcl {
    param([Parameter(Mandatory=$true)][IO.FileSystemInfo]$Item,
          [Parameter(Mandatory=$true)][Security.Principal.SecurityIdentifier]$Sid)
    $Item.Refresh()
    if (-not $Item.Exists -or (($Item.Attributes -band [IO.FileAttributes]::ReparsePoint) -ne 0)) {
        throw 'SMTP_PRIVATE_ITEM_REQUIRED'
    }
    $acl = $Item.GetAccessControl()
    $rules = @($acl.GetAccessRules($true, $true, [Security.Principal.SecurityIdentifier]))
    if (-not $acl.AreAccessRulesProtected -or $acl.GetOwner([Security.Principal.SecurityIdentifier]).Value -ne $Sid.Value -or
        $rules.Count -ne 1 -or $rules[0].IdentityReference.Value -ne $Sid.Value -or
        $rules[0].IsInherited -or
        $rules[0].AccessControlType -ne [Security.AccessControl.AccessControlType]::Allow -or
        $rules[0].FileSystemRights -ne [Security.AccessControl.FileSystemRights]::FullControl) {
        throw 'SMTP_PRIVATE_ACL_REQUIRED'
    }
    $expected = if ($Item -is [IO.DirectoryInfo]) {
        [Security.AccessControl.InheritanceFlags]'ContainerInherit, ObjectInherit'
    } else { [Security.AccessControl.InheritanceFlags]::None }
    if ($rules[0].InheritanceFlags -ne $expected -or
        $rules[0].PropagationFlags -ne [Security.AccessControl.PropagationFlags]::None) {
        throw 'SMTP_PRIVATE_INHERITANCE_REQUIRED'
    }
}

$phase = 'PREFLIGHT'
$first = $null; $second = $null; $bytes = $null; $confirmation = $null; $stream = $null
try {
    if ($PSVersionTable.PSVersion.Major -ne 5 -or $PSVersionTable.PSEdition -ne 'Desktop') {
        throw 'WINDOWS_POWERSHELL_51_REQUIRED'
    }
    $base = [Environment]::GetFolderPath([Environment+SpecialFolder]::LocalApplicationData)
    if ($base -ine 'C:\Users\USER\AppData\Local') { throw 'EXPECTED_WINDOWS_PROFILE_REQUIRED' }
    $directory = Join-Path $base 'oroconnect-unified-registration-mail'
    $destination = Join-Path $directory 'smtp-app-password.txt'
    $sid = [Security.Principal.WindowsIdentity]::GetCurrent().User
    Assert-OroSmtpNoReparse -Path $directory
    if (Test-Path -LiteralPath $directory) { throw 'SMTP_DESTINATION_ALREADY_EXISTS_STOP' }
    if ($CheckOnly) {
        Write-Output 'PRIVATE_SMTP_STORAGE_PREFLIGHT_PASS_NOT_STORED'
        exit 0
    }

    $phase = 'HIDDEN_INPUT'
    $first = Read-Host 'Replacement Gmail app password (hidden input)' -AsSecureString
    $second = Read-Host 'Enter the same app password again (hidden input)' -AsSecureString
    $bytes = ConvertTo-OroSmtpBytes -Value $first
    $confirmation = ConvertTo-OroSmtpBytes -Value $second
    $difference = 0
    for ($i = 0; $i -lt 16; $i++) { $difference = $difference -bor ($bytes[$i] -bxor $confirmation[$i]) }
    if ($difference -ne 0) { throw 'SMTP_INPUT_MISMATCH' }

    $phase = 'PRIVATE_DIRECTORY'
    # New-Item refuses an existing directory. No secret is written before ACL verification.
    $item = New-Item -ItemType Directory -Path $directory -ErrorAction Stop
    Set-OroSmtpPrivateAcl -Item $item -Sid $sid
    Assert-OroSmtpNoReparse -Path $directory
    Assert-OroSmtpPrivateAcl -Item $item -Sid $sid

    $phase = 'EXCLUSIVE_FILE'
    $stream = [IO.FileStream]::new($destination, [IO.FileMode]::CreateNew,
        [IO.FileAccess]::Write, [IO.FileShare]::None)
    try {
        # Directory protection already limits inherited access to the current user.
        $stream.Write($bytes, 0, $bytes.Length)
        $stream.Flush($true)
    } finally { $stream.Dispose(); $stream = $null }
    $file = [IO.FileInfo]::new($destination)
    Set-OroSmtpPrivateAcl -Item $file -Sid $sid
    $phase = 'READ_ONLY_POSTCHECK'
    Assert-OroSmtpNoReparse -Path $directory
    Assert-OroSmtpPrivateAcl -Item $item -Sid $sid
    Assert-OroSmtpPrivateAcl -Item $file -Sid $sid
    $file.Refresh()
    if ($file.Length -ne 16) { throw 'SMTP_PRIVATE_FILE_LENGTH_INVALID' }
    Write-Output 'PRIVATE_SMTP_PASSWORD_STORED_ACL_VERIFIED_NO_EMAIL'
    Write-Output 'SMTP_AUTHENTICATION_NOT_TESTED'
    exit 0
} catch {
    # Never display exception messages, input values, credential digests or traces.
    Write-Output ('PRIVATE_SMTP_STORAGE_STOP_PRESERVE_STATE phase=' + $phase +
        ' error_class=' + $_.Exception.GetType().Name)
    exit 1
} finally {
    if ($null -ne $stream) { $stream.Dispose() }
    if ($null -ne $first) { $first.Dispose() }
    if ($null -ne $second) { $second.Dispose() }
    if ($null -ne $bytes) { [Array]::Clear($bytes, 0, $bytes.Length) }
    if ($null -ne $confirmation) { [Array]::Clear($confirmation, 0, $confirmation.Length) }
}
