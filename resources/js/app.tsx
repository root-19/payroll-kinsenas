import { createInertiaApp } from '@inertiajs/react';
import { Toaster } from '@/components/ui/sonner';
import { TooltipProvider } from '@/components/ui/tooltip';
import { site } from '@/content/landing/site';
import { initializeTheme } from '@/hooks/use-appearance';
import AppLayout from '@/layouts/app-layout';
import AuthLayout from '@/layouts/auth-layout';
import SettingsLayout from '@/layouts/settings/layout';

void createInertiaApp({
    title: (title) => {
        // Marketing pages carry their own brand in the title.
        if (title.includes(site.name)) {
            return title;
        }

        return title ? `${title} - ${site.name}` : site.name;
    },
    layout: (name) => {
        switch (true) {
            case name === 'welcome':
            case name.startsWith('site/'):
                return null;
            case name.startsWith('auth/'):
                return AuthLayout;
            case name.startsWith('settings/'):
                return [AppLayout, SettingsLayout];
            default:
                return AppLayout;
        }
    },
    strictMode: true,
    withApp(app) {
        return (
            <TooltipProvider delayDuration={0}>
                {app}
                <Toaster />
            </TooltipProvider>
        );
    },
    progress: {
        color: '#d4af37',
    },
});

// This will set light / dark mode on load...
initializeTheme();
