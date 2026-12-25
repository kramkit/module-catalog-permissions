"""Optional Unix process accounting for a dedicated static PHP-FPM pool."""
import subprocess
import time


def seconds(value):
    days, sep, clock = value.partition("-")
    total = int(days) * 86400 if sep else 0
    parts = (clock if sep else value).split(":")
    if len(parts) not in (2, 3):
        raise ValueError("Unsupported process clock.")
    return total + sum(float(part) * 60 ** pos for pos, part in enumerate(reversed(parts)))


def snapshot(parent):
    if not parent:
        return None
    children = subprocess.check_output(["pgrep", "-P", str(parent)], text=True, timeout=5).split()
    if not children or not all(pid.isdigit() for pid in children):
        raise ValueError("No PHP-FPM workers found.")
    lines = subprocess.check_output(["ps", "-p", ",".join(children), "-o", "pid=,time=,rss="],
                                    text=True, timeout=5).splitlines()
    workers = {}
    for line in lines:
        pid, clock, rss = line.split()
        workers[pid] = (seconds(clock), int(rss) / 1024)
    return time.monotonic(), workers


def cost(first, last):
    if first is None or last is None:
        return None
    start, before = first
    end, after = last
    stable = before.keys() == after.keys()
    cpu = sum(after[k][0] - before[k][0] for k in after) if stable else None
    return {"workers": len(after), "same_workers": stable, "cpu_seconds": cpu,
            "average_cpu_cores": cpu / (end - start) if stable and end > start else None,
            "largest_worker_rss_mib": max((row[1] for row in after.values()), default=None)}
