'use strict';
// Private local-demo folder (configuration, accounts, keys, captured OTPs, sessions).
// Windows keeps the original %TEMP% location. Elsewhere /tmp is often wiped at
// boot, which would orphan the configuration from the database, so use a
// persistent per-user state folder. Must stay in step with local-root.php.
const os=require('node:os'),path=require('node:path');
module.exports=process.platform==='win32'
  ?path.join(os.tmpdir(),'oroconnect-unified-local-demo')
  :path.join(process.env.XDG_STATE_HOME||path.join(os.homedir(),'.local','state'),'oroconnect-unified-local-demo');
