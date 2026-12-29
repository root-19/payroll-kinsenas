import type { Auth, Trial } from '@/types/auth';
import type { SetupStep } from '@/types/company';

declare module 'react' {
    interface InputHTMLAttributes<T> {
        passwordrules?: string;
    }
}

declare module '@inertiajs/core' {
    export interface InertiaConfig {
        sharedPageProps: {
            name: string;
            auth: Auth;
            /** Null until the user has saved a company profile. */
            company: { name: string } | null;
            /** Set for employee logins, null for owners. */
            portalUser: { name: string; photo_url: string | null } | null;
            /** Leave requests waiting for approval. */
            pendingLeave: number;
            trial: Trial | null;
            sidebarOpen: boolean;
            /** Next open setup step. Only set on finished setup pages. */
            setupNext?: SetupStep | null;
            [key: string]: unknown;
        };
    }
}
