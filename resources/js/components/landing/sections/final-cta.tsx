import { trialTerms } from '@/content/landing/marketing';
import { contactHref, site } from '@/content/landing/site';
import { TrialCta } from '../cta';
import { Container } from '../section';

/** Black on the gold gradient, in both themes. */
export function FinalCta() {
    return (
        <section
            id="contact"
            aria-labelledby="contact-heading"
            className="bg-gold bg-[linear-gradient(var(--k-gold-angle),var(--k-gold-from),var(--k-gold-via)_50%,var(--k-gold-to))] text-[#0b0b0b]"
        >
            <Container className="flex flex-col gap-10 py-20 sm:py-28 min-[68.75rem]:flex-row min-[68.75rem]:items-end min-[68.75rem]:justify-between">
                <h2
                    id="contact-heading"
                    className="max-w-[18ch] text-[2.75rem] leading-[1] font-medium tracking-[-0.05em] sm:text-7xl min-[68.75rem]:text-[clamp(4.5rem,6.4vw,7.5rem)]"
                >
                    Run your next{' '}
                    <span className="whitespace-nowrap">cut-off</span> in
                    Kinsena.
                </h2>
                <div className="shrink-0 min-[68.75rem]:pb-3">
                    <TrialCta
                        tone="dark"
                        className="h-14 w-full px-9 text-base sm:w-auto"
                    />
                    <p className="mt-4 max-w-[40ch] text-[15px] font-medium">
                        {trialTerms}
                    </p>
                    <p className="mt-4">
                        Questions first? Write to{' '}
                        <a
                            href={contactHref}
                            className="font-semibold underline underline-offset-4 hover:decoration-2 focus-visible:outline-[#0b0b0b]"
                        >
                            {site.contactEmail}
                        </a>
                    </p>
                </div>
            </Container>
        </section>
    );
}
