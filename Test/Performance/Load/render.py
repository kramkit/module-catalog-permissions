"""Render a portable, offline report from a completed run."""
import argparse
import csv
import html
import json
from pathlib import Path

LABELS = {"product": "Product page", "category": "Category", "search": "Search results",
          "products": "GraphQL products", "cards": "GraphQL cards", "cart": "REST cart", "all": "All routes"}


def number(v):
    return "—" if v is None else f"{v:,.1f}"


def style():
    return """
*{box-sizing:border-box}body{margin:0;background:#f4f6f8;color:#152e40;font:16px/1.5 system-ui,sans-serif}
main{max-width:1140px;margin:auto;padding:2rem}header{background:#142c40;color:white}
header main{padding-top:2.6rem;padding-bottom:2.6rem}header small{letter-spacing:.15em;color:#8bd3cf;font-weight:700}
h1,h2{line-height:1.15;letter-spacing:-.035em}h1{font-size:clamp(1.65rem,4vw,2.6rem);margin:.5rem 0}h2{font-size:1.45rem;margin:2rem 0 .6rem}
section,.tiles{background:#fff;border:1px solid #dce5eb;border-radius:10px;overflow:auto}
.tiles{display:grid;grid-template-columns:repeat(4,1fr)}.tiles div{padding:1.1rem}strong{font-size:1.6rem;display:block}
table{border-collapse:collapse;width:100%;font-variant-numeric:tabular-nums;white-space:nowrap}
td,th{padding:.64rem .82rem;text-align:right;border-bottom:1px solid #e5ebee}
th{background:#e6eef2;font-size:.83rem}td:first-child,th:first-child{text-align:left}
td.chart{min-width:145px}i{display:block;height:.48rem;background:#a1b7cc;border-radius:3px;margin:.22rem 0}
i+i{background:#007c73}.good{color:#007569}.bad{color:#a2331d;font-weight:700}
p{max-width:94ch}footer{font-size:.86rem;margin:1.6rem 0}b{font-weight:650}
@media(max-width:720px){main{padding:1rem}.tiles{grid-template-columns:repeat(2,1fr)}.tiles div{padding:.8rem}}
@media print{body{background:white;font-size:10pt}main{padding:0}td,th{padding:.35rem}section{overflow:visible}tr{break-inside:avoid}header{color:#142c40}}
"""


def render(report):
    if not report.get("restored") or "recovery" not in report["stages"]:
        raise ValueError("Only completed reports can be rendered.")
    meta = report["fixture"]
    summary = [stage["summary"]["all"] for stage in report["stages"].values()]
    total = lambda k: sum(s[k] for s in summary)
    verdict = "Smoke test" if report["quick"] else "Passed" if report["passed"] else "Below target"
    color = "good" if report["passed"] else "bad"
    parts = [f"""<!doctype html><html lang="en"><head><meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1"><title>Catalog Permissions · Load test</title>
<style>{style()}</style></head><body><header><main><small>KRAMKIT · CATALOG PERMISSIONS</small>
<h1>{"REST cart load test" if report.get("workload") == "cart" else "Storefront load test"}</h1>
{html.escape(str(report.get("started_utc", ""))[:10])} UTC · Magento {html.escape(str(meta["magento"]))} · PHP {html.escape(str(meta["php"]))}
 · {meta["website_skus_sampled"]:,} sampled SKUs · {meta["rules"]} rules · {meta["groups"]} groups
</main></header><main><div class="tiles"><div>Qualification<strong class="{color}">{verdict}</strong></div>
<div>Scheduled requests<strong>{total("requests"):,}</strong></div><div>Failed validations<strong>{total("failures"):,}</strong></div>
<div>Dropped arrivals<strong>{total("dropped"):,}</strong></div></div>
<p>{total("completed"):,} responses completed. {total("transport"):,} transport errors.
The {report["probes"]} additional checks include warm-up, access changes and recovery.</p>
<h2>Paired p95 response times</h2>
<p>Identical request schedules at {report["rate"]} requests per second. Gray shows paused enforcement.
Teal shows active rules. Each route must meet the 10% overhead limit and have at least 100 samples per state with zero errors.
Errors include dropped arrivals, transport problems and failed response checks. A drop has no response to validate.</p>
<section><table><thead><tr><th>Route</th><th>Off / on</th><th>Off ms</th><th>On ms</th>
<th>Change</th><th>On p99 ms</th><th>Errors</th><th>Result</th></tr></thead><tbody>"""]
    peak = max(v["p95"] or 0 for k in ("baseline", "active") for v in report[k]["routes"].values()) or 1
    for name, label in LABELS.items():
        if report.get("workload") == "cart" and name not in ("cart", "all"):
            continue
        before, after, gate = (report[key]["all"] if name == "all" else report[key]["routes"][name]
                               for key in ("baseline", "active", "comparison"))
        bars = "".join(f'<i style="width:{100*(s["p95"] or 0)/peak:.2f}%"></i>' for s in (before, after))
        text = "Pass" if gate["passed"] else "Review"
        style_name = "good" if gate["passed"] else "bad"
        parts.append(f"""<tr><td>{label}</td><td class="chart">{bars}</td><td>{number(before["p95"])}</td>
<td>{number(after["p95"])}</td><td>{number(gate["change_pct"])}%</td><td>{number(after["p99"])}</td>
<td>{before["errors"] + after["errors"]}</td><td class="{style_name}">{text}</td></tr>""")
    parts.append("""</tbody></table></section><h2>Traffic stages</h2>
<p>Goodput counts validated responses per second. Latency includes scheduling delay.
Dropped requests count as errors and have no response latency. Treat comparisons with dropped samples as inconclusive.</p>
<section><table><thead><tr><th>Stage</th><th>Target/s</th><th>Goodput/s</th><th>Peak in flight</th>
<th>p50 ms</th><th>p95 ms</th><th>p99 ms</th><th>Errors</th><th>Dropped</th></tr></thead><tbody>""")
    for stage, result in report["stages"].items():
        s = result["summary"]["all"]
        parts.append(f"""<tr><td>{html.escape(stage)}</td><td>{result["offered_rps"]}</td>
<td>{number(s["goodput_rps"])}</td><td>{result["peak"]}</td><td>{number(s["p50"])}</td>
<td>{number(s["p95"])}</td><td>{number(s["p99"])}</td><td>{s["errors"]}</td><td>{s["dropped"]}</td></tr>""")
    parts.append("</tbody></table></section>")
    if any(stage.get("fpm") for stage in report["stages"].values()):
        parts.append("""<h2>PHP-FPM pool</h2><p>CPU use is the average number of busy CPU cores across
the dedicated workers. Memory shows the largest individual worker at the end of the stage.
CPU figures are omitted when a worker restarts.</p>
<section><table><thead><tr><th>Stage</th><th>Workers</th><th>CPU seconds</th><th>Average cores</th>
<th>Largest worker MiB</th></tr></thead><tbody>""")
        for stage, result in report["stages"].items():
            fpm = result.get("fpm")
            if fpm:
                parts.append(f"""<tr><td>{html.escape(stage)}</td><td>{fpm["workers"]}</td>
<td>{number(fpm["cpu_seconds"])}</td><td>{number(fpm["average_cpu_cores"])}</td>
<td>{number(fpm["largest_worker_rss_mib"])}</td></tr>""")
        parts.append("</tbody></table></section>")
    parts.append("<h2>Access changes under load</h2>")
    for change in report.get("changes", []):
        state = "during background traffic" if change["during_load"] else "after background traffic"
        parts.append(f'<p>At {change["committed_by_s"]:.2f} s the role was <b>{html.escape(change["role"])}</b>. '
                     f'{change["probes"]} checks completed by {change["verified_by_s"]:.2f} s {state}.</p>')
    coverage = ("Only authenticated cart reads were timed. Functional probes covered all routes."
                if report.get("workload") == "cart" else
                "The paired test covers six routes. Stress stages include direct denials.")
    parts.append(f"""<footer>This run used a local production-mode clone. {coverage}
No payment or order was submitted. Performance depends on the host, catalog and cache setup.</footer></main></body></html>""")
    return "".join(parts)


def export(report, output):
    Path(str(output) + ".html").write_text(render(report), encoding="utf-8")
    with Path(str(output) + ".csv").open("w", newline="") as handle:
        writer = csv.writer(handle)
        fields = "requests completed errors dropped transport failures rps goodput_rps p50 p95 p99 max late_p95".split()
        writer.writerow(["stage", "route"] + fields)
        for name, group in (("baseline", report["baseline"]), ("active", report["active"]),
                            *((name, stage["summary"]) for name, stage in report["stages"].items())):
            for route, row in [("all", group["all"]), *group["routes"].items()]:
                writer.writerow([name, route] + [row[key] for key in fields])


if __name__ == "__main__":
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument("report", type=Path)
    parser.add_argument("output", type=Path, help="output filename stem for HTML and CSV")
    options = parser.parse_args()
    export(json.loads(options.report.read_text()), options.output)
