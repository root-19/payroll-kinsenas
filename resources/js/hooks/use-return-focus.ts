import { useRef } from 'react';

/**
 * Sends the focus back to the button that opened a dialog. Radix only does this
 * for its own trigger, and these dialogs open from page state.
 */
export function useReturnFocus() {
    const opener = useRef<Element | null>(null);

    return {
        onOpenAutoFocus: () => {
            opener.current = document.activeElement;
        },
        onCloseAutoFocus: (event: Event) => {
            event.preventDefault();

            if (opener.current instanceof HTMLElement) {
                opener.current.focus();
            }
        },
    };
}
