import unittest

from pool import cost, seconds


class PoolTests(unittest.TestCase):
    def test_clock_formats(self):
        self.assertAlmostEqual(seconds("0:33.58"), 33.58)
        self.assertEqual(seconds("01:05:01"), 3901)
        self.assertEqual(seconds("1-02:03:04"), 93784)

    def test_pool_delta_and_replacement(self):
        first = (1, {"4": (0.5, 128), "5": (1, 80)})
        last = (3, {"4": (2.5, 96), "5": (2, 80)})
        self.assertEqual(cost(first, last)["average_cpu_cores"], 1.5)
        self.assertEqual(cost(first, last)["largest_worker_rss_mib"], 96)
        self.assertIsNone(cost(first, (3, {"8": (1, 80)}))["cpu_seconds"])
        self.assertIsNone(cost(None, None))
