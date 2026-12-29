import { domAnimation, LazyMotion, MotionConfig } from 'framer-motion';
import type { ReactNode } from 'react';
import { SiteFooter } from './site-footer';
import { SiteNav } from './site-nav';

export function LandingLayout({ children }: { children: ReactNode }) {
    return (
        <LazyMotion features={domAnimation} strict>
            <MotionConfig reducedMotion="user">
                <div className="landing min-h-screen overflow-x-clip antialiased">
                    <a
                        href="#main"
                        className="sr-only z-[60] rounded-full gold-fill px-5 py-3 font-semibold text-[#0b0b0b] focus:not-sr-only focus:fixed focus:top-3 focus:left-3"
                    >
                        Skip to content
                    </a>
                    <SiteNav />
                    <main id="main">{children}</main>
                    <SiteFooter />
                </div>
            </MotionConfig>
        </LazyMotion>
    );
}
