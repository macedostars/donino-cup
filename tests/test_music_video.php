<?php
require_once __DIR__ . '/../api/polaris_music_video.php';

$mockHttp = fn(string $u, int $to): ?array => null;
$res = polaris_video_search('coldplay', $mockHttp);
assert($res['ok'] === true, 'ok must be true');
assert($res['key_configured'] === false, 'key_configured must be false when env unset');
assert(count($res['videos']) >= 2, 'must return demo embeddable videos');

echo "Order 12 Polaris Music Video Tests OK\n";
