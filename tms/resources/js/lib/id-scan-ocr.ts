import { createWorker, OEM, PSM } from 'tesseract.js';

/**
 * Reads the text of a photo of an identity document on the phone (Tesseract,
 * served by Octopus from /build/ocr: nothing from the Internet, the photo
 * never leaves the phone). Returns the candidate lines of the machine-readable
 * zone (letters, digits and « < » only), tried upright then turned a quarter
 * each way; `tryLines` says whether the server read them.
 */
export async function readIdentityZone(
    file: File,
    ocrBase: string,
    tryLines: (lines: string[]) => Promise<boolean>,
    onStep: (step: string) => void,
): Promise<boolean> {
    onStep('Préparation de la lecture…');
    const worker = await createWorker('eng', OEM.LSTM_ONLY, {
        workerPath: `${ocrBase}/worker.min.js`,
        corePath: ocrBase,
        langPath: ocrBase,
        workerBlobURL: false,
        gzip: true,
    });
    try {
        await worker.setParameters({
            tessedit_char_whitelist: 'ABCDEFGHIJKLMNOPQRSTUVWXYZ0123456789<',
            tessedit_pageseg_mode: PSM.AUTO,
        });
        const bitmap = await createImageBitmap(file, { imageOrientation: 'from-image' });
        for (const angle of [0, 90, 270]) {
            onStep(angle === 0 ? 'Lecture de la pièce…' : 'Nouvel essai, pièce tournée…');
            const { data } = await worker.recognize(prepare(bitmap, angle));
            const lines = data.text
                .split('\n')
                .map((l) => l.replace(/\s+/g, ''))
                .filter((l) => /^[A-Z0-9<]{26,46}$/.test(l) && l.includes('<'));
            if (lines.length >= 2 && (await tryLines(lines))) return true;
        }

        return false;
    } finally {
        await worker.terminate();
    }
}

/** At most 1800 px on the long side, turned by `angle`, in grey with more contrast. */
function prepare(bitmap: ImageBitmap, angle: number): HTMLCanvasElement {
    const scale = Math.min(1, 1800 / Math.max(bitmap.width, bitmap.height));
    const w = Math.round(bitmap.width * scale);
    const h = Math.round(bitmap.height * scale);
    const turned = angle === 90 || angle === 270;
    const canvas = document.createElement('canvas');
    canvas.width = turned ? h : w;
    canvas.height = turned ? w : h;
    const ctx = canvas.getContext('2d');
    if (ctx === null) return canvas;
    ctx.filter = 'grayscale(1) contrast(1.4)';
    ctx.translate(canvas.width / 2, canvas.height / 2);
    ctx.rotate((angle * Math.PI) / 180);
    ctx.drawImage(bitmap, -w / 2, -h / 2, w, h);

    return canvas;
}
