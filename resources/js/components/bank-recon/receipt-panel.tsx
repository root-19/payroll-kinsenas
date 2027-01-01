import { Link } from '@inertiajs/react';
import { ImageUp, TriangleAlert, X } from 'lucide-react';
import type { ReactNode } from 'react';
import { useEffect, useRef, useState } from 'react';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { Spinner } from '@/components/ui/spinner';
import { formatShortDate } from '@/lib/dates';
import type { ReceiptOutcome } from '@/lib/receipt-messages';
import {
    alreadyMarked,
    differentAmount,
    OUTCOME_LABELS,
    RECEIPT_TEXT,
    summarize,
} from '@/lib/receipt-messages';
import { hashOf, readPicture, stopReading } from '@/lib/receipt-ocr';
import { readReceiptText } from '@/lib/receipt-text';
import { cn } from '@/lib/utils';
import { index } from '@/routes/bank-recon';
import { check, destroy, mark, store } from '@/routes/bank-recon/receipts';
import { update } from '@/routes/bank-recon/transactions';

type Status = 'open' | 'used' | 'done';

export type ReceiptPicture = {
    id: number;
    url: string;
    by: string;
    at: string | null;
};

/** A bank line, as the server describes it for a receipt picture. */
type Line = {
    id: number;
    date: string;
    account: string;
    reference: string | null;
    description: string | null;
    counterparty: string | null;
    debit: string;
    credit: string;
    status: Status;
    remarks: string | null;
    changed_by: string | null;
    changed_at: string | null;
    receipts: ReceiptPicture[];
    /** Where a number read from the picture was found. */
    matched: { field: 'reference' | 'description'; text: string } | null;
};

type Outcome = ReceiptOutcome;

type Item = {
    key: number;
    file: File;
    preview: string;
    hash: string | null;
    step: 'waiting' | 'reading' | 'looking' | 'done';
    /** What was read, as the user may have corrected it. */
    reference: string;
    amount: string;
    date: string;
    outcome: Outcome | null;
    line: Line | null;
    strong: Line[];
    weak: Line[];
    /** The picture on the server, once it is attached. */
    receiptId: number | null;
    /** The number of an earlier picture of this batch that stands in the way. */
    sameAs: number | null;
    amountRead: string | null;
    amountOfLine: string | null;
    /** True when the reader got nothing out of the picture. */
    unread: boolean;
    /** The line that the user chose, while the server asks to confirm. */
    pending: Line | null;
    message: string | null;
};

type Answer = {
    outcome: Exclude<Outcome, 'failed'>;
    line: Line | null;
    strong: Line[];
    weak: Line[];
    receipt?: number;
    amountRead?: string;
    amountOfLine?: string;
};

const MAX_PICTURES = 30;
const MAX_BYTES = 5 * 1024 * 1024;
const TYPES = ['image/png', 'image/jpeg', 'image/webp'];

const OUTCOMES = Object.keys(OUTCOME_LABELS) as Outcome[];

const money = new Intl.NumberFormat('en-US', {
    minimumFractionDigits: 2,
    maximumFractionDigits: 2,
});

const amountOf = (line: Line): string =>
    Number(line.debit) > 0
        ? `₱${money.format(Number(line.debit))} out`
        : `₱${money.format(Number(line.credit))} in`;

const label = (status: Status): string =>
    status[0].toUpperCase() + status.slice(1);

const xsrfToken = (): string =>
    decodeURIComponent(
        document.cookie.match(/(?:^|; )XSRF-TOKEN=([^;]*)/)?.[1] ?? '',
    );

/** Ask the server, which answers the panel in JSON. */
async function send<T>(
    url: string,
    method: string,
    body?: FormData | Record<string, unknown>,
): Promise<T> {
    const isForm = body instanceof FormData;
    const response = await fetch(url, {
        method,
        headers: {
            Accept: 'application/json',
            'X-XSRF-TOKEN': xsrfToken(),
            ...(body && !isForm && { 'Content-Type': 'application/json' }),
        },
        body: isForm ? body : body && JSON.stringify(body),
    }).catch(() => {
        throw new Error(RECEIPT_TEXT.noConnection);
    });

    if (!response.ok) {
        const problem = (await response.json().catch(() => null)) as {
            message?: string;
            errors?: Record<string, string[]>;
        } | null;
        const invalid = Object.values(problem?.errors ?? {})[0]?.[0];

        throw new Error(
            response.status === 429
                ? RECEIPT_TEXT.tooMany
                : response.status === 413
                  ? RECEIPT_TEXT.tooLarge
                  : response.status === 422
                    ? (invalid ?? RECEIPT_TEXT.notAPicture)
                    : RECEIPT_TEXT.serverError,
        );
    }

    return (response.status === 204 ? null : await response.json()) as T;
}

const message = (error: unknown): string =>
    error instanceof Error ? error.message : RECEIPT_TEXT.serverError;

/**
 * Receipt pictures, one or many: each is read in the browser, then the
 * server looks for the bank line with its reference number. A picture is
 * attached by itself only when exactly one line has that number; everything
 * else waits for the user. The status of a line is never set without a click.
 */
export default function ReceiptPanel({
    files,
    onClose,
}: {
    /** Pictures to start with, for example dropped on the table. */
    files: File[];
    onClose: () => void;
}) {
    const [items, setItems] = useState<Item[]>([]);
    const [shown, setShown] = useState<Outcome | null>(null);
    const [refused, setRefused] = useState<string | null>(null);
    const [confirming, setConfirming] = useState<Status | null>(null);
    const [marking, setMarking] = useState(false);
    const [dragging, setDragging] = useState(false);
    const [dismissed, setDismissed] = useState(false);
    // The latest list, for the loop that reads one picture after another.
    const list = useRef<Item[]>([]);
    const nextKey = useRef(1);
    const busy = useRef(false);
    const closed = useRef(false);

    const change = (key: number, changes: Partial<Item>) => {
        list.current = list.current.map((item) =>
            item.key === key ? { ...item, ...changes } : item,
        );
        setItems(list.current);
    };

    const find = (key: number): Item | undefined =>
        list.current.find((item) => item.key === key);

    /** Send the picture and what was read; the server decides what fits. */
    const look = async (key: number) => {
        const item = find(key);

        if (!item) {
            return;
        }

        const twin = list.current.find(
            (other) =>
                other.key < key &&
                other.hash !== null &&
                other.hash === item.hash,
        );

        if (twin) {
            change(key, {
                step: 'done',
                outcome: 'same_picture',
                sameAs: twin.key,
                line: twin.line,
            });

            return;
        }

        change(key, { step: 'looking', message: null, pending: null });

        const form = new FormData();
        form.append('image', item.file);
        item.reference
            .split(/[,;\n]+/)
            .map((reference) => reference.trim())
            .filter(Boolean)
            .slice(0, 10)
            .forEach((reference) => form.append('references[]', reference));

        if (item.amount.trim()) {
            form.append('amount', item.amount.trim());
        }

        if (item.date) {
            form.append('date', item.date);
        }

        try {
            const answer = await send<Answer>(check.url(), 'POST', form);
            const holder =
                answer.outcome === 'used'
                    ? list.current.find(
                          (other) =>
                              other.key !== key &&
                              other.outcome === 'attached' &&
                              other.line?.id === answer.line?.id,
                      )
                    : undefined;

            change(key, {
                step: 'done',
                outcome: answer.outcome,
                line: answer.line,
                strong: answer.strong,
                weak: answer.weak,
                receiptId: answer.receipt ?? null,
                sameAs: holder?.key ?? null,
                amountRead: answer.amountRead ?? null,
                amountOfLine: answer.amountOfLine ?? null,
            });
        } catch (error) {
            change(key, {
                step: 'done',
                outcome: 'failed',
                message: message(error),
            });
        }
    };

    /** One picture after another, so that a slow device does not freeze. */
    const work = async () => {
        if (busy.current) {
            return;
        }

        busy.current = true;

        for (;;) {
            const item = list.current.find(({ step }) => step === 'waiting');

            if (!item || closed.current) {
                break;
            }

            change(item.key, { step: 'reading' });

            try {
                const [text, hash] = await Promise.all([
                    readPicture(item.file),
                    hashOf(item.file),
                ]);
                const reading = readReceiptText(text);

                change(item.key, {
                    hash,
                    unread: text.trim() === '',
                    reference: reading.references.join(', '),
                    amount: reading.amount ?? '',
                    date: reading.date ?? '',
                });
            } catch {
                // The picture can still be matched by typing its reference.
                change(item.key, { unread: true });
            }

            await look(item.key);
        }

        busy.current = false;
    };

    const add = (chosen: File[]) => {
        const pictures = chosen.filter(
            (file) => TYPES.includes(file.type) && file.size <= MAX_BYTES,
        );
        const room = MAX_PICTURES - list.current.length;
        const left = chosen.length - Math.min(pictures.length, room);

        setRefused(
            left > 0
                ? `${left} ${left === 1 ? 'file was' : 'files were'} left out. A batch takes up to ${MAX_PICTURES} PNG, JPG or WEBP pictures of 5 MB or less each.`
                : null,
        );

        list.current = [
            ...list.current,
            ...pictures.slice(0, Math.max(room, 0)).map((file): Item => {
                const key = nextKey.current;
                nextKey.current += 1;

                return {
                    key,
                    file,
                    preview: URL.createObjectURL(file),
                    hash: null,
                    step: 'waiting',
                    reference: '',
                    amount: '',
                    date: '',
                    outcome: null,
                    line: null,
                    strong: [],
                    weak: [],
                    receiptId: null,
                    sameAs: null,
                    amountRead: null,
                    amountOfLine: null,
                    unread: false,
                    pending: null,
                    message: null,
                };
            }),
        ];
        setItems(list.current);
        setDismissed(false);
        void work();
    };

    useEffect(() => {
        closed.current = false;

        if (files.length > 0) {
            add(files);
        }

        // Screenshots usually arrive in a chat, and are pasted from there.
        const paste = (event: ClipboardEvent) => {
            const pasted = [...(event.clipboardData?.files ?? [])];

            if (pasted.length > 0) {
                event.preventDefault();
                add(pasted);
            }
        };

        document.addEventListener('paste', paste);

        return () => {
            closed.current = true;
            document.removeEventListener('paste', paste);
            list.current.forEach(({ preview }) => URL.revokeObjectURL(preview));
            void stopReading();
        };
        // Only when the panel opens: the files it opened with do not change.
        // oxlint-disable-next-line react-hooks/exhaustive-deps
    }, []);

    /**
     * Attach the picture to the line that the user chose. A picture that is
     * already on another line is only attached when the user says so again.
     */
    const attach = async (key: number, line: Line, anyway = false) => {
        const item = find(key);

        if (!item) {
            return;
        }

        const form = new FormData();
        form.append('image', item.file);

        if (anyway) {
            form.append('anyway', '1');
        }

        try {
            const answer = await send<{
                outcome: 'attached' | 'same_picture';
                receipt?: number;
                line: Line;
            }>(store.url(line.id), 'POST', form);

            change(
                key,
                answer.outcome === 'same_picture'
                    ? {
                          outcome: 'same_picture',
                          line: answer.line,
                          pending: line,
                          sameAs: null,
                      }
                    : {
                          outcome: 'attached',
                          line: answer.line,
                          receiptId: answer.receipt ?? null,
                          sameAs: null,
                          pending: null,
                          message: null,
                      },
            );
        } catch (error) {
            change(key, { message: message(error) });
        }
    };

    const undo = async (key: number) => {
        const item = find(key);

        if (!item?.receiptId) {
            return;
        }

        try {
            await send(destroy.url(item.receiptId), 'DELETE');
            change(key, {
                outcome:
                    item.strong.length + item.weak.length > 0
                        ? 'choice'
                        : 'none',
                receiptId: null,
                message: null,
            });
        } catch (error) {
            change(key, { message: message(error) });
        }
    };

    const save = async (
        key: number,
        changes: { status?: Status; remarks?: string },
    ) => {
        const item = find(key);

        if (!item?.line) {
            return;
        }

        try {
            await send(update.url(item.line.id), 'PATCH', changes);
            change(key, {
                line: {
                    ...item.line,
                    ...(changes.status && { status: changes.status }),
                    ...(changes.remarks !== undefined && {
                        remarks: changes.remarks.trim() || null,
                    }),
                },
                message: null,
            });
        } catch (error) {
            change(key, { message: message(error) });
        }
    };

    const attached = items.filter(
        ({ outcome, line }) => outcome === 'attached' && line,
    );

    const markAll = async (status: Status) => {
        setMarking(true);

        try {
            const answer = await send<{ lines: Line[] }>(mark.url(), 'POST', {
                lines: attached.map(({ line }) => line?.id),
                status,
            });

            list.current = list.current.map((item) => {
                const line = answer.lines.find(
                    ({ id }) => id === item.line?.id,
                );

                return line && item.outcome === 'attached'
                    ? { ...item, line }
                    : item;
            });
            setItems(list.current);
        } catch (error) {
            setRefused(message(error));
        } finally {
            setMarking(false);
            setConfirming(null);
        }
    };

    const read = items.filter(({ step }) => step === 'done').length;
    const counts: Partial<Record<Outcome, number>> = {};

    for (const { outcome } of items) {
        if (outcome) {
            counts[outcome] = (counts[outcome] ?? 0) + 1;
        }
    }
    const visible = shown
        ? items.filter(({ outcome }) => outcome === shown)
        : items;

    return (
        <Dialog open onOpenChange={(isOpen) => !isOpen && onClose()}>
            <DialogContent className="flex max-h-[92svh] w-[min(96vw,72rem)] flex-col gap-4 sm:max-w-none">
                <DialogHeader className="pr-6 text-left">
                    <DialogTitle>Upload receipt pictures</DialogTitle>
                    <DialogDescription>
                        Each picture is read on this computer and matched to the
                        bank line with its reference number. A picture is
                        attached by itself only when exactly one line has that
                        number. Used and Done stay yours to click. Pictures that
                        are not attached are not kept after you close this.
                    </DialogDescription>
                </DialogHeader>

                <label
                    onDragOver={(event) => {
                        event.preventDefault();
                        setDragging(true);
                    }}
                    onDragLeave={() => setDragging(false)}
                    onDrop={(event) => {
                        event.preventDefault();
                        setDragging(false);
                        add([...event.dataTransfer.files]);
                    }}
                    className={cn(
                        'flex cursor-pointer flex-wrap items-center gap-x-3 gap-y-1 rounded-lg border border-dashed px-4 py-3 text-sm focus-within:ring-2 focus-within:ring-ring hover:bg-muted/50',
                        dragging && 'border-primary bg-primary/10',
                    )}
                >
                    <ImageUp className="size-4" aria-hidden="true" />
                    <span className="font-medium">Choose receipt pictures</span>
                    <span className="text-muted-foreground">
                        or drop them here, or paste one with Ctrl+V. PNG, JPG or
                        WEBP, up to {MAX_PICTURES} at a time, 5 MB each.
                    </span>
                    <input
                        type="file"
                        multiple
                        accept={TYPES.join(',')}
                        className="sr-only"
                        onChange={(event) => {
                            add([...(event.target.files ?? [])]);
                            event.target.value = '';
                        }}
                    />
                </label>

                {refused && (
                    <p
                        role="alert"
                        className="text-sm text-destructive-foreground"
                    >
                        {refused}
                    </p>
                )}

                {items.length > 0 && !(dismissed && read === items.length) && (
                    <div
                        role="status"
                        className={cn(
                            'flex items-start justify-between gap-3 rounded-lg border px-4 py-2.5 text-sm',
                            read === items.length &&
                                'border-gold-ink bg-primary/10 font-medium',
                        )}
                    >
                        <p className="tabular-nums">
                            {summarize(counts, items.length - read)}
                        </p>
                        {read === items.length && (
                            <button
                                type="button"
                                aria-label="Dismiss this message"
                                onClick={() => setDismissed(true)}
                                className="rounded outline-none hover:text-gold-ink focus-visible:ring-2 focus-visible:ring-ring"
                            >
                                <X className="size-4" />
                            </button>
                        )}
                    </div>
                )}

                {items.length > 0 && (
                    <div className="flex flex-wrap items-center gap-2 text-sm">
                        {read < items.length && (
                            <Spinner className="text-muted-foreground" />
                        )}
                        {OUTCOMES.map((key) => {
                            const name = OUTCOME_LABELS[key];
                            const count = counts[key] ?? 0;

                            return (
                                count > 0 && (
                                    <button
                                        key={key}
                                        type="button"
                                        aria-pressed={shown === key}
                                        onClick={() =>
                                            setShown(shown === key ? null : key)
                                        }
                                        className={cn(
                                            'rounded-md border px-2.5 py-1 tabular-nums outline-none hover:bg-muted/50 focus-visible:ring-2 focus-visible:ring-ring',
                                            shown === key &&
                                                'border-gold-ink bg-primary/15',
                                        )}
                                    >
                                        {name} {count}
                                    </button>
                                )
                            );
                        })}
                        {attached.length > 0 && (
                            <span className="ml-auto flex flex-wrap items-center gap-2">
                                {confirming ? (
                                    <>
                                        Mark {attached.length}{' '}
                                        {attached.length === 1
                                            ? 'line'
                                            : 'lines'}{' '}
                                        as {label(confirming)}?
                                        <Button
                                            type="button"
                                            size="sm"
                                            disabled={marking}
                                            onClick={() =>
                                                void markAll(confirming)
                                            }
                                        >
                                            {marking && <Spinner />}
                                            Yes, mark them
                                        </Button>
                                        <Button
                                            type="button"
                                            size="sm"
                                            variant="outline"
                                            disabled={marking}
                                            onClick={() => setConfirming(null)}
                                        >
                                            Cancel
                                        </Button>
                                    </>
                                ) : (
                                    <>
                                        <Button
                                            type="button"
                                            size="sm"
                                            variant="outline"
                                            onClick={() =>
                                                setConfirming('used')
                                            }
                                        >
                                            Mark all attached as Used
                                        </Button>
                                        <Button
                                            type="button"
                                            size="sm"
                                            variant="outline"
                                            onClick={() =>
                                                setConfirming('done')
                                            }
                                        >
                                            Mark all attached as Done
                                        </Button>
                                    </>
                                )}
                            </span>
                        )}
                    </div>
                )}

                <ol className="-mr-2 grid min-h-0 gap-3 overflow-y-auto pr-2">
                    {visible.map((item) => (
                        <Picture
                            key={item.key}
                            item={item}
                            onChange={(changes) => change(item.key, changes)}
                            onLook={() => void look(item.key)}
                            onAttach={(line, anyway) =>
                                void attach(item.key, line, anyway)
                            }
                            onUndo={() => void undo(item.key)}
                            onSave={(changes) => void save(item.key, changes)}
                        />
                    ))}
                </ol>
            </DialogContent>
        </Dialog>
    );
}

function Picture({
    item,
    onChange,
    onLook,
    onAttach,
    onUndo,
    onSave,
}: {
    item: Item;
    onChange: (changes: Partial<Item>) => void;
    onLook: () => void;
    onAttach: (line: Line, anyway?: boolean) => void;
    onUndo: () => void;
    onSave: (changes: { status?: Status; remarks?: string }) => void;
}) {
    const { outcome, line } = item;
    const isBusy = item.step !== 'done';
    const candidates = [...item.strong, ...item.weak];
    // Why this picture was not attached by itself, in plain words.
    const reason =
        outcome === 'failed'
            ? (item.message ?? RECEIPT_TEXT.serverError)
            : outcome === 'none'
              ? item.unread && !item.reference.trim()
                  ? RECEIPT_TEXT.unread
                  : item.weak.length > 0
                    ? RECEIPT_TEXT.onlySameAmount
                    : RECEIPT_TEXT.noMatch
              : outcome === 'choice'
                ? item.amountRead && item.amountOfLine
                    ? differentAmount(item.amountRead, item.amountOfLine)
                    : item.strong.length > 1
                      ? RECEIPT_TEXT.severalLines
                      : item.strong.length === 1
                        ? RECEIPT_TEXT.notClear
                        : RECEIPT_TEXT.onlySameAmount
                : null;

    return (
        <li className="grid gap-3 rounded-lg border bg-card p-3 md:grid-cols-[9rem_minmax(0,1fr)]">
            <a
                href={item.preview}
                target="_blank"
                rel="noreferrer"
                className="block self-start"
            >
                <img
                    src={item.preview}
                    alt={`Receipt picture ${item.key}`}
                    className="max-h-56 w-full rounded border object-contain md:w-36"
                />
            </a>
            <div className="grid min-w-0 content-start gap-2 text-sm">
                <p className="flex flex-wrap items-center gap-2 font-medium">
                    Picture {item.key}
                    {isBusy ? (
                        <span className="flex items-center gap-1.5 font-normal text-muted-foreground">
                            <Spinner />
                            {item.step === 'waiting'
                                ? 'Waiting'
                                : item.step === 'reading'
                                  ? 'Reading'
                                  : 'Looking for the line'}
                        </span>
                    ) : (
                        <Verdict item={item} />
                    )}
                </p>

                {outcome !== 'attached' && (
                    <div className="grid gap-2 sm:grid-cols-[minmax(0,2fr)_minmax(0,1fr)_auto_auto]">
                        <Input
                            value={item.reference}
                            onChange={(event) =>
                                onChange({ reference: event.target.value })
                            }
                            placeholder="Reference number"
                            aria-label={`Reference number read from picture ${item.key}`}
                            disabled={isBusy}
                            className="h-8"
                        />
                        <Input
                            value={item.amount}
                            onChange={(event) =>
                                onChange({ amount: event.target.value })
                            }
                            placeholder="Amount"
                            aria-label={`Amount read from picture ${item.key}`}
                            inputMode="decimal"
                            disabled={isBusy}
                            className="h-8"
                        />
                        <Input
                            type="date"
                            value={item.date}
                            onChange={(event) =>
                                onChange({ date: event.target.value })
                            }
                            aria-label={`Date read from picture ${item.key}`}
                            disabled={isBusy}
                            className="h-8 w-auto"
                        />
                        <Button
                            type="button"
                            size="sm"
                            variant="outline"
                            disabled={isBusy || outcome === 'same_picture'}
                            onClick={onLook}
                        >
                            {outcome === 'failed' ? 'Retry' : 'Look again'}
                        </Button>
                    </div>
                )}

                {reason && (
                    <p
                        role="alert"
                        className={cn(
                            'font-medium',
                            (outcome === 'none' || outcome === 'failed') &&
                                'text-destructive-foreground',
                        )}
                    >
                        {reason}
                    </p>
                )}

                {item.message && outcome !== 'failed' && (
                    <p role="alert" className="text-destructive-foreground">
                        {item.message}
                    </p>
                )}

                {outcome === 'attached' && line && (
                    <Attached line={line} onUndo={onUndo} onSave={onSave} />
                )}

                {outcome === 'used' && line && (
                    <div className="grid gap-2 rounded-md border-2 border-gold-ink bg-primary/10 p-3">
                        <p className="flex items-center gap-2 font-medium">
                            <TriangleAlert
                                className="size-4 text-gold-ink"
                                aria-hidden="true"
                            />
                            {item.sameAs
                                ? `Same line as picture ${item.sameAs}.`
                                : line.status === 'open'
                                  ? RECEIPT_TEXT.hasPicture
                                  : alreadyMarked(
                                        line.status,
                                        line.remarks,
                                        line.changed_by,
                                        line.changed_at,
                                    )}
                        </p>
                        <LineFacts line={line} />
                        {line.receipts.length > 0 && (
                            <div className="flex flex-wrap gap-2">
                                {line.receipts.map((receipt) => (
                                    <a
                                        key={receipt.id}
                                        href={receipt.url}
                                        target="_blank"
                                        rel="noreferrer"
                                    >
                                        <img
                                            src={receipt.url}
                                            alt={`Receipt picture already on this line, added by ${receipt.by}`}
                                            className="h-32 rounded border object-contain"
                                        />
                                    </a>
                                ))}
                            </div>
                        )}
                        <Button
                            type="button"
                            size="sm"
                            variant="outline"
                            className="justify-self-start"
                            onClick={() => onAttach(line)}
                        >
                            Attach this picture anyway
                        </Button>
                    </div>
                )}

                {outcome === 'same_picture' && (
                    <div className="grid gap-1 rounded-md border-2 border-gold-ink bg-primary/10 p-3">
                        <p className="flex items-center gap-2 font-medium">
                            <TriangleAlert
                                className="size-4 text-gold-ink"
                                aria-hidden="true"
                            />
                            {item.sameAs
                                ? `This is the same file as picture ${item.sameAs}. It is not attached twice.`
                                : RECEIPT_TEXT.samePicture}
                        </p>
                        {line && <LineFacts line={line} />}
                        {item.pending && (
                            <Button
                                type="button"
                                size="sm"
                                variant="outline"
                                className="justify-self-start"
                                onClick={() =>
                                    item.pending && onAttach(item.pending, true)
                                }
                            >
                                Attach it to the line you chose anyway
                            </Button>
                        )}
                        {line?.reference && (
                            <Link
                                href={index({
                                    query: { search: line.reference },
                                })}
                                className="justify-self-start font-medium text-gold-ink underline underline-offset-4"
                            >
                                Show that line
                            </Link>
                        )}
                    </div>
                )}

                {(outcome === 'choice' || outcome === 'none') &&
                    candidates.length > 0 && (
                        <ul className="grid gap-1.5">
                            {candidates.map((candidate) => (
                                <li
                                    key={candidate.id}
                                    className="flex flex-wrap items-center justify-between gap-x-3 gap-y-1 rounded-md border px-3 py-2"
                                >
                                    <div className="min-w-0">
                                        <p className="text-xs font-medium text-gold-ink">
                                            {candidate.matched
                                                ? candidate.matched.field ===
                                                  'reference'
                                                    ? 'Matched the reference'
                                                    : 'Matched the description'
                                                : 'Same amount, near the date'}
                                        </p>
                                        <LineFacts line={candidate} />
                                    </div>
                                    <Button
                                        type="button"
                                        size="sm"
                                        variant="outline"
                                        onClick={() => onAttach(candidate)}
                                    >
                                        Attach to this line
                                    </Button>
                                </li>
                            ))}
                        </ul>
                    )}
            </div>
        </li>
    );
}

function Verdict({ item }: { item: Item }) {
    return (
        item.outcome && (
            <span
                className={cn(
                    'rounded border px-1.5 py-0.5 text-xs',
                    item.outcome === 'attached'
                        ? 'border-transparent bg-foreground text-background'
                        : 'border-gold-ink text-gold-ink',
                )}
            >
                {OUTCOME_LABELS[item.outcome]}
            </span>
        )
    );
}

/** The part of a text that a number read from the picture was found in. */
function Marked({
    text,
    part,
}: {
    text: string;
    part: string | null;
}): ReactNode {
    const at = part ? text.toUpperCase().indexOf(part.toUpperCase()) : -1;

    return at < 0 || !part ? (
        text
    ) : (
        <>
            {text.slice(0, at)}
            <mark className="rounded-sm bg-primary/40 text-inherit">
                {text.slice(at, at + part.length)}
            </mark>
            {text.slice(at + part.length)}
        </>
    );
}

function LineFacts({ line }: { line: Line }) {
    const part = line.matched?.text ?? null;

    return (
        <p className="wrap-anywhere">
            <span className="font-medium">
                {formatShortDate(line.date)}, {amountOf(line)}
            </span>
            {line.reference && (
                <>
                    , reference{' '}
                    <Marked
                        text={line.reference}
                        part={line.matched?.field === 'reference' ? part : null}
                    />
                </>
            )}
            {line.description && (
                <>
                    ,{' '}
                    <Marked
                        text={line.description}
                        part={
                            line.matched?.field === 'description' ? part : null
                        }
                    />
                </>
            )}
            <span className="text-muted-foreground">
                {' '}
                ({line.account}, {label(line.status)}
                {line.remarks && `, ${line.remarks}`})
            </span>
        </p>
    );
}

/** The picture is on the line. Marking it is the next click, not a given. */
function Attached({
    line,
    onUndo,
    onSave,
}: {
    line: Line;
    onUndo: () => void;
    onSave: (changes: { status?: Status; remarks?: string }) => void;
}) {
    const [remarks, setRemarks] = useState(line.remarks ?? '');

    return (
        <div className="grid gap-2">
            <LineFacts line={line} />
            <div className="flex flex-wrap items-center gap-2">
                {(['used', 'done'] as const).map((status) => (
                    <Button
                        key={status}
                        type="button"
                        size="sm"
                        variant={line.status === status ? 'default' : 'outline'}
                        aria-pressed={line.status === status}
                        onClick={() => onSave({ status })}
                    >
                        {label(status)}
                    </Button>
                ))}
                <Input
                    value={remarks}
                    onChange={(event) => setRemarks(event.target.value)}
                    onBlur={() =>
                        remarks.trim() !== (line.remarks ?? '') &&
                        onSave({ remarks })
                    }
                    onKeyDown={(event) =>
                        event.key === 'Enter' && event.currentTarget.blur()
                    }
                    maxLength={500}
                    placeholder="Buyer name or note"
                    aria-label="Remarks"
                    className="h-8 min-w-40 flex-1"
                />
                <Button
                    type="button"
                    size="sm"
                    variant="ghost"
                    onClick={onUndo}
                >
                    Undo attach
                </Button>
            </div>
        </div>
    );
}
