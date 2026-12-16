"""Use the same UI order for the existing explicitly synthetic fixture transport."""
from pathlib import Path
B=Path(__file__).resolve().parents[2]
p=B/'mobile/src/features/module01aIntegration/IntegrationScreen.tsx'
s=p.read_text(encoding='utf-8')
old="await c.start(type, state.uploadAccepted); const next = await c.uploadAndExtract(); setState(next); return 'Review original values and complete fields.';"
assert s.count(old)==1,'EXACT_EXISTING_FIXTURE_HANDLER_REQUIRED'
new="""const operationEpoch = epoch.current;
        await c.start(type, state.uploadAccepted); const next = await c.uploadAndExtract();
        if (operationEpoch !== epoch.current) throw Error('Interrupted extraction; reconcile before continuing.');
        setState(applyAccount(next, account.current)); account.current = undefined; if (restored) setStep(3);
        return 'Review original values and complete fields.';"""
p.write_text(s.replace(old,new),encoding='utf-8')
print('EXISTING_SYNTHETIC_TRANSPORT_USES_SAME_REVIEW_ORDER_NO_API_CHANGE')
