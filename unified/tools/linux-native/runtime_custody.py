"""Exact systemd preserved-runtime layout. No side effects on import.

Included verbatim in the reviewed common.py projection. The only accepted alias
is the root-owned systemd link for this exact fresh lab. Applications use the
canonical private directory, never the alias. No existing runtime is repaired.
"""
from pathlib import Path
import os,re,stat

RUNTIME_PREFIX='oroconnect-unified-acceptance-r3-'


def runtime_paths(lab):
    lab=Path(lab)
    if lab.parent!=Path('/run/private')or not re.fullmatch(re.escape(RUNTIME_PREFIX)+'[a-f0-9]{16}',lab.name):
        raise RuntimeError('RUNTIME_LAYOUT_STOP')
    return lab,Path('/run')/lab.name


def runtime_parent_custody(*,host):
    for path in (Path('/run'),Path('/run/private')):
        s=path.lstat()
        if path.resolve()!=path or not stat.S_ISDIR(s.st_mode)or s.st_uid!=0 or s.st_gid!=0 or s.st_mode&0o022:
            raise RuntimeError('RUNTIME_PARENT_CUSTODY_STOP')
        # systemd replaces /run/private with a root-owned, traversable tmpfs in
        # the unit's mount namespace. Host-side /run/private must remain0700.
        if host and path==Path('/run/private')and stat.S_IMODE(s.st_mode)!=0o700:
            raise RuntimeError('RUNTIME_HOST_PARENT_MODE_STOP')


def runtime_unused(lab):
    canonical,alias=runtime_paths(lab);runtime_parent_custody(host=True)
    if any(p.exists()or p.is_symlink()for p in (canonical,alias)):
        raise RuntimeError('RUNTIME_TARGET_EXISTS')


def runtime_custody(lab,expected_uid,expected_gid,*,host):
    canonical,alias=runtime_paths(lab);runtime_parent_custody(host=host)
    if type(expected_uid)is not int or type(expected_gid)is not int or expected_uid<0 or expected_gid<0:
        raise RuntimeError('RUNTIME_EXPECTED_OWNER_STOP')
    link=alias.lstat()
    if not stat.S_ISLNK(link.st_mode)or link.st_uid!=0 or link.st_gid!=0 or link.st_nlink!=1:
        raise RuntimeError('RUNTIME_ALIAS_CUSTODY_STOP')
    # Only the two exact spellings for the same systemd-managed link are allowed.
    # A different symlink, traversal spelling or same-prefix sibling is rejected.
    if os.readlink(alias)not in (str(canonical),'private/'+canonical.name):
        raise RuntimeError('RUNTIME_ALIAS_TARGET_STOP')
    if alias.resolve(strict=True)!=canonical:
        raise RuntimeError('RUNTIME_ALIAS_TARGET_STOP')
    s=canonical.lstat()
    if canonical.resolve(strict=True)!=canonical or not stat.S_ISDIR(s.st_mode):
        raise RuntimeError('RUNTIME_CANONICAL_DIRECTORY_STOP')
    if s.st_uid!=expected_uid or s.st_gid!=expected_gid:
        raise RuntimeError('RUNTIME_DIRECTORY_OWNER_STOP')
    if stat.S_IMODE(s.st_mode)!=0o700:
        raise RuntimeError('RUNTIME_DIRECTORY_MODE_STOP')
    return {'runtime':str(canonical),'runtime_alias':str(alias),'uid':s.st_uid,
        'gid':s.st_gid,'mode':'0700','device':s.st_dev,'inode':s.st_ino}


def secure_runtime(lab,expected_uid,expected_gid):
    """Only the future owned lab, after its children stop. Never old evidence.

    A descriptor bound to the verified directory prevents chown/chmod through a
    substituted leaf symlink. Existing PID/start/invocation guards remain with
    the root custodian; this function does not find or signal any process.
    """
    proof=runtime_custody(lab,expected_uid,expected_gid,host=True)
    flags=os.O_RDONLY|os.O_DIRECTORY|os.O_NOFOLLOW|os.O_CLOEXEC
    fd=os.open(lab,flags)
    try:
        s=os.fstat(fd)
        if not stat.S_ISDIR(s.st_mode)or(s.st_dev,s.st_ino,s.st_uid,s.st_gid,stat.S_IMODE(s.st_mode))!=(proof['device'],proof['inode'],expected_uid,expected_gid,0o700):
            raise RuntimeError('RUNTIME_DESCRIPTOR_CUSTODY_STOP')
        os.fchown(fd,0,0);os.fchmod(fd,0o700)
        after=os.fstat(fd)
        if (after.st_dev,after.st_ino,after.st_uid,after.st_gid,stat.S_IMODE(after.st_mode))!=(proof['device'],proof['inode'],0,0,0o700):
            raise RuntimeError('RUNTIME_ROOT_CUSTODY_STOP')
        secured=runtime_custody(lab,0,0,host=True)
        if (secured['device'],secured['inode'])!=(proof['device'],proof['inode']):
            raise RuntimeError('RUNTIME_ROOT_CUSTODY_STOP')
        return secured
    finally:os.close(fd)
