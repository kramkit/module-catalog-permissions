"""Offline checks for the opt-in, built-in page cache inspection."""
import json
import unittest
from pathlib import Path
from subprocess import CompletedProcess
from unittest.mock import patch

from cache_check import check_page_cache


class PageCacheTest(unittest.TestCase):
    @patch("cache_check.subprocess.run")
    def test_both_pages_use_the_selected_scope(self, execute):
        execute.return_value = CompletedProcess([], 0)
        self.assertEqual(check_page_cache(Path("/clone"), {"store": "luma"}, ("store", "luma")), 2)
        self.assertEqual([call.args[0][-3:] for call in execute.call_args_list],
                         [["product", "store", "luma"], ["category", "store", "luma"]])
        self.assertEqual(json.loads(execute.call_args.kwargs["input"]), {"store": "luma"})

    @patch("cache_check.subprocess.run")
    def test_failure_modes_hide_response_data(self, execute):
        for code, error, message in [(1, ValueError, "cache miss"), (2, RuntimeError, "inspection failed"),
                                     (3, ValueError, "contents"), (255, RuntimeError, "inspection failed")]:
            with self.subTest(code=code):
                execute.side_effect = [CompletedProcess([], 0), CompletedProcess([], code, "private", "secret")]
                with self.assertRaisesRegex(error, message) as raised:
                    check_page_cache(Path("/clone"), {}, ("website", "base"))
                self.assertNotIn("private", str(raised.exception))
                self.assertNotIn("secret", str(raised.exception))

    @patch("cache_check.subprocess.run")
    def test_invalid_scope_stops_before_bootstrap(self, execute):
        for routing in [("stores", "luma"), ("store", ""), ("website", "-invalid")]:
            with self.assertRaises(ValueError):
                check_page_cache(Path("/clone"), {}, routing)
        execute.assert_not_called()
