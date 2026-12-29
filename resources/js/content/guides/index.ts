import owner from '@/content/guides/owner.json';
import pages from '@/content/guides/pages.json';
import portal from '@/content/guides/portal.json';
import type { Guide } from '@/content/guides/types';

export const guidesFor = (isEmployee: boolean): Guide[] =>
    isEmployee ? portal : owner;

export const pageName = (page: string): string =>
    (pages as Record<string, { name: string }>)[page]?.name ?? 'that page';
