<?php

return [
    'verification_url' => env('DOCUMENT_VERIFICATION_URL'),
    // Illustrative paper size for physical proofs only.
    'calibration_label' => [
        'width_mm' => env('CALIBRATION_LABEL_WIDTH_MM', 55),
        'height_mm' => env('CALIBRATION_LABEL_HEIGHT_MM', 30),
    ],
    'chrome_path' => env('PDF_CHROME_PATH'),
    'qpdf_path' => env('PDF_QPDF_PATH', PHP_OS_FAMILY === 'Darwin' && is_executable('/opt/homebrew/bin/qpdf')
        ? '/opt/homebrew/bin/qpdf' : '/usr/bin/qpdf'),
];
