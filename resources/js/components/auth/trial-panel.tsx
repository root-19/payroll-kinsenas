import { usePage } from '@inertiajs/react';
import { CheckIcon } from 'lucide-react';
import { trialPlan } from '@/content/auth';

/** What signing up gives, in words only. */
export function TrialPanel() {
    const { trialEndsOn } = usePage<{ trialEndsOn?: string }>().props;

    const terms = [
        {
            when: 'Today',
            what: `${trialPlan.name} is switched on for your account.`,
        },
        {
            when: trialEndsOn ?? 'After 1 month',
            what: 'The free month ends. No card is asked for, so nothing is charged.',
        },
        {
            when: 'After that',
            what: `${trialPlan.name} is ${trialPlan.price} ${trialPlan.unit} if you keep it.`,
        },
    ];

    return (
        <div className="w-full">
            <h2 className="text-4xl leading-[1.04] font-medium tracking-[-0.045em] xl:text-5xl 2xl:text-[4.25rem]">
                {trialPlan.name},{' '}
                <span className="gold-text">free for 1 month</span>
            </h2>
            <dl className="mt-10 border-b border-line 2xl:mt-14">
                {terms.map(({ when, what }) => (
                    <div
                        key={when}
                        className="grid gap-x-8 gap-y-1 border-t border-line py-5 xl:grid-cols-[11rem_minmax(0,1fr)] 2xl:grid-cols-[14rem_minmax(0,1fr)] 2xl:py-6"
                    >
                        <dt className="font-semibold tracking-[-0.01em] 2xl:text-lg">
                            {when}
                        </dt>
                        <dd className="leading-relaxed text-ink-soft 2xl:text-lg 2xl:leading-relaxed">
                            {what}
                        </dd>
                    </div>
                ))}
            </dl>
            <h3 className="mt-10 font-semibold 2xl:mt-12 2xl:text-lg">
                {trialPlan.name} includes
            </h3>
            <ul className="mt-5 grid gap-x-8 gap-y-3.5 xl:grid-cols-2">
                {trialPlan.includes.map((item) => (
                    <li key={item} className="flex gap-3">
                        <CheckIcon
                            className="mt-[3px] size-[18px] shrink-0 text-gold-ink"
                            aria-hidden="true"
                        />
                        {item}
                    </li>
                ))}
            </ul>
        </div>
    );
}
