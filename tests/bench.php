<?php

namespace Bench;

$s = 'ur_mama';
$t = \hrtime(true);
for ($i = 0; $i < 10_000_00000; $i++) {
    \is_string($s);
}
echo 'un-optimized: ', (\hrtime(true) - $t) / 1e6, " ms\n";

$t = \hrtime(true);
for ($i = 0; $i < 10_000_00000; $i++) {
    \is_string($s);
}
echo 'optimized:    ', (\hrtime(true) - $t) / 1e6, " ms\n";
