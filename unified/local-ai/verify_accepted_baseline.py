"""Read/hash accepted public artifacts only; never load private configuration.
No infrastructure access. Saves one exclusive additive preservation receipt.
"""
from pathlib import Path
import hashlib
import json

ROOT=Path(__file__).resolve().parents[1]
PINS={
    'SHA256SUMS.txt':'acd6b5f3f5a40bbfb38530a62159473b4e2c48d32dd9486e06b3ee11f6d3a37f',
    'docs/OROBOT-GENUINE-PREPARATION-SHA256SUMS.txt':'c3b1d177884a831b2c214e386545f89a37eeeaf22b1be5113dad2fbb8489d076',
    'docs/TEXTBEE-PRIVATE-SHA256SUMS.txt':'0e515665800db865b33795c8b199deec7789d504c53f28789d81d6a5e7d52e3e',
    'docs/REGISTRATION-OTP-INTEGRATION-SHA256SUMS.txt':'447e5c5820faf44fff08b9bd078775ef07c91af652eef8c8a8a413b8ed3b33f6',
    'docs/AWS-FACIAL-KYC-PREPARATION.txt':'4e8920ef315cfba7bdb1118aa813c3c99f72d81766815fa180b259466cededa7',
    'docs/verification/aws-facial-kyc-20261206-r1/RESULTS.json':'88309060095627bc15c094faecf8b14b3376a83723b7fa95cc9af83df12fb9bc',
}


def digest(p):
    h=hashlib.sha256()
    with p.open('rb') as f:
        for block in iter(lambda:f.read(1048576),b''): h.update(block)
    return h.hexdigest()


def main():
    results=[]
    for relative,pin in PINS.items():
        results.append({'path':relative,'matches':digest(ROOT/relative)==pin})
    if not all(r['matches'] for r in results): raise SystemExit('ACCEPTED_PIN_MISMATCH_STOP')
    failures=[]; count=0
    for line in (ROOT/'SHA256SUMS.txt').read_text(encoding='utf-8-sig').splitlines():
        pin,relative=line.split('  ',1); path=ROOT/relative
        if not path.resolve().is_relative_to(ROOT) or '.local.' in path.name.lower():
            raise SystemExit('UNEXPECTED_PRIVATE_OR_EXTERNAL_MANIFEST_ENTRY_STOP')
        count+=1
        if not path.is_file() or digest(path)!=pin: failures.append(relative)
    report={'status':'PASS' if not failures else 'FAIL','accepted_manifest_entries':count,'mismatches':failures,
            'preserved_pins':results,'private_credentials_read':False,'production_operations':0}
    out=ROOT/'docs/verification/local-alternatives-20261206-r1/BASELINES.json'
    with out.open('x',encoding='utf-8') as f: json.dump(report,f,indent=2)
    print(json.dumps({'status':report['status'],'accepted_manifest_entries':count,'mismatches':failures}))
    return 0 if not failures else 1


if __name__=='__main__': raise SystemExit(main())
