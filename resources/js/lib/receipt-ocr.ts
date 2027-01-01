import type { Worker } from 'tesseract.js';

/**
 * Reads the text of a receipt picture in the browser. The picture is not sent
 * anywhere for this: the reader, its engine and the English data are served
 * from /ocr on this site, and are loaded only when the first picture is read.
 */
let worker: Promise<Worker> | null = null;

/** Larger pictures are made smaller first: reading gets slow, not better. */
const MAX_SIDE = 2200;

const start = (): Promise<Worker> => {
    worker ??= import('tesseract.js').then(({ createWorker }) =>
        // 1 is the engine that the small English data is made for.
        createWorker('eng', 1, {
            workerPath: '/ocr/worker.min.js',
            corePath: '/ocr/',
            langPath: '/ocr/',
            gzip: true,
            workerBlobURL: false,
        }),
    );

    return worker;
};

const shrink = async (file: Blob): Promise<Blob | HTMLCanvasElement> => {
    const bitmap = await createImageBitmap(file);
    const scale = MAX_SIDE / Math.max(bitmap.width, bitmap.height);

    if (scale >= 1) {
        bitmap.close();

        return file;
    }

    const canvas = document.createElement('canvas');
    canvas.width = Math.round(bitmap.width * scale);
    canvas.height = Math.round(bitmap.height * scale);
    canvas
        .getContext('2d')
        ?.drawImage(bitmap, 0, 0, canvas.width, canvas.height);
    bitmap.close();

    return canvas;
};

export async function readPicture(file: Blob): Promise<string> {
    const [image, reader] = await Promise.all([shrink(file), start()]);
    const { data } = await reader.recognize(image);

    return data.text;
}

/** Free the memory of the reader when the panel is closed. */
export async function stopReading(): Promise<void> {
    const running = worker;
    worker = null;

    if (running) {
        await (await running).terminate();
    }
}

/** SHA-256 of the file, to notice the same picture twice in one batch. */
export async function hashOf(file: Blob): Promise<string | null> {
    if (!('crypto' in globalThis) || !globalThis.crypto.subtle) {
        return null;
    }

    const digest = await globalThis.crypto.subtle.digest(
        'SHA-256',
        await file.arrayBuffer(),
    );

    return [...new Uint8Array(digest)]
        .map((byte) => byte.toString(16).padStart(2, '0'))
        .join('');
}
