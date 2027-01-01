import { Head } from '@inertiajs/react';
import { LandingLayout } from '@/components/landing/landing-layout';
import { Faq } from '@/components/landing/sections/faq';
import { Features } from '@/components/landing/sections/features';
import { FinalCta } from '@/components/landing/sections/final-cta';
import { Hero } from '@/components/landing/sections/hero';
import { HowItWorks } from '@/components/landing/sections/how-it-works';
import { Pricing } from '@/components/landing/sections/pricing';
import { site } from '@/content/landing/site';

/**
 * Public landing page. Description, Open Graph and JSON-LD are printed by
 * resources/views/partials/landing-head.blade.php.
 */
export default function Welcome() {
    return (
        <LandingLayout>
            <Head title={site.title} />
            <Hero />
            <Features />
            <HowItWorks />
            <Pricing />
            <Faq />
            <FinalCta />
        </LandingLayout>
    );
}
