import { createWorker, OEM, PSM } from 'tesseract.js';

/** One try: the photo turned by `angle`, its lower half or all of it, read with `mode`. */
type Attempt = { angle: number; part: 'lower' | 'all'; mode: PSM };

/**
 * Lower half first (the zone is at the bottom of the document: a small image,
 * read fast), upright then upside down then a quarter each way, the whole
 * photo last.
 */
const ATTEMPTS: Attempt[] = [
    { angle: 0, part: 'lower', mode: PSM.SINGLE_BLOCK },
    { angle: 180, part: 'lower', mode: PSM.SINGLE_BLOCK },
    { angle: 90, part: 'lower', mode: PSM.SINGLE_BLOCK },
    { angle: 270, part: 'lower', mode: PSM.SINGLE_BLOCK },
    { angle: 0, part: 'all', mode: PSM.AUTO },
];

/**
 * Reads the machine-readable zone of a photo of an identity document on the
 * phone (Tesseract, served by Octopus from /build/ocr: nothing from the
 * Internet, the photo never leaves the phone). Each try hands its candidate
 * lines (letters, digits and « < » only) to `tryLines`, which says whether the
 * server read them. Returns whether it did, and the most lines one try saw
 * (to describe a failure).
 */
export async function readIdentityZone(
    file: File,
    ocrBase: string,
    tryLines: (lines: string[]) => Promise<boolean>,
    onStep: (step: string) => void,
): Promise<{ read: boolean; seen: string[] }> {
    onStep('Préparation de la lecture…');
    // Trained on OCR-B, the font of the zone (resources/ocr/README.md).
    const worker = await createWorker('ocrb', OEM.LSTM_ONLY, {
        workerPath: `${ocrBase}/worker.min.js`,
        corePath: ocrBase,
        langPath: ocrBase,
        workerBlobURL: false,
        gzip: true,
    });
    let seen: string[] = [];
    try {
        await worker.setParameters({ tessedit_char_whitelist: 'ABCDEFGHIJKLMNOPQRSTUVWXYZ0123456789<' });
        const bitmap = await createImageBitmap(file, { imageOrientation: 'from-image' });
        for (const [i, attempt] of ATTEMPTS.entries()) {
            onStep(`Lecture de la pièce (${i + 1}/${ATTEMPTS.length})…`);
            await worker.setParameters({ tessedit_pageseg_mode: attempt.mode });
            const { data } = await worker.recognize(prepare(bitmap, attempt));
            const lines = data.text
                .split('\n')
                .map((l) => l.replace(/\s+/g, ''))
                .filter((l) => /^[A-Z0-9<]{26,52}$/.test(l));
            if (lines.length > seen.length) seen = lines;
            if (lines.length >= 2 && (await tryLines(lines))) return { read: true, seen };
        }

        return { read: false, seen };
    } finally {
        await worker.terminate();
    }
}

/** Turned by `angle`, cut to its lower half if asked, at most 2000 px wide, in grey with more contrast. */
function prepare(bitmap: ImageBitmap, { angle, part }: Attempt): HTMLCanvasElement {
    const turned = angle === 90 || angle === 270;
    const width = turned ? bitmap.height : bitmap.width;
    const height = turned ? bitmap.width : bitmap.height;
    const top = part === 'lower' ? Math.round(height * 0.45) : 0;
    const scale = Math.min(1, 2000 / width);
    const canvas = document.createElement('canvas');
    canvas.width = Math.round(width * scale);
    canvas.height = Math.round((height - top) * scale);
    const ctx = canvas.getContext('2d');
    if (ctx === null) return canvas;
    ctx.filter = 'grayscale(1) contrast(1.4)';
    ctx.scale(scale, scale);
    ctx.translate(width / 2, height / 2 - top);
    ctx.rotate((angle * Math.PI) / 180);
    ctx.drawImage(bitmap, -bitmap.width / 2, -bitmap.height / 2);

    return canvas;
}
