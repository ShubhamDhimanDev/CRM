import { Form, Head, setLayoutProps, usePage } from '@inertiajs/react';
import { useRef, useState } from 'react';
import InputError from '@/components/input-error';
import PasswordInput from '@/components/password-input';
import PasswordRulesHint from '@/components/password-rules-hint';
import TextLink from '@/components/text-link';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Spinner } from '@/components/ui/spinner';
import { useBrand } from '@/hooks/use-brand';
import { login } from '@/routes';
import { accept } from '@/routes/platform/invitations';

type Props = {
    token: string;
    /** Null when the link is unknown, used, revoked or expired. */
    invitation: {
        email: string;
        name: string | null;
    } | null;
    /** Why the link can't be used; null while the invitation is open. */
    message: string | null;
    passwordRules: string;
};

/**
 * Moves focus to a message as it appears, so a keyboard user doesn't start
 * again from the top and a screen reader reads it.
 */
function focusOnMount(element: HTMLElement | null): void {
    element?.focus();
}

/**
 * The page an invited person opens from the email (DES-0003 "Users and
 * invitations"): they check their name, choose a password and are signed in.
 * A link that can't be used, or that is refused on submit (the inviter lost
 * access, the email got an account), shows the reason and no form.
 */
export default function AcceptInvitation({
    token,
    invitation,
    message,
    passwordRules,
}: Props) {
    const { name: brandName } = useBrand();
    const refusal = usePage().props.errors.token ?? message;
    const nameInput = useRef<HTMLInputElement>(null);
    const passwordInput = useRef<HTMLInputElement>(null);
    const [hasTooManyAttempts, setHasTooManyAttempts] = useState(false);

    const isOpen = invitation !== null && !refusal;

    setLayoutProps(
        isOpen
            ? {
                  title: `Join ${brandName}`,
                  description: 'Choose a password to set up your account',
              }
            : {
                  title: 'This invitation link does not work',
                  description: '',
              },
    );

    if (!isOpen) {
        return (
            <>
                <Head title="Invitation" />

                <p
                    ref={focusOnMount}
                    tabIndex={-1}
                    className="-mt-6 text-center text-sm text-muted-foreground outline-none"
                >
                    {refusal}
                </p>

                <p className="text-center text-sm text-muted-foreground">
                    Already have an account?{' '}
                    <TextLink href={login()}>Log in</TextLink>
                </p>
            </>
        );
    }

    return (
        <>
            <Head title="Accept invitation" />

            <Form
                {...accept.form(token)}
                resetOnError={['password', 'password_confirmation']}
                resetOnSuccess={['password', 'password_confirmation']}
                onStart={() => setHasTooManyAttempts(false)}
                onError={(errors) =>
                    (errors.name ? nameInput : passwordInput).current?.focus()
                }
                onHttpException={(response) => {
                    if (response.status !== 429) {
                        return;
                    }

                    setHasTooManyAttempts(true);

                    return false;
                }}
            >
                {({ processing, errors: formErrors }) => {
                    // A limited attempt wasn't checked, so older errors may be wrong.
                    const errors = hasTooManyAttempts ? {} : formErrors;

                    return (
                        <div className="grid gap-6">
                            <div className="grid gap-2">
                                <Label htmlFor="email">Email address</Label>
                                <Input
                                    id="email"
                                    type="email"
                                    autoComplete="username"
                                    value={invitation.email}
                                    readOnly
                                />
                            </div>

                            <div className="grid gap-2">
                                <Label htmlFor="name">Name</Label>
                                <Input
                                    ref={nameInput}
                                    id="name"
                                    type="text"
                                    name="name"
                                    required
                                    maxLength={255}
                                    autoComplete="name"
                                    autoFocus={!invitation.name}
                                    defaultValue={invitation.name ?? ''}
                                    placeholder="Full name"
                                    aria-invalid={Boolean(errors.name)}
                                    aria-describedby="name-error"
                                />
                                <InputError
                                    id="name-error"
                                    message={errors.name}
                                />
                            </div>

                            <div className="grid gap-2">
                                <Label htmlFor="password">Password</Label>
                                <PasswordInput
                                    ref={passwordInput}
                                    id="password"
                                    name="password"
                                    required
                                    autoComplete="new-password"
                                    autoFocus={Boolean(invitation.name)}
                                    placeholder="Password"
                                    passwordrules={passwordRules}
                                    aria-invalid={Boolean(errors.password)}
                                    aria-describedby="password-error password-rules"
                                />
                                <PasswordRulesHint
                                    id="password-rules"
                                    rules={passwordRules}
                                />
                                <InputError
                                    id="password-error"
                                    message={errors.password}
                                />
                            </div>

                            <div className="grid gap-2">
                                <Label htmlFor="password_confirmation">
                                    Confirm password
                                </Label>
                                <PasswordInput
                                    id="password_confirmation"
                                    name="password_confirmation"
                                    required
                                    autoComplete="new-password"
                                    placeholder="Confirm password"
                                    passwordrules={passwordRules}
                                />
                            </div>

                            <div className="grid gap-3">
                                {hasTooManyAttempts && (
                                    <InputError
                                        ref={focusOnMount}
                                        tabIndex={-1}
                                        className="outline-none"
                                        message="Too many attempts. Wait a minute and try again."
                                    />
                                )}

                                <Button
                                    type="submit"
                                    className="w-full"
                                    disabled={processing}
                                    data-test="accept-invitation-button"
                                >
                                    {processing && <Spinner />}
                                    Create account
                                </Button>
                            </div>

                            <p className="text-center text-sm text-muted-foreground">
                                Already have an account?{' '}
                                <TextLink href={login()}>Log in</TextLink>
                            </p>
                        </div>
                    );
                }}
            </Form>
        </>
    );
}
