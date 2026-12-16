"""Offline launcher tests. No memory probe, network, process creation or database."""
from pathlib import Path
import ast, contextlib, hashlib, importlib.util, io, json, tempfile, types
ROOT=Path(__file__).resolve().parents[2]
spec=importlib.util.spec_from_file_location('otp_lab_under_test',ROOT/'tools/registration-otp-lab.py')
module=importlib.util.module_from_spec(spec);spec.loader.exec_module(module)
checks=0
def check(value):
    global checks
    if not value:raise AssertionError('OFFLINE_OTP_RUNNER_ASSERTION')
    checks+=1
def denied(fn):
    try:fn()
    except (RuntimeError,ValueError,FileNotFoundError):check(True);return
    raise AssertionError('OFFLINE_OTP_REFUSAL_MISSING')
for relative in ['tools/registration-otp-lab.py','tools/registration_http_scenario.py']:
    ast.parse((ROOT/relative).read_text(encoding='utf-8'));check(True)
tmp=ROOT.parents[2]/'.codex-tmp'
tmp.mkdir(exist_ok=True)
with tempfile.TemporaryDirectory(prefix='otp-runner-offline-',dir=tmp)as directory:
    scratch=Path(directory).resolve()
    if not scratch.is_relative_to(tmp.resolve()) or not scratch.name.startswith('otp-runner-offline-'):raise RuntimeError('TEST_CLEANUP_SCOPE_REFUSED')
    module.ROOT=scratch
    (scratch/'docs').mkdir();(scratch/'tools').mkdir()
    f=scratch/'tools/registration-otp-lab.py';f.write_text('FICTIONAL FIXTURE ONLY',encoding='utf-8')
    manifest=scratch/'docs/REGISTRATION-OTP-INTEGRATION-SHA256SUMS.txt'
    manifest.write_text(hashlib.sha256(f.read_bytes()).hexdigest()+'  tools/registration-otp-lab.py\n',encoding='utf-8')
    pin=hashlib.sha256(manifest.read_bytes()).hexdigest()
    check(module.verify_otp_manifest(pin)==1)
    denied(lambda:module.verify_otp_manifest('0'*64))
    f.write_text('CHANGED FICTIONAL FIXTURE',encoding='utf-8');denied(lambda:module.verify_otp_manifest(pin))
    # All runtime entry cases use substitutes. Any process/snapshot/real RAM call fails.
    module.verify_otp_manifest=lambda p:1
    module.mysql_processes=lambda:(_ for _ in ()).throw(AssertionError('PROCESS_SNAPSHOT_FORBIDDEN'))
    module.memory=lambda:(_ for _ in ()).throw(AssertionError('MEMORY_PROBE_FORBIDDEN'))
    module.subprocess=types.SimpleNamespace()
    module.sys=types.SimpleNamespace(argv=['runner','--check-only','--manifest-sha256','a'*64],stdin=types.SimpleNamespace(isatty=lambda:False))
    module.preflight=lambda:{'status':'STATIC_ONLY_NOT_EXECUTED','services_started':False}
    output=io.StringIO()
    with contextlib.redirect_stdout(output):check(module.main()==0)
    r=json.loads(output.getvalue());check(r['genuine_mail_admitted']is False and r['smtp_calls']==0 and r['synthetic_approval_enabled']is False)
    reservation=scratch/'docs/verification/registration-otp-20261206-r1/NATIVE-ATTEMPT.json'
    check(not reservation.exists())
    module.preflight=lambda:{'status':'BLOCKED_NOT_STARTED','blocker':'INSUFFICIENT_AVAILABLE_RAM','services_started':False}
    with contextlib.redirect_stdout(io.StringIO()):check(module.main()==78)
    check(not reservation.exists())
    module.sys.argv=['runner','--execute-owner-console','--manifest-sha256','a'*64]
    module.preflight=lambda:{'status':'STATIC_ONLY_NOT_EXECUTED','services_started':False}
    denied(module.main);check(not reservation.exists())
    for args in [[],['--execute'],['--check-only'],['--check-only','--wrong-flag','a'*64]]:
        module.sys.argv=['runner',*args];denied(module.main)
    reservation.parent.mkdir(parents=True);reservation.write_text('FICTIONAL RESERVED ATTEMPT',encoding='utf-8')
    module.sys.argv=['runner','--check-only','--manifest-sha256','a'*64];denied(module.main)
source=(ROOT/'tools/registration-otp-lab.py').read_text(encoding='utf-8')
for token in ["memory()<512", "'synthetic_approval':{'enabled':False}", "RegistrationOtpNativeExpiryTest.php",
              'child_generations[p.pid]', "'shutdown'", 'OTP_NATIVE_ATTEMPT_ALREADY_RESERVED_NO_RETRY']:
    # Current source uses free<512 in the preserved preflight, not a lowered limit.
    check(("free<512" if token=="memory()<512" else token) in source)
check('race-approve'not in source and "scenario.workflow('national',1)"in source)
print(json.dumps({'status':'PASS','checks':checks,'native_connections':0,'smtp_calls':0,'services_started':False,'actual_memory_probes':0}))
