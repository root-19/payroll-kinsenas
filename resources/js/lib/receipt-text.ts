/**
 * Picks the reference number, amount and date out of the text that was read
 * from a receipt picture. Reading makes mistakes, so these are only
 * suggestions: the user can change them, and the server compares them with
 * the references it knows.
 */
export type ReceiptReading = {
    /** Likely reference numbers, the most likely first. */
    references: string[];
    /** With two decimals and no commas, such as 1500.00. */
    amount: string | null;
    /** YYYY-MM-DD */
    date: string | null;
};

const REFERENCE_LABEL =
    /\b(ref(erence)?\.?(\s*(no|number|id|code|#))?|trace|confirmation|transaction\s*(no|number|id|ref)|txn)\b/i;

/** Words that come before a phone or account number, which is not a reference. */
const PARTY_LABEL =
    /\b(to|from|account|acct|mobile|phone|recipient|receiver|sender|number)\b/i;

const PHONE = /^(0|63)?9\d{9}$/;

const AMOUNT_LABEL = /\b(amount|total|you sent|sent|paid|received)\b/i;

const MONTHS = [
    'jan',
    'feb',
    'mar',
    'apr',
    'may',
    'jun',
    'jul',
    'aug',
    'sep',
    'oct',
    'nov',
    'dec',
];

const MIN_LENGTH = 8;

const digitCount = (text: string): number => text.replace(/\D/g, '').length;

/**
 * The runs on one line that may be a reference: eight or more letters and
 * digits, also when the app prints them in groups, as in "0000 4567 0123".
 */
const runs = (line: string): string[] => {
    const found: string[] = [];
    let groups: string[] = [];

    const close = () => {
        const joined = groups.join('');

        if (joined.length >= MIN_LENGTH) {
            found.push(joined);
        }

        groups = [];
    };

    for (const token of line.split(/[\s:;,|]+/)) {
        const word = token.replace(/^[^A-Za-z0-9]+|[^A-Za-z0-9]+$/g, '');

        if (/^\d{2,}$/.test(word)) {
            groups.push(word);

            continue;
        }

        close();

        if (
            /^[A-Za-z0-9-]+$/.test(word) &&
            word.replace(/-/g, '').length >= MIN_LENGTH &&
            digitCount(word) >= 4
        ) {
            found.push(word.replace(/-/g, ''));
        }
    }

    close();

    return found;
};

const references = (lines: string[]): string[] => {
    const scored: { value: string; score: number; order: number }[] = [];

    lines.forEach((line, index) => {
        const before = lines[index - 1] ?? '';
        const isLabelled =
            REFERENCE_LABEL.test(line) ||
            (REFERENCE_LABEL.test(before) && runs(before).length === 0);
        const isParty = PARTY_LABEL.test(line) || PARTY_LABEL.test(before);

        for (const value of runs(line)) {
            // A date printed without signs is not a reference.
            if (/^(19|20)\d{6}$/.test(value)) {
                continue;
            }

            let score = isLabelled ? 10 : 0;

            if (PHONE.test(value)) {
                score -= 10;
            } else if (isParty && !isLabelled) {
                score -= 5;
            }

            scored.push({ value, score, order: scored.length });
        }
    });

    // A phone or account number only counts when nothing else was found.
    const wanted = scored.some(({ score }) => score >= 0)
        ? scored.filter(({ score }) => score >= 0)
        : scored;

    return [
        ...new Set(
            wanted
                .sort((a, b) => b.score - a.score || a.order - b.order)
                .map(({ value }) => value),
        ),
    ].slice(0, 5);
};

const toAmount = (text: string): string | null => {
    const number = Number(text.replace(/,/g, ''));

    return Number.isFinite(number) && number > 0 ? number.toFixed(2) : null;
};

const amount = (lines: string[]): string | null => {
    const withSign =
        /(?:₱|PHP|Php|php|\bP)\s?(\d{1,3}(?:,\d{3})+(?:\.\d{1,2})?|\d+(?:\.\d{1,2})?)/;
    const plain = /(\d{1,3}(?:,\d{3})+\.\d{2}|\d+\.\d{2})(?!\d)/;

    // The amount next to its label first, then the first one with a peso sign.
    for (const pattern of [withSign, plain]) {
        for (const [index, line] of lines.entries()) {
            const isLabelled =
                AMOUNT_LABEL.test(line) ||
                AMOUNT_LABEL.test(lines[index - 1] ?? '');
            const found = isLabelled ? pattern.exec(line) : null;

            if (found) {
                return toAmount(found[1]);
            }
        }
    }

    for (const line of lines) {
        const found = withSign.exec(line);

        if (found) {
            return toAmount(found[1]);
        }
    }

    return null;
};

const toDate = (year: number, month: number, day: number): string | null => {
    const full = year < 100 ? 2000 + year : year;
    const date = new Date(Date.UTC(full, month - 1, day));

    return full >= 2000 &&
        full < 2100 &&
        date.getUTCMonth() === month - 1 &&
        date.getUTCDate() === day
        ? date.toISOString().slice(0, 10)
        : null;
};

const date = (text: string): string | null => {
    const month = (name: string) =>
        MONTHS.indexOf(name.slice(0, 3).toLowerCase()) + 1;
    let found = /\b([A-Za-z]{3,9})\.?\s+(\d{1,2}),?\s+(\d{4})\b/.exec(text);

    if (found && month(found[1]) > 0) {
        return toDate(Number(found[3]), month(found[1]), Number(found[2]));
    }

    found = /\b(\d{1,2})[\s-]([A-Za-z]{3,9})\.?[\s,-]+(\d{4})\b/.exec(text);

    if (found && month(found[2]) > 0) {
        return toDate(Number(found[3]), month(found[2]), Number(found[1]));
    }

    found = /\b(\d{4})[-/](\d{1,2})[-/](\d{1,2})\b/.exec(text);

    if (found) {
        return toDate(Number(found[1]), Number(found[2]), Number(found[3]));
    }

    // Month first, as apps in the Philippines write it.
    found = /\b(\d{1,2})[-/](\d{1,2})[-/](\d{4}|\d{2})\b/.exec(text);

    return found
        ? toDate(Number(found[3]), Number(found[1]), Number(found[2]))
        : null;
};

export function readReceiptText(text: string): ReceiptReading {
    const lines = text
        .split(/\r?\n/)
        .map((line) => line.trim())
        .filter(Boolean);

    return {
        references: references(lines),
        amount: amount(lines),
        date: date(lines.join('\n')),
    };
}

/** As the server compares: capitals and digits, look-alikes as digits. */
const plain = (text: string): string =>
    text
        .toUpperCase()
        .replace(/[^A-Z0-9]/g, '')
        .replace(/O/g, '0')
        .replace(/[IL]/g, '1')
        .replace(/S/g, '5')
        .replace(/B/g, '8');

/**
 * Whether one of the numbers read from a picture is in the reference or the
 * description of a line, with zeros in front left out.
 */
export function readingFitsLine(
    references: string[],
    reference: string | null,
    description: string | null,
): boolean {
    const texts = [reference, description].map((text) => plain(text ?? ''));

    return references.some((candidate) => {
        const number = plain(candidate).replace(/^0+/, '');

        return (
            number.length >= 8 && texts.some((text) => text.includes(number))
        );
    });
}
