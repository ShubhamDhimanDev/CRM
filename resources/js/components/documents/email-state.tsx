import type { DocumentEmail } from '@/types';

/** What became of the last email with a document. */
export function EmailState({ email }: { email: DocumentEmail | null }) {
    if (email === null) {
        return 'The email could not be made.';
    }

    switch (email.status) {
        case 'queued':
            return <>On its way to {email.address}</>;
        case 'sent':
            return email.deliveredAt === null ? (
                <>Sent to {email.address}</>
            ) : (
                <>
                    Delivered to {email.address} on{' '}
                    {new Date(email.deliveredAt).toLocaleString([], {
                        dateStyle: 'medium',
                        timeStyle: 'short',
                    })}
                </>
            );
        case 'failed':
        case 'skipped':
            return (
                <>
                    <span className="font-medium text-destructive">
                        Not delivered
                        {email.address && ` to ${email.address}`}
                    </span>
                    {email.error && (
                        <p className="text-muted-foreground">{email.error}</p>
                    )}
                </>
            );
    }
}
