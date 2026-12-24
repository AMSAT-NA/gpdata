<?php
/*
 * The "Moving from legacy servers" section of the landing page:
 * downloads per day at the legacy servers and here.
 * Reads the daily totals jobs/traffic.py saved; never calls Cloudflare.
 */

// Days the chart and table show. traffic.json keeps all of them.
const GPDATA_TRAFFIC_SHOWN = 90;

/** @return array<string, array{legacy: int, orbdata: int}> by date, oldest first */
function gpdata_traffic_days(string $file): array
{
    $data = json_decode((string) @file_get_contents($file), true);
    $days = [];
    foreach (is_array($data['days'] ?? null) ? $data['days'] : [] as $date => $n) {
        if (preg_match('/^\d{4}-\d\d-\d\d$/', (string) $date) && is_int($n['legacy'] ?? null) && is_int($n['orbdata'] ?? null)) {
            $days[$date] = ['legacy' => $n['legacy'], 'orbdata' => $n['orbdata']];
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

/** The section's HTML, or '' while there are no counts. */
function gpdata_traffic_section(string $file): string
{
    $days = gpdata_traffic_days($file);
    if (!$days) {
        return '';
    }
    $dates = array_keys($days);
    $first = $dates[0];
    $last = end($dates);

    $week = array_slice($days, -7);
    $n = count($week);
    $legacy = array_sum(array_column($week, 'legacy'));
    $orbdata = array_sum(array_column($week, 'orbdata'));
    $share = gpdata_traffic_share($orbdata, $legacy + $orbdata);
    $period = $n === 1 ? "On $last" : "Average of the last $n days";

    $scale = gpdata_traffic_scale(max(array_map('array_sum', $days)));
    $bars = $rows = '';
    foreach ($days as $date => $d) {
        $new = gpdata_traffic_number($d['orbdata']);
        $old = gpdata_traffic_number($d['legacy']);
        $part = gpdata_traffic_share($d['orbdata'], $d['orbdata'] + $d['legacy']);
        $segments = '';
        foreach (['legacy', 'orbdata'] as $k) {
            if ($d[$k] > 0) {
                $segments .= sprintf('<i class="%s" style="height:%.3f%%"></i>', $k, 100 * $d[$k] / $scale);
            }
        }
        $bars .= "<div class=\"day\" data-date=\"$date\" data-new=\"$new\" data-old=\"$old\" data-share=\"$part\">$segments</div>";
        $rows = "<tr><td>$date</td><td>$new</td><td>$old</td><td>$part</td></tr>\n" . $rows;
    }
    $dense = count($days) > 45 ? ' dense' : '';
    $top = number_format($scale);
    $half = number_format($scale / 2);
    $newPerDay = gpdata_traffic_number($orbdata / $n);
    $oldPerDay = gpdata_traffic_number($legacy / $n);

    return <<<HTML
        <section id="migration">
          <h2>Moving from legacy servers</h2>
          <p>AMSAT's element files are moving to orbdata.amsat.org, which opened on 2026-12-19, from the
          legacy servers, www.amsat.org and newark192.amsat.org. This shows how far tracking
          programs and other users have moved.</p>
          <div class="chart-title">$period</div>
          <div class="status">
            <div><div class="label">Share from orbdata.amsat.org</div><div class="value">$share</div></div>
            <div><div class="label">orbdata.amsat.org, per day</div><div class="value">$newPerDay</div></div>
            <div><div class="label">Legacy servers, per day</div><div class="value">$oldPerDay</div></div>
          </div>
          <div class="chart">
            <div class="chart-title">Downloads per day</div>
            <div class="legend"><span><i class="orbdata"></i>orbdata.amsat.org</span> <span><i class="legacy"></i>Legacy servers</span></div>
            <div class="plot">
              <div class="axis" aria-hidden="true"><span>$top</span><span>$half</span><span>0</span></div>
              <div class="bars$dense" id="traffic-bars" tabindex="0" role="img" aria-label="Downloads per day from $first to $last. The numbers are in the table below.">$bars</div>
              <div class="tip" id="traffic-tip" role="status" hidden></div>
            </div>
            <div class="dates" aria-hidden="true"><span>$first</span><span>$last</span></div>
          </div>
          <details>
            <summary>Numbers by day</summary>
            <div class="scroll"><table class="numbers">
              <tr><th>Day (UTC)</th><th>orbdata</th><th>Legacy servers</th><th>Moved</th></tr>
        $rows    </table></div>
          </details>
          <p class="note">Counts are approximate: Cloudflare estimates them from a sample of requests. They
          cover the current element files only, not the historical archive. The chart compares servers, not file
          names: any file from orbdata.amsat.org counts as moved. Counted through $last (UTC).
          Only daily totals are kept here, nothing about who downloaded.</p>
          <script>
          (function () {
            var bars = document.getElementById("traffic-bars"), tip = document.getElementById("traffic-tip");
            var days = bars.children, at = -1;
            function line(text, tag) {
              var el = document.createElement(tag || "div");
              el.textContent = text;
              tip.appendChild(el);
            }
            function show(i) {
              if (at >= 0) days[at].classList.remove("on");
              at = Math.max(0, Math.min(days.length - 1, i));
              var day = days[at], d = day.dataset;
              day.classList.add("on");
              tip.textContent = "";
              line(d.date, "strong");
              line(d.new + " orbdata");
              line(d.old + " legacy servers");
              line(d.share + " moved");
              tip.hidden = false;
              var plot = bars.parentNode.getBoundingClientRect(), r = day.getBoundingClientRect();
              var x = r.left + r.width / 2 - plot.left;
              tip.style.left = (x > plot.width / 2 ? x - tip.offsetWidth - 12 : x + 12) + "px";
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
          })();
          </script>
        </section>

        HTML;
}
