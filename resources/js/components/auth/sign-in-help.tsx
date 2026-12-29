import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogHeader,
    DialogTitle,
    DialogTrigger,
} from '@/components/ui/dialog';

const answers = [
    {
        title: 'You run the company',
        text: 'Click Start a free trial and make an account with your email and a password. After that, sign in here with the same email and password.',
    },
    {
        title: 'You are an employee',
        text: 'Your company sends you an invitation link. It works for 7 days and only once. Open it, choose your sign-in email and password, and your portal opens. After that, sign in here. You do not need to register.',
    },
    {
        title: 'Your invitation link does not work',
        text: 'It was used already, replaced, or is older than 7 days. If you already made your account, sign in here. If not, ask your HR contact for a new link.',
    },
    {
        title: 'You forgot your password',
        text: 'Click Forgot your password? above the password field to get a reset link by email. Employees can also ask their HR contact for a new invitation link.',
    },
];

/** Answers for people who are new here, on the Login page. */
export function SignInHelp() {
    return (
        <Dialog>
            <DialogTrigger asChild>
                <button
                    type="button"
                    tabIndex={5}
                    className="cursor-pointer text-foreground underline decoration-neutral-300 underline-offset-4 transition-colors duration-300 ease-out hover:decoration-current! dark:decoration-neutral-500"
                >
                    How do I sign in?
                </button>
            </DialogTrigger>
            <DialogContent className="max-h-[calc(100svh-2rem)] overflow-y-auto">
                <DialogHeader>
                    <DialogTitle>How do I sign in?</DialogTitle>
                    <DialogDescription>
                        Owners and employees use this same page.
                    </DialogDescription>
                </DialogHeader>
                <dl className="grid gap-4 text-sm">
                    {answers.map(({ title, text }) => (
                        <div key={title}>
                            <dt className="font-medium">{title}</dt>
                            <dd className="mt-1 text-muted-foreground">
                                {text}
                            </dd>
                        </div>
                    ))}
                </dl>
            </DialogContent>
        </Dialog>
    );
}
