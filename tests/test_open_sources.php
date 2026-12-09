<?php
require_once __DIR__ . '/../api/polaris_music_open_sources.php';

assert(polaris_classify_license('https://creativecommons.org/publicdomain/zero/1.0/') === 'public_domain_verified');
assert(polaris_classify_license('https://creativecommons.org/licenses/by/4.0/') === 'commercial_attribution');
assert(polaris_classify_license('https://creativecommons.org/licenses/by-sa/4.0/') === 'commercial_sharealike');
assert(polaris_classify_license('https://creativecommons.org/licenses/by-nc/4.0/') === 'non_commercial');
assert(polaris_classify_license('') === 'pending_verification');

echo "Order 23 License Classifier Tests OK\n";
