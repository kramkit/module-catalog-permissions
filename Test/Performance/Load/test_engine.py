"""Test scheduling and workload assumptions without contacting a store."""
import json
from collections import Counter
from pathlib import Path
import threading
import time
import unittest

from engine import WEIGHTS, cart_plan, playlist, run_phase
from scenarios import Case, Store, LocalRedirect


class StubStore:
    def __init__(self, delay=0, fail=None):
        self.delay = delay
        self.fail = fail
        self.lock = threading.Lock()
        self.inflight = self.peak = 0

    def request(self, case):
        with self.lock:
            self.inflight += 1
            self.peak = max(self.inflight, self.peak)
        try:
            if self.delay:
                time.sleep(self.delay)
            if self.fail:
                raise self.fail
            return 200, {"x-magento-cache-debug": "HIT"}, "<html>Trade product</html>"
        finally:
            with self.lock:
                self.inflight -= 1


class EngineTest(unittest.TestCase):
    def setUp(self):
        self.profile = json.loads(Path(__file__).with_name("example.json").read_text())
        self.store = Store(self.profile)
        for name in ("north", "south", "viewer"):
            self.store.cookies[name] = {"Cookie": "session-private"}
            self.store.tokens[name] = {"Authorization": "Bearer token-private"}
        self.case = Case("product", "guest", "/example", "html", {"contains": ["Trade product"]})

    def test_cart_only_keeps_the_rate_and_balances_the_buyers(self):
        cases = self.store.cases(True)
        paired = cart_plan(cases, 960)
        self.assertEqual({c.route for c in paired}, {"cart"})
        self.assertEqual(Counter(c.persona for c in paired), {"north": 320, "south": 320, "viewer": 320})
        self.assertEqual([c.persona for c in paired], [c.persona for c in cart_plan(self.store.cases(False), 960)])
        background = cart_plan([c for c in cases if c.persona != "north"], 2880)
        self.assertEqual(Counter(c.persona for c in background), {"south": 1440, "viewer": 1440})
        with self.assertRaises(ValueError):
            cart_plan([], 960)

    def test_balanced_replay(self):
        baseline = playlist(self.store.cases(False), 1000, 71)
        active = playlist(self.store.cases(True), 1000, 71)
        self.assertEqual([(x.route, x.persona, x.path, x.payload) for x in baseline],
                         [(x.route, x.persona, x.path, x.payload) for x in active])
        self.assertEqual(Counter(c.route for c in active), {k: v * 10 for k, v in WEIGHTS.items()})
        self.assertNotIn("token-private", repr(active))
        self.assertNotIn("session-private", repr(active))
        self.assertTrue(all(c.expected.get("status", 200) == 200 for c in active))

    def test_role_transition_has_independent_oracles(self):
        def for_buyer(active, revoked):
            return {c.route: c.expected for c in self.store.cases(active, revoked) if c.persona == "north"}
        on = for_buyer(True, False)
        off = for_buyer(True, True)
        target = self.profile["skus"][0]
        self.assertIn(target, on["cart"]["skus"])
        self.assertNotIn(target, off["cart"]["skus"])
        self.assertIn(target, on["products"]["skus"])
        self.assertNotIn(target, off["products"]["skus"])
        self.assertEqual(off["cards"]["cards"][target], "HIDE")
        self.assertEqual(off["product"]["status"], 404)
        self.assertEqual(on["cards"]["cards"][target], "ALLOW")

    def test_loopback_and_no_redirect_off_origin(self):
        for origin in ("https://example.org", "http://user:password@example.org",
                       "http://127.0.0.1:8000/test", "http://127.0.0.1:99999"):
            with self.assertRaises(ValueError):
                Store({**self.profile, "origin": origin})
        with self.assertRaises(ValueError):
            Store({**self.profile, "product": "//example.org"})
        with self.assertRaises(ValueError):
            LocalRedirect(self.profile["origin"]).redirect_request(
                None, None, 302, "", {}, self.profile["origin"] + "@example.org/")

    def test_overload_is_counted_without_unbounded_queue(self):
        stub = StubStore(delay=0.08)
        rows, elapsed, peak = run_phase(stub, [self.case] * 20, 1000, 2)
        self.assertEqual(len(rows), 20)
        self.assertTrue(any(row["error"] == "dropped" for row in rows))
        self.assertEqual(peak, stub.peak)
        self.assertLessEqual(peak, 2)
        self.assertGreaterEqual(elapsed, 0.08)
        for row in rows:
            if not row["error"]:
                self.assertGreaterEqual(row["ms"], 79)
                self.assertEqual(row["cache"], "HIT")

    def test_failures_are_redacted(self):
        cases = [Case("product", "guest", "/", "html", {"contains": ["secret"]})]
        for store, expected in [(StubStore(), "missing required content"), (StubStore(fail=TimeoutError("secret")), "transport")]:
            rows, _, _ = run_phase(store, cases, 1, 1)
            self.assertEqual(rows[0]["error"], expected)
            self.assertNotIn("secret", repr(rows))


if __name__ == "__main__":
    unittest.main()
