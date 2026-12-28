<?php

if($_GET['hieronymus'] != "jerome") {
    // To try to avoid bots/search engines from triggering this.
    http_response_code(404);
    die;
}

set_time_limit(0);

//Download the latest compile SQLITE file from Commentaries-Database
$url = "https://github.com/HistoricalChristianFaith/Commentaries-Database/releases/download/latest/commentaries.sqlite";

$live  = __DIR__ . '/data.sqlite';
$tmp   = __DIR__ . '/data2.sqlite';
$stamp = __DIR__ . '/update_db.stamp';

// Identifies the exact file we have, by modification time and size.
function file_id($path) {
    clearstatcache();
    return is_file($path) ? filemtime($path) . ':' . filesize($path) : '';
}

// One update at a time. A second caller waits here, then finds there is nothing left to download.
$lock = fopen(__DIR__ . '/update_db.lock', 'c');
flock($lock, LOCK_EX);

$fp = fopen($tmp, 'w');
$ch = curl_init($url);
curl_setopt($ch, CURLOPT_TIMEOUT, 600);
curl_setopt($ch, CURLOPT_FILE, $fp);
curl_setopt($ch, CURLOPT_FOLLOWLOCATION, true);
curl_setopt($ch, CURLOPT_FILETIME, true);

// Skip the download if we already have the newest file: data.sqlite carries the release's own
// Last-Modified time (set below), so GitHub can answer "304 Not Modified". The stamp confirms
// data.sqlite is still the file this script installed, not one put there by hand.
if (is_file($stamp) && file_get_contents($stamp) === file_id($live)) {
    curl_setopt($ch, CURLOPT_TIMECONDITION, CURL_TIMECOND_IFMODSINCE);
    curl_setopt($ch, CURLOPT_TIMEVALUE, filemtime($live));
}

$ok       = curl_exec($ch);
$status   = curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
$modified = curl_getinfo($ch, CURLINFO_FILETIME);
fclose($fp);
clearstatcache();

if ($ok && $status === 304) {
    unlink($tmp);
    echo "already up to date\n";
} elseif ($ok && $status === 200 && $modified > 0 && filesize($tmp) > 50000000) {
    // Fully downloaded, and > 50 mb: replace the existing database file.
    touch($tmp, $modified);
    rename($tmp, $live);
    file_put_contents($stamp, file_id($live));
    echo "updated\n";
} else {
    unlink($tmp);
    echo "download failed (HTTP $status)\n";
}
