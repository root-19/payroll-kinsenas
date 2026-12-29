import siteConfig from './site.json';

/**
 * Brand, contact and social links. The values live in site.json because the
 * Blade head partial (resources/views/partials/landing-head.blade.php) reads
 * the same file.
 *
 * PLACEHOLDERS to replace before launch: contactEmail uses the reserved
 * .example domain, and the social links point at each network's home
 * page rather than a real Kinsena profile.
 */
export const site = siteConfig;

const mailto = (address: string, subject: string): string =>
    `mailto:${address}?subject=${encodeURIComponent(subject)}`;

export const contactHref = mailto(site.contactEmail, 'Kinsena enquiry');

export const navigation = [
    { label: 'Features', hash: '#features' },
    { label: 'Solutions', hash: '#solutions' },
    { label: 'Pricing', hash: '#pricing' },
    { label: 'Resources', hash: '#resources' },
    { label: 'About', hash: '#about' },
    { label: 'Contact', hash: '#contact' },
] as const;
