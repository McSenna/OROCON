"""Narrow, reviewed source corrections within the unified candidate only."""
from pathlib import Path
r=Path(__file__).resolve().parents[1]
def edit(name,old,new):
 p=r/name;s=p.read_text(encoding='utf-8');assert s.count(old)==1,(name,old[:80]);p.write_text(s.replace(old,new),encoding='utf-8')
edit('mobile/src/features/module01aIntegration/IntegrationScreen.tsx',"/> : (['national_id', 'drivers_license'] as const)","/> : !genuine && (['national_id', 'drivers_license'] as const)")
edit('mobile/src/features/module01aIntegration/client.ts',"this.ownedCase = null; this.correction = null;","this.ownedCase = null; this.retakeRequested = false; this.correction = null;")
edit('mobile/src/features/module01aIntegration/IntegrationScreen.tsx','title="Upload reviewed synthetic capture and extract"','title={genuine ? "Upload reviewed capture and extract" : "Upload reviewed synthetic capture and extract"}')
edit('mobile/src/features/module01aIntegration/IntegrationScreen.tsx','title="Load development notices"','title={genuine ? "Load current registration notices" : "Load development notices"}')
edit('mobile/src/features/module01aIntegration/IntegrationScreen.tsx',"return 'Read both synthetic notices.';","return genuine ? 'Read both current registration purposes.' : 'Read both synthetic notices.';")
edit('mobile/src/features/module01aIntegration/IntegrationScreen.tsx',"'Authorized development trial. Capture and OTP do not approve identity; server verification is required.'","'Capture and OTP do not approve identity; trusted server verification is required.'")
edit('mobile/src/features/module01aIntegration/IntegrationScreen.tsx',"'Registration — authorized development trial'","'Resident registration review'")
