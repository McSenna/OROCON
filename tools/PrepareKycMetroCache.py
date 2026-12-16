"""Exclusive host-only Metro config; no shared-cache deletion or source edit."""
import json
from pathlib import Path
ROOT=Path(__file__).resolve().parents[1];HOST=ROOT/'.build/kyc-recovery-host';REPORT=ROOT/'reports/module01b-build-recovery';CACHE=ROOT/'.build/kyc-recovery-metro-private'
assert HOST.is_dir() and not HOST.is_junction() and HOST.resolve().is_relative_to(ROOT)
CACHE.mkdir(exist_ok=False)
for name in ['transform','file-map','tmp','expo']:(CACHE/name).mkdir()
body="""const path = require('node:path');
const fs = require('node:fs');
const { getDefaultConfig } = require('expo/metro-config');
const { FileStore } = require('metro-cache');
const root = path.resolve(__dirname, '../kyc-recovery-metro-private');
const scope = path.resolve(__dirname, '..');
if (!root.startsWith(scope + path.sep) || fs.lstatSync(root).isSymbolicLink()) throw Error('PRIVATE_METRO_CACHE_REQUIRED');
const config = getDefaultConfig(__dirname);
config.cacheStores = [new FileStore({ root: path.join(root, 'transform') })];
config.fileMapCacheDirectory = path.join(root, 'file-map');
config.resetCache = false;
console.log('KYC_PRIVATE_METRO_CACHE_CONFIG_LOADED');
module.exports = config;
"""
with (HOST/'metro.config.js').open('x',encoding='utf-8',newline='') as f:f.write(body)
(REPORT/'METRO-CACHE-CONFIG.json').write_text(json.dumps({'host_config':str(HOST/'metro.config.js'),'cache_root':str(CACHE),'shared_cache_delete':False,'original_mobile_modified':False},indent=2)+'\n');print('KYC_PRIVATE_METRO_CACHE_PREPARED_NO_SHARED_RESET')
