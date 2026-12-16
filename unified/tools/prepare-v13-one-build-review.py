"""Prepare an unexecuted, authorization-gated operator and inert tests."""
from pathlib import Path
B=Path(__file__).resolve().parents[1];OLD=B/'releases/android-v12-20261210-r1';R=B/'releases/android-v13-20261210-r1'
operator=(OLD/'start-build.cjs').read_text()
for old,new in [('scope.version_code===12','scope.version_code===13'),('cfg.android.versionCode===12','cfg.android.versionCode===13'),("context.flavor))==='12'","context.flavor))==='13'"),('version_code:12','version_code:13'),("appBuildVersion)==='12'","appBuildVersion)==='13'"),('buildVersion)<=11','buildVersion)<=12'),('scope.paid_builds_authorized','scope.paid_services_authorized'),('V12','V13'),('version12','version13')]:operator=operator.replace(old,new)
operator=operator.replace('authorization_basis:scope.authorization_basis','authorization_basis:\'Owner separate explicit approval of this version13 review SHA256\'')
operator=operator.replace('Number(x.appBuildVersion)>=12','Number(x.appBuildVersion)>=13')
needle="  const profile=JSON.parse(fs.readFileSync(path.join(source,'eas.json'),'utf8')).build['consolidated-release'];"
assert operator.count(needle)==1
operator=operator.replace(needle,"  check(acceptance.native_cookie_negative_control===true&&acceptance.resolved_release_graph_checked===true&&acceptance.actual_php_session_checks===10&&acceptance.network_dex_no_legacy_util===true,'CONFIRMED_COOKIE_CORRECTION_REGRESSION_REQUIRED');\n"+needle)
p=R/'start-build.cjs';assert not p.exists();p.write_text(operator)
(R/'remote-metadata.cjs').write_bytes((OLD/'remote-metadata.cjs').read_bytes())
test=(B/'tools/test-android-v12-operator.cjs').read_text().replace('android-v12-20261210-r1','android-v13-20261210-r1').replace('V12','V13').replace('version12','version13').replace('versionCode:12','versionCode:13').replace("appBuildVersion:'12'","appBuildVersion:'13'").replace(".appBuildVersion='12'",".appBuildVersion='13'")
needle='actual_mobile_screen_checks_reused:37};';assert test.count(needle)==1
test=test.replace(needle,'actual_mobile_screen_checks_reused:37,native_cookie_negative_control:true,resolved_release_graph_checked:true,actual_php_session_checks:10,network_dex_no_legacy_util:true};')
needle=" await scenario('one valid simulated request retains freeze credentials and attempt receipt',()=>{},1);"
assert needle in test
test=test.replace(needle," await scenario('missing native cookie regression proof stops',c=>{const a={...accepted,native_cookie_negative_control:false};c.virtual.set(path.join(R,'AVAILABLE-PREBUILD-ACCEPTANCE.json'),Buffer.from(JSON.stringify(a)));const files=['BUILD-SCOPE.json','SOURCE-INVENTORY.json','PREBUILD-SOURCE-CHECKS.json','AVAILABLE-PREBUILD-ACCEPTANCE.json'];const manifest=Buffer.from(files.map(n=>hash(c.virtual.get(path.join(R,n))||fs.readFileSync(path.join(R,n)))+'  '+n+'\\n').join(''));c.virtual.set(path.join(R,'REVIEW-SHA256SUMS.txt'),manifest);c.approval[1]=hash(manifest);},0);\n"+needle)
p=B/'tools/test-android-v13-operator.cjs';assert not p.exists();p.write_text(test)
print('V13_ONE_ATTEMPT_OPERATOR_AND_INERT_GUARDS_PREPARED_NOT_EXECUTED')
