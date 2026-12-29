import { trustedBy } from '@/content/landing/marketing';
import { Container } from '../section';

/** Each placeholder wordmark gets its own typographic treatment. */
const wordmarkStyles = [
    'font-extrabold tracking-[-0.04em]',
    'font-semibold uppercase tracking-[0.14em] text-[0.8em]',
    'font-light tracking-[-0.03em]',
    'font-extrabold uppercase tracking-[-0.02em] text-[0.9em]',
    'font-semibold tracking-[-0.02em] italic',
    'font-medium tracking-[0.01em]',
];

export function TrustedBy() {
    return (
        <section
            aria-labelledby="trusted-heading"
            className="border-y border-line"
        >
            <Container className="flex flex-col gap-8 py-12 lg:flex-row lg:items-center lg:gap-14">
                <h2
                    id="trusted-heading"
                    className="shrink-0 text-base font-medium text-ink-soft"
                >
                    Trusted by
                </h2>
                <ul className="grid flex-1 grid-cols-2 items-center gap-x-8 gap-y-7 text-lg text-ink-soft sm:grid-cols-3 xl:flex xl:justify-between 2xl:text-2xl">
                    {trustedBy.map((name, index) => (
                        <li key={name} className={wordmarkStyles[index]}>
                            {name}
                        </li>
                    ))}
                </ul>
            </Container>
        </section>
    );
}
