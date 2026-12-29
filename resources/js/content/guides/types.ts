/**
 * How a step finds its element. The visible one that matches first is used.
 * tests/Feature/GuideTest.php checks every one of these against the source.
 */
export type Target = {
    id?: string;
    /** Text of a button or link, or how it starts. */
    button?: string;
    /** aria-label of a section. */
    section?: string;
    heading?: string;
    /** aria-label of a control. */
    aria?: string;
    /** Text of a form label; its control is used. */
    label?: string;
    /** Path of a link in the page, such as "/employees/{employee}". */
    link?: string;
    /** data-test attribute. */
    test?: string;
};

export type Wait = {
    page?: string;
    open?: Target;
    saved?: boolean;
    /** The dialog closed, saved or not. */
    closed?: boolean;
};

export type Step = {
    id: string;
    /** Open this page from the menu. Such a step needs nothing else. */
    go?: string;
    /** The page the step is on. Without one it can be read anywhere. */
    page?: string;
    target?: Target | Target[];
    /** The target is in the menu, which phones have to open first. */
    menu?: boolean;
    /** The step is inside a dialog that an earlier step opens. */
    dialog?: boolean;
    title?: string;
    text?: string;
    /** What to do now, for steps that wait. */
    do?: string;
    /** What moves the guide on by itself. */
    wait?: Wait;
    /** Wait only while the first target is there, else it is just read. */
    waitsForFirst?: boolean;
    /** When the target is not there: skip it, or say what to do first. */
    missing?: string | { text: string; guide?: string };
};

export type Guide = {
    id: string;
    title: string;
    summary: string;
    /** Works only after the company profile is saved. */
    needsCompany?: boolean;
    steps: Step[];
};
