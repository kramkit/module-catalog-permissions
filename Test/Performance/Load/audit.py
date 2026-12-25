"""Reconcile stage and paired metrics with the redacted per-arrival CSV files."""
import csv
import json
import math
from pathlib import Path
import re
import sys

from stats import compare, summarize


def require(condition, reason):
    if not condition:
        raise ValueError(reason)


def read_rows(path, rate):
    with path.open(newline="") as source:
        rows = []
        for index, row in enumerate(csv.DictReader(source)):
            for key in ("ms", "late_ms", "offset_s"):
                row[key] = float(row[key])
                require(math.isfinite(row[key]) and row[key] >= 0, "Invalid timing sample.")
            for key in ("seq", "status"):
                row[key] = int(row[key])
            require(row["seq"] == index and row["offset_s"] == round(index / rate, 6),
                    "Missing, reordered or mistimed arrival.")
            if row["error"] in ("dropped", "transport"):
                require(row["status"] == 0, "An unsent or uncompleted request has a response status.")
            if not row["error"]:
                require(row["status"] in (200, 404), "Unexpected successful HTTP status.")
            rows.append(row)
    return rows


def from_trace(rows, elapsed):
    # JSON object keys for HTTP status counters are strings in the saved report.
    return json.loads(json.dumps(summarize(rows, elapsed), allow_nan=False))


def audit(directory):
    result = json.loads((directory / "report.json").read_text())
    require(result["restored"] and "recovery" in result["stages"], "The run did not finish.")
    pairs = {"baseline": [], "active": []}
    elapsed = dict.fromkeys(pairs, 0)
    stage_rows = {}
    scheduled = errors = 0
    for name, stage in result["stages"].items():
        require(re.fullmatch(r"pair-[1-4]-(?:baseline|active)|stress-[1-4]|sustained|recovery", name),
                "Unknown stage name.")
        rate = stage["offered_rps"]
        rows = read_rows(directory / (name + ".csv"), rate)
        if result.get("workload") == "cart":
            buyers = ("south", "viewer") if name == "sustained" else ("north", "south", "viewer")
            require(all(row["route"] == "cart" and row["persona"] == buyers[i % len(buyers)]
                        for i, row in enumerate(rows)), "Invalid REST cart schedule.")
        stage_rows[name] = rows
        seconds = result["seconds"] if name.startswith("pair-") else (
            result["soak_seconds"] if name == "sustained" else result["step_seconds"])
        require(len(rows) == rate * seconds, "Incorrect arrival count.")
        require(from_trace(rows, stage["elapsed"]) == stage["summary"], "Stage metrics differ from the trace.")
        scheduled += len(rows)
        errors += sum(bool(row["error"]) for row in rows)
        if name.startswith("pair-"):
            state = name.split("-")[-1]
            pairs[state].extend(rows)
            elapsed[state] += stage["elapsed"]
    for before, after in ((1, 2), (4, 3)):
        def schedule(key):
            return [(r["route"], r["persona"], r["offset_s"]) for r in stage_rows[key]]
        require(schedule(f"pair-{before}-baseline") == schedule(f"pair-{after}-active"),
                "Paired arrivals differ.")
    for state in pairs:
        require(from_trace(pairs[state], elapsed[state]) == result[state], "Paired metrics differ from the trace.")
    require(compare(result["baseline"], result["active"]) == result["comparison"], "Invalid p95 verdict.")
    require([event["role"] for event in result["changes"]] == ["viewer", "buyer"]
            and all(event["probes"] == 4 and (event["during_load"] or result["quick"])
                    for event in result["changes"]), "Role probes incomplete.")
    return {"scheduled": scheduled, "errors": errors, "stages": len(stage_rows)}


if __name__ == "__main__":
    if len(sys.argv) != 2:
        sys.exit("Supply the output directory of one measured run.")
    print(json.dumps(audit(Path(sys.argv[1]))))
