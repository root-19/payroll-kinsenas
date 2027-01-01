/**
 * Every text about what happened to a receipt picture, in one place, so that
 * many pictures at once and one picture on a row say the same things.
 */
export type ReceiptOutcome =
    | 'attached'
    | 'choice'
    | 'used'
    | 'same_picture'
    | 'none'
    | 'failed';

export const OUTCOME_LABELS: Record<ReceiptOutcome, string> = {
    attached: 'Attached',
    choice: 'Needs a choice',
    used: 'Already used',
    same_picture: 'Same picture',
    none: 'No match',
    failed: 'Failed to upload',
};

export const RECEIPT_TEXT = {
    noMatch:
        'No bank line matches this reference number or description. Check the number, or upload a newer bank statement.',
    onlySameAmount:
        'No bank line has this reference number or description. The lines below only have the same amount near the date:',
    severalLines: 'Matches more than one line: choose one.',
    notClear:
        'One line has this number, but that is not enough to attach the picture by itself. Check the line, then attach it.',
    hasPicture: 'This line already has a receipt picture.',
    samePicture: 'This picture was already used.',
    unread: 'Could not read this picture. Type the reference number, then look again.',
    unreadOnRow: 'Could not read this picture. You can still attach it.',
    otherLine: 'The reference on this picture does not match this line.',
    tooMany:
        'Too many pictures in one minute. Wait a minute, then retry the ones that are left.',
    tooLarge: 'This picture is too large. Use one of 5 MB or less.',
    notAPicture: 'This file is not a picture. Use PNG, JPG or WEBP.',
    noConnection:
        'Could not reach the server. Check your connection, then retry.',
    serverError: 'The server did not answer. Retry in a moment.',
} as const;

const peso = new Intl.NumberFormat('en-US', {
    minimumFractionDigits: 2,
    maximumFractionDigits: 2,
});

export const differentAmount = (read: string, ofLine: string): string =>
    `The amount on the picture (₱${peso.format(Number(read))}) is different from the line (₱${peso.format(Number(ofLine))}).`;

export const alreadyMarked = (
    status: string,
    remarks: string | null,
    who: string | null,
    when: string | null,
): string => {
    const by = [who, when].filter(Boolean).join(', ');

    return `This line is already ${status[0].toUpperCase()}${status.slice(1)}${remarks ? ` by ${remarks}` : ''}${by ? ` (${by})` : ''}.`;
};

const count = (number: number, one: string, many: string): string =>
    `${number} ${number === 1 ? one : many}`;

/**
 * One message for a batch: how many pictures went to a bank line and how many
 * did not, by reason. Reasons that did not happen are left out.
 */
export function summarize(
    counts: Partial<Record<ReceiptOutcome, number>>,
    waiting = 0,
): string {
    const of = (outcome: ReceiptOutcome): number => counts[outcome] ?? 0;
    const unmatched =
        of('choice') + of('used') + of('same_picture') + of('none');
    const done = of('attached') + unmatched + of('failed');
    const reasons = [
        of('choice') > 0 &&
            count(of('choice'), 'needs a choice', 'need a choice'),
        of('used') > 0 && `${of('used')} already used`,
        of('same_picture') > 0 &&
            count(
                of('same_picture'),
                'is a picture used before',
                'are pictures used before',
            ),
        of('none') > 0 &&
            `${of('none')} no matching reference number or description`,
    ].filter(Boolean);

    return [
        waiting > 0
            ? `${done} of ${done + waiting} pictures read so far.`
            : `${count(done, 'picture', 'pictures')} uploaded.`,
        `${of('attached')} attached to a bank line.`,
        unmatched > 0 && `${unmatched} did not match: ${reasons.join(', ')}.`,
        of('failed') > 0 && `${of('failed')} failed to upload.`,
    ]
        .filter(Boolean)
        .join(' ');
}
