{{-- Scan-Symbol im Suchfeld, nur auf Touchgeraeten. Das umgebende <form> muss relativ
     positioniert sein. Das Scannen selbst: resources/js/barcode-scanner.js --}}
@php
    $scanTexts = [
        'title' => __('Scan barcode'),
        'close' => __('Close'),
        'photo' => __('Take photo'),
        'starting' => __('Starting camera …'),
        'aim' => __('Point the camera at the barcode.'),
        'photoHint' => __('Take a close, sharp photo of the barcode.'),
        'reading' => __('Reading barcode …'),
        'notFound' => __('No barcode found. Please try again, closer and in focus.'),
        'failed' => __('The photo could not be read.'),
        'noCamera' => __('The camera is not available. You can take a photo instead.'),
    ];
@endphp
<button type="button" data-barcode-scan="{{ json_encode($scanTexts) }}"
        aria-label="{{ __('Scan barcode') }}" title="{{ __('Scan barcode') }}"
        class="hidden pointer-coarse:flex absolute {{ $class ?? 'right-2' }} top-1/2 -translate-y-1/2 w-11 h-11 items-center justify-center text-xl text-gray-400 hover:text-rose-400 transition-colors">
    <i class="bi bi-upc-scan"></i>
</button>
