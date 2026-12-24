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


NASABARE = "/tle/current/nasabare.txt"
JSON = "/gpdata/AMSAT-GeneralPerturbations.json"


def answer(legacy, orbdata, redirected=0, followed=0):
    def groups(host, path, n):
        return [{"count": n, "dimensions": {"clientRequestHTTPHost": host, "clientRequestPath": path}}] if n else []
    return {"data": {"viewer": {"zones": [{"legacy": groups("www.amsat.org", NASABARE, legacy),
                                           "redirected": groups("www.amsat.org", NASABARE, redirected),
                                           "followed": groups("orbdata.amsat.org", NASABARE, followed),
                                           "orbdata": groups("orbdata.amsat.org", JSON, orbdata)}]}},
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
        self.assertEqual(days["2026-12-22"], {"legacy": 1000, "redirected": 0, "followed": 0, "orbdata": 0,
                                              "files": {"www.amsat.org" + NASABARE: 1000},
                                              "redirected_files": {}, "followed_files": {}})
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
        self.assertEqual(days["2026-12-23"], {"legacy": 900, "redirected": 0, "followed": 0, "orbdata": 50,
                                              "files": {"www.amsat.org" + NASABARE: 900,
                                                        "orbdata.amsat.org" + JSON: 50},
                                              "redirected_files": {}, "followed_files": {}})

    def test_redirects_are_counted_by_the_first_server_and_file(self):
        with mock.patch.object(traffic, "post", return_value=answer(0, 50, 1000, 970)) as post:
            day = traffic.count_day("t", "z", TODAY)
        self.assertEqual((day["legacy"], day["redirected"], day["followed"], day["orbdata"]), (0, 1000, 970, 50))
        self.assertEqual(day["redirected_files"], {"www.amsat.org" + NASABARE: 1000})
        self.assertEqual(day["followed_files"], {"orbdata.amsat.org" + NASABARE: 970})
        self.assertEqual(day["files"], {"orbdata.amsat.org" + JSON: 50})
        sent = post.call_args.args[1]["variables"]
        self.assertEqual(sent["redirected"]["edgeResponseStatus_in"], [301, 308])
        self.assertNotIn("amsat.org", sent["redirected"]["clientRequestHTTPHost_in"])
        self.assertEqual(sent["redirected"]["OR"], traffic.LEGACY["OR"])
        self.assertEqual(sent["followed"]["clientRequestQuery_like"], sent["orbdata"]["clientRequestQuery_notlike"])
        self.assertNotIn(308, sent["legacy"]["edgeResponseStatus_in"])
        self.assertNotIn(308, sent["orbdata"]["edgeResponseStatus_in"])

    def test_days_without_files_are_counted_again(self):
        old = {"legacy": 7, "orbdata": 7}
        traffic.save(self.path, {"2026-10-01": old, "2026-12-01": old})
        with mock.patch.object(traffic, "post", return_value=answer(1000, 1)):
            traffic.update(self.path, "t", "z", TODAY)
        days = self.days()
        self.assertEqual(days["2026-10-01"], old)  # too old to ask for
        self.assertIn("files", days["2026-12-01"])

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
