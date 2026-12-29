import { router } from '@inertiajs/react';
import { driver } from 'driver.js';
import 'driver.js/dist/driver.css';
import {
    findMenuButton,
    findMenuLink,
    findTarget,
    isListOpen,
    isMenuOpen,
    matchesPage,
    openDialog,
} from '@/components/guide/find-target';
import { guidesFor, pageName } from '@/content/guides';
import type { Step } from '@/content/guides/types';
import {
    changeProgress,
    getProgress,
    getRunning,
    setRunning,
} from '@/lib/guide-progress';

/** How long an element may take to appear before it counts as missing. */
const GRACE = 1200;
const SETTLE = 90;
/** How long to wait for a page after its link was clicked. */
const OPENING = 20000;
const POPOVER = '.driver-popover';
const FOCUSABLE =
    'a[href], button:not([disabled]), input:not([disabled]), select, textarea, [tabindex="0"]';

type View = {
    element?: Element;
    title: string;
    text: string;
    todo?: string;
    /** The button on the right. Without one there is only Skip. */
    primary?: { label: string; act: () => void };
    /** Moves on without doing the step. */
    skip?: { label: string; act: () => void };
};

type Options = {
    userId: number;
    guideId: string;
    isEmployee: boolean;
    onFinish: (guideId: string) => void;
    onOpenGuide: (guideId: string) => void;
};

const hasId = (page: string) => page.includes('{');
const inPopover = (node: EventTarget | null) =>
    node instanceof Element && node.closest(POPOVER) !== null;

/** A margin to the edge of the screen, and to an element beside it. */
function keepInView(popover: HTMLElement, element: Element): void {
    const box = popover.getBoundingClientRect();
    const target = element.getBoundingClientRect();
    const room = window.innerWidth - box.width - 12;
    const isBeside = box.top < target.bottom && box.bottom > target.top;
    let x = box.left;

    if (isBeside && box.right > target.right + box.width / 2) {
        x = Math.max(x, target.right + 14);
    } else if (isBeside && box.left < target.left - box.width / 2) {
        x = Math.min(x, target.left - box.width - 14);
    }

    x = Math.max(12, Math.min(x, room));

    if (Math.abs(x - box.left) >= 1) {
        popover.style.left = `${x}px`;
        popover.style.right = 'auto';
    }
}

/** Tall parts of a page are pointed at by their heading. */
function pointAt(element: Element): Element {
    return element.getBoundingClientRect().height > window.innerHeight * 0.45
        ? (element.querySelector('h1, h2, h3') ?? element)
        : element;
}

/**
 * Runs one guide on the real pages. It looks at the page after every change
 * and shows the current step where its element is now, so it can follow visits,
 * dialogs and saves. It never presses anything itself.
 */
export function runGuide({
    userId,
    guideId,
    isEmployee,
    onFinish,
    onOpenGuide,
}: Options): () => void {
    const guide = guidesFor(isEmployee).find(({ id }) => id === guideId);
    const running = getRunning(userId);

    if (!guide || !running) {
        return () => {};
    }

    const { steps } = guide;
    const urls = { ...running.urls };
    const tour = driver({
        animate: !window.matchMedia('(prefers-reduced-motion: reduce)').matches,
        duration: 200,
        smoothScroll: false,
        overlayOpacity: 0.35,
        overlayClickBehavior: 'none',
        allowPageInteraction: true,
        allowKeyboardControl: false,
        focus: 'none',
        stagePadding: 5,
        stageRadius: 8,
        popoverOffset: 8,
        onElementMissing: 'stay',
    });

    let index = Math.max(
        0,
        steps.findIndex(({ id }) => id === running.step),
    );
    let direction = 1;
    let missingSince = 0;
    let isVisiting = false;
    let method = 'get';
    let isSaved = false;
    let openingUntil = 0;
    let takesFocus = true;
    let shown: { index: number; element?: Element; title: string } | null =
        null;
    let lastRect = '';
    let timer = 0;
    let isStopped = false;

    const path = () => window.location.pathname;
    const urlOf = (page: string) => (hasId(page) ? urls[page] : page);

    const later = (delay: number) => {
        window.clearTimeout(timer);
        timer = window.setTimeout(look, delay);
    };

    const tuck = (isTucked: boolean) =>
        document.documentElement.toggleAttribute('data-guide-tucked', isTucked);

    const remember = () => {
        const { id } = steps[index];
        changeProgress(userId, {
            at: { ...getProgress(userId).at, [guide.id]: id },
        });
        setRunning(userId, { guide: guide.id, step: id, urls });
    };

    const moveTo = (next: number) => {
        direction = next < index ? -1 : 1;

        if (next >= steps.length) {
            finish();

            return;
        }

        index = Math.max(0, next);
        missingSince = 0;
        isSaved = false;
        openingUntil = 0;
        lastRect = '';
        remember();
        look();
    };

    const finish = () => {
        isStopped = true;
        const { done, at } = getProgress(userId);
        const { [guide.id]: _, ...others } = at;
        changeProgress(userId, {
            done: [...new Set([...done, guide.id])],
            at: others,
        });
        setRunning(userId, null);
        onFinish(guide.id);
    };

    /** Keeps the place, so that Continue comes back here. */
    const close = () => {
        const hadFocus = inPopover(document.activeElement);
        isStopped = true;
        setRunning(userId, null);

        if (hadFocus) {
            document.getElementById('guide-button')?.focus();
        }
    };

    const isDone = (step: Step, at: number): boolean => {
        const { go, wait } = step;

        if (go) {
            const then = steps[at + 1]?.wait?.page;

            // Already there, or on the page that the next step opens.
            return (
                matchesPage(go, path()) ||
                (then !== undefined && matchesPage(then, path()))
            );
        }

        if (wait?.page) {
            return matchesPage(wait.page, path());
        }

        if (wait?.open) {
            return findTarget(wait.open, {}) !== undefined;
        }

        if (wait?.closed) {
            return openDialog() === undefined;
        }

        return wait?.saved === true && isSaved;
    };

    /** The step after everything that this one opens. */
    const afterSkipping = (): number => {
        const { go, wait } = steps[index];
        const opened = go ?? wait?.page;
        let next = index + 1;

        while (
            next < steps.length &&
            ((opened !== undefined &&
                steps[next].page?.startsWith(opened) === true) ||
                (wait?.open !== undefined && steps[next].dialog === true))
        ) {
            next += 1;
        }

        return next;
    };

    const previous = (): number => {
        const dialog = openDialog();
        let at = index - 1;

        while (at >= 0) {
            const step = steps[at];
            const isReachable =
                !step.go &&
                !isDone(step, at) &&
                (!step.dialog || dialog !== undefined) &&
                (!step.page ||
                    matchesPage(step.page, path()) ||
                    urlOf(step.page) !== undefined);

            if (isReachable) {
                return at;
            }
            at -= 1;
        }

        return -1;
    };

    const goBack = () => {
        const at = previous();
        const page = steps[at]?.page;
        const url = page && urlOf(page);

        if (at < 0) {
            return;
        }

        moveTo(at);

        if (page && url && !matchesPage(page, path())) {
            router.visit(url);
        }
    };

    /** What to show now, or null to look again later. */
    const view = (step: Step): View | null => {
        const isLast = index === steps.length - 1;
        const skip = {
            label: step.go ? 'Skip this page' : 'Skip step',
            act: () => moveTo(afterSkipping()),
        };
        const next = {
            label: isLast ? 'Done' : 'Next',
            act: () => moveTo(index + 1),
        };
        const waits = step.go !== undefined || step.wait !== undefined;
        const dialog = openDialog();
        const isInMenu = step.go !== undefined || step.menu === true;

        // Something else is in front: a list, the menu or a form.
        if (
            isListOpen() ||
            (isMenuOpen() && !isInMenu) ||
            (dialog && !step.dialog)
        ) {
            // The account menu leaves the menu of phones open.
            if (!isListOpen() && isMenuOpen() && steps[index - 1]?.menu) {
                return {
                    title: 'Close the menu',
                    text: 'Tap beside the menu to close it. The guide goes on after that.',
                };
            }

            tuck(true);
            // Shown again as new, as it may be hidden from screen readers.
            shown = null;

            return null;
        }

        if (isInMenu) {
            const name = step.go ? pageName(step.go) : '';
            const title = step.title ?? `Open ${name}`;
            const text = step.text ?? '';
            const element = step.go
                ? findMenuLink(step.go)
                : findTarget(step.target ?? [], { inMenu: true });
            const menuButton = isMenuOpen() ? undefined : findMenuButton();

            if (element) {
                return {
                    element,
                    title,
                    text,
                    todo: step.do ?? `Click ${name} in the menu.`,
                    skip,
                };
            }

            if (menuButton && !isMenuOpen()) {
                return {
                    element: menuButton,
                    title,
                    text,
                    todo: 'Open the menu with this button.',
                    skip,
                };
            }

            if (isGraceOver()) {
                const url = step.go ?? step.wait?.page ?? '/dashboard';

                return {
                    title,
                    text,
                    primary: {
                        label: `Open ${pageName(url)}`,
                        act: () => router.visit(url),
                    },
                    skip,
                };
            }

            return null;
        }

        if (step.page && !matchesPage(step.page, path())) {
            const { page } = step;
            const url = urlOf(page);

            if (!url) {
                moveTo(index + direction);

                return null;
            }

            return {
                title: step.title ?? '',
                text: `The guide goes on at ${pageName(page)}.`,
                primary: {
                    label: `Open ${pageName(page)}`,
                    act: () => router.visit(url),
                },
                skip: { ...skip, act: () => moveTo(index + 1) },
            };
        }

        const content = (isWaiting: boolean): View => ({
            title: step.title ?? '',
            text: step.text ?? '',
            todo: isWaiting ? step.do : undefined,
            primary: isWaiting ? undefined : next,
            // The other pages are behind the dialog until it closes.
            skip: isWaiting && !step.wait?.closed ? skip : undefined,
        });

        if (!step.target) {
            return content(waits);
        }

        const root = dialog ?? document;
        const found = findTarget(step.target, { root });
        const opens = step.wait?.page ?? step.wait?.open;
        const element =
            opens && found?.matches(':disabled, [aria-disabled="true"]')
                ? undefined
                : found;

        if (element) {
            missingSince = 0;

            const isFirst =
                element === findTarget([step.target].flat()[0], { root });

            return {
                ...content(waits && (!step.waitsForFirst || isFirst)),
                element: pointAt(element),
            };
        }

        if (!isGraceOver()) {
            return null;
        }

        if (typeof step.missing !== 'object') {
            moveTo(index + direction);

            return null;
        }

        const { text, guide: needed } = step.missing;

        return {
            title: step.title ?? '',
            text,
            primary: needed
                ? {
                      label: 'Show me how',
                      act: () => onOpenGuide(needed),
                  }
                : undefined,
            skip: {
                label: isLast ? 'Done' : 'Go on without it',
                act: skip.act,
            },
        };
    };

    const isGraceOver = (): boolean => {
        missingSince ||= Date.now();

        if (Date.now() - missingSince >= GRACE) {
            return true;
        }

        tuck(true);
        later(SETTLE);

        return false;
    };

    /** False while the element still moves, such as in a panel sliding in. */
    const isSettled = (element?: Element): boolean => {
        if (!element) {
            return true;
        }

        const { x, y, width, height } = element.getBoundingClientRect();
        const rect = [x, y, width, height].map(Math.round).join();
        const isSame = rect === lastRect;
        lastRect = rect;

        return isSame;
    };

    function look(): void {
        window.clearTimeout(timer);

        if (isStopped || isVisiting) {
            return;
        }

        const step = steps[index];

        // Real addresses of the pages with an id, for the way back.
        for (const { page } of steps) {
            if (page && hasId(page) && matchesPage(page, path())) {
                urls[page] = path();
            }
        }

        if (isDone(step, index)) {
            moveTo(index + 1);

            return;
        }

        // The menu of phones closes before the page is there. A dialog means
        // that the page asks something first, such as about unsaved changes.
        if (openDialog()) {
            openingUntil = 0;
        }

        if (Date.now() < openingUntil) {
            tuck(true);
            later(200);

            return;
        }

        const now = view(step);

        if (!now) {
            return;
        }

        if (
            shown &&
            shown.index === index &&
            shown.element === now.element &&
            shown.title === `${now.title}${now.text}${now.todo}`
        ) {
            tuck(false);
            tour.refresh();

            return;
        }

        if (!isSettled(now.element)) {
            tuck(true);
            later(SETTLE);

            return;
        }

        shown = {
            index,
            element: now.element,
            title: `${now.title}${now.text}${now.todo}`,
        };
        show(now);
        tuck(false);
    }

    const show = ({ element, title, text, todo, primary, skip }: View) => {
        const right = primary ?? skip;
        const canGoBack = previous() >= 0;
        const active = document.activeElement;
        // Leave the keyboard where someone is typing or in a dialog.
        const movesFocus =
            takesFocus ||
            active === document.body ||
            active === null ||
            inPopover(active);
        takesFocus = false;

        tour.highlight({
            element,
            popover: {
                title,
                description: text,
                // Beside the menu, so that the other links stay visible.
                side: element?.closest('[data-slot="sidebar"]')
                    ? 'right'
                    : 'bottom',
                align: 'start',
                showButtons: [
                    ...(canGoBack ? (['previous'] as const) : []),
                    ...(right ? (['next'] as const) : []),
                    'close',
                ],
                prevBtnText: 'Back',
                nextBtnText: right?.label ?? 'Next',
                closeBtnLabel: 'Close the guide',
                popoverClass: [
                    'guide-popover',
                    element ? '' : 'guide-docked',
                    primary ? '' : 'guide-waits',
                ]
                    .filter(Boolean)
                    .join(' '),
                onPrevClick: () => {
                    takesFocus = true;
                    goBack();
                },
                onNextClick: () => {
                    takesFocus = true;
                    right?.act();
                },
                onCloseClick: close,
                onPopoverPositioned: ({ wrapper }) =>
                    element && keepInView(wrapper, element),
                onPopoverRender: (popover) => {
                    const { wrapper, footer, description } = popover;
                    const make = (className: string, content: string) => {
                        const line = document.createElement('p');
                        line.className = className;
                        line.textContent = content;

                        return line;
                    };

                    if (!text) {
                        description.textContent = '';
                    }

                    if (todo) {
                        // Inside the description, to be read out with it.
                        description.style.display = 'block';
                        description.append(make('guide-todo', todo));
                    }

                    footer.prepend(
                        make(
                            'guide-progress',
                            `${index + 1} of ${steps.length}`,
                        ),
                    );

                    if (primary && skip) {
                        const button = document.createElement('button');
                        button.type = 'button';
                        button.className =
                            'driver-popover-footer-btn guide-skip';
                        button.textContent = skip.label;
                        button.addEventListener('click', () => {
                            takesFocus = true;
                            skip.act();
                        });
                        popover.nextButton.before(button);
                    }

                    // Side panels close or take the focus back on these.
                    for (const type of [
                        'pointerdown',
                        'mousedown',
                        'touchstart',
                        'focusin',
                        'focusout',
                    ]) {
                        wrapper.addEventListener(type, (event) =>
                            event.stopPropagation(),
                        );
                    }

                    wrapper.tabIndex = -1;

                    if (movesFocus) {
                        window.requestAnimationFrame(() => {
                            wrapper.focus({ preventScroll: true });
                        });
                    }
                },
            },
        });
    };

    const onFocusOut = (event: FocusEvent) => {
        // Lets the keyboard go from a side panel to the guide.
        if (inPopover(event.relatedTarget)) {
            event.stopPropagation();
        }
    };

    const onClick = (event: MouseEvent) => {
        const link =
            event.target instanceof Element &&
            event.target.closest<HTMLAnchorElement>('a[href]');
        const wanted = steps[index].go ?? steps[index].wait?.page;

        if (
            link &&
            wanted &&
            matchesPage(wanted, link.pathname) &&
            !(event.ctrlKey || event.metaKey || event.shiftKey)
        ) {
            openingUntil = Date.now() + OPENING;
            later(0);
        }
    };

    const onKeyDown = (event: KeyboardEvent) => {
        const popover = document.querySelector<HTMLElement>(POPOVER);

        if (
            !popover ||
            document.documentElement.hasAttribute('data-guide-tucked')
        ) {
            return;
        }

        if (event.key === 'Escape') {
            event.preventDefault();
            event.stopImmediatePropagation();
            close();

            return;
        }

        if (event.key !== 'Tab') {
            return;
        }

        const visible = (root: Element) =>
            [root, ...root.querySelectorAll(FOCUSABLE)].filter(
                (element): element is HTMLElement =>
                    element instanceof HTMLElement &&
                    element.matches(FOCUSABLE) &&
                    element.checkVisibility(),
            );
        const active = document.activeElement;
        const buttons = visible(popover);
        const inTarget = shown?.element ? visible(shown.element) : [];
        let to: HTMLElement | undefined;

        if (popover.contains(active)) {
            const isAtEdge = event.shiftKey
                ? active === popover || active === buttons[0]
                : active === buttons.at(-1);
            to = isAtEdge ? inTarget.at(event.shiftKey ? -1 : 0) : undefined;
        } else if (!event.shiftKey && active === inTarget.at(-1)) {
            to = popover;
        }

        if (to) {
            event.preventDefault();
            event.stopImmediatePropagation();
            to.focus();
        }
    };

    const observer = new MutationObserver((changes) => {
        if (changes.some(({ target }) => !inPopover(target))) {
            later(SETTLE);
        }
    });
    const onResize = () => later(SETTLE);
    const stopListening = [
        router.on('start', ({ detail: { visit } }) => {
            if (!visit.prefetch) {
                isVisiting = true;
                method = visit.method;
            }
        }),
        router.on('success', () => {
            isSaved ||= method !== 'get' && method !== 'delete';
        }),
        router.on('finish', ({ detail: { visit } }) => {
            if (!visit.prefetch) {
                isVisiting = false;
                method = 'get';
                later(SETTLE);
            }
        }),
        router.on('navigate', () => later(SETTLE)),
    ];

    observer.observe(document.body, {
        subtree: true,
        childList: true,
        attributes: true,
        attributeFilter: ['data-state', 'disabled'],
    });
    window.addEventListener('focusout', onFocusOut, true);
    window.addEventListener('keydown', onKeyDown, true);
    window.addEventListener('click', onClick, true);
    window.addEventListener('resize', onResize);

    // After a reload the dialog is closed: go back to the step that opens it.
    while (index > 0 && steps[index].dialog && !openDialog()) {
        index -= 1;
    }

    // Some pages need a choice first, such as an employee.
    while (
        index > 0 &&
        steps[index].page &&
        !matchesPage(steps[index].page ?? '', path()) &&
        !urlOf(steps[index].page ?? '')
    ) {
        index -= 1;
    }

    remember();
    later(0);

    return () => {
        isStopped = true;
        window.clearTimeout(timer);
        observer.disconnect();
        stopListening.forEach((stop) => stop());
        window.removeEventListener('focusout', onFocusOut, true);
        window.removeEventListener('keydown', onKeyDown, true);
        window.removeEventListener('click', onClick, true);
        window.removeEventListener('resize', onResize);
        tour.destroy();
        tuck(false);
    };
}
