<?php

return [
    'max_upload_kb' => (int) env('MARKETPLACE_AD_MAX_UPLOAD_KB', 15360),
    'max_width' => (int) env('MARKETPLACE_AD_MAX_WIDTH', 3000),
    'max_height' => (int) env('MARKETPLACE_AD_MAX_HEIGHT', 3000),
    'mobile_max_width' => 767,
];
