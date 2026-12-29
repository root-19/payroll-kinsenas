import { MoonIcon, SunIcon } from 'lucide-react';
import { TrialPanel } from '@/components/auth/trial-panel';
import { Logo } from '@/components/landing/logo';
import { useLandingTheme } from '@/hooks/use-landing-theme';
import { cn } from '@/lib/utils';
import { home } from '@/routes';
import type { AuthLayoutProps } from '@/types';

function ThemeToggle() {
    const { theme, toggleTheme } = useLandingTheme();
    const Icon = theme === 'dark' ? SunIcon : MoonIcon;

    return (
        <button
            type="button"
            onClick={toggleTheme}
            className="grid size-10 place-items-center rounded-full border border-line text-ink transition-colors hover:border-ink/40 hover:bg-ink/5"
            aria-label={
                theme === 'dark'
                    ? 'Switch to light theme'
                    : 'Switch to dark theme'
            }
        >
            <Icon className="size-[18px]" aria-hidden="true" />
        </button>
    );
}

/** A centered form. Register also shows the trial terms beside it. */
export default function AuthProductLayout({
    children,
    title,
    description,
    panel,
}: AuthLayoutProps) {
    return (
        <div
            className={cn(
                'landing auth grid min-h-svh antialiased',
                panel === 'trial' && 'lg:grid-cols-2',
            )}
        >
            <div className="flex min-w-0 flex-col px-5 sm:px-8 lg:px-12 2xl:px-20">
                <header className="flex h-[4.5rem] shrink-0 items-center justify-between">
                    {/* A full page load gives the landing page its own head. */}
                    <a
                        href={home.url()}
                        aria-label="Kinsena home"
                        className="flex items-center"
                    >
                        <Logo />
                    </a>
                    <ThemeToggle />
                </header>
                <main
                    className={cn(
                        'mx-auto flex w-full flex-1 flex-col justify-center pt-8 pb-14',
                        panel === 'trial'
                            ? 'max-w-[36rem] lg:max-w-none'
                            : 'max-w-[30rem]',
                    )}
                >
                    <h1 className="text-4xl leading-[1.05] font-medium tracking-[-0.045em] sm:text-5xl 2xl:text-[3.5rem]">
                        {title}
                    </h1>
                    {description && (
                        <p className="mt-4 mb-9 text-[17px] leading-relaxed text-ink-soft">
                            {description}
                        </p>
                    )}
                    {children}
                </main>
            </div>
            {panel === 'trial' && (
                <aside
                    aria-label="About Kinsena"
                    className="hidden min-w-0 items-center border-l border-line bg-panel px-10 py-12 lg:flex 2xl:px-20"
                >
                    <TrialPanel />
                </aside>
            )}
        </div>
    );
}
