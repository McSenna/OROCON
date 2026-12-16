"""Adapt the existing isolated real-component browser harness for chart sizing."""
from pathlib import Path
p=Path(__file__).resolve().parent
s=(p/'visual-review-admin-workflows.cjs').read_text(encoding='utf-8')
s=s.replace("const attempt=process.argv[2]||'r1';if(!['r1','r2','r3'].includes(attempt))", "const attempt=process.argv[2];if(!['chart-before','chart-after'].includes(attempt))")
s=s.replace('const exceptions=[];', 'const exceptions=[];const chartWarnings=[];')
s=s.replace("else if(m.method==='Runtime.exceptionThrown')exceptions.push('LOCAL_BROWSER_RENDER_EXCEPTION');", "else if(m.method==='Runtime.exceptionThrown')exceptions.push('LOCAL_BROWSER_RENDER_EXCEPTION');else if(m.method==='Runtime.consoleAPICalled'){const message=m.params.args.map(a=>String(a.value??'')).join(' ');if(/width.*height.*chart should be greater than 0/s.test(message))chartWarnings.push('CHART_DIMENSION_WARNING');}")
start=s.index('    const views=');end=s.index('\n    for(const [view,width,height]',start)
s=s[:start]+"    const views=[['dashboard',1440,1100],['dashboard',390,844]];"+s[end:]
s=s.replace('      const metrics=', '      const measurement=await call(\'Runtime.evaluate\',{returnByValue:true,expression:`JSON.stringify({charts:[...document.querySelectorAll(\'.recharts-responsive-container\')].map(e=>({width:e.getBoundingClientRect().width,height:e.getBoundingClientRect().height})),surfaces:[...document.querySelectorAll(\'.recharts-surface\')].map(e=>({width:e.getBoundingClientRect().width,height:e.getBoundingClientRect().height}))})`});const dimensions=JSON.parse(measurement.result.value);check(dimensions.charts.length>=2&&dimensions.charts.every(c=>c.width>10&&c.height>10)&&dimensions.surfaces.length>=2&&dimensions.surfaces.every(c=>c.width>10&&c.height>10),\'REAL_CHART_DIMENSIONS_REQUIRED\');\n      const metrics=')
s=s.replace('const data=JSON.parse(metrics.result.value);', 'const data={...JSON.parse(metrics.result.value),...dimensions};')
s=s.replace("check(!exceptions.length,'LOCAL_BROWSER_RENDER_ERRORS');", "check(!exceptions.length,'LOCAL_BROWSER_RENDER_ERRORS');check(attempt==='chart-before'?chartWarnings.length>0:chartWarnings.length===0,'EXPECTED_CHART_WARNING_RESULT_REQUIRED');")
s=s.replace("status:'LOCAL_SYNTHETIC_VISUAL_RENDER_PASS',results,", "status:'REAL_CHART_MEASUREMENT_CHECK_PASS',dimension_warning_count:chartWarnings.length,results,")
s=s.replace("status:'LOCAL_SYNTHETIC_VISUAL_RENDER_PASS',screenshots:", "status:'REAL_CHART_MEASUREMENT_CHECK_PASS',dimension_warning_count:chartWarnings.length,screenshots:")
s=s.replace("main().catch(e=>{console.error('LOCAL_VISUAL_REVIEW_STOP '+e.message);process.exitCode=1});", "main().then(()=>process.exit(0)).catch(e=>{console.error('LOCAL_VISUAL_REVIEW_STOP '+e.message);process.exit(1)});")
target=p/'verify-chart-initial-measurement.cjs'
assert not target.exists(),'PRESERVE_CHART_CHECK_SOURCE'
target.write_text(s,encoding='utf-8',newline='\n')
print('CHART_MEASUREMENT_HARNESS_PREPARED_LOCAL_ONLY')
