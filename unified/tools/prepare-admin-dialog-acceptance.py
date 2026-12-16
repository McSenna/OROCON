"""Prepare new focused actual-component dialog checks, with writes blocked."""
from pathlib import Path
B=Path(__file__).resolve().parents[1];out=B/'tools/visual-admin-dialog-acceptance.cjs';assert not out.exists()
source=(B/'tools/visual-review-all-admin.cjs').read_text(encoding='utf-8')
source=source.replace("emptyReport=process.argv[4]==='empty-report';","emptyReport=process.argv[4]==='empty-report',dialogReview=process.argv[4]==='dialog-review';")
source=source.replace('&&!emptyReport)throw','&&!emptyReport&&!dialogReview)throw')
anchor="   const metrics=await call('Runtime.evaluate'"
assert source.count(anchor)==1
actions=r'''
   const opener=await call('Runtime.evaluate',{returnByValue:true,expression:`(()=>{
    const button=[...document.querySelectorAll('main button')].find(e=>
      ${JSON.stringify(view)}==='residents'?e.textContent.trim()==='Add Resident':
      ${JSON.stringify(view)}==='announcements'?(e.getAttribute('aria-label')||'').startsWith('View announcement '):
      (e.getAttribute('aria-label')||'').startsWith('View complaint '));
    if(!button||button.disabled)return false;
    button.focus();window.__localDialogOpener=button;button.click();return true;
   })()`});requireValue(opener.result.value===true,'ACTUAL_DIALOG_OPENER_REQUIRED');await wait(300);
   const visible=await call('Runtime.evaluate',{returnByValue:true,expression:`(()=>{
    const d=document.querySelector('[role="dialog"]');if(!d)return false;
    const panel=d.querySelector('div[tabindex="-1"]');if(!panel)return false;
    const r=panel.getBoundingClientRect(),title=document.getElementById(d.getAttribute('aria-labelledby'));
    const fields=[...d.querySelectorAll('input:not([type="hidden"]),select,textarea')];
    window.__localDialogMetrics={present:true,aria_modal:d.getAttribute('aria-modal')==='true',title_present:!!title&&title.textContent.trim().length>0,
      focus_inside:panel.contains(document.activeElement),positive_panel:r.width>100&&r.height>50,
      panel_within_viewport:r.left>=0&&r.right<=innerWidth&&r.top>=0&&r.bottom<=innerHeight,
      fields_styled:fields.every(e=>parseFloat(getComputedStyle(e).borderTopWidth)>0&&parseFloat(getComputedStyle(e).borderRadius)>0),field_count:fields.length};
    const controls=[...panel.querySelectorAll('button,a[href],input,select,textarea,[tabindex]')].filter(e=>e.tabIndex>=0&&!e.matches(':disabled,[type="hidden"]')&&!e.closest('[hidden],[inert],[aria-hidden="true"]'));
    window.__localDialogControls=controls;if(controls.length)controls.at(-1).focus();return controls.length>1;
   })()`});requireValue(visible.result.value===true,'REAL_DIALOG_AND_KEYBOARD_CONTROLS_REQUIRED');
   await call('Input.dispatchKeyEvent',{type:'keyDown',key:'Tab',code:'Tab',windowsVirtualKeyCode:9});await call('Input.dispatchKeyEvent',{type:'keyUp',key:'Tab',code:'Tab',windowsVirtualKeyCode:9});
   const forward=await call('Runtime.evaluate',{returnByValue:true,expression:'document.activeElement===window.__localDialogControls[0]'});
   requireValue(forward.result.value===true,'FORWARD_MODAL_FOCUS_CYCLE_REQUIRED');
   await call('Input.dispatchKeyEvent',{type:'keyDown',key:'Tab',code:'Tab',windowsVirtualKeyCode:9,modifiers:8});await call('Input.dispatchKeyEvent',{type:'keyUp',key:'Tab',code:'Tab',windowsVirtualKeyCode:9,modifiers:8});
   const backward=await call('Runtime.evaluate',{returnByValue:true,expression:'document.activeElement===window.__localDialogControls.at(-1)'});
   requireValue(backward.result.value===true,'BACKWARD_MODAL_FOCUS_CYCLE_REQUIRED');
'''
source=source.replace(anchor,actions+'\n'+anchor)
anchor="   const data=JSON.parse(metrics.result.value),shot=await call('Page.captureScreenshot'"
assert source.count(anchor)==1
source=source.replace(anchor,"   const dialogMetrics=await call('Runtime.evaluate',{returnByValue:true,expression:'window.__localDialogMetrics'});\n"+anchor)
anchor="   const row={view,width,...data,render_errors:"
assert source.count(anchor)==1
cleanup=r'''
   await call('Input.dispatchKeyEvent',{type:'keyDown',key:'Escape',code:'Escape',windowsVirtualKeyCode:27});await call('Input.dispatchKeyEvent',{type:'keyUp',key:'Escape',code:'Escape',windowsVirtualKeyCode:27});await wait(100);
   const closed=await call('Runtime.evaluate',{returnByValue:true,expression:'!document.querySelector("[role=dialog]")&&document.activeElement===window.__localDialogOpener'});
   data.dialog_acceptance={...dialogMetrics.result.value,forward_tab_cycle:forward.result.value,backward_tab_cycle:backward.result.value,escape_closes_and_restores_focus:closed.result.value};
   requireValue(Object.entries(data.dialog_acceptance).every(([key,value])=>key==='field_count'||value===true),'DIALOG_VISUAL_KEYBOARD_ACCEPTANCE_REQUIRED');
'''
source=source.replace(anchor,cleanup+'\n'+anchor)
source=source.replace("status:'LOCAL_FICTIONAL_VISUAL_AUDIT_COMPLETED'","status:'LOCAL_FICTIONAL_DIALOG_VISUAL_AND_KEYBOARD_ACCEPTANCE_PASS'")
out.write_text(source,encoding='utf-8')
runner=(B/'tools/run-admin-redesign-verification.py').read_text(encoding='utf-8')
runner=runner.replace("profiles={'visual':", "profiles={'dialogs':('r22',['residents,announcements,complaints','dialog-review']),'visual':")
runner=runner.replace("'tools/visual-review-all-admin.cjs'","'tools/visual-admin-dialog-acceptance.cjs'")
runner=runner.replace("['empty','print','tone-followup','empty-mobile-followup']","['empty','print','tone-followup','empty-mobile-followup','dialogs']")
p=B/'tools/run-admin-dialog-acceptance.py';assert not p.exists();p.write_text(runner)
print('FOCUSED_ADMIN_DIALOG_TEST_PREPARED_NO_PRODUCTION_OR_WRITES')
