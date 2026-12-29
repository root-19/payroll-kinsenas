import type { Target } from '@/content/guides/types';

const SIDEBAR = '[data-slot="sidebar"]';
const OWN = '.driver-popover, [data-guide]';

const textOf = (element: Element) =>
    (element.textContent ?? '').replace(/\s+/g, ' ').trim();

export const isShown = (element: Element): boolean =>
    element.checkVisibility({ visibilityProperty: true }) &&
    element.getBoundingClientRect().width > 1;

/** Whether an address is the page of a pattern such as "/employees/{id}". */
export function matchesPage(page: string, path: string): boolean {
    const pattern = page
        .split('/')
        .map((part) =>
            part.startsWith('{')
                ? String.raw`\d+`
                : part.replace(/[.*+?^${}()|[\]\\]/g, String.raw`\$&`),
        )
        .join('/');

    return new RegExp(`^${pattern}/?$`).test(path);
}

/** The dialog or side panel on top, leaving out the menu of phones. */
export const openDialog = (): Element | undefined =>
    [
        ...document.querySelectorAll(
            '[role="dialog"][data-state="open"], [role="alertdialog"][data-state="open"]',
        ),
    ]
        .filter((dialog) => !dialog.matches(`${SIDEBAR}, ${OWN}`))
        .at(-1);

export const isMenuOpen = (): boolean =>
    document.querySelector(
        `${SIDEBAR}[data-mobile="true"][data-state="open"]`,
    ) !== null;

/** An open list or dropdown, which the guide must not cover. */
export const isListOpen = (): boolean =>
    document.querySelector(
        '[role="listbox"][data-state="open"], [role="menu"][data-state="open"]',
    ) !== null;

function candidates(target: Target, root: ParentNode): Element[] {
    const all = (selector: string) => [...root.querySelectorAll(selector)];

    if (target.id) {
        return all(`#${CSS.escape(target.id)}`);
    }

    if (target.test) {
        return all(`[data-test="${target.test}"]`);
    }

    if (target.section) {
        return [
            ...all(`section[aria-label="${target.section}"]`),
            ...all('fieldset').filter(
                (group) =>
                    textOf(group.querySelector('legend') ?? group) ===
                    target.section,
            ),
        ];
    }

    if (target.aria) {
        return all(`[aria-label="${target.aria}"]`);
    }

    if (target.heading) {
        return all('h1, h2, h3').filter((heading) =>
            textOf(heading).startsWith(target.heading ?? ''),
        );
    }

    if (target.label) {
        return all('label')
            .filter((label) => textOf(label).startsWith(target.label ?? ''))
            .map((label) => (label as HTMLLabelElement).control ?? label);
    }

    if (target.link) {
        const page = target.link;

        return all('a[href]').filter((link) =>
            matchesPage(page, (link as HTMLAnchorElement).pathname),
        );
    }

    const wanted = target.button ?? '';
    const buttons = all('button, a[href]').filter((button) =>
        textOf(button).startsWith(wanted),
    );

    return [
        ...buttons.filter((button) => textOf(button) === wanted),
        ...buttons,
    ];
}

/** The first visible element for a step, or undefined. */
export function findTarget(
    targets: Target | Target[],
    {
        root = document,
        inMenu = false,
    }: { root?: ParentNode; inMenu?: boolean },
): Element | undefined {
    for (const target of [targets].flat()) {
        const found = candidates(target, root).find(
            (element) =>
                isShown(element) &&
                !element.closest(OWN) &&
                (inMenu || !element.closest(SIDEBAR)),
        );

        if (found) {
            return found;
        }
    }

    return undefined;
}

/** The menu link of a page: the sidebar, or the bar of the portal. */
export function findMenuLink(page: string): Element | undefined {
    return [
        ...document.querySelectorAll(
            `${SIDEBAR} [data-slot="sidebar-content"] a[href], nav[aria-label="Portal"] a[href]`,
        ),
    ].find(
        (link) =>
            (link as HTMLAnchorElement).pathname === page && isShown(link),
    );
}

export const findMenuButton = (): Element | undefined =>
    [...document.querySelectorAll('[data-sidebar="trigger"]')].find(isShown);
