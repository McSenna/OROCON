"""Sanitized local capacity diagnostic; no process changes or private contents."""
import ctypes,json,os,time
from pathlib import Path
class Memory(ctypes.Structure):
    _fields_=[('length',ctypes.c_ulong),('load',ctypes.c_ulong)]+[(name,ctypes.c_ulonglong) for name in ['total_physical','available_physical','total_pagefile','available_pagefile','total_virtual','available_virtual','available_extended']]
m=Memory();m.length=ctypes.sizeof(m)
if not ctypes.windll.kernel32.GlobalMemoryStatusEx(ctypes.byref(m)):raise OSError('MEMORY_PROBE_FAILED')
r={'observed_unix':time.time(),'memory_load_percent':m.load,'total_physical_bytes':m.total_physical,'available_physical_bytes':m.available_physical,'available_pagefile_bytes':m.available_pagefile,'available_cpu_count':os.process_cpu_count()}
(Path(__file__).resolve().parents[1]/'reports/module01b-build-recovery/HOST-RESOURCES.json').write_text(json.dumps(r,indent=2)+'\n');print(json.dumps(r))
