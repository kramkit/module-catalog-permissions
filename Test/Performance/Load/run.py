"""Exercise a disposable production-mode Magento store. See docs/LoadTesting.md."""
import argparse
import csv
from datetime import datetime, timezone
import json
import os
from pathlib import Path
import subprocess
import sys
import time
from concurrent.futures import ThreadPoolExecutor

from engine import cart_plan, playlist, run_phase
from pool import cost, snapshot
from scenarios import Store
from stats import compare, summarize

HERE = Path(__file__).resolve().parent
LIMITS = {"product": 300, "category": 500, "search": 500, "products": 500, "cards": 500, "cart": 750}


def fixture(root, profile, operation):
    result = subprocess.run(["php", "-d", "memory_limit=1G", "-d", "sendmail_path=/usr/bin/false",
                             str(HERE / "Fixture.php"), str(root), operation], text=True,
                            input=json.dumps(profile), capture_output=True, timeout=240)
    if result.returncode:
        raise RuntimeError(f"Fixture {operation} failed. Check the disposable database and staging prerequisites.")
    return json.loads(result.stdout)


def options():
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument("root", type=Path, help="disposable Magento root")
    parser.add_argument("--profile", type=Path, required=True)
    parser.add_argument("--output", type=Path, required=True, help="new directory outside the installation")
    parser.add_argument("--seed", action="store_true", help="create isolated test customers, groups and rules once")
    parser.add_argument("--rate", type=int, default=32, help="offered requests per second in each paired window")
    parser.add_argument("--seconds", type=int, default=30, help="duration of each of four paired windows")
    parser.add_argument("--workers", type=int, default=24)
    parser.add_argument("--fpm-pid", type=int, help="master PID of a dedicated static PHP-FPM pool")
    parser.add_argument("--soak", type=int, default=90, help="active sustained traffic duration in seconds")
    parser.add_argument("--step", type=int, default=10, help="seconds per stress step")
    parser.add_argument("--cart-only", action="store_true",
                        help="Send all scheduled traffic to REST carts. Keep all untimed buyer checks.")
    parser.add_argument("--quick", action="store_true", help="smoke only, never qualifies a release")
    args = parser.parse_args()
    if args.fpm_pid is not None and args.fpm_pid <= 1:
        parser.error("Supply a valid dedicated PHP-FPM master PID.")
    if not 1 <= args.rate <= 200 or not 1 <= args.workers <= 64 or not 1 <= args.seconds <= 1800:
        parser.error("Use 1–200 RPS, 1–64 workers and 1–1800 seconds per window.")
    if not 1 <= args.step <= 300 or not 1 <= args.soak <= 7200:
        parser.error("Use 1–300 seconds per step and 1–7200 seconds for the sustained stage.")
    if args.output.resolve().is_relative_to(args.root.resolve()):
        parser.error("Write results outside the Magento root.")
    if args.quick:
        args.seconds, args.step, args.soak = 3, 2, 6
        args.rate = min(12, args.rate)
    return args


def gate(summary):
    failed = [name for name, item in summary["routes"].items()
              if item["p95"] is None or item["p95"] > LIMITS.get(name, 750)]
    return {"passed": not failed and not summary["all"]["errors"], "slow_routes": failed}


def main(args):
    profile = json.loads(args.profile.read_text())
    store = Store(profile)
    out = args.output
    out.mkdir(mode=0o700, parents=True, exist_ok=False)
    meta = fixture(args.root, profile, "seed" if args.seed else "inspect")
    if meta["mode"] != "production":
        raise ValueError("Production mode is required on the isolated clone.")
    result = {"fixture": meta, "quick": args.quick, "workers": args.workers, "rate": args.rate,
              "started_utc": datetime.now(timezone.utc).isoformat(), "changes": [],
              "seconds": args.seconds, "soak_seconds": args.soak, "step_seconds": args.step,
              "limits_ms": LIMITS, "stages": {}, "probes": 0, "restored": False, "passed": False}
    result["workload"] = "cart" if args.cart_only else "mixed"

    def schedule(cases, count, seed):
        return cart_plan(cases, count) if args.cart_only else playlist(cases, count, seed)

    data = {"baseline": [], "active": []}
    durations = {"baseline": 0, "active": 0}
    groups = {}
    def persist():
        temp = out / "report.tmp"
        temp.write_text(json.dumps(result, indent=2, allow_nan=False) + "\n")
        temp.replace(out / "report.json")

    def measure(sequence, rate):
        start = snapshot(args.fpm_pid)
        rows, elapsed, peak = run_phase(store, sequence, rate, args.workers)
        return rows, elapsed, peak, cost(start, snapshot(args.fpm_pid))

    def record(label, measured, rate):
        rows, elapsed, peak, pool_cost = measured
        with (out / (label + ".csv")).open("w", newline="") as handle:
            writer = csv.DictWriter(handle, fieldnames=list(rows[0]))
            writer.writeheader()
            writer.writerows(rows)
        stats = summarize(rows, elapsed)
        result["stages"][label] = {"elapsed": elapsed, "peak": peak, "offered_rps": rate, "fpm": pool_cost,
                                   "finished_utc": datetime.now(timezone.utc).isoformat(),
                                   "summary": stats, "budget": gate(stats)}
        s = stats["all"]
        print(label, "requests", s["requests"], "peak", peak, "errors", s["errors"],
              "p95 ms", round(s["p95"] or 0, 2), "goodput", round(s["goodput_rps"], 2), flush=True)
        persist()
        return stats

    def verify(cases):
        for case in cases:
            store.verify(case)
            result["probes"] += 1

    def switch(operation):
        fixture(args.root, profile, operation)

    try:
        switch("baseline")
        store.sign_in()
        store.carts()
        groups = {name: store.cases(name == "active") for name in data}
        # ABBA counterbalances time drift. Each pair reuses its arrival sequence.
        for i, name in enumerate(("baseline", "active", "active", "baseline")):
            if i:
                switch(name)
            cases = groups[name]
            verify(cases)
            verify(cases)
            sequence = schedule(cases, args.rate * args.seconds, 1729 + i // 2)
            measured = measure(sequence, args.rate)
            stats = record(f"pair-{i+1}-{name}", measured, args.rate)
            data[name].extend(measured[0])
            durations[name] += measured[1]
            if stats["all"]["failures"]:
                raise RuntimeError("Unexpected catalog response. Inspect the redacted measurements.")
        for name in data:
            result[name] = summarize(data[name], durations[name])
        result["comparison"] = compare(result["baseline"], result["active"])
        print("Paired p95 by route", flush=True)
        for route, verdict in result["comparison"]["routes"].items():
            print(route, verdict["change_pct"], verdict["reasons"], flush=True)
        persist()
        switch("active")
        verify(groups["active"])
        # Hold the changing account out of the background mix. All its probes
        # begin after a committed role change, with the original cookies and JWT.
        background = [case for case in groups["active"] if case.persona != "north"]
        sustained = schedule(background, args.rate * args.soak, 179)
        with ThreadPoolExecutor(max_workers=1) as pool:
            start = time.monotonic()
            ongoing = pool.submit(measure, sustained, args.rate)
            for revoked in (True, False):
                time.sleep(min(2, args.soak / 6))
                switch("revoke" if revoked else "grant")
                committed = time.monotonic()
                prior = result["probes"]
                verify([case for case in store.cases(True, revoked) if case.persona == "north"])
                result["changes"].append({"role": "viewer" if revoked else "buyer",
                    "committed_by_s": committed - start, "verified_by_s": time.monotonic() - start,
                    "probes": result["probes"] - prior, "during_load": not ongoing.done()})
                if ongoing.done() and not args.quick:
                    raise RuntimeError("Increase soak time so both role changes overlap traffic.")
            measured = ongoing.result()
        soak = record("sustained", measured, args.rate)
        verify(groups["active"])
        for number, rate in enumerate(dict.fromkeys(min(300, round(args.rate * factor))
                                                    for factor in (1, 1.5, 2, 3)), 1):
            count = rate * args.step
            cases = groups["active"]
            # The mixed stress test also exercises direct 404 responses.
            plan = cart_plan(cases, count) if args.cart_only else [cases[i % len(cases)] for i in range(count)]
            stats = record(f"stress-{number}", measure(plan, rate), rate)
            if stats["all"]["failures"] or stats["all"]["errors"] > count * 0.01:
                break
        verify(groups["active"])
        recovery = record("recovery", measure(schedule(groups["active"], args.rate * args.step, 187), args.rate), args.rate)
        result["passed"] = (not args.quick and result["comparison"]["passed"]
                            and all(gate(s)["passed"] for s in [result["active"], soak, recovery])
                            and result["stages"]["stress-1"]["budget"]["passed"]
                            and all(s["summary"]["all"]["failures"] == 0 for s in result["stages"].values()))
    finally:
        try:
            switch("grant")
        finally:
            switch("restore")
        result["restored"] = True
        result["finished_utc"] = datetime.now(timezone.utc).isoformat()
        persist()
    errors = sum(s["summary"]["all"]["errors"] for s in result["stages"].values())
    print("Checks", result["probes"], "errors including stress", errors, "qualification", result["passed"])
    if args.quick:
        return 1 if errors else 0
    return 0 if result["passed"] else 1


if __name__ == "__main__":
    try:
        sys.exit(main(options()))
    except (RuntimeError, ValueError, OSError, KeyError, subprocess.SubprocessError) as exc:
        print(f"Load test aborted ({type(exc).__name__}).", file=sys.stderr)
        if isinstance(exc, (RuntimeError, ValueError)) and not isinstance(exc, (json.JSONDecodeError, UnicodeError)):
            print(str(exc), file=sys.stderr)
        sys.exit(2)
