"""Bounded resource metadata ONLY, intended on srv2145834 via stdin.
No application/configuration/log/credential/database/biometric reads. OS release
and installed-package metadata only. No writes,
network requests, imports of AI packages, installation or service operations.
Only external programs: fixed systemctl SHOW and dpkg-query metadata projections.
"""
import json
import os
from pathlib import Path
import platform
import socket
import subprocess
import sys
import sysconfig
import time

HOST = 'srv2145834'
NAMES = {'apache2', 'nginx', 'mariadbd', 'mysqld', 'php-fpm', 'php',
         'php8.1-fpm', 'php8.2-fpm', 'php8.3-fpm', 'php8.4-fpm', 'php8.5-fpm'}


def text(path):
    return Path(path).read_text(encoding='ascii', errors='strict')


def memory():
    fields = {}
    for line in text('/proc/meminfo').splitlines():
        key, value = line.split(':', 1)
        if key in ('MemTotal', 'MemAvailable', 'SwapTotal', 'SwapFree', 'SwapCached'):
            fields[key] = int(value.split()[0])
    return {k+'_mib': round(v/1024, 2) for k, v in fields.items()}


def processes():
    result = {}; skipped = 0
    for path in Path('/proc').iterdir():
        if not path.name.isdecimal(): continue
        try:
            # comm only, never cmdline/environment/open files or application logs.
            name = (path/'comm').read_text().strip()
            if name not in NAMES and not name.startswith('php-fpm'): continue
            if len(name) > 32: continue
            stat = (path/'stat').read_text()
            f = stat[stat.rfind(')')+2:].split()
            result[int(path.name)] = {'name': name, 'start': int(f[19]),
                'ticks': int(f[11])+int(f[12]), 'rss': int(f[21])*os.sysconf('SC_PAGE_SIZE')}
        except FileNotFoundError:
            continue  # Normal process exit during observation, not a guessed PID.
        except PermissionError:
            skipped += 1
    return result, skipped


def snapshot():
    fields = text('/proc/stat').splitlines()[0].split()[1:9]
    procs, skipped = processes()
    load = os.getloadavg()
    return {'monotonic': time.monotonic(), 'cpu': list(map(int, fields)),
            'memory': memory(), 'load_1_5_15': list(load), 'processes': procs,
            'process_reads_denied': skipped}


def fixed_command(args):
    r = subprocess.run(args, stdout=subprocess.PIPE, stderr=subprocess.PIPE,
                       timeout=8, check=False, env={'PATH':'/usr/sbin:/usr/bin:/sbin:/bin', 'LC_ALL':'C', 'SYSTEMD_PAGER':''})
    if len(r.stdout) > 65536 or len(r.stderr) > 8192:
        raise RuntimeError('METADATA_OUTPUT_BOUND')
    return r.returncode, r.stdout.decode('ascii', errors='replace')


def units():
    props = ['Id','LoadState','ActiveState','SubState','MemoryCurrent','TasksCurrent','CPUUsageNSec']
    names = ['apache2.service','nginx.service','mariadb.service','ollama.service'] + [f'php8.{v}-fpm.service' for v in range(1,6)]
    args = ['/usr/bin/systemctl','show','--no-pager'] + ['--property='+p for p in props] + names
    code, raw = fixed_command(args)
    result = []
    for block in raw.strip().split('\n\n'):
        item = {}
        for line in block.splitlines():
            key, sep, value = line.partition('=')
            if sep and key in props: item[key] = value
        if item: result.append(item)
    if len(result) != len(names) or code not in (0,1):
        raise RuntimeError('SERVICE_METADATA_UNCONFIRMED')
    return {'exit_code': code, 'units': result, 'note':'not-found units are absent; no service start/status-log command used'}


def disk():
    result = []
    for name in ('/','/var','/var/www','/var/lib/mysql'):
        try:
            s = os.statvfs(name)
            result.append({'path':name,'total_gib':round(s.f_blocks*s.f_frsize/1073741824,3),
                           'available_gib':round(s.f_bavail*s.f_frsize/1073741824,3),
                           'available_inodes':s.f_favail})
        except (FileNotFoundError, PermissionError):
            result.append({'path':name,'status':'UNAVAILABLE_NOT_INSPECTED'})
    return result


def main():
    try:
        if sys.argv[1:] or platform.system() != 'Linux' or socket.gethostname().split('.')[0] != HOST:
            raise RuntimeError('HOST_OR_ARGUMENT_GUARD')
        started = time.strftime('%Y-%m-%dT%H:%M:%SZ',time.gmtime())
        info = text('/proc/cpuinfo'); flags = set()
        for line in info.splitlines():
            if line.startswith(('flags\t','Features\t')): flags.update(line.split(':',1)[1].split())
        a = snapshot(); samples = [a]
        for _ in range(5):
            time.sleep(2); samples.append(snapshot())
        b = samples[-1]; delta = [y-x for x,y in zip(a['cpu'],b['cpu'])]; total = sum(delta)
        if total <= 0: raise RuntimeError('CPU_SAMPLE_UNCONFIRMED')
        elapsed = b['monotonic']-a['monotonic']; hz = os.sysconf('SC_CLK_TCK')
        grouped = {}
        for pid,p in b['processes'].items():
            g = grouped.setdefault(p['name'],{'processes':0,'rss_sum_mib':0,'stable_process_cpu_one_core_percent':0,'new_processes':0})
            g['processes'] += 1; g['rss_sum_mib'] += p['rss']/1048576
            old = a['processes'].get(pid)
            if old and old['start']==p['start']:
                g['stable_process_cpu_one_core_percent'] += max(0,p['ticks']-old['ticks'])/hz/elapsed*100
            else: g['new_processes'] += 1
        for g in grouped.values():
            for k in ('rss_sum_mib','stable_process_cpu_one_core_percent'): g[k]=round(g[k],2)
        packages = ['apache2-bin','nginx','php8.3-cli','php8.3-fpm','libapache2-mod-php8.3','mariadb-server','python3','python3-opencv','python3-numpy','libc6','libstdc++6']
        package_code, package_output = fixed_command(['/usr/bin/dpkg-query','-W','-f=${binary:Package}\t${Version}\t${db:Status-Status}\n']+packages)
        if package_code not in (0,1): raise RuntimeError('PACKAGE_METADATA_UNCONFIRMED')
        installed = []
        for line in package_output.splitlines():
            f = line.split('\t')
            if len(f)==3: installed.append(dict(zip(('package','version','status'),f)))
        candidates = sorted(set([sysconfig.get_path('purelib'),sysconfig.get_path('platlib'),'/usr/lib/python3/dist-packages']))
        python_metadata = []
        for directory in candidates:
            d=Path(directory)
            python_metadata.append({'directory':directory,'cv2_path_present':(d/'cv2').exists(),
                                    'numpy_path_present':(d/'numpy').exists()})
        release=platform.freedesktop_os_release()
        report = {'schema':'oroconnect.vps-resource-readonly.v1','status':'CAPTURED_NOT_BENCHMARKED',
            'host':HOST,'uid':os.getuid(),'observed_utc':started,'duration_seconds':round(elapsed,2),
            'platform':{'architecture':platform.machine(),'kernel':platform.release(),'python':platform.python_version(),
                        'os':{k:release.get(k) for k in ('ID','VERSION_ID','PRETTY_NAME')},
                        'cgroup_v2':Path('/sys/fs/cgroup/cgroup.controllers').is_file(),
                        'online_logical_cpus':os.cpu_count(),'process_cpu_affinity_count':len(os.sched_getaffinity(0)),
                        'selected_cpu_features':sorted(flags & {'sse4_2','avx','avx2','fma','neon','asimd'})},
            'memory':b['memory'],'minimum_observed_available_mib':min(s['memory']['MemAvailable_mib'] for s in samples),
            'cpu':{'busy_percent':round(sum(delta[i] for i in (0,1,2,5,6))/total*100,2),
                   'idle_percent':round(delta[3]/total*100,2),'iowait_percent':round(delta[4]/total*100,2),
                   'steal_percent':round(delta[7]/total*100,2),'load_1_5_15':b['load_1_5_15']},
            'disk':disk(),'services':units(),'process_groups':grouped,
            'process_reads_denied':sum(s['process_reads_denied'] for s in samples),
            'rss_note':'RSS sums double-count shared pages; CPU excludes exited/new processes. Short snapshot does not establish peak headroom.',
            'installed_package_metadata':installed,'package_query_exit_code':package_code,
            'python_package_metadata_no_import':python_metadata,
            'ollama_binary_path_present':any(Path(p).is_file() for p in ('/usr/bin/ollama','/usr/local/bin/ollama')),
            'safety':{'models_imported':False,'network_requests_by_inspector':0,'database_connections':0,
                      'service_changes':0,'files_written_on_vps':0,'application_or_biometric_data_read':False}}
        print(json.dumps(report,sort_keys=True))
        print('OROCONNECT_VPS_RESOURCE_READONLY_CAPTURE_COMPLETE_NO_INSTALL')
        return 0
    except Exception as e:
        # No raw exception, configuration, filesystem contents or credential details.
        print(json.dumps({'status':'STOP_NO_CHANGES','error_class':type(e).__name__}))
        return 1


if __name__=='__main__': sys.exit(main())
