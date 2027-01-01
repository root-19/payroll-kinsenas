import { usePage } from '@inertiajs/react';
import type { ComponentProps } from 'react';
import { Button } from '@/components/ui/button';
import { contactHref } from '@/content/landing/site';
import { cn } from '@/lib/utils';
import { dashboard, login, register } from '@/routes';

type CtaProps = Omit<ComponentProps<'a'>, 'href'> & {
    href: string;
    /** `dark` is for the gold band, where a gold button would vanish. */
    tone?: 'gold' | 'outline' | 'dark';
    compact?: boolean;
};

/**
 * Links into the app are plain anchors on purpose: a full page load gives the
 * auth pages their own fonts, favicon and head tags.
 */
export function Cta({
    tone = 'gold',
    compact = false,
    className,
    ...props
}: CtaProps) {
    return (
        <Button
            asChild
            className={cn(
                'rounded-full font-semibold transition-[background-color,border-color,transform] duration-200 active:translate-y-px',
                compact ? 'h-10 px-5' : 'h-12 px-7 text-[15px]',
                tone === 'gold' && 'gold-fill text-[#0b0b0b]',
                tone === 'outline' &&
                    'border border-line bg-transparent text-ink shadow-none hover:border-ink/40 hover:bg-ink/5',
                tone === 'dark' &&
                    'bg-[#0b0b0b] text-white hover:bg-[#2a2a2a] focus-visible:outline-[#0b0b0b]',
                className,
            )}
        >
            <a {...props} />
        </Button>
    );
}

/** Sign-up for visitors; the dashboard for people already signed in. */
export function TrialCta({
    label = 'Start free',
    ...props
}: Omit<CtaProps, 'href'> & { label?: string }) {
    const { auth } = usePage().props;

    return (
        <Cta href={auth.user ? dashboard.url() : register.url()} {...props}>
            {auth.user ? 'Go to Dashboard' : label}
        </Cta>
    );
}

export function ContactCta({
    label,
    ...props
}: Omit<CtaProps, 'href'> & { label: string }) {
    return (
        <Cta href={contactHref} tone="outline" {...props}>
            {label}
        </Cta>
    );
}

export function LoginLink({ className }: { className?: string }) {
    const { auth } = usePage().props;

    if (auth.user) {
        return null;
    }

    return (
        <a
            href={login.url()}
            className={cn(
                'text-sm font-medium text-ink-soft transition-colors hover:text-ink',
                className,
            )}
        >
            Log in
        </a>
    );
}
