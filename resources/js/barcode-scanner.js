/*
 * Strichcode-Scanner der Suchfelder ([data-barcode-scan], Partial
 * partials/barcode-button.blade.php).
 *
 * Mit HTTPS live ueber die Kamera. Ohne HTTPS gibt der Browser die Kamera nicht
 * frei, dann nimmt die Kamera-App ein Foto auf. Beides wird im Browser gelesen,
 * kein Bild verlaesst das Geraet.
 */

const RESULTS_HASH = '#treffer';

let readerPromise;

/** Bibliothek erst beim ersten Scan laden, sie ist rund 1 MB gross. */
function loadReader() {
    readerPromise ??= Promise.all([
        import('zxing-wasm/reader'),
        import('zxing-wasm/reader/zxing_reader.wasm?url'),
    ]).then(async ([zxing, wasm]) => {
        // Ohne das wuerde die Bibliothek ihre wasm-Datei von einem CDN holen.
        await zxing.prepareZXingModule({
            overrides: { locateFile: (path, prefix) => (path.endsWith('.wasm') ? wasm.default : prefix + path) },
            fireImmediately: true,
        });

        return zxing.readBarcodes;
    }).catch((error) => {
        readerPromise = undefined;
        throw error;
    });

    return readerPromise;
}

async function readCode(readBarcodes, image) {
    const results = await readBarcodes(image, {
        formats: ['EAN13', 'EAN8', 'UPCA'],
        tryHarder: true,
        maxNumberOfSymbols: 1,
    });

    return results.find((result) => result.isValid)?.text ?? null;
}

/** Bild oder Videobild auf hoechstens maxSize Pixel Kantenlaenge verkleinert. */
function pixels(source, width, height, maxSize) {
    const scale = Math.min(1, maxSize / Math.max(width, height));
    const canvas = document.createElement('canvas');
    canvas.width = Math.round(width * scale);
    canvas.height = Math.round(height * scale);

    const context = canvas.getContext('2d', { willReadFrequently: true });
    context.drawImage(source, 0, 0, canvas.width, canvas.height);

    return context.getImageData(0, 0, canvas.width, canvas.height);
}

async function readPhoto(file) {
    const readBarcodes = await loadReader();
    const url = URL.createObjectURL(file);

    try {
        const image = new Image();
        image.src = url;
        await image.decode();

        // Verkleinert geht es schnell; erst wenn das nicht reicht, genauer.
        for (const size of [1600, 3200]) {
            const code = await readCode(readBarcodes, pixels(image, image.naturalWidth, image.naturalHeight, size));
            if (code) {
                return code;
            }
            if (Math.max(image.naturalWidth, image.naturalHeight) <= size) {
                break;
            }
        }

        return null;
    } finally {
        URL.revokeObjectURL(url);
    }
}

function createDialog(texts) {
    // <dialog> liegt immer ganz oben, auch wenn das Suchfeld in einem
    // verschobenen oder beschnittenen Bereich steckt.
    const dialog = document.createElement('dialog');
    dialog.className = 'm-auto w-[calc(100vw-2rem)] max-w-md rounded-3xl border border-white/10 bg-zinc-900 p-4 text-white shadow-2xl backdrop:bg-black/80';
    dialog.setAttribute('aria-label', texts.title);
    dialog.innerHTML = `
        <div class="flex items-center justify-between gap-4 mb-3">
            <span data-title class="font-bold"></span>
            <button type="button" data-close class="w-11 h-11 -m-2 text-white/60"><i class="bi bi-x-lg"></i></button>
        </div>
        <div data-stage hidden class="relative overflow-hidden rounded-2xl bg-black aspect-[4/3] mb-3">
            <video playsinline muted class="w-full h-full object-cover"></video>
            <div class="absolute inset-x-8 top-1/2 h-0.5 bg-rose-500"></div>
        </div>
        <p data-status role="status" class="text-sm text-white/70 text-center min-h-5 mb-3"></p>
        <button type="button" data-photo class="w-full rounded-2xl bg-rose-600 px-4 py-3 font-bold"><i class="bi bi-camera mr-2"></i><span></span></button>`;

    dialog.querySelector('[data-title]').textContent = texts.title;
    dialog.querySelector('[data-close]').setAttribute('aria-label', texts.close);
    dialog.querySelector('[data-photo] span').textContent = texts.photo;
    document.body.append(dialog);

    return dialog;
}

function scan(button) {
    const form = button.closest('form');
    const field = form.querySelector('input[name="q"]');
    const texts = JSON.parse(button.dataset.barcodeScan);
    const dialog = createDialog(texts);
    const video = dialog.querySelector('video');
    const stage = dialog.querySelector('[data-stage]');
    const status = dialog.querySelector('[data-status]');
    const photoButton = dialog.querySelector('[data-photo]');
    let stream = null;
    let closed = false;
    let photoMode = false;

    const stopCamera = () => {
        stream?.getTracks().forEach((track) => track.stop());
        stream = null;
        stage.hidden = true;
    };
    const close = () => dialog.close();

    dialog.addEventListener('close', () => {
        closed = true;
        stopCamera();
        removeEventListener('pagehide', close);
        dialog.remove();
    });
    dialog.querySelector('[data-close]').addEventListener('click', close);
    addEventListener('pagehide', close);

    const found = (code) => {
        close();
        field.value = code;
        // Dieselbe Seite mit ?q= neu laden, danach springt showResults() zum Treffer
        form.action = form.action.split('#')[0] + RESULTS_HASH;
        form.requestSubmit();
    };

    const photo = document.createElement('input');
    photo.type = 'file';
    photo.accept = 'image/*';
    photo.setAttribute('capture', 'environment');
    photo.hidden = true;
    dialog.append(photo);

    photo.addEventListener('change', async () => {
        const file = photo.files[0];
        if (!file) {
            return;
        }

        stopCamera();
        photoButton.disabled = true;
        status.textContent = texts.reading;

        try {
            const code = await readPhoto(file);
            if (closed) {
                return;
            }
            if (code) {
                found(code);
                return;
            }
            status.textContent = texts.notFound;
        } catch (error) {
            console.error(error);
            status.textContent = texts.failed;
        }

        photo.value = '';
        photoButton.disabled = false;
    });

    const takePhoto = () => {
        photoMode = true;
        stopCamera();
        status.textContent = texts.photoHint;
        photo.click();
    };
    photoButton.addEventListener('click', takePhoto);

    const live = async () => {
        status.textContent = texts.starting;

        try {
            const [camera, readBarcodes] = await Promise.all([
                navigator.mediaDevices.getUserMedia({
                    audio: false,
                    video: { facingMode: 'environment', width: { ideal: 1280 }, height: { ideal: 720 } },
                }).then((media) => {
                    stream = media;
                    // Waehrend der Kamerafreigabe geschlossen oder Foto gewaehlt
                    if (closed || photoMode) {
                        stopCamera();
                    }
                    return stream;
                }),
                loadReader(),
            ]);
            if (!camera || stream !== camera) {
                return;
            }

            video.srcObject = camera;
            stage.hidden = false;
            status.textContent = texts.aim;
            await video.play();

            let last = null;
            while (stream === camera) {
                const code = video.videoWidth
                    ? await readCode(readBarcodes, pixels(video, video.videoWidth, video.videoHeight, 1280))
                    : null;

                if (stream !== camera) {
                    return;
                }
                // Zweimal derselbe Code hintereinander, das faengt Lesefehler
                // ab, die zufaellig zur Pruefziffer passen.
                if (code && code === last) {
                    found(code);
                    return;
                }
                last = code ?? last;

                await new Promise((resolve) => setTimeout(resolve, 100));
            }
        } catch (error) {
            if (closed || photoMode) {
                return;
            }
            console.error(error);
            stopCamera();
            status.textContent = texts.noCamera;
        }
    };

    dialog.showModal();

    if (globalThis.isSecureContext && navigator.mediaDevices?.getUserMedia) {
        live();
    } else {
        // Muss noch im Klick passieren, sonst oeffnet Safari die Kamera nicht.
        takePhoto();
    }
}

document.addEventListener('click', (event) => {
    const button = event.target.closest('[data-barcode-scan]');
    if (button) {
        scan(button);
    }
});

/**
 * Nach dem Scan zum Treffer springen, auf dem Handy liegt er sonst weit unter
 * den Filtern. Die Uebersicht baut Alpine erst nach dem Laden auf, ein blosser
 * Anker ginge deshalb ins Leere.
 */
function showResults(attempts = 30) {
    const results = document.querySelector('[data-search-results]');

    if (results) {
        results.scrollIntoView();
    } else if (attempts > 0) {
        setTimeout(() => showResults(attempts - 1), 100);
    }
}

if (location.hash === RESULTS_HASH) {
    addEventListener('load', () => showResults());
}
