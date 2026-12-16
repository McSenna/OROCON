"""Bounded numerical pressure evidence; existing hot() alone controls admission."""
import math

PRESSURE_SAMPLE_LIMIT=768

def pressure_snapshot(before,after,elapsed,hot,streak,resources):
    if len(before)!=8 or len(after)!=8 or any(type(v)is not int or v<0 for v in (*before,*after)):
        raise RuntimeError('CPU_COUNTER_STOP')
    delta=[b-a for a,b in zip(before,after,strict=True)];total=sum(delta)
    if any(v<0 for v in delta)or not math.isfinite(elapsed)or elapsed<0 or type(hot)is not bool or type(streak)is not int or streak<0:
        raise RuntimeError('CPU_COUNTER_STOP')
    return {'elapsed_seconds':round(elapsed,3),
        'busy_percent':round(100*sum(delta[i]for i in (0,1,2,5,6))/total,6)if total else 0,
        'iowait_percent':round(100*delta[4]/total,6)if total else 0,
        'steal_percent':round(100*delta[7]/total,6)if total else 0,
        'hot':hot,'consecutive_hot_samples':streak,
        'available_bytes':resources['available'],'host_swap_bytes':resources['host_swap']}
