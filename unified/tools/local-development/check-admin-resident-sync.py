"""Continue existing fictional transactions through real local HTTP boundaries.

No new service request, real recipient, identity evidence or production connection.
The attempt is reserved before any mutation; never automatically rerun it.
"""
from pathlib import Path
import ast, datetime, hashlib, http.cookiejar, json, os, urllib.request, urllib.error

B = Path(__file__).resolve().parents[2]
D = B / 'docs/verification/local-development-20261210'
O = D / 'ADMIN-RESIDENT-SYNC-r1.json'
assert not O.exists(), 'PRESERVE_PREVIOUS_SYNC_ATTEMPT'
state = json.loads((D / 'LOCAL-SERVICES.json').read_text())
root = Path(state['private_root'])
assert root.parent == Path(os.environ['TEMP']) and root.name.startswith('oroconnect-unified-local-')
c = json.loads((root / 'configuration.json').read_text())
assert c['environment'] == 'isolated-development' and c['db_port'] == 33975
assert c['provider_dispatch_enabled'] is False and state['production'] == 'R11_PRESERVED'
accounts = json.loads((root / 'accounts.json').read_text())
checks = []
tree = ast.parse(Path(__file__).with_name('readiness.py').read_text())
nodes = [n for n in tree.body if isinstance(n, (ast.ClassDef, ast.FunctionDef))
         and n.name in ['LocalOnly', 'Client', 'check']]
assert len(nodes) == 3
exec(compile(ast.Module(body=nodes, type_ignores=[]), '<existing-local-only-client>', 'exec'))
report = dict(status='LOCAL_SYNC_ATTEMPT_RESERVED', checks=checks, fictional_only=True,
              production_connections=0, real_provider_calls=0, new_service_requests=0,
              physical_mobile_execution=False, credentials_printed=False, record_values_printed=False,
              automatic_retry=False)
O.write_text(json.dumps(report, indent=2) + '\n')
phase = 'PRIVATE_LOGIN'
try:
    resident = Client(); resident.login('resident')
    admin = Client(); admin.login('admin')
    phase = 'COMPLAINT_REVIEW'
    code, body = admin.request('complaints')
    rows = body.get('data', {}).get('complaints', [])
    row = next(r for r in rows if r['complaint_text'] == 'FICTIONAL MULTIPART LOCAL ACCEPTANCE'
               and r['status'] == 'received' and int(r['user_id']) == int(accounts['resident']['id']))
    code, before = resident.request('notifications/my')
    assert code == 200
    before_ids = {int(n['id']) for n in before['data']['notifications']}
    payload = dict(id=row['id'], expected_revision=row['revision'], status='under_review',
                   reason='FICTIONAL LOCAL ACCEPTANCE: authorized test review, no real complaint')
    code, _ = resident.request('complaint/update-status', payload)
    check('resident_cannot_perform_admin_complaint_update', code == 403, http_status=code)
    code, body = admin.request('complaint/update-status', payload)
    updated = body.get('data', {}).get('complaint', {})
    check('admin_complaint_review_update', code == 200 and updated.get('status') == 'under_review', http_status=code)
    assert code == 200 and updated.get('status') == 'under_review'
    stale = {**payload, 'status': 'in_progress'}
    code, _ = admin.request('complaint/update-status', stale)
    check('stale_review_revision_conflict', code == 409, http_status=code)
    code, body = resident.request('complaint/user/' + str(accounts['resident']['id']))
    check('admin_review_visible_in_resident_history', code == 200 and any(
        int(r['id']) == int(row['id']) and r['status'] == 'under_review'
        for r in body.get('data', {}).get('complaints', [])), http_status=code)
    code, body = resident.request('notifications/my')
    added = [r for r in body.get('data', {}).get('notifications', []) if int(r['id']) not in before_ids]
    check('one_in_app_complaint_update_notification', code == 200 and len(added) == 1
          and added[0]['title'] == 'Complaint update', http_status=code)

    phase = 'EXISTING_APPOINTMENT_RESCHEDULE'
    code, body = resident.request('appointment/user/' + str(accounts['resident']['id']))
    row = next(r for r in body.get('data', {}).get('appointments', [])
               if r['reason'] == 'FICTIONAL LOCAL HTTP ACCEPTANCE' and r['status'] == 'approved')
    date = datetime.date.fromisoformat(row['appointment_date']) + datetime.timedelta(days=1)
    while date.weekday() == 6:
        date += datetime.timedelta(days=1)
    payload = dict(id=row['id'], date=date.isoformat(), expected_date=row['appointment_date'],
                   expected_start=row['start_time'], request_key='local-sync-reschedule-' + str(row['id']))
    code, body = resident.request('appointment/reschedule', payload)
    changed = body.get('data', {}).get('appointment', {})
    check('resident_reschedule_automatically_approved', code == 200 and changed.get('status') == 'approved'
          and changed.get('appointment_date') == date.isoformat(), http_status=code)
    assert code == 200
    code, body = admin.request('appointments')
    check('resident_reschedule_visible_to_admin', code == 200 and any(
        int(r['id']) == int(row['id']) and r['appointment_date'] == date.isoformat()
        and r['status'] == 'approved' for r in body.get('data', {}).get('appointments', [])), http_status=code)
    route = 'appointment/availability?date=' + date.isoformat() + '&timezone=Asia%2FManila'
    code, body = resident.request(route); assert code == 200
    capacity_before = body['data']['available_count']
    phase = 'EXISTING_APPOINTMENT_CANCEL'
    code, body = resident.request('appointment/cancel', {'id': row['id']})
    check('resident_cancellation', code == 200 and body.get('data', {}).get('status') == 'cancelled', http_status=code)
    code, body = admin.request('appointments')
    check('resident_cancellation_visible_to_admin', code == 200 and any(
        int(r['id']) == int(row['id']) and r['status'] == 'cancelled'
        for r in body.get('data', {}).get('appointments', [])), http_status=code)
    code, body = resident.request(route)
    check('cancelled_slot_capacity_released', code == 200
          and body.get('data', {}).get('available_count') == capacity_before + 1, http_status=code)
    report['status'] = 'LOCAL_ADMIN_RESIDENT_SYNC_PASS' if all(r['pass'] for r in checks) else 'LOCAL_SYNC_CONFIRMED_FAILURE'
except Exception as e:
    check('execution_boundary', False, phase=phase, error_class=type(e).__name__)
    report['status'] = 'LOCAL_SYNC_STOP_PRESERVE_NO_RETRY'
report['source_sha256'] = {p: hashlib.sha256((B / p).read_bytes()).hexdigest() for p in [
    'backend/controllers/ComplaintController.php', 'backend/services/ComplaintWorkflowService.php',
    'backend/services/ResidentNotificationService.php', 'backend/controllers/AppointmentController.php',
    'backend/services/AppointmentWorkflowService.php']}
O.write_text(json.dumps(report, indent=2) + '\n')
print(json.dumps(report))
