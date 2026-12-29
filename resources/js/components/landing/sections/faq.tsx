import {
    Accordion,
    AccordionContent,
    AccordionItem,
    AccordionTrigger,
} from '@/components/ui/accordion';
import faq from '@/content/landing/faq.json';
import { contactHref } from '@/content/landing/site';
import { Container, SectionHeading } from '../section';

const half = Math.ceil(faq.length / 2);
const columns = [faq.slice(0, half), faq.slice(half)];

export function Faq() {
    return (
        <section
            id="resources"
            aria-labelledby="faq-heading"
            className="border-t border-line"
        >
            <Container className="py-24 sm:py-32">
                <div className="xl:flex xl:items-end xl:justify-between">
                    <SectionHeading
                        id="faq-heading"
                        title="Payroll questions"
                    />
                    <p className="mt-5 text-lg text-ink-soft 2xl:text-xl">
                        For anything else,{' '}
                        <a
                            href={contactHref}
                            className="font-medium text-ink underline decoration-gold-ink underline-offset-4 hover:decoration-2"
                        >
                            email us
                        </a>
                        .
                    </p>
                </div>
                <Accordion
                    type="single"
                    collapsible
                    defaultValue={faq[0].question}
                    className="mt-14 grid gap-x-16 xl:grid-cols-2"
                >
                    {columns.map((column) => (
                        <div
                            key={column[0].question}
                            className="border-t border-line"
                        >
                            {column.map(({ question, answer }) => (
                                <AccordionItem
                                    key={question}
                                    value={question}
                                    className="last:border-b"
                                >
                                    <AccordionTrigger className="py-6 text-lg font-semibold tracking-[-0.02em] hover:text-gold-ink hover:no-underline sm:text-xl [&>svg]:size-5 [&>svg]:translate-y-1">
                                        {question}
                                    </AccordionTrigger>
                                    <AccordionContent className="max-w-[72ch] pr-8 pb-7 text-[17px] leading-relaxed text-ink-soft">
                                        {answer}
                                    </AccordionContent>
                                </AccordionItem>
                            ))}
                        </div>
                    ))}
                </Accordion>
            </Container>
        </section>
    );
}
