import { StarIcon } from 'lucide-react';
import { Avatar, AvatarFallback } from '@/components/ui/avatar';
import { testimonials } from '@/content/landing/marketing';
import { cn } from '@/lib/utils';
import { Reveal } from '../reveal';
import { Container, SectionHeading } from '../section';

function Stars({ rating }: { rating: number }) {
    return (
        <div
            role="img"
            aria-label={`${rating} out of 5 stars`}
            className="flex gap-1"
        >
            {[1, 2, 3, 4, 5].map((star) => (
                <StarIcon
                    key={star}
                    aria-hidden="true"
                    className={cn(
                        'size-[18px]',
                        star <= rating ? 'fill-mark text-mark' : 'text-ink/40',
                    )}
                />
            ))}
        </div>
    );
}

export function Testimonials() {
    return (
        <section
            aria-labelledby="testimonials-heading"
            className="border-t border-line"
        >
            <Container className="py-24 sm:py-32">
                <SectionHeading
                    id="testimonials-heading"
                    title="What payroll teams say"
                />
                <Reveal className="mt-14 grid gap-5 lg:grid-cols-2 min-[87.5rem]:grid-cols-[1.7fr_1fr_1fr]">
                    {testimonials.map(
                        ({ quote, name, role, company, rating }, index) => (
                            <figure
                                key={name}
                                className={cn(
                                    'flex flex-col rounded-3xl border border-line bg-panel p-7 transition-colors duration-300 hover:border-ink/30 sm:p-9',
                                    index === 0 &&
                                        'lg:p-12 lg:max-[87.49rem]:col-span-2',
                                )}
                            >
                                <Stars rating={rating} />
                                <blockquote
                                    className={cn(
                                        'mt-6 mb-9 tracking-[-0.02em]',
                                        index === 0
                                            ? 'text-2xl leading-snug font-medium tracking-[-0.03em] text-balance sm:max-w-5xl sm:text-4xl sm:leading-[1.22]'
                                            : 'text-lg leading-relaxed 2xl:text-xl 2xl:leading-relaxed',
                                    )}
                                >
                                    “{quote}”
                                </blockquote>
                                <figcaption className="mt-auto flex items-center gap-3.5">
                                    <Avatar className="size-11">
                                        <AvatarFallback className="bg-ink/10 text-sm font-semibold">
                                            {name
                                                .split(' ')
                                                .map((part) => part[0])
                                                .join('')}
                                        </AvatarFallback>
                                    </Avatar>
                                    <span>
                                        <span className="block font-semibold">
                                            {name}
                                        </span>
                                        <span className="block text-[15px] text-ink-soft">
                                            {role}, {company}
                                        </span>
                                    </span>
                                </figcaption>
                            </figure>
                        ),
                    )}
                </Reveal>
            </Container>
        </section>
    );
}
