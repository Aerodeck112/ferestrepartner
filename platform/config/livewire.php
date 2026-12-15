<?php

// Only the upload settings differ from Livewire's own defaults (the rest of its config is merged in by the package).
// The showroom tablet takes MP4 adverts, so a temporary upload may be up to 200 MB; the hosting's PHP limits
// (upload_max_filesize, post_max_size) still apply and the panel shows the real one.
return [
    'temporary_file_upload' => [
        'disk' => null,
        'rules' => ['required', 'file', 'max:204800'],
        'directory' => null,
        'middleware' => null,
        'preview_mimes' => [
            'png', 'gif', 'bmp', 'svg', 'wav', 'mp4',
            'mov', 'avi', 'wmv', 'mp3', 'm4a',
            'jpg', 'jpeg', 'mpga', 'webp', 'wma',
        ],
        'max_upload_time' => 15,
        'cleanup' => true,
    ],
];
