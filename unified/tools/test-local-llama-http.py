"""Actual PHP/cURL -> synthetic loopback HTTP; no model/provider/DB/email.
Exclusive output; do not reuse its receipt directory. No package installations.
Never stops an existing listener: binding failure stops before any client runs.
"""
from pathlib import Path
from http.server import BaseHTTPRequestHandler, HTTPServer
import hashlib
import json
import os
import subprocess
import threading

ROOT = Path(__file__).resolve().parents[1]
OUT = ROOT / 'docs/verification/dec08-llama-transport-20261206-r1'


def main():
    OUT.mkdir(exist_ok=False)
    requests = []
    selected = ['success']

    class Handler(BaseHTTPRequestHandler):
        def log_message(self, *_):
            pass

        def do_POST(self):
            size = int(self.headers.get('Content-Length', '0'))
            if not 0 < size < 12000:
                raise RuntimeError('SYNTHETIC_REQUEST_BOUND')
            body = json.loads(self.rfile.read(size))
            requests.append({'case': selected[0], 'path': self.path,
                             'model': body.get('model'),
                             'authorization_present': bool(self.headers.get('Authorization')),
                             'cookie_present': bool(self.headers.get('Cookie'))})
            assert self.path == '/v1/chat/completions'
            assert body['model'] == 'qwen3:0.6b'
            assert body['max_tokens'] == 256 and body['stream'] is False
            assert body['chat_template_kwargs']['enable_thinking'] is False
            assert 'tools' not in body and 'user' not in body
            if selected[0] == 'redirect':
                self.send_response(302)
                self.send_header('Location', '/forbidden-no-follow')
                self.end_headers()
                return
            if selected[0] == 'http503':
                self.send_response(503)
                self.end_headers()
                self.wfile.write(b'PRIVATE-TEST-ERROR')
                return
            text = json.dumps({'explanation': 'Use the appointment screen.', 'source_indexes': [0]})
            raw = json.dumps({'model': 'qwen3:0.6b', 'choices': [{'index': 0, 'finish_reason': 'stop',
                'message': {'role': 'assistant', 'content': text}}]}).encode()
            if selected[0] == 'oversized':
                raw = b'X' * 17000
            elif selected[0] == 'duplicate':
                raw = b'{"model":"qwen3:0.6b","model":"other"}'
            self.send_response(200)
            self.send_header('Content-Type', 'application/json')
            self.send_header('Content-Length', str(len(raw)))
            self.end_headers()
            try:
                self.wfile.write(raw)
            except (BrokenPipeError, ConnectionResetError, ConnectionAbortedError):
                pass  # Expected bounded-write refusal, never a retry.

    server = thread = None
    results = []
    report = {'scope': 'SYNTHETIC_LOOPBACK_HTTP_ONLY', 'model_inference': 'NOT TESTED',
              'database_connections': 0, 'emails': 0, 'production_operations': 0}
    try:
        # Exclusive bind; never inspect/stop/replace an existing service.
        server = HTTPServer(('127.0.0.1', 11434), Handler)
        thread = threading.Thread(target=server.serve_forever, daemon=True)
        thread.start()
        env = {k: v for k, v in os.environ.items() if not k.startswith(('OROCONNECT_', 'AWS_'))}
        # The real cURL adapter must ignore inherited proxy configuration.
        env.update({'HTTP_PROXY': 'http://127.0.0.1:1', 'http_proxy': 'http://127.0.0.1:1',
                    'ALL_PROXY': 'http://127.0.0.1:1', 'NO_PROXY': '', 'no_proxy': ''})
        for case in ['success', 'redirect', 'http503', 'oversized', 'duplicate']:
            selected[0] = case
            before = len(requests)
            command = ['C:/xampp/php/php.exe', '-n', '-d', 'extension_dir=C:/xampp/php/ext',
                       '-d', 'extension=mbstring', '-d', 'extension=curl',
                       '-d', 'zend.exception_ignore_args=1',
                       str(ROOT/'backend/tests/support/LocalLlamaHttpClient.php'), '--synthetic-loopback-http']
            process = subprocess.run(command, cwd=ROOT, env=env, capture_output=True, timeout=20)
            output = process.stdout + process.stderr
            (OUT / (case + '.txt')).open('xb').write(output)
            assert process.returncode == 0, 'PHP_TRANSPORT_FIXTURE_FAILED'
            value = json.loads(process.stdout)
            assert len(requests) == before + 1, 'REQUEST_RETRY_OR_REDIRECT'
            assert requests[-1]['authorization_present'] is False and requests[-1]['cookie_present'] is False
            assert value['provider_used'] is (case == 'success') and value['error_payload_exposed'] is False
            assert value['mode'] == ('ai_grounded_conversation' if case == 'success' else 'approved_guide')
            results.append({'case': case, 'status': 'PASS', 'exit_code': process.returncode,
                            'requests': 1, 'output_sha256': hashlib.sha256(output).hexdigest()})
        report['status'] = 'PASS'
    except Exception as exc:
        report.update({'status': 'FAIL_PRESERVE_NO_RETRY', 'error_class': type(exc).__name__})
    finally:
        if server is not None:
            server.shutdown()
            server.server_close()
        if thread is not None:
            thread.join(timeout=3)
        report.update({'results': results, 'requests': requests,
                       'owned_http_server_stopped': thread is not None and not thread.is_alive()})
        with (OUT/'RESULTS.json').open('x', encoding='utf-8') as stream:
            json.dump(report, stream, indent=2)
    print(json.dumps(report))
    return 0 if report['status'] == 'PASS' and report['owned_http_server_stopped'] else 1


if __name__ == '__main__':
    raise SystemExit(main())
