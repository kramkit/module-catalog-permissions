"""Summarize open-loop load measurements and compare two runs."""

import math
from collections import Counter, defaultdict


def _percentile(values, percentile):
    """Return the nearest-rank percentile, or None for an empty sample."""
    if not values:
        return None
    return values[math.ceil(len(values) * percentile / 100) - 1]


def _summary(rows, duration):
    errors = Counter(row["error"] for row in rows if row["error"])
    dropped = errors.get("dropped", 0)
    transport = errors.get("transport", 0)
    failures = sum(errors.values()) - dropped - transport
    completed = len(rows) - dropped - transport
    measured = [row for row in rows if row["error"] != "dropped"]
    latencies = sorted(row["ms"] for row in measured)
    lateness = sorted(row["late_ms"] for row in measured)
    return {
        "requests": len(rows),
        "completed": completed,
        "errors": sum(errors.values()),
        "dropped": dropped,
        "failures": failures,
        "transport": transport,
        "rps": completed / duration,
        "goodput_rps": (completed - failures) / duration,
        "p50": _percentile(latencies, 50),
        "p95": _percentile(latencies, 95),
        "p99": _percentile(latencies, 99),
        "max": latencies[-1] if latencies else None,
        "late_p95": _percentile(lateness, 95),
        "cache": dict(Counter(row["cache"] for row in rows)),
        "statuses": dict(Counter(row["status"] for row in rows)),
        "error_counts": dict(errors),
    }


def summarize(rows, duration):
    """Summarize rows over a positive duration in seconds.

    Latencies are milliseconds and already include queue time. Dropped rows
    have no latency. Transport failures retain their measured elapsed time.
    Cache and status counts include all rows, including sentinel values.
    """
    if not math.isfinite(duration) or duration <= 0:
        raise ValueError("duration must be a finite positive number of seconds")
    rows = list(rows)
    routes = defaultdict(list)
    personas = defaultdict(list)
    for row in rows:
        routes[row["route"]].append(row)
        personas[row["persona"]].append(row)
    return {
        "all": _summary(rows, duration),
        "routes": {key: _summary(group, duration) for key, group in sorted(routes.items())},
        "personas": {key: _summary(group, duration) for key, group in sorted(personas.items())},
    }


def _verdict(baseline, active, max_pct, minimum):
    reasons = []
    for name, summary in (("baseline", baseline), ("active", active)):
        if summary is None:
            reasons.append(f"{name} is missing")
            continue
        if summary["errors"]:
            reasons.append(f"{name} has {summary['errors']} errors")
        if summary["requests"] < minimum:
            reasons.append(f"{name} has fewer than {minimum} requests")
    change = None
    if baseline is not None and active is not None:
        before, after = baseline["p95"], active["p95"]
        if before is None or before <= 0:
            reasons.append("baseline p95 is missing or zero")
        elif after is None:
            reasons.append("active p95 is missing")
        else:
            change = (after - before) / before * 100
            if change > max_pct:
                reasons.append(f"p95 increased by {change:.2f}% (limit {max_pct:g}%)")
    return {"passed": not reasons, "change_pct": change, "reasons": reasons}


def compare(baseline, active, max_pct=10.0, minimum=100):
    """Compare overall and per-route p95, errors and sample sizes.

    Percent changes are evaluated without rounding. Every route present in
    either run must appear in both runs and pass.
    """
    if not math.isfinite(max_pct) or max_pct < 0:
        raise ValueError("max_pct must be finite and nonnegative")
    if minimum < 1:
        raise ValueError("minimum must be positive")
    overall = _verdict(baseline["all"], active["all"], max_pct, minimum)
    before, after = baseline["routes"], active["routes"]
    routes = {
        route: _verdict(before.get(route), after.get(route), max_pct, minimum)
        for route in sorted(before.keys() | after.keys())
    }
    return {
        "passed": overall["passed"] and all(item["passed"] for item in routes.values()),
        "all": overall,
        "routes": routes,
    }
