import { describe, expect, it } from 'vite-plus/test';
import { readReceiptText } from './receipt-text';

/** Made-up texts, in the shape that payment apps show on screen. */
describe('readReceiptText', () => {
    it('reads a wallet receipt with the reference in groups', () => {
        const reading = readReceiptText(`
            Sent via e-wallet
            JU*N D.
            +63 900 000 0142
            Amount                    1,500.00
            Total Amount Sent       ₱1,500.00
            Ref No. 0000 4567 0123
            Dec 29, 2026 3:41 PM
        `);

        expect(reading).toEqual({
            references: ['000045670123'],
            amount: '1500.00',
            date: '2026-12-29',
        });
    });

    it('prefers the labelled reference over a phone and an account number', () => {
        const reading = readReceiptText(`
            Transfer successful
            From
            Account 009900123456
            To
            09000000142
            Amount: PHP 2,500.10
            Reference ID
            DEMOPHM2XXXB000000045670999
            12/29/2026
        `);

        expect(reading.references).toEqual(['DEMOPHM2XXXB000000045670999']);
        expect(reading.amount).toBe('2500.10');
        expect(reading.date).toBe('2026-12-29');
    });

    it('keeps an unlabelled number as a candidate, after a labelled one', () => {
        const reading = readReceiptText(`
            You sent P350 to MARIA S.
            Trace No: 456700
            Transaction No. 026300200001
            990011223344
            29 Dec 2026
        `);

        expect(reading.references).toEqual(['026300200001', '990011223344']);
        expect(reading.amount).toBe('350.00');
        expect(reading.date).toBe('2026-12-29');
    });

    it('falls back on a phone number only when nothing else is there', () => {
        expect(
            readReceiptText('Send to\n0900 000 0142\nPHP 100.00').references,
        ).toEqual(['09000000142']);
        expect(
            readReceiptText('Send to\n0900 000 0142\nRef 88120045\nPHP 100.00')
                .references,
        ).toEqual(['88120045']);
    });

    it('leaves out dates, short numbers and words', () => {
        const reading = readReceiptText(`
            Instant transfer 20261229
            Invoice 4512
            Confirmation ABCD1234EF56
            2026-12-31
        `);

        expect(reading.references).toEqual(['ABCD1234EF56']);
        expect(reading.amount).toBeNull();
        expect(reading.date).toBe('2026-12-31');
    });

    it('reads nothing from text without a payment', () => {
        expect(readReceiptText('Hello, good morning')).toEqual({
            references: [],
            amount: null,
            date: null,
        });
    });
});

describe('readingFitsLine', () => {
    it('finds the number in the reference or the description', async () => {
        const { readingFitsLine } = await import('./receipt-text');

        expect(
            readingFitsLine(
                ['0000 4567 0123'],
                'DEMOPHM2XXXB000000045670123',
                null,
            ),
        ).toBe(true);
        expect(
            readingFitsLine(
                ['00117788O0'.slice(0, 8)],
                null,
                'PC-NDBMOB-20261229-00117788 DBFT',
            ),
        ).toBe(false);
        expect(
            readingFitsLine(
                ['2026122900117788'],
                null,
                'PC-NDBMOB-20261229-00117788 DBFT',
            ),
        ).toBe(true);
        expect(
            readingFitsLine(['88120045'], '026300200001', 'FT SA-SA DIGIFI'),
        ).toBe(false);
        expect(readingFitsLine([], '026300200001', null)).toBe(false);
    });
});
