<?php

$names = ['dark-quora-hero', 'dark-quora-community-globe', 'dark-quora-community-wide'];

foreach ($names as $name) {
    $png = "public/assets/img/{$name}.png";
    if (! is_file($png)) {
        echo "$name.png MISSING\n";
        continue;
    }
    $i = getimagesize($png);
    printf("%-40s %4dx%-5d %8.1f KB\n", $name.'.png', $i[0], $i[1], filesize($png) / 1024);

    foreach (glob("public/assets/img/{$name}-*.webp") as $webp) {
        $wi = getimagesize($webp);
        printf("%-40s %4dx%-5d %8.1f KB\n", basename($webp), $wi[0], $wi[1], filesize($webp) / 1024);
    }
}
