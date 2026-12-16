"""Pure native unit specification for separate review; never starts a service."""
from pathlib import PurePosixPath
UNIT='oroconnect-local-inference-test.service'
CODE='/opt/oroconnect-local-inference-code'

def command(phase):
    if phase not in ('vision','orobot'):raise ValueError('PHASE_NOT_AUTHORIZED')
    properties=['Type=exec','CPUAccounting=yes','MemoryAccounting=yes','CPUQuota=100%','CPUAffinity=0',
        'MemoryHigh='+('512M'if phase=='vision'else'1536M'),'MemoryMax='+('768M'if phase=='vision'else'2G'),
        'MemorySwapMax=0','RuntimeMaxSec=900','TimeoutStopSec=15','KillMode=control-group','Restart=no',
        'Nice=10','IOWeight=10','TasksMax=64','DynamicUser=yes','NoNewPrivileges=yes',
        'ProtectSystem=strict','ProtectHome=yes','ProtectKernelTunables=yes','ProtectKernelModules=yes',
        'ProtectControlGroups=yes','PrivateTmp=yes','PrivateDevices=yes','PrivateNetwork=yes',
        'RestrictSUIDSGID=yes','CapabilityBoundingSet=','RestrictAddressFamilies=AF_UNIX AF_INET AF_INET6',
        'IPAddressDeny=any','IPAddressAllow=localhost','RuntimeDirectory=oroconnect-local-inference-test',
        'RuntimeDirectoryMode=0700','UMask=0077',
        'InaccessiblePaths=-/var/www -/var/lib/mysql -/run/mysqld -/etc/mysql -/etc/oroconnect -/etc/ssh '
        '-/opt/oroconnect-local-ai-benchmark-20261206-r1/state '
        '-/opt/oroconnect-local-ai-benchmark-20261206-r1/work/downloads '
        '-/opt/oroconnect-local-ai-benchmark-20261207-r2/state '
        '-/opt/oroconnect-local-ai-benchmark-20261207-r3/state',
        'Environment=OMP_NUM_THREADS=1 OPENBLAS_NUM_THREADS=1 MKL_NUM_THREADS=1 HF_HUB_OFFLINE=1 DO_NOT_TRACK=1']
    # Fixed shared unit serializes vision and AI at native service creation. A
    # second systemd-run cannot create the same active transient unit. --collect
    # permits normal collection after exit, not retries of saved phase attempts.
    return ['/usr/bin/systemd-run','--quiet','--wait','--pipe','--collect','--unit='+UNIT,
        *['--property='+v for v in properties],'--','/usr/bin/python3','-I','-S','-B',CODE+'/native_job_guard.py',phase]
