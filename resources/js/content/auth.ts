import type { Plan } from '@/content/landing/marketing';
import { plans } from '@/content/landing/marketing';

/** New accounts start on this plan. Name and price come from the plan list. */
export const trialPlan: Plan =
    plans.find(({ name }) => name === 'Professional') ?? plans[0];

export const trialTerms = `${trialPlan.name} is free for 1 month, then ${trialPlan.price} ${trialPlan.unit}. No card needed to start.`;
