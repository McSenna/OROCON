"""Offline review and seal the native source-only routing preview."""
from pathlib import Path
import ast,hashlib,json
T=Path(__file__).resolve().parent;B=T.parents[1]
R=B/'releases/v17-core-cutover-preview-20261211-r1'
assert not R.exists(),'PRESERVE_CORE_PREVIEW_PACKET'
source=(T/'v17-core-cutover-preview.py').read_bytes()
tree=ast.parse(source);compile(tree,'core-preview','exec')
need=next(n for n in tree.body if isinstance(n,ast.FunctionDef)and n.name=='need')
render=next(n for n in tree.body if isinstance(n,ast.FunctionDef)and n.name=='render')
old='/opt/oroconnect-official-release-20261209-r11';new='/opt/oroconnect-official-release-20261211-v17-r1'
ns={'OLD':old,'NEW':new}
exec(compile(ast.Module(body=[need,render],type_ignores=[]),'pure-renderer-tests','exec'),ns)
layout=json.loads((B/'docs/verification/v17-core-route-layout-20261211-r1.json').read_bytes())
assert layout['status']=='PINNED_CORE_ROUTE_LAYOUT_READ_ONLY'
checks=['python_syntax','pinned_native_r11_routing_layout_available']
for name,directives in layout['route_directives'].items():
    # Public directive fixture, not a replacement for the full native configtest.
    original='\n'.join(directives)+'\nSetEnv EXISTING_BINDING fictional-preserved-reference\n'
    candidate=ns['render'](original)
    assert candidate.replace(new,old)==original
    assert 'Alias /downloads/ /var/www/oroconnect-downloads/current/' in candidate
    assert 'SetEnv EXISTING_BINDING fictional-preserved-reference' in candidate
    checks.append(name+'_source_only_inverse_and_download_preservation')
    for label,bad in (
        ('missing_download',original.replace('Alias /downloads/ /var/www/oroconnect-downloads/current/','')),
        ('wrong_api',original.replace('Alias /api/index.php ','Alias /unexpected-api ')),
        ('already_changed',candidate),
        ('duplicate_documentroot',original+'DocumentRoot '+old+'/public\n'),
    ):
        try:ns['render'](bad)
        except RuntimeError:checks.append(name+'_deny_'+label)
        else:raise AssertionError('MALFORMED_VHOST_NOT_REJECTED')
text=source.decode()
for forbidden in ('--switch','--reload','--restart','--decrypt','mariadb-dump','getpass','os.replace(','.unlink('):
    assert forbidden not in text
checks.append('no_cutover_reload_restart_decryption_backup_or_live_replace')
assert "store(name+'.before',originals[name])" in text and "store(name+'.preview',candidates[name])" in text
assert "args+=['/usr/sbin/apache2ctl','-t'" in text and 'PrivateNetwork=yes' in text
assert "BindReadOnlyPaths='+' '.join" in text
checks.append('full_configtest_in_network_isolated_private_mount_namespace')
assert "owners=(0,33),mode=0o400" in text and 'private_configuration_contents_printed=False' in text
checks.append('existing_apache_owned_configuration_custody_supported_no_secrets_printed')
assert "registration_enabled=False,sms_sent=0,official_download_changed=False" in text
checks.append('identity_sms_and_official_download_unchanged')
receipt=json.loads((B/'docs/verification/v17-core-apache-owner-pass-20261211-r4.json').read_bytes())
assert receipt['status']=='V17_NATIVE_CLOSED_APACHE_PASS'and receipt['component']['checks_passed']==21
checks.append('actual_native_core_pass_reused_not_repeated')
command="(\nset +x\nset +v\nset -eu\numask 077\nif /usr/bin/timeout --foreground 110s /usr/bin/python3 -I -S -B - <<'ORO_V17_CORE_SOURCE_ONLY_PREVIEW'\n"+text+"\nORO_V17_CORE_SOURCE_ONLY_PREVIEW\nthen oro_preview_exit=0; else oro_preview_exit=$?; fi\nprintf 'V17_CORE_CUTOVER_PREVIEW_EXIT_CODE=%s\\n' \"$oro_preview_exit\"\nexit \"$oro_preview_exit\"\n)\n"
R.mkdir();(R/'preview.py').write_bytes(source)
(R/'PREVIEW-CORE-ROUTES-NO-CUTOVER.COMMAND.txt').write_bytes(command.encode())
review=dict(status='SOURCE_ONLY_CORE_PREVIEW_OFFLINE_PASS',checks_passed=len(checks),checks=checks,
    command_sha256=hashlib.sha256(command.encode()).hexdigest(),native_preview_executed=False,
    production_changed=False,production_cutover_authorized=False)
(R/'OFFLINE-REVIEW.json').write_text(json.dumps(review,indent=2)+'\n',encoding='utf-8')
(R/'REVIEW-NOTES.txt').write_text('''CORE-ONLY SOURCE ROUTING PREVIEW; NOT A DEPLOYMENT
Uses the exact670-file staged source, successful encrypted backup/restore and
actual core Apache PASS. Keeps R11 live and retains all private configuration,
session paths, Gmail/OroBot bindings, document policies, accounts and records.
Registration/TextBee stay disabled. No migrations or APK publication.

Only proposed vhost edit: exact R11 source prefix -> exact staged v17 prefix.
Retains the fixed API URL, TLS directives, private SetEnv values, access rules,
existing download alias and current maintenance-gate rules. Original and proposed
copies are stored in a new root-only preview folder, never installed in /etc.
A bounded root configtest receives these two copied vhosts through read-only
binds inside its own private mount/network namespace. No listener or website
request is started. It closes that unit and verifies unchanged live routing and
Apache/MariaDB generations. Errors remain private; return sanitized JSON only.

The operation also compares hashes of12 session/auth/core service files, reports
any differences for review and checks whether the unchanged core policy validity
covers the entire defense day. No user/session/transaction rows or email/SMS.
Keep all old receipts. On failure preserve output without rerunning.

After preview: assess actual core-source differences and obtain the single exact
core release authorization for the reviewed guarded switch, closed smoke checks
and source-only rollback. A successful preview does not mean deployed or prove
authenticated target workflows. No institutional registration grant is requested.
''',encoding='utf-8')
(R/'REVIEW-SHA256SUMS.txt').write_text(''.join(hashlib.sha256(p.read_bytes()).hexdigest()+'  '+p.relative_to(R).as_posix()+'\n'for p in sorted(R.rglob('*'))if p.is_file()),encoding='ascii')
print(json.dumps(review))
