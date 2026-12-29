import { useState } from 'react';
import type { Preset } from '@/types/company';

/**
 * When to show the preset review. An empty list opens with it; "Start blank"
 * hides it, and "Add from presets" brings it back.
 */
export function usePresetReview(presets: Preset[], isEmpty: boolean) {
    const [mode, setMode] = useState<'auto' | 'open' | 'hidden'>('auto');
    const hasPresets = presets.length > 0;

    return {
        isReviewing:
            hasPresets && (mode === 'open' || (mode === 'auto' && isEmpty)),
        hasPresets,
        open: () => setMode('open'),
        close: () => setMode(isEmpty ? 'hidden' : 'auto'),
        saved: () => setMode('auto'),
    };
}
