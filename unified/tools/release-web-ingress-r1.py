"""Release the observed obsolete TCP web hold under the approved public cutover.

No UFW changes, service restart, database access, or persistent firewall edits.
Preserve a private snapshot and verify that exactly one observed rule is removed.
"""
from pathlib import Path
import copy, hashlib, json, os, shutil, stat, subprocess, sys

TABLE = 'oroconnect_nov27_hold_r1'
ROOT = Path('/root/oroconnect-backups/official-cutover-20261209-r1')
EVIDENCE = Path('/root/oroconnect-backups/official-web-ingress-20261209-r1')
CONTROL_PIN = '2c3c10cf051bd8f2a4d5a8b81c063a6eca9ff61a0a15f41f317cafe05ed58722'
GENERATIONS = {'apache2.service': 'a7a00f0da0a447f0a5d4ed5f02bc6663',
               'mariadb.service': '7c8c6540be9f48a3a8b59f347c1eceb6',
               'oroconnect-orobot.service': '7a007f1962ee4abaa8d37e59e990de64'}
VHOSTS = {'oroconnect.conf': '5c900a1fb9bd9182320de7f8d387d380af3c8762f0235d4a24bd4c5d93363b49',
          'oroconnect-ssl.conf': '955a990e2e2c73c63ebe128fec6e7f8ee2d14dfed0889995e9257003d83ce994'}
DELETE = 'delete rule inet oroconnect_nov27_hold_r1 ingress handle 3\n'

def require(value, code):
    if not value:
        raise RuntimeError(code)

def expected_rule(protocol, handle):
    return {'family': 'inet', 'table': TABLE, 'chain': 'ingress', 'handle': handle,
            'expr': [{'match': {'op': '!=', 'left': {'meta': {'key': 'iifname'}}, 'right': 'lo'}},
                     {'match': {'op': '==', 'left': {'payload': {'protocol': protocol, 'field': 'dport'}},
                                'right': {'set': [80, 443]}}}, {'drop': None}]}

def normalized(value):
    # Packet/byte counters advance during ordinary traffic. Keep all rule semantics.
    if isinstance(value, list):
        return [normalized(x) for x in value if not isinstance(x, dict) or 'metainfo' not in x]
    if isinstance(value, dict):
        return {k: ({n: normalized(v) for n, v in item.items() if n not in ('packets', 'bytes')}
                    if k == 'counter' and isinstance(item, dict) else normalized(item))
                for k, item in value.items()}
    return value

def validate_before(document):
    entries = document['nftables']
    chains = [x['chain'] for x in entries if 'chain' in x and x['chain'].get('family') == 'inet'
              and x['chain'].get('table') == TABLE]
    require(len(chains) == 1, 'EXACT_HOLD_CHAIN_REQUIRED')
    chain = chains[0]
    require(all(chain.get(k) == v for k, v in {'name': 'ingress', 'type': 'filter',
            'hook': 'input', 'prio': -310, 'policy': 'accept'}.items()), 'HOLD_CHAIN_CHANGED_STOP')
    rules = [x['rule'] for x in entries if 'rule' in x and x['rule'].get('family') == 'inet'
             and x['rule'].get('table') == TABLE]
    require(rules == [expected_rule('tcp', 3), expected_rule('udp', 5)], 'EXACT_OBSERVED_HOLD_RULES_REQUIRED')
    for family, prefix in (('ip', 'ufw'), ('ip6', 'ufw6')):
        inputs = [x['chain'] for x in entries if 'chain' in x and x['chain'].get('family') == family
                  and x['chain'].get('table') == 'filter' and x['chain'].get('name') == 'INPUT']
        require(len(inputs) == 1 and inputs[0].get('policy') == 'drop', 'UFW_INPUT_DENY_REQUIRED')
        for port in (22, 80, 443):
            match = {'match': {'op': '==', 'left': {'payload': {'protocol': 'tcp', 'field': 'dport'}}, 'right': port}}
            require(any('rule' in x and x['rule'].get('family') == family
                        and x['rule'].get('table') == 'filter' and x['rule'].get('chain') == prefix + '-user-input'
                        and match in x['rule']['expr'] and x['rule']['expr'][-1] == {'accept': None}
                        for x in entries), 'EXISTING_UFW_SSH_AND_WEB_ALLOW_REQUIRED')

def expected_after(document):
    result = copy.deepcopy(document)
    result['nftables'] = [x for x in result['nftables'] if x.get('rule') != expected_rule('tcp', 3)]
    return result

def command(args, timeout=6, data=None):
    p = subprocess.run(args, input=data, capture_output=True, timeout=timeout,
                       stdin=subprocess.DEVNULL if data is None else None)
    require(p.returncode == 0, 'COMMAND_FAILED_' + Path(args[0]).name.upper())
    require(len(p.stdout) <= 8 * 1024 * 1024, 'COMMAND_OUTPUT_BOUND_REQUIRED')
    return p.stdout

def trusted(path, pin=None, directory=False):
    s = path.lstat()
    require(path.resolve() == path and s.st_uid == 0 and not s.st_mode & 0o022,
            'ROOT_PATH_CUSTODY_REQUIRED')
    require(stat.S_ISDIR(s.st_mode) if directory else stat.S_ISREG(s.st_mode) and s.st_nlink == 1,
            'ROOT_PATH_TYPE_REQUIRED')
    if pin:
        require(s.st_size <= 4194304 and hashlib.sha256(path.read_bytes()).hexdigest() == pin, 'SOURCE_OR_VHOST_PIN_STOP')

def services():
    for name, pin in GENERATIONS.items():
        raw = command(['/usr/bin/systemctl', 'show', name, '--property=ActiveState,InvocationID', '--no-pager'])
        values = dict(x.split('=', 1) for x in raw.decode().splitlines() if '=' in x)
        require(values.get('ActiveState') == 'active' and values.get('InvocationID') == pin,
                'PRODUCTION_GENERATION_CHANGED_STOP')

def local_https():
    for route in ('/', '/api/index.php/release/capabilities'):
        result = command(['/usr/bin/curl', '--noproxy', '*', '--silent', '--show-error', '--head',
                          '--output', '/dev/null', '--write-out', '%{http_code}', '--connect-timeout', '3',
                          '--max-time', '8', '--resolve', 'oroconnect.tech:443:127.0.0.1',
                          'https://oroconnect.tech' + route], timeout=10)
        require(result == b'200', 'LOCAL_HTTPS_SMOKE_REQUIRED')

def save(name, value):
    raw = value if isinstance(value, bytes) else (json.dumps(value, separators=(',', ':')) + '\n').encode()
    fd = os.open(EVIDENCE / name, os.O_WRONLY | os.O_CREAT | os.O_EXCL | os.O_NOFOLLOW, 0o600)
    with os.fdopen(fd, 'wb') as f:
        f.write(raw); f.flush(); os.fsync(f.fileno())

def persistence_locations():
    paths = [p for p in ('/etc/nftables.conf', '/etc/nftables.d', '/etc/systemd/system',
             '/etc/ufw', '/etc/cron.d', '/etc/cron.daily', '/etc/rc.local') if os.path.exists(p)]
    if not paths:
        return {'status': 'NO_STANDARD_PATHS_FOUND', 'matches': [], 'exhaustive': False}
    try:
        p = subprocess.run(['/usr/bin/grep', '-rIlF', '--', TABLE] + paths,
                           stdin=subprocess.DEVNULL, capture_output=True, timeout=8)
        return {'status': 'STANDARD_PATH_SCAN_COMPLETED' if p.returncode in (0, 1) else 'SCAN_INCOMPLETE',
                'matches': p.stdout[:32768].decode('utf-8', 'replace').splitlines(),
                'exhaustive': False, 'contents_printed': False, 'persistent_configuration_changed': False}
    except subprocess.TimeoutExpired:
        return {'status': 'SCAN_TIMED_OUT', 'matches': [], 'exhaustive': False}

def main():
    phase = 'ADMISSION'
    attempted = False
    try:
        require(sys.platform == 'linux' and os.geteuid() == 0
                and os.uname().nodename.split('.')[0] == 'srv2145834', 'EXPECTED_ROOT_HOST_REQUIRED')
        require(sys.flags.isolated and sys.flags.no_site and sys.flags.dont_write_bytecode, 'ISOLATED_FLAGS_REQUIRED')
        os.umask(0o077)
        trusted(ROOT, directory=True)
        trusted(ROOT / 'control.py', CONTROL_PIN)
        for name, pin in VHOSTS.items():
            trusted(Path('/etc/apache2/sites-available') / name, pin)
        trusted(ROOT / 'OPEN-RESULT.json')
        receipt = json.loads((ROOT / 'OPEN-RESULT.json').read_bytes())
        require(receipt.get('status') == 'OFFICIAL_CORE_RELEASE_OPEN_LIVE_AUTHENTICATED_ACCEPTANCE_PENDING'
                and receipt.get('database') == 'oro_live_v2' and receipt.get('biometric_processing') is False
                and receipt.get('document_policy_restrictions_retained') is True, 'APPROVED_RESTRICTED_RELEASE_REQUIRED')
        require(not os.path.lexists('/var/lib/oroconnect-release-window-20261209-r1/active'), 'MAINTENANCE_ALREADY_OPEN_REQUIRED')
        require(not os.path.lexists(EVIDENCE), 'ATTEMPT_ALREADY_EXISTS_PRESERVE_NO_RETRY')
        services(); local_https()
        nft = shutil.which('nft')
        require(nft and Path(nft).is_absolute(), 'NFT_BINARY_REQUIRED')
        def snapshot():
            return command([nft, '--json', '--handle', 'list', 'ruleset'])
        before_raw = snapshot(); before = json.loads(before_raw)
        validate_before(before)
        command([nft, '--check', '--file', '-'], data=DELETE.encode())
        persistence = persistence_locations()
        # Admit one narrow, single-use correction only after all prerequisites pass.
        EVIDENCE.mkdir(mode=0o700)
        save('RULESET-BEFORE.json', before_raw)
        save('HOLD-TABLE-BEFORE.nft', command([nft, '--handle', 'list', 'table', 'inet', TABLE]))
        save('DELETE-EXACT-TCP-RULE.nft', DELETE.encode())
        save('ATTEMPT.json', {'status': 'ADMITTED', 'exact_rule': expected_rule('tcp', 3),
             'production_cutover_review': '3dd3b687e9a3d6c9f4d80051f3bd9ab992fe76a2fcdef771b59cab49f669054e',
             'persistence_sources': persistence, 'automatic_retry': False})
        require(normalized(json.loads(snapshot())) == normalized(before), 'FIREWALL_CHANGED_BEFORE_MUTATION_STOP')
        services()
        phase = 'EXACT_TCP_RULE_REMOVAL'; attempted = True
        command([nft, '--file', '-'], data=DELETE.encode())
        after_raw = snapshot(); save('RULESET-AFTER.json', after_raw)
        require(normalized(json.loads(after_raw)) == normalized(expected_after(before)), 'UNEXPECTED_FIREWALL_CHANGE_PRESERVE_STATE')
        phase = 'POSTCHECK'
        services(); local_https()
        result = {'status': 'OBSOLETE_TCP_WEB_HOLD_REMOVED_EXTERNAL_CHECK_PENDING',
                  'removed_rule_handle': 3, 'table': TABLE, 'protocol': 'tcp', 'ports': [80, 443],
                  'other_firewall_rules_unchanged': True, 'udp_hold_preserved': True,
                  'ufw_and_ssh_rules_unchanged': True, 'production_generations_unchanged': True,
                  'local_tls_verified_https': 'PASS', 'external_https_verified': False,
                  'persistence_sources': persistence, 'permanent_reappearance_prevention_verified': False,
                  'database_connections': 0, 'application_configuration_changed': False,
                  'services_restarted': False, 'automatic_retry': False, 'evidence': str(EVIDENCE)}
        save('RESULT.json', result)
        print(json.dumps(result, separators=(',', ':')), flush=True)
    except Exception as exc:
        code = str(exc) if isinstance(exc, RuntimeError) else type(exc).__name__
        result = {'status': 'WEB_INGRESS_STOP_PRESERVE_NO_RETRY', 'phase': phase, 'code': code,
                  'rule_removal_attempted': attempted, 'automatic_retry': False}
        print(json.dumps(result, separators=(',', ':')), flush=True)
        return 1
    return 0

if __name__ == '__main__':
    raise SystemExit(main())
