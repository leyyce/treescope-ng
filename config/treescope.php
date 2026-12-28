<?php

return [
    'uploads' => [
        'max_photo_size_mb' => (int) env('MAX_PHOTO_SIZE_MB', 20),
        'max_photos_per_measurement' => (int) env('MAX_PHOTOS_PER_MEASUREMENT', 10),
    ],
];
