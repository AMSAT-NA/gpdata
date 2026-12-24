<?php
/*
 * Landing page for orbdata.amsat.org: what the data is, where it comes
 * from, when it changes and where the files are. No database access, so
 * it still answers if the database is down. The satellite list itself is
 * database.php. Keep the schedule here in step with docker/crontab.
 */
require_once __DIR__ . '/../lib/bootstrap.php';
require_once __DIR__ . '/../lib/banner.php';
require_once __DIR__ . '/../lib/traffic.php';

header('Cache-Control: max-age=300');

$siteUrl = rtrim(gpdata_env('SITE_URL'), '/');
$stateDir = gpdata_env('GPDATA_STATE_DIR', '/var/lib/gpdata');

function gpdata_when(?int $t): string
{
    return $t === null ? 'not yet' : gmdate('Y-m-d H:i', $t) . ' UTC';
}

$update = null;
$updateTime = null;
$raw = @file_get_contents("$stateDir/gpupdate.json");
if ($raw !== false) {
    $update = json_decode($raw, true);
    $t = is_array($update) ? strtotime($update['finished'] ?? '') : false;
    $updateTime = $t === false ? null : $t;
}

$jsonFile = __DIR__ . '/gpdata/AMSAT-GeneralPerturbations.json';
$published = @filemtime($jsonFile) ?: null;
$satellites = null;
if ($published !== null) {
    $list = json_decode((string) @file_get_contents($jsonFile), true);
    $satellites = is_array($list) ? count($list) : null;
}
// The TLE files leave out catalog numbers above 69999 (see the Files
// section), so they can list fewer satellites than the JSON file.
$bareLines = @file(__DIR__ . '/gpdata/AMSAT-GeneralPerturbations.tle', FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
$tleSatellites = is_array($bareLines) ? intdiv(count($bareLines), 3) : null;

$files = [
    ['TLE', '/gpdata/AMSAT-GeneralPerturbations.tle', 'Two-line elements with a name line above each set and no header text. Works with nearly every tracking program. Catalog numbers up to 69999 only.'],
    ['JSON', '/gpdata/AMSAT-GeneralPerturbations.json', 'A list with one record per satellite, using the field names of Space-Track\'s GP data, plus the AMSAT name. Includes period, apogee, perigee and country.'],
    ['KVN', '/gpdata/AMSAT-GeneralPerturbations.kvn', 'Keyword = value text, one block per satellite. Uses CCSDS OMM keywords, but leaves out some fields a complete OMM requires.'],
    ['XML', '/gpdata/AMSAT-GeneralPerturbations.xml', 'One segment per satellite. Uses CCSDS OMM element names, but leaves out some fields a complete OMM requires.'],
    // SatPC32 takes ?GROUP on the end of the address as "this is XML".
    ['XML for SatPC32', '/gpdata/AMSAT-SatPC32.xml?GROUP', 'One CCSDS OMM per satellite with the full metadata, in the line layout SatPC32 reads. In SatPC32, enter the address with http:// (it can\'t use https) and ?GROUP on the end, so it reads the file as XML.'],
];
// Deprecated addresses, still published => the file that replaces each.
$oldFiles = [
    '/tle/current/daily-bulletin.txt' => 'AMSAT-GeneralPerturbations.tle',
    '/tle/current/nasabare.txt' => 'AMSAT-GeneralPerturbations.tle',
    '/tle/current/dailytle.txt' => 'AMSAT-GeneralPerturbations.tle',
    '/gpdata/current/daily-bulletin.json' => 'AMSAT-GeneralPerturbations.json',
    '/gpdata/current/daily-bulletin.kvn' => 'AMSAT-GeneralPerturbations.kvn',
    '/gpdata/current/daily-bulletin.xml' => 'AMSAT-GeneralPerturbations.xml',
    '/gpdata/current/daily-bulletinPC32.xml' => 'AMSAT-SatPC32.xml',
];
// "Current" while the bulletins are younger than one 12-hour publish
// interval plus 15 minutes, so a normal run never turns it red.
$currentFor = 12 * 3600 + 15 * 60;
$isCurrent = $published !== null && time() - $published < $currentFor;
// Set by the deploy; the footer shows them when both are there.
$commit = gpdata_env('APP_COMMIT_SHA', '');
$deployed = strtotime(gpdata_env('APP_DEPLOYED_AT', ''));
$h = fn(string $s): string => htmlspecialchars($s, ENT_QUOTES);
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<meta name="description" content="AMSAT orbital elements for amateur satellites in multiple formats, updated twice a day.">
<link rel="shortcut icon" href="icon.png" type="image/x-icon">
<title>AMSAT Orbital Elements</title>
<style>
:root {
  --bg: #f6f7f9; --card: #ffffff; --text: #1d2330; --muted: #5b6475;
  --line: #dfe3ea; --accent: #0b5cad; --code: #eef1f6;
  --legacy: #8793a8;
}
@media (prefers-color-scheme: dark) {
  :root {
    --bg: #11151c; --card: #1a2029; --text: #e6e9ef; --muted: #9aa3b2;
    --line: #2c3440; --accent: #6db3ff; --code: #232b36;
    --legacy: #64718a;
  }
}
* { box-sizing: border-box; }
body {
  margin: 0; background: var(--bg); color: var(--text);
  font: 16px/1.55 system-ui, -apple-system, "Segoe UI", Roboto, sans-serif;
}
header { background: #0b2545; color: #fff; padding: 2.5rem 1.25rem 2rem; }
header .wrap, main { max-width: 920px; margin: 0 auto; }
header h1 { margin: 0 0 .35rem; font-size: 1.9rem; }
header p { margin: 0; color: #c9d6ea; max-width: 46rem; }
main { padding: 1.5rem 1.25rem 3rem; }
p, li, code { overflow-wrap: anywhere; }
section {
  background: var(--card); border: 1px solid var(--line); border-radius: 10px;
  padding: 1.25rem 1.5rem; margin: 0 0 1.25rem;
}
h2 { font-size: 1.2rem; margin: 0 0 .75rem; }
h3 { font-size: 1.05rem; margin: 1.75rem 0 .5rem; }
p { margin: .5rem 0; }
a { color: var(--accent); }
code { background: var(--code); padding: .1rem .35rem; border-radius: 4px; font-size: .92em; }
.status { display: grid; grid-template-columns: repeat(auto-fit, minmax(200px, 1fr)); gap: .75rem; }
.status > div { border: 1px solid var(--line); border-radius: 8px; padding: .75rem 1rem; }
.status .label { color: var(--muted); font-size: .85rem; }
.status .value { font-size: 1.1rem; font-weight: 600; }
.status .value .note { font-size: .85rem; font-weight: 400; color: var(--muted); }
table { width: 100%; border-collapse: collapse; }
th, td { text-align: left; padding: .6rem .5rem; border-top: 1px solid var(--line); vertical-align: top; }
th { color: var(--muted); font-weight: 600; font-size: .9rem; border-top: none; }
td.what { color: var(--muted); font-size: .95rem; }
details { margin: .75rem 0; color: var(--muted); }
summary { cursor: pointer; }
td code { white-space: nowrap; }
.button {
  display: inline-block; margin-top: .5rem; padding: .55rem 1rem; border-radius: 6px;
  background: var(--accent); color: var(--card); text-decoration: none; font-weight: 600;
}
.latest { text-align: center; }
.latest .status { max-width: 760px; margin: 0 auto; }
.latest .status > div { padding: 1rem; }
.badge {
  display: inline-block; margin: 0 0 1.25rem; padding: .5rem 1.1rem; border-radius: 999px;
  font-size: 1.15rem; font-weight: 700; color: #fff;
}
.badge.ok { background: #1e7d32; }
.badge.stale { background: #c62828; }
.chart { margin: 1.25rem 0 .75rem; }
.chart-title { font-weight: 600; margin-top: 1rem; }
.legend { display: flex; flex-wrap: wrap; gap: .25rem 1.25rem; margin: .25rem 0 1rem; color: var(--muted); font-size: .9rem; }
.legend i { display: inline-block; width: .75rem; height: .75rem; border-radius: 3px; margin-right: .4rem; }
i.orbdata, .gp { background: var(--accent); stroke: var(--accent); }
i.via, .tle { background: var(--legacy); stroke: var(--legacy); }
.plot { position: relative; display: flex; gap: .5rem; }
.axis {
  display: flex; flex-direction: column; justify-content: space-between; text-align: right;
  margin: -.6rem 0; color: var(--muted); font-size: .8rem; line-height: 1.2rem; font-variant-numeric: tabular-nums;
}
.area { flex: 1; min-width: 0; position: relative; height: 200px; }
.area svg { position: absolute; inset: 0; width: 100%; height: 100%; overflow: visible; pointer-events: none; }
.area polyline { fill: none; stroke-width: 2px; stroke-linejoin: round; vector-effect: non-scaling-stroke; }
.bars {
  flex: 1; min-width: 0; display: flex; height: 100%; border-bottom: 1px solid var(--muted);
  background: linear-gradient(var(--line), var(--line)) 0 0 / 100% 1px no-repeat,
              linear-gradient(var(--line), var(--line)) 0 50% / 100% 1px no-repeat;
}
.day { position: relative; flex: 1; min-width: 0; display: flex; flex-direction: column; justify-content: flex-end; align-items: center; padding: 0 1px; }
.dense .day { padding: 0 .5px; }
.day i { width: 100%; max-width: 24px; flex: none; min-height: 1px; }
.day i:first-child { border-radius: 4px 4px 0 0; }
.day i + i { min-height: 2px; }
.day b { position: absolute; width: 8px; height: 8px; margin-bottom: -4px; border-radius: 50%; }
.dense .day:not(.on) b { display: none; }
.dense .day i:first-child { border-radius: 1px 1px 0 0; }
.day.on i { filter: brightness(1.2); }
.tip {
  position: absolute; top: 0; pointer-events: none; white-space: nowrap; padding: .4rem .7rem; font-size: .85rem;
  background: var(--card); border: 1px solid var(--line); border-radius: 6px; box-shadow: 0 2px 8px rgba(0, 0, 0, .2);
}
.dates { display: flex; justify-content: space-between; margin: .3rem 0 0 3rem; color: var(--muted); font-size: .8rem; }
.scroll { overflow-x: auto; }
.numbers { font-variant-numeric: tabular-nums; }
.numbers td { white-space: nowrap; }
#statistics .status { margin-top: .5rem; }
iframe.banner { display: block; border: 0; width: 100%; height: 0; margin: 0 0 1.25rem; }
footer { color: var(--muted); font-size: .9rem; text-align: center; }
footer .support {
  display: inline-block; padding: .5rem 1rem; border-radius: 4px;
  background: #0b5cad; color: #fff; text-decoration: none; font-size: 1rem;
}
footer .small { font-size: .8rem; }
footer .small a { color: inherit; display: inline-block; padding: .3rem 0; }

/* Phones: the file table becomes one block per file, the status boxes
   become rows, and links and buttons are big enough to tap. */
@media (max-width: 640px) {
  header { padding: 1.5rem 1rem 1.25rem; }
  header h1 { font-size: 1.5rem; line-height: 1.25; }
  main { padding: 1rem .75rem 2rem; }
  section { padding: 1rem; margin-bottom: 1rem; }
  .latest .status { gap: .5rem; }
  .latest .status > div {
    display: flex; flex-wrap: wrap; justify-content: space-between; align-items: baseline;
    gap: 0 .75rem; padding: .6rem .75rem; text-align: left;
  }
  .status .value { font-size: 1rem; }
  .badge { margin-bottom: 1rem; }
  table, tbody, tr, td { display: block; }
  tr:first-child { display: none; } /* the column headings */
  tr { border-top: 1px solid var(--line); padding: .75rem 0; }
  tr:nth-child(2) { border-top: none; padding-top: 0; }
  td { border: none; padding: 0; }
  td:first-child { font-weight: 600; }
  td a { display: block; padding: .5rem 0; }
  td code { white-space: normal; }
  summary { padding: .5rem 0; }
  details ul { padding-left: 1.1rem; }
  details li { margin: .5rem 0; }
  .button { display: block; text-align: center; padding: .75rem 1rem; }
  /* The totals stay a table. */
  .numbers { display: table; font-size: .82rem; }
  .numbers tbody { display: table-row-group; }
  .numbers tr, .numbers tr:first-child { display: table-row; }
  .numbers th { padding: .4rem .25rem; font-size: .75rem; }
  .numbers td { display: table-cell; padding: .4rem .25rem; white-space: normal; font-weight: 400; border-top: 1px solid var(--line); }
}
</style>
</head>
<body>
<header>
  <div class="wrap">
    <h1>AMSAT Orbital Elements</h1>
    <p>Orbital elements for amateur radio satellites, published twice a day by AMSAT's Orbital
    Elements team. Multiple formats are made available for tracking programs, rotator controllers
    and pass predictions.</p>
  </div>
</header>
<main>

<?= gpdata_banner_embed() ?>
<section class="latest" aria-label="Data status">
<?php if ($isCurrent): ?>
  <p class="badge ok">GP Data Current</p>
<?php else: ?>
  <p class="badge stale">GP Data Not Current</p>
<?php endif; ?>
  <div class="status">
    <div><div class="label">Bulletins published</div><div class="value"><?= $h(gpdata_when($published)) ?></div></div>
    <div><div class="label">Last retrieval from Space-Track</div><div class="value"><?= $h(gpdata_when($updateTime)) ?></div></div>
    <div><div class="label">Satellites in the bulletins</div><div class="value"><?= $satellites === null ? '&ndash;' : (int) $satellites ?><?php if ($satellites !== null && $tleSatellites !== null && $tleSatellites !== $satellites): ?> <span class="note">(<?= (int) $tleSatellites ?> in the TLE files)</span><?php endif; ?></div></div>
  </div>
</section>

<section id="schedule">
  <h2>Schedule</h2>
  <p>New elements are retrieved from Space-Track at <strong>11:46 and 23:46 UTC</strong>, and the
  bulletins are written straight afterwards, so the files are updated
  <strong>by 00:00 and 12:00 UTC</strong> every day.</p>
  <p>If you download the files automatically, please do it once or twice a day, a few minutes after
  00:00 or 12:00 UTC (not exactly on the hour). Fetching more often gets you nothing new.</p>
</section>

<section id="files">
  <h2>Files</h2>
  <table>
    <tr><th>Format</th><th>Address</th><th class="what">What it is</th></tr>
<?php foreach ($files as [$name, $path, $what]): ?>
    <tr>
      <td><?= $h($name) ?></td>
      <td><a target="_blank" rel="noopener" href="<?= $h($siteUrl . $path) ?>"><code><?= $h($path) ?></code></a></td>
      <td class="what"><?= $h($what) ?></td>
    </tr>
<?php endforeach; ?>
  </table>
  <details>
    <summary>Legacy file names (deprecated)</summary>
    <p>These still work, but will be removed in the future. Please move to the new names. The
    contents are the same, except that the new TLE file leaves out the header text of
    <code>daily-bulletin.txt</code>.</p>
    <ul>
<?php foreach ($oldFiles as $old => $new): ?>
      <li><code><?= $h($old) ?></code> is now <code><?= $h($new) ?></code></li>
<?php endforeach; ?>
    </ul>
  </details>
  <p>The JSON, KVN, and XML files list every active satellite. The TLE format has room for five-digit catalog numbers only, so the TLE files
  list satellites numbered up to 69999. The five-digit catalog ran out there in July 2026
  (70000&ndash;99999 is kept for temporary and analyst objects), and newer objects are numbered
  100000 and up, so they appear in the JSON, KVN, and XML files only.</p>
  <p>You can also browse the satellite list and download elements for single satellites.</p>
  <a target="_blank" rel="noopener" class="button" href="<?= $h($siteUrl) ?>/database.php">Browse the satellite list</a>
</section>

<?= gpdata_traffic_section("$stateDir/traffic.json") ?>
<section id="source">
  <h2>Where the data comes from</h2>
  <p>The elements are General Perturbations (GP) element sets produced by the U.S. Space Force's
  18th Space Defense Squadron (18 SDS), retrieved from
  <a target="_blank" rel="noopener" href="https://www.space-track.org">Space-Track.org</a>. 18 SDS updates element sets
  throughout the day. AMSAT doesn't change the orbital elements. It decides which satellites
  are listed and gives each one its common amateur name (for example AO-7 or ISS), since the
  catalog names often differ.</p>
  <p>Each retrieval takes the element sets Space-Track has published for these satellites in the past
  day. A satellite with nothing new keeps its previous elements, so check the epoch to see how
  current a set is.</p>
</section>

<section id="more">
  <h2>More</h2>
  <p>For more on the formats, see AMSAT's
  <a target="_blank" rel="noopener" href="https://www.amsat.org/keplerian-elements-formats/">Keplerian elements formats</a> page.</p>
  <p>The code that builds these files is open source at
  <a target="_blank" rel="noopener" href="https://github.com/AMSAT-NA/gpdata">https://github.com/AMSAT-NA/gpdata</a>. Report problems or
  suggest a satellite there, or via other AMSAT channels.</p>
  <p>Machine-readable status, including when each job last ran:
  <a target="_blank" rel="noopener" href="<?= $h($siteUrl) ?>/health.php"><code>/health.php</code></a>.</p>
</section>

<!-- Same footer as satellite-status and satellite-pass-predictions. -->
<footer>
  <p>&copy; Radio Amateur Satellite Corporation (AMSAT)</p>
  <p><a class="support" target="_blank" rel="noopener" href="https://www.amsat.org/donations/amsat-general-fund-donations/">Support AMSAT</a></p>
  <p>Questions? E-mail support at: webmaster@amsat.org</p>
  <p class="small"><?php if ($commit !== '' && $deployed !== false): ?>Last updated <?= gmdate('m/d/Y H:i', $deployed) ?> UTC (commit <?= $h(substr($commit, 0, 7)) ?>) &middot; <?php endif; ?><a target="_blank" rel="noopener" href="https://github.com/AMSAT-NA/gpdata/blob/main/ACKNOWLEDGMENTS.md">Acknowledgments</a> &middot;
  <a target="_blank" rel="noopener" href="https://github.com/AMSAT-NA/gpdata/blob/main/CHANGELOG">Changelog</a></p>
</footer>
</main>
</body>
</html>
