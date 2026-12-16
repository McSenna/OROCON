"""Find literal Axios call targets for review; dynamic calls remain explicitly unverified."""
from pathlib import Path
import json, re
B = Path(__file__).resolve().parents[1]
O = B / 'docs/verification/local-baseline-20261209'
routes = json.loads((O / 'IMPLEMENTED-SURFACES.json').read_text())['api_routes']
known = {(r['method'], r['path']) for r in routes}
# These are dispatched before the ordinary route map.
overlay = {('GET', 'csrf-token'), ('GET', 'release/capabilities'),
           ('GET', 'registration/approval-outcome'),
           ('GET', 'admin/registration-intake/queue'), ('GET', 'admin/registration-intake/detail'),
           ('GET', 'admin/registration-intake/kyc-detail'), ('POST', 'admin/registration-intake/kyc-review'),
           ('POST', 'admin/registration-intake/correction')}
dispatcher = (B / 'backend/integration/router.php').read_text(encoding='utf-8')
assert all("'" + route + "'" in dispatcher for verb, route in overlay if route != 'release/capabilities')
calls = []
for tree in ('frontend/src', 'mobile/src'):
    for file in sorted((B / tree).rglob('*')):
        if file.suffix not in {'.js', '.jsx', '.ts', '.tsx'} or '.test.' in file.name or '.race.' in file.name:
            continue
        text = file.read_text(encoding='utf-8')
        for hit in re.finditer(r"\b(?:api|client)\.(get|post|put|patch|delete)(?:<[^;\n]*?>)?\(\s*(['\"])(/[^'\"\r\n]*)\2", text):
            verb, _, raw = hit.groups()
            route = raw.lstrip('/').split('?', 1)[0]
            target = (verb.upper(), route)
            classification = 'DECLARED_ROUTE' if target in known else 'OVERLAY_ROUTE' if target in overlay else 'REVIEW_REQUIRED'
            calls.append({'source': file.relative_to(B).as_posix(), 'line': text[:hit.start()].count('\n')+1,
                          'method': verb.upper(), 'path': route, 'classification': classification,
                          'policy_restricted_identity_route': route.startswith('admin/registration-intake/')})
report = {'status': 'STATIC_LITERAL_API_REVIEW', 'calls': calls,
    'review_required': [v for v in calls if v['classification'] == 'REVIEW_REQUIRED'],
    'limitations': ['Dynamic URLs and non-Axios clients require separate tracing.',
                   'A declared route does not prove response contracts, authentication or runtime behavior.'],
    'production_requests': 0}
(O / 'LITERAL-API-LINKS.json').write_text(json.dumps(report, indent=2) + '\n', encoding='utf-8')
print(json.dumps({'calls': len(calls), 'review_required': report['review_required']}))
