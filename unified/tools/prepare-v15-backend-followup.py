from pathlib import Path
B=Path(__file__).resolve().parents[1]
s=(B/'tools/run-v15-backend-regression.py').read_text().replace("r1/backend-regression'","r1/backend-regression-r2'")
s=s.replace("'fileinfo','openssl'","'fileinfo','openssl','curl'")
start=s.index('names=[');end=s.index('\nenv=',start)
s=s[:start]+"names=['DocumentPhysicalPaymentTest','DocumentCatalogPdfTest','RegistrationIntakeJsonTest','RegistrationOtpAcknowledgementTest','finance-transaction-guards','DocumentWorkflowTransactionGuardTest','DocumentCreateLockingTest','DocumentStatusHistoryTest']"+s[end:]
s=s.replace("code=subprocess.run(sql+[str(","code=subprocess.run((sql if name in ['DocumentPhysicalPaymentTest','DocumentCatalogPdfTest']else php)+[str(")
with(B/'tools/run-v15-backend-followup.py').open('x',encoding='utf-8')as f:f.write(s)
print('V15_BACKEND_HARNESS_FOLLOWUP_PREPARED')
