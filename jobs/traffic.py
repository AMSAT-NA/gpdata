"""Counts element-file downloads per day at the legacy servers
(www.amsat.org, newark192) and at orbdata.amsat.org, for the chart on the landing page.

Asks Cloudflare's GraphQL Analytics API for each complete UTC day and adds
the totals, and the count of each file, to $GPDATA_STATE_DIR/traffic.json,
which lib/traffic.php reads. A legacy request redirected to orbdata is
counted by the server and file it first asked for.
Cloudflare keeps about 31 days; the file keeps every day it has seen, so
don't delete it. Only daily totals are asked for or stored, nothing about
the clients.

Needs CLOUDFLARE_ANALYTICS_TOKEN and CLOUDFLARE_ZONE_ID; without both it
does nothing. What is counted and why: docs/agents/architecture.md.
"""

import json
import os
import sys
import urllib.error
import urllib.request
from datetime import date, datetime, timedelta, timezone

API = "https://api.cloudflare.com/client/v4/graphql"
# Cloudflare answers for the last 31 days; day 31 is only partly there.
BACKFILL_DAYS = 30
# Counts can still settle for a while, so ask again for the latest days.
RECOUNT_DAYS = 2

# Redirects and errors aren't downloads (and a redirected client would be
# counted twice). 304 is a client checking a copy it already has.
DOWNLOADED = [200, 206, 304]
# What a legacy server answers when it sends a client on to orbdata. If the
# legacy hosts ever redirect these files for another reason (http to https),
# that would be counted too.
REDIRECTED = [301, 308]
# The redirects add ?from=legacy to the address, so that the clients they
# bring can be told from those that ask orbdata directly.
MARK = "%from=legacy%"

# The current elements only: /tle/historical/ has no copy on orbdata, so
# nobody can move away from it. amsat.org without www is only counted if it
# serves a file itself, not for redirecting to www.
WWW = ["www.amsat.org", "amsat.org"]
NEWARK = "newark192.amsat.org"
LEGACY = {
    "OR": [
        {"clientRequestHTTPHost_in": WWW, "clientRequestPath_like": "/tle/current/%"},
        {"clientRequestHTTPHost_in": WWW, "clientRequestPath_in": ["/tle/dailytle.txt", "/tle/daily-bulletin.txt"]},
        {"clientRequestHTTPHost_in": WWW, "clientRequestPath_like": "/amsat/ftp/keps/current/%"},
        {"clientRequestHTTPHost": NEWARK, "clientRequestPath_like": "/gpdata/%"},
        {"clientRequestHTTPHost": NEWARK, "clientRequestPath_like": "/tle/%"},
    ],
}
# Files only: not the landing page, or health.php, which is polled.
ORBDATA = {
    "clientRequestHTTPHost": "orbdata.amsat.org",
    "OR": [
        {"clientRequestPath_like": "/gpdata/%"},
        {"clientRequestPath_like": "/tle/%"},
    ],
}

QUERY = """
query ($zone: string!, $legacy: ZoneHttpRequestsAdaptiveGroupsFilter_InputObject!,
       $redirected: ZoneHttpRequestsAdaptiveGroupsFilter_InputObject!,
       $followed: ZoneHttpRequestsAdaptiveGroupsFilter_InputObject!,
       $orbdata: ZoneHttpRequestsAdaptiveGroupsFilter_InputObject!) {
  viewer {
    zones(filter: {zoneTag: $zone}) {
      legacy: httpRequestsAdaptiveGroups(limit: 1000, orderBy: [count_DESC], filter: $legacy) {
        count
        dimensions { clientRequestHTTPHost clientRequestPath }
      }
      redirected: httpRequestsAdaptiveGroups(limit: 1000, orderBy: [count_DESC], filter: $redirected) {
        count
        dimensions { clientRequestHTTPHost clientRequestPath }
      }
      followed: httpRequestsAdaptiveGroups(limit: 1000, orderBy: [count_DESC], filter: $followed) {
        count
        dimensions { clientRequestHTTPHost clientRequestPath }
      }
      orbdata: httpRequestsAdaptiveGroups(limit: 1000, orderBy: [count_DESC], filter: $orbdata) {
        count
        dimensions { clientRequestHTTPHost clientRequestPath }
      }
    }
  }
}
"""


class TrafficError(Exception):
    pass


def post(token, body):
    request = urllib.request.Request(
        API,
        data=json.dumps(body).encode(),
        headers={
            "Authorization": f"Bearer {token}",
            "Content-Type": "application/json",
            "User-Agent": "gpdata",
        },
    )
    try:
        with urllib.request.urlopen(request, timeout=30) as response:
            return json.load(response)
    except urllib.error.HTTPError as e:
        raise TrafficError(f"HTTP {e.code}: {e.read(500).decode(errors='replace')}") from e
    except (OSError, ValueError) as e:
        raise TrafficError(str(e)) from e


def by_file(groups):
    return {g["dimensions"]["clientRequestHTTPHost"] + g["dimensions"]["clientRequestPath"]: int(g["count"])
            for g in groups}


def count_day(token, zone, day):
    """Downloads of one UTC day.

    legacy:     served by the legacy servers
    redirected: answered there with a redirect to orbdata
    followed:   served by orbdata after such a redirect
    orbdata:    served by orbdata to clients that asked it directly
    files:      {"host/path": n} for legacy and orbdata together;
                redirected_files and followed_files for the other two
    """
    common = {
        "datetime_geq": f"{day}T00:00:00Z",
        "datetime_lt": f"{day + timedelta(days=1)}T00:00:00Z",
        "requestSource": "eyeball",
    }
    downloaded = {**common, "edgeResponseStatus_in": DOWNLOADED}
    answer = post(token, {
        "query": QUERY,
        "variables": {
            "zone": zone,
            "legacy": {**downloaded, **LEGACY},
            # Without amsat.org, which redirects to www and is counted there.
            "redirected": {**common, "edgeResponseStatus_in": REDIRECTED,
                           "clientRequestHTTPHost_in": ["www.amsat.org", NEWARK], **LEGACY},
            "followed": {**downloaded, **ORBDATA, "clientRequestQuery_like": MARK},
            "orbdata": {**downloaded, **ORBDATA, "clientRequestQuery_notlike": MARK},
        },
    })
    if answer.get("errors"):
        raise TrafficError("; ".join(str(e.get("message")) for e in answer["errors"]))
    try:
        found = answer["data"]["viewer"]["zones"][0]
        # No group at all means no requests.
        counts = {k: sum(int(g["count"]) for g in found[k]) for k in ("legacy", "redirected", "followed", "orbdata")}
        return {**counts, "files": by_file(found["legacy"] + found["orbdata"]),
                "redirected_files": by_file(found["redirected"]),
                "followed_files": by_file(found["followed"])}
    except (KeyError, IndexError, TypeError) as e:
        raise TrafficError("no zone in the answer: check the zone ID and the token's zone") from e


def load(path):
    try:
        with open(path) as f:
            return json.load(f)["days"]
    except FileNotFoundError:
        return {}
    except (ValueError, KeyError, TypeError) as e:
        # Older days can't be fetched again, so never start over by itself.
        raise TrafficError(f"{path} is unreadable, not overwriting it: {e}") from e


def save(path, days):
    data = {
        "updated": datetime.now(timezone.utc).strftime("%Y-%m-%dT%H:%M:%SZ"),
        "days": dict(sorted(days.items())),
    }
    tmp = f"{path}.tmp.{os.getpid()}"
    with open(tmp, "w") as f:
        json.dump(data, f, indent=1)
    os.replace(tmp, path)


def update(path, token, zone, today: date):
    """Fetches the missing and the latest days; returns how many."""
    days = load(path)
    fetched = 0
    try:
        for back in range(BACKFILL_DAYS, 0, -1):
            day = today - timedelta(days=back)
            # Days counted before 2026-12-24 have no "files": count them again
            # while Cloudflare still has them.
            if "files" in days.get(str(day), {}) and back > RECOUNT_DAYS:
                continue
            days[str(day)] = count_day(token, zone, day)
            fetched += 1
    finally:
        if fetched:
            save(path, days)
    return fetched


def main():
    token = os.environ.get("CLOUDFLARE_ANALYTICS_TOKEN", "")
    zone = os.environ.get("CLOUDFLARE_ZONE_ID", "")
    if not token or not zone:
        print("traffic: CLOUDFLARE_ANALYTICS_TOKEN or CLOUDFLARE_ZONE_ID not set, nothing to do")
        return 0
    path = os.path.join(os.environ.get("GPDATA_STATE_DIR") or "/var/lib/gpdata", "traffic.json")
    try:
        fetched = update(path, token, zone, datetime.now(timezone.utc).date())
    except (TrafficError, OSError) as e:
        print(f"traffic: failed: {e}", file=sys.stderr)
        return 1
    print(f"traffic: counted {fetched} days")
    return 0


if __name__ == "__main__":
    sys.exit(main())
