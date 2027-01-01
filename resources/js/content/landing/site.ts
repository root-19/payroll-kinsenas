import siteConfig from './site.json';

/**
 * Brand and contact details. The values live in site.json because the Blade
 * head partial (resources/views/partials/landing-head.blade.php) reads the
 * same file.
 *
 * PLACEHOLDER to replace before launch: contactEmail uses the reserved
 * .example domain.
 */
export const site = siteConfig;

const mailto = (address: string, subject: string): string =>
    `mailto:${address}?subject=${encodeURIComponent(subject)}`;

export const contactHref = mailto(site.contactEmail, 'Kinsena enquiry');

export const navigation = [
    { label: 'Features', hash: '#features' },
    { label: 'How it works', hash: '#how-it-works' },
    { label: 'Pricing', hash: '#pricing' },
    { label: 'FAQ', hash: '#faq' },
] as const;
