<?php
foreach (['https://itunes.apple.com/search?term=coldplay&limit=1', 'https://de1.api.radio-browser.info/json/stations/search?limit=1'] as $u) {
    $ch = curl_init($u);
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_USERAGENT, 'StarsPolarisMusic/4.0');
    curl_setopt($ch, CURLOPT_TIMEOUT, 8);
    $r = curl_exec($ch);
    echo $u . "\n  err=" . curl_error($ch) . " code=" . curl_getinfo($ch, CURLINFO_HTTP_CODE) . " len=" . strlen((string)$r) . "\n";
    curl_close($ch);
}
