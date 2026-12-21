<?php
/*
 * Landing page for orbdata.amsat.org: what the data is, where it comes
 * from, when it changes and where the files are. No database access, so
 * it still answers if the database is down. The satellite list itself is
 * database.php. Keep the schedule here in step with docker/crontab.
 */
require_once __DIR__ . '/../lib/bootstrap.php';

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

$jsonFile = __DIR__ . '/gpdata/current/daily-bulletin.json';
$published = @filemtime($jsonFile) ?: null;
$satellites = null;
if ($published !== null) {
    $list = json_decode((string) @file_get_contents($jsonFile), true);
    $satellites = is_array($list) ? count($list) : null;
}
// The TLE files leave out catalog numbers above 69999 (see the Files
// section), so they can list fewer satellites than the JSON file.
$bareLines = @file(__DIR__ . '/tle/current/nasabare.txt', FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
$tleSatellites = is_array($bareLines) ? intdiv(count($bareLines), 3) : null;

$files = [
    ['TLE bulletin', '/tle/current/daily-bulletin.txt', 'Two-line elements (name, line 1, line 2) after the AMSAT bulletin header text. Works with nearly every tracking program.'],
    ['TLE, no header', '/tle/current/nasabare.txt', 'The same element sets as the TLE bulletin with no header text ("NASA bare"), for programs that want only the elements.', true],
    ['TLE, no header', '/tle/current/dailytle.txt', 'The same file as nasabare.txt, under the other name www.amsat.org has used for it.', true],
    ['GP elements, JSON', '/gpdata/current/daily-bulletin.json', 'A JSON list in the style of Space-Track\'s and CelesTrak\'s GP (OMM) JSON: one record per satellite with OMM keyword names, plus its AMSAT name, period, apogee, perigee and country. There is no CCSDS standard for OMM in JSON.'],
    ['GP elements, XML', '/gpdata/current/daily-bulletin.xml', 'The same elements as XML with CCSDS OMM element names, one segment per satellite. Not a complete OMM: it leaves out the required CENTER_NAME, REF_FRAME, TIME_SYSTEM and MEAN_ELEMENT_THEORY, so a strict OMM reader may refuse it.'],
    ['GP elements, KVN', '/gpdata/current/daily-bulletin.kvn', 'The same elements as keyword = value text with OMM keywords, one block per satellite. Not a complete OMM either: the same metadata is missing and CREATION_DATE and ORIGINATOR are blank.'],
    ['CCSDS OMM, XML (SatPC32)', '/gpdata/current/daily-bulletinPC32.xml', 'One OMM per satellite with the full header and metadata (CENTER_NAME, REF_FRAME, TIME_SYSTEM, MEAN_ELEMENT_THEORY) plus an AMSAT_NAME, each on its own line, the layout SatPC32 reads. Use this one in SatPC32, or where you need OMM XML.'],
];
// "Current" while the bulletins are younger than one 12-hour publish
// interval plus 15 minutes, so a normal run never turns it red.
$currentFor = 12 * 3600 + 15 * 60;
$isCurrent = $published !== null && time() - $published < $currentFor;
$h = fn(string $s): string => htmlspecialchars($s, ENT_QUOTES);
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<meta name="description" content="AMSAT orbital elements for amateur satellites, as TLE and as GP/OMM elements in JSON, XML and KVN, updated twice a day.">
<link rel="shortcut icon" href="icon.png" type="image/x-icon">
<title>AMSAT Orbital Elements</title>
<style>
:root {
  --bg: #f6f7f9; --card: #ffffff; --text: #1d2330; --muted: #5b6475;
  --line: #dfe3ea; --accent: #0b5cad; --code: #eef1f6;
}
@media (prefers-color-scheme: dark) {
  :root {
    --bg: #11151c; --card: #1a2029; --text: #e6e9ef; --muted: #9aa3b2;
    --line: #2c3440; --accent: #6db3ff; --code: #232b36;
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
section {
  background: var(--card); border: 1px solid var(--line); border-radius: 10px;
  padding: 1.25rem 1.5rem; margin: 0 0 1.25rem;
}
h2 { font-size: 1.2rem; margin: 0 0 .75rem; }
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
td.what .deprecated { color: var(--text); }
td code { white-space: nowrap; }
.button {
  display: inline-block; margin-top: .5rem; padding: .55rem 1rem; border-radius: 6px;
  background: var(--accent); color: var(--card); text-decoration: none; font-weight: 600;
}
.latest { text-align: center; }
.latest h2 { margin-bottom: 1rem; }
.latest .status { max-width: 760px; margin: 0 auto; }
.latest .status > div { padding: 1rem; }
.badge {
  display: inline-block; margin: 0 0 1.25rem; padding: .5rem 1.1rem; border-radius: 999px;
  font-size: 1.15rem; font-weight: 700; color: #fff;
}
.badge.ok { background: #1e7d32; }
.badge.stale { background: #c62828; }
footer { color: var(--muted); font-size: .9rem; text-align: center; }
@media (max-width: 640px) { .what { display: none; } td code { white-space: normal; word-break: break-all; } }
</style>
</head>
<body>
<header>
  <div class="wrap">
    <h1>AMSAT Orbital Elements</h1>
    <p>Orbital elements for amateur radio satellites, published twice a day by AMSAT's Orbital
    Analysis team as TLE and as GP/OMM elements in JSON, XML and KVN, for tracking programs, rotator controllers and
    pass predictions.</p>
  </div>
</header>
<main>

<section class="latest">
  <h2>Latest</h2>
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
<?php foreach ($files as $file): [$name, $path, $what] = $file; $deprecated = $file[3] ?? false; ?>
    <tr>
      <td><?= $h($name) ?></td>
      <td><a target="_blank" rel="noopener" href="<?= $h($siteUrl . $path) ?>"><code><?= $h($path) ?></code></a></td>
      <td class="what"><?php if ($deprecated): ?><strong class="deprecated">Deprecated, will be removed in the future.</strong> <?php endif; ?><?= $h($what) ?></td>
    </tr>
<?php endforeach; ?>
  </table>
  <p>The addresses stay the same; only the contents change. The JSON, XML and KVN files list every
  active satellite. The TLE format has room for five-digit catalog numbers only, so the three TLE files
  list satellites numbered up to 69999. The five-digit catalog ran out there in July 2026
  (70000&ndash;99999 is kept for temporary and analyst objects), and newer objects are numbered
  100000 and up, so they appear in the JSON, XML and KVN files only.</p>
  <p>You can also browse the satellite list and download elements for single satellites.</p>
  <a target="_blank" rel="noopener" class="button" href="<?= $h($siteUrl) ?>/database.php">Browse the satellite list</a>
</section>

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
  <p>For more on the formats, see AMSAT's
  <a target="_blank" rel="noopener" href="https://www.amsat.org/keplerian-elements-formats/">Keplerian elements formats</a> page.</p>
</section>

<section id="more">
  <h2>More</h2>
  <p>The code that builds these files is open source at
  <a target="_blank" rel="noopener" href="https://github.com/AMSAT-NA/gpdata">github.com/AMSAT-NA/gpdata</a>. Report problems or
  suggest a satellite there, or via other AMSAT channels.</p>
  <p>Machine-readable status, including when each job last ran:
  <a target="_blank" rel="noopener" href="<?= $h($siteUrl) ?>/health.php"><code>/health.php</code></a>.</p>
</section>

<footer>
  <p><a target="_blank" rel="noopener" href="https://www.amsat.org">AMSAT</a> &middot; The Radio Amateur Satellite Corporation</p>
</footer>
</main>
</body>
</html>
