<?php
/*
 * The "Server Statistics" section of the landing page:
 * downloads per day at the legacy servers and here, and the formats
 * downloaded here.
 * Reads the daily totals jobs/traffic.py saved; never calls Cloudflare.
 */

// Days the chart and table show. traffic.json keeps all of them.
const GPDATA_TRAFFIC_SHOWN = 90;

/** @return array<string, array{legacy: int, orbdata: int, files: ?array}> by date, oldest first */
function gpdata_traffic_days(string $file): array
{
    $data = json_decode((string) @file_get_contents($file), true);
    $days = [];
    foreach (is_array($data['days'] ?? null) ? $data['days'] : [] as $date => $n) {
        if (preg_match('/^\d{4}-\d\d-\d\d$/', (string) $date) && is_int($n['legacy'] ?? null) && is_int($n['orbdata'] ?? null)) {
            $days[$date] = ['legacy' => $n['legacy'], 'orbdata' => $n['orbdata'], 'files' => is_array($n['files'] ?? null) ? $n['files'] : null];
        }
    }
    ksort($days);
    return array_slice($days, -GPDATA_TRAFFIC_SHOWN, null, true);
}

/** Three significant digits: the counts are estimates. */
function gpdata_traffic_number(float $n): string
{
    $digits = $n >= 1000 ? 2 - (int) floor(log10($n)) : 0;
    return number_format(round($n, $digits));
}

/** Never rounds to 0% or 100% unless it is. */
function gpdata_traffic_share(int $part, int $whole): string
{
    if ($whole === 0) {
        return '–';
    }
    $percent = 100 * $part / $whole;
    if ($percent > 0 && $percent < 1) {
        return 'under 1%';
    }
    if ($percent > 99 && $percent < 100) {
        return 'over 99%';
    }
    return round($percent) . '%';
}

/** Top of the axis: 1, 2, 4 or 5 times a power of ten, so half is round too. */
function gpdata_traffic_scale(int $max): int
{
    for ($step = 10;; $step *= 10) {
        foreach ([1, 2, 4, 5] as $k) {
            if ($k * $step >= $max) {
                return $k * $step;
            }
        }
    }
}

/**
 * What was downloaded from orbdata.amsat.org each day, from the first day
 * with a download. "new" is a file under its new name, whatever the format.
 *
 * @return array<string, array{gp: int, tle: int, new: int}>
 */
function gpdata_traffic_formats(array $days): array
{
    $host = 'orbdata.amsat.org';
    $formats = [];
    foreach ($days as $date => $d) {
        if ($d['files'] === null || ($d['orbdata'] === 0 && !$formats)) {
            continue;
        }
        $sum = ['gp' => 0, 'tle' => 0, 'new' => 0];
        foreach ($d['files'] as $file => $n) {
            if (!is_int($n) || !str_starts_with($file, "$host/")) {
                continue;
            }
            if (preg_match('/\.(json|kvn|xml)$/', $file)) {
                $sum['gp'] += $n;
            } elseif (preg_match('/\.(tle|txt)$/', $file)) {
                $sum['tle'] += $n;
            } else {
                continue;
            }
            $sum['new'] += str_starts_with($file, "$host/gpdata/AMSAT-") ? $n : 0;
        }
        $formats[$date] = $sum;
    }
    return $formats;
}

/**
 * Stacked bars by day, and the same numbers in a table.
 *
 * @param array<string, array<string, int>> $days  counts by series, by date
 * @param array{0: string, 1: string} $first   key and label of the series at the bottom
 * @param array{0: string, 1: string} $second  the one on top of it
 * @param string $shareLabel  what the first one's share of the day is called
 */
function gpdata_traffic_chart(string $title, array $days, array $first, array $second, string $shareLabel): string
{
    [$a, $aLabel] = $first;
    [$b, $bLabel] = $second;
    $scale = gpdata_traffic_scale(max(array_map(fn($d) => $d[$a] + $d[$b], $days)));
    $bars = $rows = '';
    foreach ($days as $date => $d) {
        $aText = gpdata_traffic_number($d[$a]);
        $bText = gpdata_traffic_number($d[$b]);
        $share = gpdata_traffic_share($d[$a], $d[$a] + $d[$b]);
        $segments = '';
        foreach ([$b, $a] as $k) {
            if ($d[$k] > 0) {
                $segments .= sprintf('<i class="%s" style="height:%.3f%%"></i>', $k, 100 * $d[$k] / $scale);
            }
        }
        $bars .= "<div class=\"day\" data-tip=\"$date|$aLabel: $aText|$bLabel: $bText|$shareLabel: $share\">$segments</div>";
        $rows = "<tr><td>$date</td><td>$aText</td><td>$bText</td><td>$share</td></tr>\n" . $rows;
    }
    $dates = array_keys($days);
    $from = $dates[0];
    $to = end($dates);
    $dense = count($days) > 45 ? ' dense' : '';
    $top = number_format($scale);
    $half = number_format($scale / 2);

    return <<<HTML
          <div class="chart">
            <div class="chart-title">$title</div>
            <div class="legend"><span><i class="$a"></i>$aLabel</span> <span><i class="$b"></i>$bLabel</span></div>
            <div class="plot">
              <div class="axis" aria-hidden="true"><span>$top</span><span>$half</span><span>0</span></div>
              <div class="bars$dense" tabindex="0" role="img" aria-label="$title, from $from to $to. The numbers are in the table below.">$bars</div>
              <div class="tip" role="status" hidden></div>
            </div>
            <div class="dates" aria-hidden="true"><span>$from</span><span>$to</span></div>
          </div>
          <details>
            <summary>Numbers by day</summary>
            <div class="scroll"><table class="numbers">
              <tr><th>Day (UTC)</th><th>$aLabel</th><th>$bLabel</th><th>$shareLabel</th></tr>
        $rows    </table></div>
          </details>

        HTML;
}

/** "Average of the last 7 days", or fewer while there are fewer. */
function gpdata_traffic_period(array $week): string
{
    $n = count($week);
    return $n === 1 ? 'On ' . array_key_first($week) : "Average of the last $n days";
}

/** The section's HTML, or '' while there are no counts. */
function gpdata_traffic_section(string $file): string
{
    $days = gpdata_traffic_days($file);
    if (!$days) {
        return '';
    }
    $week = array_slice($days, -7, null, true);
    $legacy = array_sum(array_column($week, 'legacy'));
    $orbdata = array_sum(array_column($week, 'orbdata'));
    $share = gpdata_traffic_share($orbdata, $legacy + $orbdata);
    $period = gpdata_traffic_period($week);
    $newPerDay = gpdata_traffic_number($orbdata / count($week));
    $oldPerDay = gpdata_traffic_number($legacy / count($week));
    $servers = gpdata_traffic_chart('Downloads per day', $days,
        ['orbdata', 'orbdata.amsat.org'], ['legacy', 'Legacy servers'], 'Moved');

    $formats = '';
    $formatDays = gpdata_traffic_formats($days);
    if ($formatDays) {
        $week = array_slice($formatDays, -7, null, true);
        $gp = array_sum(array_column($week, 'gp'));
        $all = $gp + array_sum(array_column($week, 'tle'));
        $gpShare = gpdata_traffic_share($gp, $all);
        $namesShare = gpdata_traffic_share(array_sum(array_column($week, 'new')), $all);
        $formatPeriod = gpdata_traffic_period($week);
        $chart = gpdata_traffic_chart('Downloads per day from orbdata.amsat.org, by format', $formatDays,
            ['gp', 'GP'], ['tle', 'TLE'], 'GP share');
        $formats = <<<HTML
              <h3>GP and TLE formats</h3>
              <p>TLE is the legacy format, and has no room for catalog numbers above 69999. The GP formats
              (JSON, KVN, and XML) do.</p>
              <div class="chart-title">$formatPeriod</div>
              <div class="status">
                <div><div class="label">Downloads in a GP format</div><div class="value">$gpShare</div></div>
                <div><div class="label">Downloads using the new file names</div><div class="value">$namesShare</div></div>
              </div>
            $chart
            HTML;
    }

    return <<<HTML
        <section id="statistics">
          <h2>Server Statistics</h2>
          <p>AMSAT's orbital elements (GP) data have moved from legacy servers, effective 19 December 2026. The
          data statistics below measure community use of the new server.</p>
          <div class="chart-title">$period</div>
          <div class="status">
            <div><div class="label">Share from orbdata.amsat.org</div><div class="value">$share</div></div>
            <div><div class="label">orbdata.amsat.org, per day</div><div class="value">$newPerDay</div></div>
            <div><div class="label">Legacy servers, per day</div><div class="value">$oldPerDay</div></div>
          </div>
        $servers
        $formats
          <script>
          document.querySelectorAll("#statistics .plot").forEach(function (plot) {
            var bars = plot.querySelector(".bars"), tip = plot.querySelector(".tip");
            var days = bars.children, at = -1;
            function show(i) {
              if (at >= 0) days[at].classList.remove("on");
              at = Math.max(0, Math.min(days.length - 1, i));
              var day = days[at];
              day.classList.add("on");
              tip.textContent = "";
              day.dataset.tip.split("|").forEach(function (text, n) {
                var el = document.createElement(n ? "div" : "strong");
                el.textContent = text;
                tip.appendChild(el);
              });
              tip.hidden = false;
              var box = plot.getBoundingClientRect(), r = day.getBoundingClientRect();
              var x = r.left + r.width / 2 - box.left;
              tip.style.left = (x > box.width / 2 ? x - tip.offsetWidth - 12 : x + 12) + "px";
            }
            function hide() {
              if (at >= 0) days[at].classList.remove("on");
              at = -1;
              tip.hidden = true;
            }
            function point(e) {
              var r = bars.getBoundingClientRect();
              show(Math.floor((e.clientX - r.left) / r.width * days.length));
            }
            bars.addEventListener("pointermove", point);
            bars.addEventListener("pointerdown", point);
            bars.addEventListener("pointerleave", function (e) { if (e.pointerType === "mouse") hide(); });
            bars.addEventListener("focus", function () { if (at < 0) show(days.length - 1); });
            bars.addEventListener("blur", hide);
            bars.addEventListener("keydown", function (e) {
              if (e.key === "ArrowLeft") show(at - 1);
              else if (e.key === "ArrowRight") show(at + 1);
              else if (e.key === "Escape") hide();
              else return;
              e.preventDefault();
            });
          });
          </script>
        </section>

        HTML;
}
