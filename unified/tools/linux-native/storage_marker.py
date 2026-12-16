"""Fresh private-runtime storage initialization; never repairs existing evidence."""
import hashlib,os,stat
from pathlib import Path

PROTECTION=b'Require all denied\nOptions -Indexes -ExecCGI\n'

def initialize_storage_marker(lab):
    directory=Path(lab)/'private-images'
    before=directory.lstat()
    if directory.resolve(strict=True)!=directory or not stat.S_ISDIR(before.st_mode) \
        or before.st_uid!=os.getuid() or before.st_gid!=os.getgid() \
        or stat.S_IMODE(before.st_mode)!=0o700:
        raise RuntimeError('STORAGE_DIRECTORY_CUSTODY_STOP')
    flags=os.O_RDONLY|os.O_DIRECTORY|os.O_NOFOLLOW|os.O_CLOEXEC
    parent=os.open(directory,flags)
    try:
        opened=os.fstat(parent)
        keys=('st_dev','st_ino','st_uid','st_gid','st_mode')
        if any(getattr(before,k)!=getattr(opened,k)for k in keys):
            raise RuntimeError('STORAGE_DIRECTORY_CHANGED_STOP')
        # dir_fd anchors exclusive creation to the admitted directory. An
        # existing regular file OR symlink fails; no unlink/chmod/repair path.
        fd=os.open('.htaccess',os.O_WRONLY|os.O_CREAT|os.O_EXCL|os.O_NOFOLLOW|os.O_CLOEXEC,0o600,dir_fd=parent)
        with os.fdopen(fd,'wb')as stream:
            created=os.fstat(stream.fileno())
            if not stat.S_ISREG(created.st_mode) or created.st_nlink!=1 \
                or created.st_uid!=os.getuid() or created.st_gid!=os.getgid() \
                or stat.S_IMODE(created.st_mode)!=0o600 or created.st_size!=0:
                raise RuntimeError('STORAGE_MARKER_CUSTODY_STOP')
            if stream.write(PROTECTION)!=len(PROTECTION):
                raise RuntimeError('STORAGE_MARKER_WRITE_STOP')
            stream.flush();os.fsync(stream.fileno())
            after=os.fstat(stream.fileno())
            linked=os.stat('.htaccess',dir_fd=parent,follow_symlinks=False)
            if any(getattr(created,k)!=getattr(after,k) or getattr(after,k)!=getattr(linked,k)for k in keys) \
                or after.st_nlink!=1 or linked.st_nlink!=1 or after.st_size!=len(PROTECTION) \
                or linked.st_size!=len(PROTECTION):
                raise RuntimeError('STORAGE_MARKER_CHANGED_STOP')
        os.fsync(parent)
        return {'protection_marker_created':True,'mode':'0600','bytes':len(PROTECTION),
                'sha256':hashlib.sha256(PROTECTION).hexdigest(),'existing_state_rewritten':False}
    finally:os.close(parent)
