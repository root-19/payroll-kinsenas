import { trialTerms } from '@/content/landing/marketing';
import { contactHref, site } from '@/content/landing/site';
import { TrialCta } from '../cta';

import { Container } from '../section';

export function FinalCta() {
    return (
        <section
            id="contact"
            aria-labelledby="contact-heading"
            className="border-t border-line"
        >
            <Container className="flex flex-col gap-12 py-28 sm:py-36 min-[68.75rem]:flex-row min-[68.75rem]:items-end min-[68.75rem]:justify-between">
                <h2
                    id="contact-heading"
                    className="text-5xl leading-[1] font-medium tracking-[-0.055em] sm:text-7xl min-[68.75rem]:text-[clamp(5rem,7.4vw,8.75rem)]"
                >
                    Ready to Modernize Your HR?
                </h2>
                <div className="shrink-0 min-[68.75rem]:pb-3">
                    <TrialCta className="h-14 w-full px-9 text-base sm:w-auto" />
                    <p className="mt-4 max-w-[40ch] text-[15px] text-ink-soft">
                        {trialTerms}
                    </p>
                    <p className="mt-5 text-ink-soft">
                        Or write to{' '}
                        <a
                            href={contactHref}
                            className="font-medium text-ink underline decoration-gold-ink underline-offset-4 hover:decoration-2"
                        >
                            {site.contactEmail}
                        </a>
                    </p>
                </div>
            </Container>
        </section>
    );
}
