import { MenuIcon, MoonIcon, SunIcon } from 'lucide-react';
import type { MouseEvent } from 'react';
import { useEffect, useRef, useState } from 'react';
import {
    Sheet,
    SheetContent,
    SheetDescription,
    SheetTitle,
    SheetTrigger,
} from '@/components/ui/sheet';
import { navigation } from '@/content/landing/site';
import { useLandingTheme } from '@/hooks/use-landing-theme';
import { cn } from '@/lib/utils';
import { home } from '@/routes';
import { LoginLink, TrialCta } from './cta';
import { Logo } from './logo';
import { Container } from './section';

const iconButton =
    'grid size-10 place-items-center rounded-full border border-line text-ink transition-colors hover:border-ink/40 hover:bg-ink/5';

function ThemeToggle() {
    const { theme, toggleTheme } = useLandingTheme();

    return (
        <button
            type="button"
            onClick={toggleTheme}
            className={iconButton}
            aria-label={
                theme === 'dark'
                    ? 'Switch to light theme'
                    : 'Switch to dark theme'
            }
        >
            {theme === 'dark' ? (
                <SunIcon className="size-[18px]" aria-hidden="true" />
            ) : (
                <MoonIcon className="size-[18px]" aria-hidden="true" />
            )}
        </button>
    );
}

function MobileMenu() {
    const [open, setOpen] = useState(false);
    const pendingSection = useRef<Element | null>(null);

    // The page cannot scroll while the sheet is open, so section links on this
    // page close the sheet first and scroll once it has gone.
    const handleSectionClick = (event: MouseEvent, hash: string) => {
        const section = document.querySelector(hash);

        if (section) {
            event.preventDefault();
            pendingSection.current = section;
            window.history.replaceState(window.history.state, '', hash);
        }

        setOpen(false);
    };

    const handleCloseAutoFocus = (event: Event) => {
        if (pendingSection.current) {
            event.preventDefault();
            pendingSection.current.scrollIntoView();
            pendingSection.current = null;
        }
    };

    return (
        <Sheet open={open} onOpenChange={setOpen}>
            <SheetTrigger
                className={cn(iconButton, 'lg:hidden')}
                aria-label="Open menu"
            >
                <MenuIcon className="size-5" aria-hidden="true" />
            </SheetTrigger>
            <SheetContent
                side="right"
                onCloseAutoFocus={handleCloseAutoFocus}
                className="landing w-full border-line p-6 sm:max-w-sm [&>button]:top-6 [&>button]:right-6 [&>button]:grid [&>button]:size-10 [&>button]:place-items-center [&>button]:rounded-full"
            >
                <SheetTitle className="flex h-10 items-center">
                    <Logo />
                </SheetTitle>
                <SheetDescription className="sr-only">
                    Site sections and account links
                </SheetDescription>
                <nav aria-label="Mobile" className="mt-4">
                    <ul>
                        {navigation.map(({ label, hash }) => (
                            <li key={hash} className="border-b border-line">
                                <a
                                    href={`${home.url()}${hash}`}
                                    onClick={(event) =>
                                        handleSectionClick(event, hash)
                                    }
                                    className="block py-4 text-2xl font-medium tracking-[-0.03em]"
                                >
                                    {label}
                                </a>
                            </li>
                        ))}
                    </ul>
                </nav>
                <div className="mt-auto flex flex-col gap-4">
                    <TrialCta label="Get Started" />
                    <LoginLink className="py-2 text-center text-base" />
                </div>
            </SheetContent>
        </Sheet>
    );
}

export function SiteNav() {
    const [scrolled, setScrolled] = useState(false);

    useEffect(() => {
        const update = () => setScrolled(window.scrollY > 12);
        update();
        window.addEventListener('scroll', update, { passive: true });

        return () => window.removeEventListener('scroll', update);
    }, []);

    return (
        <header
            className={cn(
                'sticky top-0 z-40 border-b transition-[background-color,border-color] duration-300',
                scrolled
                    ? 'border-line bg-canvas/75 backdrop-blur-xl'
                    : 'border-transparent bg-canvas',
            )}
        >
            <Container className="flex h-[4.5rem] items-center gap-8 2xl:gap-12">
                <a
                    href={home.url()}
                    aria-label="Kinsena home"
                    className="flex items-center"
                >
                    <Logo />
                </a>
                <nav aria-label="Main" className="hidden lg:block">
                    <ul className="flex items-center gap-7">
                        {navigation.map(({ label, hash }) => (
                            <li key={hash}>
                                <a
                                    href={`${home.url()}${hash}`}
                                    className="flex h-10 items-center text-[15px] font-medium text-ink-soft transition-colors hover:text-ink"
                                >
                                    {label}
                                </a>
                            </li>
                        ))}
                    </ul>
                </nav>
                <div className="ml-auto flex items-center gap-3">
                    <ThemeToggle />
                    <LoginLink className="hidden h-10 items-center px-2 text-[15px] sm:flex" />
                    <TrialCta
                        label="Get Started"
                        compact
                        className="hidden sm:inline-flex"
                    />
                    <MobileMenu />
                </div>
            </Container>
        </header>
    );
}
