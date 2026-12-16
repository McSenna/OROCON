// Private browser entry: actual components and fictional fixture helper.
import React from 'react';import {createRoot} from 'react-dom/client';import {AdminAuditFixture,installAdminFixture} from '/src/test/adminAuditFixture.jsx';
const p=new URLSearchParams(location.search);installAdminFixture(p.get('empty')==='1');createRoot(document.getElementById('root')).render(<AdminAuditFixture view={p.get('view')||'dashboard'}/>);
