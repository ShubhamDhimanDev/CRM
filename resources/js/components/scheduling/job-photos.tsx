import { router, useForm } from '@inertiajs/react';
import { Camera, Trash2 } from 'lucide-react';
import { useRef, useState } from 'react';
import { toast } from 'sonner';
import {
    destroyPhoto,
    photo as photoFile,
    storePhoto,
} from '@/actions/App/Modules/Scheduling/Http/Controllers/JobSheetController';
import { FormDialog } from '@/components/admin/form-dialog';
import { Section } from '@/components/record-details';
import { Button } from '@/components/ui/button';
import { Spinner } from '@/components/ui/spinner';
import { shrinkImage } from '@/lib/shrink-image';
import type { JobPhoto } from '@/types';

type Props = {
    bookingId: number;
    photos: JobPhoto[];
    max: number;
    canChange: boolean;
};

/** The photos of a job, with the camera of a phone to add more. */
export function JobPhotos({ bookingId, photos, max, canChange }: Props) {
    const [progress, setProgress] = useState<{
        current: number;
        total: number;
    } | null>(null);
    const [deleting, setDeleting] = useState<JobPhoto | null>(null);
    const input = useRef<HTMLInputElement>(null);
    const section = useRef<HTMLDivElement>(null);
    const deleteForm = useForm({});

    async function add(files: File[]) {
        let failure: string | null = null;
        let failed = 0;

        // One at a time: on a weak connection each one that arrives counts.
        for (const [index, file] of files.entries()) {
            setProgress({ current: index + 1, total: files.length });
            const error = await send(bookingId, await shrinkImage(file));

            if (error !== null) {
                failure = error;
                failed++;
            }
        }

        setProgress(null);

        if (failure !== null) {
            toast.error(
                files.length === 1
                    ? failure
                    : `${failed} of ${files.length} photos not saved. ${failure}`,
            );
        }
    }

    return (
        <Section id="job-photos" title="Photos">
            <div ref={section} tabIndex={-1} className="space-y-4 outline-none">
                {photos.length > 0 ? (
                    <ul className="grid grid-cols-3 gap-2 @md:grid-cols-5">
                        {photos.map((photo, index) => (
                            <li key={photo.id} className="relative">
                                <a
                                    href={photoFile.url([bookingId, photo.id])}
                                    target="_blank"
                                    rel="noreferrer"
                                    className="block overflow-hidden rounded-lg outline-none focus-visible:ring-[3px] focus-visible:ring-ring/50"
                                >
                                    <img
                                        src={photoFile.url(
                                            [bookingId, photo.id],
                                            { query: { size: 'small' } },
                                        )}
                                        alt={`Photo ${index + 1}${photo.addedBy ? ` by ${photo.addedBy}` : ''}`}
                                        loading="lazy"
                                        className="aspect-square w-full bg-muted object-cover"
                                    />
                                </a>
                                {canChange && (
                                    <Button
                                        type="button"
                                        variant="secondary"
                                        size="icon"
                                        className="absolute top-1 right-1 size-9"
                                        aria-label={`Delete photo ${index + 1}`}
                                        onClick={() => setDeleting(photo)}
                                    >
                                        <Trash2 aria-hidden="true" />
                                    </Button>
                                )}
                            </li>
                        ))}
                    </ul>
                ) : (
                    <p className="text-sm text-muted-foreground">
                        No photos yet.
                    </p>
                )}

                {canChange && photos.length < max && (
                    <>
                        <input
                            ref={input}
                            type="file"
                            accept="image/jpeg,image/png,image/webp"
                            multiple
                            hidden
                            onChange={(event) => {
                                const files = [...(event.target.files ?? [])];
                                // So that the same photo can be chosen again.
                                event.target.value = '';
                                void add(files.slice(0, max - photos.length));
                            }}
                        />
                        <Button
                            type="button"
                            variant="outline"
                            className="w-full sm:w-auto"
                            disabled={progress !== null}
                            onClick={() => input.current?.click()}
                        >
                            {progress ? (
                                <Spinner />
                            ) : (
                                <Camera aria-hidden="true" />
                            )}
                            {progress
                                ? `Saving photo ${progress.current} of ${progress.total}`
                                : 'Add photos'}
                        </Button>
                    </>
                )}
            </div>

            {deleting && (
                <FormDialog
                    title="Delete this photo?"
                    description="You cannot undo this."
                    submitLabel="Delete"
                    isDestructive
                    isProcessing={deleteForm.processing}
                    error={
                        (deleteForm.errors as Record<string, string>).booking
                    }
                    onSubmit={() =>
                        deleteForm.submit(
                            destroyPhoto([bookingId, deleting.id]),
                            {
                                preserveScroll: true,
                                onSuccess: () => setDeleting(null),
                            },
                        )
                    }
                    onClose={() => setDeleting(null)}
                    onReturnFocus={() => section.current?.focus()}
                />
            )}
        </Section>
    );
}

/** Sends one photo; resolves to what went wrong, or null. */
function send(bookingId: number, file: File): Promise<string | null> {
    return new Promise((resolve) => {
        router.post(
            storePhoto(bookingId),
            { file },
            {
                async: true,
                forceFormData: true,
                preserveScroll: true,
                only: ['booking'],
                onSuccess: () => resolve(null),
                onError: (errors) =>
                    resolve(
                        errors.file ??
                            errors.booking ??
                            'The photo could not be saved.',
                    ),
                onNetworkError: () => resolve('There is no connection.'),
                // After one of the above this changes nothing.
                onFinish: () => resolve('The photo could not be saved.'),
            },
        );
    });
}
