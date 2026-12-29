import { Link, usePage } from '@inertiajs/react';
import {
    CalendarOff,
    ClipboardCheck,
    Download,
    House,
    LogOut,
    Moon,
    Palette,
    ReceiptText,
    ShieldCheck,
    Sun,
    UserRound,
} from 'lucide-react';
import type { ReactNode } from 'react';
import { EmployeePhoto } from '@/components/employees/employee-photo';
import { GuideButton } from '@/components/guide/guide-button';
import { KinsenaMark } from '@/components/landing/logo';
import {
    InstallBar,
    PortalAppHead,
    useInstallApp,
} from '@/components/portal/install-app';
import { Button } from '@/components/ui/button';
import {
    DropdownMenu,
    DropdownMenuContent,
    DropdownMenuItem,
    DropdownMenuLabel,
    DropdownMenuSeparator,
    DropdownMenuTrigger,
} from '@/components/ui/dropdown-menu';
import { useAppearance } from '@/hooks/use-appearance';
import { useCurrentUrl } from '@/hooks/use-current-url';
import { cn } from '@/lib/utils';
import { logout } from '@/routes';
import { edit as appearance } from '@/routes/appearance';
import { attendance, dashboard } from '@/routes/portal';
import { index as leave } from '@/routes/portal/leave';
import { index as payslips } from '@/routes/portal/payslips';
import { edit as profile } from '@/routes/portal/profile';
import { edit as security } from '@/routes/security';

const items = [
    { title: 'Home', href: dashboard(), icon: House },
    { title: 'Payslips', href: payslips(), icon: ReceiptText },
    { title: 'Attendance', href: attendance(), icon: ClipboardCheck },
    { title: 'Leave', href: leave(), icon: CalendarOff },
    { title: 'Profile', href: profile(), icon: UserRound },
];

/** The employee portal: links on top, or at the bottom of a phone. */
export default function PortalLayout({ children }: { children: ReactNode }) {
    const { company, portalUser } = usePage().props;
    const { isCurrentUrl, isCurrentOrParentUrl } = useCurrentUrl();
    const app = useInstallApp();
    const isCurrent = (item: (typeof items)[number]) =>
        item.title === 'Home'
            ? isCurrentUrl(item.href)
            : isCurrentOrParentUrl(item.href);

    return (
        <div className="flex min-h-svh flex-col bg-background">
            <PortalAppHead />
            <header className="sticky top-0 z-20 flex h-14 items-center gap-6 border-b bg-background px-4 md:px-6">
                <Link
                    href={dashboard()}
                    className="flex min-w-0 items-center gap-2.5 rounded outline-none focus-visible:ring-2 focus-visible:ring-ring"
                >
                    <KinsenaMark className="size-7 shrink-0" />
                    <span className="truncate font-semibold tracking-tight">
                        {company?.name}
                    </span>
                </Link>
                <nav
                    aria-label="Portal"
                    className="hidden h-full gap-1 md:flex"
                >
                    {items.map((item) => (
                        <Link
                            key={item.title}
                            href={item.href}
                            aria-current={isCurrent(item) ? 'page' : undefined}
                            className={cn(
                                'flex items-center border-b-2 border-transparent px-3 pt-0.5 text-sm outline-none hover:text-foreground focus-visible:ring-2 focus-visible:ring-ring focus-visible:ring-inset',
                                isCurrent(item)
                                    ? 'border-mark font-medium'
                                    : 'text-muted-foreground',
                            )}
                        >
                            {item.title}
                        </Link>
                    ))}
                </nav>
                <div className="ml-auto flex items-center gap-1">
                    <GuideButton />
                    <ThemeButton />
                    <AccountMenu
                        name={portalUser?.name ?? ''}
                        photoUrl={portalUser?.photo_url ?? null}
                        onInstall={app.canInstall ? app.install : undefined}
                    />
                </div>
            </header>
            <InstallBar app={app} />
            <main className="flex flex-1 flex-col pb-20 md:pb-0">
                {children}
            </main>
            <nav
                aria-label="Portal"
                className="fixed inset-x-0 bottom-0 z-20 flex border-t bg-background pb-[env(safe-area-inset-bottom)] md:hidden"
            >
                {items.map((item) => (
                    <Link
                        key={item.title}
                        href={item.href}
                        aria-current={isCurrent(item) ? 'page' : undefined}
                        className={cn(
                            'grid h-16 flex-1 place-content-center justify-items-center gap-1 text-xs outline-none focus-visible:ring-2 focus-visible:ring-ring focus-visible:ring-inset',
                            isCurrent(item)
                                ? 'font-medium text-gold-ink'
                                : 'text-muted-foreground',
                        )}
                    >
                        <item.icon className="size-5" aria-hidden="true" />
                        {item.title}
                    </Link>
                ))}
            </nav>
        </div>
    );
}

function ThemeButton() {
    const { resolvedAppearance, updateAppearance } = useAppearance();
    const isDark = resolvedAppearance === 'dark';
    const Icon = isDark ? Sun : Moon;

    return (
        <Button
            type="button"
            variant="ghost"
            size="icon"
            onClick={() => updateAppearance(isDark ? 'light' : 'dark')}
            aria-label={isDark ? 'Switch to light mode' : 'Switch to dark mode'}
        >
            <Icon />
        </Button>
    );
}

function AccountMenu({
    name,
    photoUrl,
    onInstall,
}: {
    name: string;
    photoUrl: string | null;
    onInstall?: () => void;
}) {
    return (
        <DropdownMenu>
            <DropdownMenuTrigger asChild>
                <Button
                    type="button"
                    variant="ghost"
                    size="icon"
                    className="rounded-full"
                    aria-label="Account"
                >
                    <EmployeePhoto name={name} url={photoUrl} />
                </Button>
            </DropdownMenuTrigger>
            <DropdownMenuContent align="end" className="min-w-56">
                <DropdownMenuLabel className="wrap-anywhere">
                    {name}
                </DropdownMenuLabel>
                <DropdownMenuSeparator />
                <DropdownMenuItem asChild>
                    <Link href={security()} className="w-full cursor-pointer">
                        <ShieldCheck className="mr-2" />
                        Password and security
                    </Link>
                </DropdownMenuItem>
                <DropdownMenuItem asChild>
                    <Link href={appearance()} className="w-full cursor-pointer">
                        <Palette className="mr-2" />
                        Appearance
                    </Link>
                </DropdownMenuItem>
                {onInstall && (
                    <DropdownMenuItem
                        onSelect={onInstall}
                        className="cursor-pointer"
                    >
                        <Download className="mr-2" />
                        Install app
                    </DropdownMenuItem>
                )}
                <DropdownMenuSeparator />
                <DropdownMenuItem asChild>
                    <Link
                        href={logout()}
                        as="button"
                        className="w-full cursor-pointer"
                    >
                        <LogOut className="mr-2" />
                        Log out
                    </Link>
                </DropdownMenuItem>
            </DropdownMenuContent>
        </DropdownMenu>
    );
}
