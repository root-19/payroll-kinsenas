import { useState } from 'react';

/**
 * Which record a list page is adding, editing or deleting. The record stays set
 * while a dialog closes, so its title does not change during the animation.
 */
export function useRecordDialogs<T>() {
    const [form, setForm] = useState<{ open: boolean; record: T | null }>({
        open: false,
        record: null,
    });
    const [deletion, setDeletion] = useState<{
        open: boolean;
        record: T | null;
    }>({ open: false, record: null });

    return {
        form,
        add: () => setForm({ open: true, record: null }),
        edit: (record: T) => setForm({ open: true, record }),
        setFormOpen: (open: boolean) =>
            setForm((current) => ({ ...current, open })),
        deletion,
        askDelete: (record: T) => setDeletion({ open: true, record }),
        setDeletionOpen: (open: boolean) =>
            setDeletion((current) => ({ ...current, open })),
    };
}
