import { useState } from 'react';
import { toast } from 'sonner';
import { numbers as numbersRoute } from '@/routes/reports';

type Numbers = Record<string, string | null>;

const xsrfToken = (): string =>
    decodeURIComponent(
        document.cookie.match(/(?:^|; )XSRF-TOKEN=([^;]*)/)?.[1] ?? '',
    );

/**
 * Loads the full government numbers of the employees on the page, and only
 * after a click. They are masked again on another page of the list.
 */
export function useNumbers(field: string | undefined, ids: number[]) {
    const [loaded, setLoaded] = useState<{ key: string; values: Numbers }>();
    const [loading, setLoading] = useState(false);
    const key = `${field}:${ids.join()}`;
    const shown = loaded?.key === key ? loaded.values : null;

    const toggle = async () => {
        if (shown) {
            setLoaded(undefined);

            return;
        }

        setLoading(true);

        try {
            const response = await fetch(numbersRoute.url(), {
                method: 'POST',
                headers: {
                    Accept: 'application/json',
                    'Content-Type': 'application/json',
                    'X-XSRF-TOKEN': xsrfToken(),
                },
                body: JSON.stringify({ field, employees: ids }),
            });

            if (!response.ok) {
                throw new Error(String(response.status));
            }

            setLoaded({ key, values: (await response.json()) as Numbers });
        } catch {
            toast.error('The numbers did not load. Try again.');
        } finally {
            setLoading(false);
        }
    };

    return { shown, loading, toggle };
}
