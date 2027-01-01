import { describe, expect, it } from 'vite-plus/test';
import {
    alreadyMarked,
    differentAmount,
    RECEIPT_TEXT,
    summarize,
} from './receipt-messages';

describe('summarize', () => {
    it('counts what was attached and why the rest was not', () => {
        expect(summarize({ attached: 8, choice: 2, used: 1, none: 1 })).toBe(
            '12 pictures uploaded. 8 attached to a bank line. 4 did not match: 2 need a choice, 1 already used, 1 no matching reference number or description.',
        );
    });

    it('leaves out what did not happen', () => {
        expect(summarize({ attached: 3 })).toBe(
            '3 pictures uploaded. 3 attached to a bank line.',
        );
        expect(summarize({ none: 2, attached: 0, choice: 0 })).toBe(
            '2 pictures uploaded. 0 attached to a bank line. 2 did not match: 2 no matching reference number or description.',
        );
    });

    it('says one picture as one', () => {
        expect(summarize({ choice: 1 })).toBe(
            '1 picture uploaded. 0 attached to a bank line. 1 did not match: 1 needs a choice.',
        );
        expect(summarize({ attached: 1, same_picture: 1, failed: 1 })).toBe(
            '3 pictures uploaded. 1 attached to a bank line. 1 did not match: 1 is a picture used before. 1 failed to upload.',
        );
        expect(summarize({ same_picture: 2 })).toContain(
            '2 are pictures used before',
        );
    });

    it('shows the running counts while pictures are still read', () => {
        expect(summarize({ attached: 2, none: 1 }, 9)).toBe(
            '3 of 12 pictures read so far. 2 attached to a bank line. 1 did not match: 1 no matching reference number or description.',
        );
    });
});

describe('reasons', () => {
    it('names the reference number and the description when nothing matches', () => {
        expect(RECEIPT_TEXT.noMatch).toBe(
            'No bank line matches this reference number or description. Check the number, or upload a newer bank statement.',
        );
    });

    it('says who marked a line and how the amounts differ', () => {
        expect(
            alreadyMarked(
                'used',
                'Juan dela Cruz',
                'Ana',
                '2 Jan 2027, 10:00 AM',
            ),
        ).toBe(
            'This line is already Used by Juan dela Cruz (Ana, 2 Jan 2027, 10:00 AM).',
        );
        expect(alreadyMarked('done', null, null, null)).toBe(
            'This line is already Done.',
        );
        expect(differentAmount('3000.00', '3200.00')).toBe(
            'The amount on the picture (₱3,000.00) is different from the line (₱3,200.00).',
        );
    });
});
