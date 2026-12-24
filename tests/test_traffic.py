"""Tests for jobs/traffic.py, with Cloudflare's answers faked:
python3 tests/test_traffic.py"""

import json
import os
import sys
import tempfile
import unittest
from datetime import date
from unittest import mock

sys.path.insert(0, os.path.join(os.path.dirname(__file__), "..", "jobs"))
import traffic  # noqa: E402

TODAY = date(2026, 12, 23)


def answer(legacy, orbdata):
    groups = lambda n: [{"count": n}] if n else []  # noqa: E731
    return {"data": {"viewer": {"zones": [{"legacy": groups(legacy), "orbdata": groups(orbdata)}]}},
            "errors": None}


class TrafficTest(unittest.TestCase):
    def setUp(self):
        tmp = tempfile.TemporaryDirectory()
        self.addCleanup(tmp.cleanup)
        self.path = os.path.join(tmp.name, "traffic.json")

    def days(self):
        with open(self.path) as f:
            return json.load(f)["days"]

    def test_first_run_fills_30_complete_days(self):
        with mock.patch.object(traffic, "post", return_value=answer(1000, 0)) as post:
            self.assertEqual(traffic.update(self.path, "t", "z", TODAY), 30)
        days = self.days()
        self.assertEqual((min(days), max(days)), ("2026-11-23", "2026-12-22"))
        self.assertEqual(days["2026-12-22"], {"legacy": 1000, "orbdata": 0})
        self.assertNotIn("historical", json.dumps(traffic.LEGACY))
        sent = post.call_args.args[1]["variables"]["legacy"]
        self.assertEqual(sent["datetime_geq"], "2026-12-22T00:00:00Z")
        self.assertEqual(sent["datetime_lt"], "2026-12-23T00:00:00Z")

    def test_later_run_keeps_old_days_and_recounts_two(self):
        with mock.patch.object(traffic, "post", return_value=answer(1000, 1)):
            traffic.update(self.path, "t", "z", TODAY)
        with mock.patch.object(traffic, "post", return_value=answer(900, 50)):
            self.assertEqual(traffic.update(self.path, "t", "z", date(2026, 12, 24)), 2)
        days = self.days()
        self.assertEqual(len(days), 31)
        self.assertEqual(days["2026-11-23"]["legacy"], 1000)
        self.assertEqual(days["2026-12-23"], {"legacy": 900, "orbdata": 50})

    def test_failure_keeps_the_days_already_counted(self):
        answers = [answer(5, 5), {"data": None, "errors": [{"message": "rate limited"}]}]
        with mock.patch.object(traffic, "post", side_effect=answers):
            with self.assertRaisesRegex(traffic.TrafficError, "rate limited"):
                traffic.update(self.path, "t", "z", TODAY)
        self.assertEqual(list(self.days()), ["2026-11-23"])

    def test_wrong_zone_is_an_error_not_zero(self):
        with mock.patch.object(traffic, "post", return_value={"data": {"viewer": {"zones": []}}}):
            with self.assertRaises(traffic.TrafficError):
                traffic.count_day("t", "z", TODAY)

    def test_unreadable_history_is_not_overwritten(self):
        with open(self.path, "w") as f:
            f.write("{broken")
        with mock.patch.object(traffic, "post", return_value=answer(1, 1)):
            with self.assertRaises(traffic.TrafficError):
                traffic.update(self.path, "t", "z", TODAY)
        with open(self.path) as f:
            self.assertEqual(f.read(), "{broken")

    def test_without_a_token_does_nothing(self):
        with mock.patch.dict(os.environ, {"CLOUDFLARE_ANALYTICS_TOKEN": ""}), \
                mock.patch.object(traffic, "post") as post:
            self.assertEqual(traffic.main(), 0)
        post.assert_not_called()


if __name__ == "__main__":
    unittest.main()
