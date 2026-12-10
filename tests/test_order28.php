<?php
require_once __DIR__ . '/../api/polaris_music_quality.php';

$sample = [
    ['id' => '1', 'title' => 'Dated', 'artist' => 'Art A', 'album' => 'Alb 1', 'release_date' => '2026-12-01', 'track_count' => 10, 'release_type' => 'album'],
    ['id' => '2', 'title' => 'Undated', 'artist' => '', 'album' => 'Single', 'release_date' => '', 'track_count' => 1, 'release_type' => 'album'],
];

$rep = polaris_quality_report(__DIR__, $sample);
assert($rep['dated_count'] === 1, 'dated_count must be 1');
assert($rep['undated_count'] === 1, 'undated_count must be 1');
assert($rep['missing_artist_count'] === 1, 'missing_artist_count must be 1');
assert($rep['misclassified_releases'] === 1, 'misclassified_releases must be 1');

echo "Order 28 Quality & Enrichment Tests OK\n";
