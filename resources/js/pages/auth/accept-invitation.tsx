import { Form, Head, setLayoutProps } from '@inertiajs/react';
import InputError from '@/components/input-error';
import PasswordInput from '@/components/password-input';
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
        expiresAt: string;
    } | null;
    /** Why the link can't be used; null while the invitation is open. */
    message: string | null;
    passwordRules: string;
};

/**
 * The page an invited person opens from the email (DES-0003 "Users and
 * invitations"): they check their name, choose a password and are signed in.
 * A link that can't be used shows the reason and no form.
 */
export default function AcceptInvitation({
    token,
    invitation,
    message,
    passwordRules,
}: Props) {
    const { name: brandName } = useBrand();

    setLayoutProps(
        invitation
            ? {
                  title: `Join ${brandName}`,
                  description: 'Choose a password to set up your account',
              }
            : {
                  title: 'This invitation link does not work',
                  description: message ?? '',
              },
    );

    if (!invitation) {
        return (
            <>
                <Head title="Invitation" />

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
            >
                {({ processing, errors }) => (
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
                            <InputError id="name-error" message={errors.name} />
                        </div>

                        <div className="grid gap-2">
                            <Label htmlFor="password">Password</Label>
                            <PasswordInput
                                id="password"
                                name="password"
                                required
                                autoComplete="new-password"
                                autoFocus={Boolean(invitation.name)}
                                placeholder="Password"
                                passwordrules={passwordRules}
                                aria-invalid={Boolean(errors.password)}
                                aria-describedby="password-error"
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
                            <InputError role="alert" message={errors.token} />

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
                )}
            </Form>
        </>
    );
}
