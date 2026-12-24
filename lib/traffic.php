<?php
/*
 * The "Server Statistics" section of the landing page:
 * downloads per day at the legacy servers and here, and the formats
 * downloaded here.
 * Reads the daily totals jobs/traffic.py saved; never calls Cloudflare.
 */

// Days the chart and table show. traffic.json keeps all of them.
const GPDATA_TRAFFIC_SHOWN = 90;

/**
 * Downloads by date, oldest first. "orbdata" is what was asked for there
 * directly, without the redirected clients it also served; "formats" is the
 * same by format, and "served" is everything orbdata served.
 *
 * @return array<string, array{legacy: int, redirected: int, orbdata: int, formats: ?array, served: ?array}>
 */
function gpdata_traffic_days(string $file): array
{
    $data = json_decode((string) @file_get_contents($file), true);
    $days = [];
    foreach (is_array($data['days'] ?? null) ? $data['days'] : [] as $date => $n) {
        if (!preg_match('/^\d{4}-\d\d-\d\d$/', (string) $date) || !is_int($n['legacy'] ?? null) || !is_int($n['orbdata'] ?? null)) {
            continue;
        }
        $day = ['legacy' => $n['legacy'], 'redirected' => 0, 'orbdata' => $n['orbdata'], 'formats' => null, 'served' => null];
        // Days counted before 2026-12-24 have totals only, and no redirects.
        if (is_array($n['files'] ?? null)) {
            $redirects = gpdata_traffic_redirects($n['files'], is_array($n['redirected_files'] ?? null) ? $n['redirected_files'] : []);
            $day['redirected'] = array_sum($redirects);
            $day['served'] = gpdata_traffic_by_format($n['files']);
            $day['formats'] = gpdata_traffic_by_format(gpdata_traffic_direct($n['files'], $redirects));
            $day['orbdata'] = $day['formats']['gp'] + $day['formats']['tle'] + $day['formats']['other'];
        }
        $days[$date] = $day;
    }
    ksort($days);
    return array_slice($days, -GPDATA_TRAFFIC_SHOWN, null, true);
}

/**
 * Redirects of files to orbdata, by file name. The legacy servers also have
 * redirects of their own, such as a directory without its slash: a hundred
 * or so a day. Those aren't files, or are rare for a file that is served.
 *
 * @return array<string, int>
 */
function gpdata_traffic_redirects(array $files, array $redirected): array
{
    $names = [];
    foreach ($redirected as $file => $n) {
        $name = basename((string) $file);
        $served = is_int($files[$file] ?? null) ? $files[$file] : 0;
        if (is_int($n) && str_contains($name, '.') && $n >= 0.01 * ($n + $served)) {
            $names[$name] = ($names[$name] ?? 0) + $n;
        }
    }
    return $names;
}

/**
 * $files without the redirected downloads, which look the same as direct
 * ones. A redirect leads to a file of the same name, so take them off that
 * one. If they are most of its downloads, none count as direct: what is left
 * would only be sampling error and clients that didn't follow.
 */
function gpdata_traffic_direct(array $files, array $redirects): array
{
    foreach ($files as $file => $n) {
        $r = $redirects[basename((string) $file)] ?? 0;
        if ($r > 0 && is_int($n)) {
            $files[$file] = 2 * $r >= $n ? 0 : $n - $r;
        }
    }
    return $files;
}

/**
 * Adds up orbdata's counts by "host/path". "new" is a file under its new name,
 * whatever the format, so it is also in one of the others.
 *
 * @return array{gp: int, tle: int, other: int, new: int}
 */
function gpdata_traffic_by_format(array $files): array
{
    $sum = ['gp' => 0, 'tle' => 0, 'other' => 0, 'new' => 0];
    foreach ($files as $file => $n) {
        [$host, $path] = explode('/', (string) $file, 2) + [1 => ''];
        if (!is_int($n) || $host !== 'orbdata.amsat.org') {
            continue;
        }
        $format = match (strtolower(pathinfo($path, PATHINFO_EXTENSION))) {
            'json', 'kvn', 'xml' => 'gp',
            'tle', 'txt' => 'tle',
            default => 'other',
        };
        $sum[$format] += $n;
        $sum['new'] += str_starts_with($path, 'gpdata/AMSAT-') ? $n : 0;
    }
    return $sum;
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
 * Stacked bars by day, or a line for each series, and a table of the totals for the days they cover.
 *
 * @param array<string, array<string, mixed>> $days  counts by series, by date
 * @param array<string, string> $series  labels by key, from the bottom up
 * @param string $shareLabel  what the first one's share of the day is called
 * @param bool $lines  lines, to compare the series; bars show their sum
 */
function gpdata_traffic_chart(string $title, array $days, array $series, string $shareLabel, bool $lines = false): string
{
    $counts = array_map(fn($d) => array_map(fn($k) => $d[$k], array_combine(array_keys($series), array_keys($series))), $days);
    $scale = gpdata_traffic_scale(max(array_map($lines ? 'max' : 'array_sum', $counts)));
    $bars = '';
    $points = array_fill_keys(array_keys($series), '');
    $x = 50 / count($counts);
    foreach ($counts as $date => $d) {
        $share = gpdata_traffic_share(reset($d), array_sum($d));
        $segments = '';
        $tip = $date;
        foreach ($d as $k => $n) {
            $text = gpdata_traffic_number($n);
            $tip .= "|$series[$k]: $text";
            if ($lines) {
                $points[$k] .= sprintf('%.3f,%.3f ', $x, 100 - 100 * $n / $scale);
                $segments .= sprintf('<b class="%s" style="bottom:%.3f%%"></b>', $k, 100 * $n / $scale);
            } elseif ($n > 0) {
                $segments = sprintf('<i class="%s" style="height:%.3f%%"></i>', $k, 100 * $n / $scale) . $segments;
            }
        }
        $bars .= "<div class=\"day\" data-tip=\"$tip|$shareLabel: $share\">$segments</div>";
        $x += 100 / count($counts);
    }
    $svg = '';
    if ($lines) {
        foreach ($points as $k => $p) {
            $svg .= "<polyline class=\"$k\" points=\"" . rtrim($p) . '"/>';
        }
        $svg = "<svg viewBox=\"0 0 100 100\" preserveAspectRatio=\"none\" aria-hidden=\"true\">$svg</svg>";
    }
    $legend = $rows = '';
    $all = array_sum(array_map('array_sum', $counts));
    foreach ($series as $k => $label) {
        $legend .= "<span><i class=\"$k\"></i>$label</span> ";
        $total = array_sum(array_column($counts, $k));
        $rows .= "<tr><td>$label</td><td>" . gpdata_traffic_number($total) . '</td><td>'
            . gpdata_traffic_number($total / count($counts)) . '</td><td>' . gpdata_traffic_share($total, $all) . "</td></tr>\n";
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
            <div class="legend">$legend</div>
            <div class="plot">
              <div class="axis" aria-hidden="true"><span>$top</span><span>$half</span><span>0</span></div>
              <div class="area">$svg<div class="bars$dense" tabindex="0" role="img" aria-label="$title, from $from to $to. The arrow keys read out each day; the totals are in the table below.">$bars</div></div>
              <div class="tip" role="status" hidden></div>
            </div>
            <div class="dates" aria-hidden="true"><span>$from</span><span>$to</span></div>
          </div>
          <details>
            <summary>Totals for $from to $to</summary>
            <div class="scroll"><table class="numbers">
              <tr><th></th><th>Total</th><th>Per day</th><th>Percentage of Total</th></tr>
        $rows    </table></div>
          </details>

        HTML;
}

/** One figure above a chart. */
function gpdata_traffic_tile(string $label, string $value): string
{
    return "<div><div class=\"label\">$label</div><div class=\"value\">$value</div></div>\n";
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
    // Asked for at a legacy server: redirected here, or still served there.
    $days = array_map(fn($d) => $d + ['via' => $d['legacy'] + $d['redirected']], $days);
    $redirects = array_sum(array_column($days, 'redirected')) > 0;
    $week = array_slice($days, -7, null, true);
    $sum = fn(string $k) => array_sum(array_column($week, $k));
    $perDay = fn(string $k) => gpdata_traffic_number($sum($k) / count($week));
    $period = gpdata_traffic_period($week);
    $share = gpdata_traffic_share($sum('orbdata'), $sum('orbdata') + $sum('via'));
    $tiles = gpdata_traffic_tile('Percentage direct to orbdata.amsat.org', $share)
        . gpdata_traffic_tile('Direct to orbdata.amsat.org, per day', $perDay('orbdata'))
        . gpdata_traffic_tile('Via legacy servers, per day', $perDay('via'));
    $servers = gpdata_traffic_chart('Downloads per day', $days,
        ['orbdata' => 'Direct to orbdata.amsat.org', 'via' => 'Via legacy servers'], 'Moved');

    $formats = '';
    // From the first day orbdata served a file.
    $formatDays = array_filter(array_map(fn($d) => $d['formats'], $days));
    while ($formatDays && array_sum(reset($formatDays)) === 0) {
        unset($formatDays[array_key_first($formatDays)]);
    }
    if ($formatDays) {
        $week = array_slice($formatDays, -7, null, true);
        $sum = fn(string $k) => array_sum(array_column($week, $k));
        $all = $sum('gp') + $sum('tle');
        $servedWeek = array_column(array_intersect_key($days, $week), 'served');
        $served = fn(string $k) => array_sum(array_column($servedWeek, $k));
        $formatTiles = gpdata_traffic_tile($redirects ? 'Direct downloads in a GP format' : 'Downloads in a GP format', gpdata_traffic_share($sum('gp'), $all))
            . gpdata_traffic_tile('Downloads using the new file names', gpdata_traffic_share($served('new'), $served('gp') + $served('tle') + $served('other')));
        $formatPeriod = gpdata_traffic_period($week);
        $note = $redirects ? ' The chart leaves out files that legacy servers redirect to, because direct downloads of those can\'t be told apart.' : '';
        $chart = gpdata_traffic_chart($redirects ? 'Direct downloads per day from orbdata.amsat.org, by format'
            : 'Downloads per day from orbdata.amsat.org, by format', $formatDays, ['gp' => 'GP', 'tle' => 'TLE'], 'GP percentage of total', true);
        $formats = <<<HTML
              <h3>GP and TLE formats</h3>
              <p>TLE is the legacy format, and has no room for catalog numbers above 69999. The GP formats
              (JSON, KVN, and XML) do.$note</p>
              <div class="chart-title">$formatPeriod</div>
              <div class="status">
              $formatTiles
              </div>
            $chart
            HTML;
    }

    return <<<HTML
        <section id="statistics">
          <h2>Server Statistics</h2>
          <p>AMSAT's orbital elements (GP) data have moved from legacy servers, effective 19 December 2026. The
          statistics below measure community use of the new server.</p>
          <div class="chart-title">$period</div>
          <div class="status">
          $tiles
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
