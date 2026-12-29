import { Head } from '@inertiajs/react';
import { Cta } from '@/components/landing/cta';
import { LandingLayout } from '@/components/landing/landing-layout';
import { Container } from '@/components/landing/section';
import { contactHref, site } from '@/content/landing/site';
import { home } from '@/routes';

/** Holding page for Careers, Privacy Policy and Terms. Not indexed. */
export default function Unpublished({ title }: { title: string }) {
    return (
        <LandingLayout>
            <Head title={`${title} | ${site.name}`} />
            <Container className="flex min-h-[60vh] flex-col items-start justify-center py-24">
                <h1 className="text-5xl font-medium tracking-[-0.045em] sm:text-6xl">
                    {title}
                </h1>
                <p className="mt-6 max-w-xl text-lg leading-relaxed text-ink-soft">
                    This page has not been published yet. Email us if you need
                    this information now.
                </p>
                <div className="mt-9 flex flex-wrap gap-3">
                    <Cta href={contactHref}>Email Us</Cta>
                    <Cta href={home.url()} tone="outline">
                        Back to Home
                    </Cta>
                </div>
            </Container>
        </LandingLayout>
    );
}
