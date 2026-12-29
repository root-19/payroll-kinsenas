import { Head } from '@inertiajs/react';
import { LandingLayout } from '@/components/landing/landing-layout';
import { AiFeatures } from '@/components/landing/sections/ai-features';
import { Comparison } from '@/components/landing/sections/comparison';
import { Faq } from '@/components/landing/sections/faq';
import { Features } from '@/components/landing/sections/features';
import { FinalCta } from '@/components/landing/sections/final-cta';
import { Hero } from '@/components/landing/sections/hero';
import { Pricing } from '@/components/landing/sections/pricing';
import { Testimonials } from '@/components/landing/sections/testimonials';
import { TrustedBy } from '@/components/landing/sections/trusted-by';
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
            <TrustedBy />
            <Features />
            <AiFeatures />
            <Comparison />
            <Pricing />
            <Testimonials />
            <Faq />
            <FinalCta />
        </LandingLayout>
    );
}
