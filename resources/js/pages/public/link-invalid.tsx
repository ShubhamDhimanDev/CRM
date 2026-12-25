import { Head } from '@inertiajs/react';

type Props = {
    /** What happened to the document, when its module can tell. */
    reason: string | null;
};

export default function LinkInvalid({ reason }: Props) {
    return (
        <>
            <Head title="Link no longer valid" />

            <div className="space-y-2 py-12 text-center">
                <h1 className="text-xl font-medium">
                    This link is no longer valid
                </h1>
                {reason && <p className="break-words">{reason}</p>}
                <p className="text-sm text-muted-foreground">
                    Please contact us and we will send you a new one.
                </p>
            </div>
        </>
    );
}
