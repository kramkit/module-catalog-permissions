import unittest

from stats import compare, summarize


def row(route="/catalog", persona="guest", ms=100, late_ms=0,
        status=200, cache="HIT", error=""):
    return dict(route=route, persona=persona, ms=ms, late_ms=late_ms,
                status=status, cache=cache, error=error)


class StatsTest(unittest.TestCase):
    def test_summary_counts_and_nearest_rank(self):
        rows = [row(ms=i, late_ms=i / 2) for i in range(1, 21)]
        rows += [
            row(route="/other", persona="buyer", ms=50, status=403,
                cache="MISS", error="validation"),
            row(ms=70, status=0, cache="UNKNOWN", error="transport"),
            row(ms=9999, late_ms=9999, status=0, cache="UNKNOWN", error="dropped"),
        ]
        summary = summarize(iter(rows), 2)
        overall = summary["all"]
        self.assertEqual((overall["requests"], overall["completed"], overall["errors"]),
                         (23, 21, 3))
        self.assertEqual((overall["dropped"], overall["failures"], overall["transport"]),
                         (1, 1, 1))
        self.assertEqual((overall["rps"], overall["goodput_rps"]), (10.5, 10))
        self.assertEqual((overall["p50"], overall["p95"], overall["p99"], overall["max"]),
                         (11, 50, 70, 70))
        self.assertEqual(overall["late_p95"], 9.5)
        self.assertEqual(overall["cache"], {"HIT": 20, "MISS": 1, "UNKNOWN": 2})
        self.assertEqual(overall["statuses"][0], 2)
        self.assertEqual(overall["error_counts"],
                         {"validation": 1, "transport": 1, "dropped": 1})
        self.assertEqual(summary["routes"]["/other"]["requests"], 1)
        self.assertEqual(summary["personas"]["buyer"]["requests"], 1)

    def test_empty_and_invalid_duration(self):
        empty = summarize([], 1)
        self.assertIsNone(empty["all"]["p95"])
        self.assertEqual(empty["routes"], {})
        self.assertFalse(compare(empty, empty)["passed"])
        for duration in (0, -1, float("nan"), float("inf")):
            with self.subTest(duration=duration), self.assertRaises(ValueError):
                summarize([], duration)

    def test_compare_threshold_and_route_regression(self):
        baseline = summarize([row(ms=100)] * 100, 1)
        at_limit = summarize([row(ms=110)] * 100, 1)
        above_limit = summarize([row(ms=110.001)] * 100, 1)
        self.assertTrue(compare(baseline, at_limit)["passed"])
        verdict = compare(baseline, above_limit)
        self.assertFalse(verdict["passed"])
        self.assertGreater(verdict["routes"]["/catalog"]["change_pct"], 10)

    def test_compare_missing_errors_samples_and_zero_baseline(self):
        baseline = summarize([row(ms=0)] * 100, 1)
        active = summarize([row(route="/other", error="validation")], 1)
        verdict = compare(baseline, active)
        self.assertFalse(verdict["passed"])
        self.assertIn("baseline p95 is missing or zero", verdict["all"]["reasons"])
        self.assertIn("active has 1 errors", verdict["all"]["reasons"])
        self.assertIn("active has fewer than 100 requests", verdict["all"]["reasons"])
        self.assertIn("active is missing", verdict["routes"]["/catalog"]["reasons"])
        self.assertIn("baseline is missing", verdict["routes"]["/other"]["reasons"])


if __name__ == "__main__":
    unittest.main()
