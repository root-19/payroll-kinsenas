import { FacebookIcon, GithubIcon, LinkedinIcon } from 'lucide-react';
import { contactHref, navigation, site } from '@/content/landing/site';
import { careers, home, privacy, terms } from '@/routes';
import { KinsenaMark, Logo } from './logo';
import { Container } from './section';

const company = [
    { label: 'About', href: `${home.url()}#about` },
    { label: 'Careers', href: careers.url() },
    { label: 'Contact', href: contactHref },
];

const legal = [
    { label: 'Privacy Policy', href: privacy.url() },
    { label: 'Terms', href: terms.url() },
];

const social = [
    { label: 'Facebook', href: site.social.facebook, icon: FacebookIcon },
    { label: 'LinkedIn', href: site.social.linkedin, icon: LinkedinIcon },
    { label: 'GitHub', href: site.social.github, icon: GithubIcon },
];

const linkClass =
    'inline-flex min-h-8 items-center gap-2.5 text-[15px] text-ink-soft transition-colors hover:text-ink';

function LinkColumn({
    title,
    links,
}: {
    title: string;
    links: { label: string; href: string }[];
}) {
    return (
        <nav aria-label={title}>
            <p className="font-semibold">{title}</p>
            <ul className="mt-3 space-y-1">
                {links.map(({ label, href }) => (
                    <li key={label}>
                        <a href={href} className={linkClass}>
                            {label}
                        </a>
                    </li>
                ))}
            </ul>
        </nav>
    );
}

export function SiteFooter() {
    return (
        <footer className="border-t border-line">
            <Container className="py-16 sm:py-20">
                <section
                    id="about"
                    aria-labelledby="about-heading"
                    className="grid items-center gap-8 border-b border-line pb-16 sm:grid-cols-[auto_1fr] sm:gap-12 sm:pb-20 xl:gap-20"
                >
                    <KinsenaMark className="size-24 sm:size-32" />
                    <div className="grid items-center gap-x-16 gap-y-4 xl:grid-cols-[1fr_1.1fr]">
                        <h2
                            id="about-heading"
                            className="text-3xl font-medium tracking-[-0.04em] sm:text-4xl xl:text-6xl"
                        >
                            Named after payday
                        </h2>
                        <p className="max-w-[62ch] text-lg leading-relaxed text-ink-soft 2xl:text-xl 2xl:leading-relaxed">
                            In the Philippines, <i lang="fil">kinsenas</i> is
                            the mid-month payday. The two halves of our mark are
                            the two cut-offs in a month. We are building Kinsena
                            for the HR and payroll teams who prepare both.
                        </p>
                    </div>
                </section>

                <div className="mt-14 grid grid-cols-2 gap-10 lg:grid-cols-[1.6fr_1fr_1fr_1fr_1fr]">
                    <div className="col-span-2 lg:col-span-1">
                        <Logo />
                        <p className="mt-4 max-w-xs text-[15px] leading-relaxed text-ink-soft">
                            {site.shortDescription}
                        </p>
                    </div>
                    <LinkColumn
                        title="Product"
                        links={navigation
                            .slice(0, 4)
                            .map(({ label, hash }) => ({
                                label,
                                href: `${home.url()}${hash}`,
                            }))}
                    />
                    <LinkColumn title="Company" links={company} />
                    <LinkColumn title="Legal" links={legal} />
                    <nav aria-label="Social">
                        <p className="font-semibold">Follow</p>
                        <ul className="mt-3 space-y-1">
                            {social.map(({ label, href, icon: Icon }) => (
                                <li key={label}>
                                    <a
                                        href={href}
                                        target="_blank"
                                        rel="noreferrer"
                                        className={linkClass}
                                    >
                                        <Icon
                                            className="size-4"
                                            aria-hidden="true"
                                        />
                                        {label}
                                    </a>
                                </li>
                            ))}
                        </ul>
                    </nav>
                </div>

                <p className="mt-14 text-sm text-ink-soft">
                    © {new Date().getFullYear()} {site.name}. All rights
                    reserved.
                </p>
            </Container>
        </footer>
    );
}
