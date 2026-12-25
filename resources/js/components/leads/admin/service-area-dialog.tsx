import { useForm } from '@inertiajs/react';
import {
    show,
    store,
    update,
} from '@/actions/App/Modules/Leads/Http/Controllers/Admin/ServiceAreaController';
import { FormDialog } from '@/components/admin/form-dialog';
import { FormField } from '@/components/admin/form-field';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { Spinner } from '@/components/ui/spinner';
import { Textarea } from '@/components/ui/textarea';
import { useLoaded } from '@/hooks/use-loaded';
import { controlProps } from '@/lib/form-errors';
import type { ServiceAreaPlaces, ServiceAreaSummary } from '@/types';

type DialogProps = { onClose: () => void; onReturnFocus: () => void };

/** Adds a service area, or changes one with the places it covers now. */
export function ServiceAreaDialog({
    area,
    places,
    onClose,
    onReturnFocus,
}: DialogProps & {
    /** The area to change; leave out to add one. */
    area?: ServiceAreaSummary;
    places?: ServiceAreaPlaces;
}) {
    const form = useForm({
        name: area?.name ?? '',
        postcodes: (places?.postcodes ?? []).join('\n'),
        localities: (places?.localities ?? []).join('\n'),
    });
    const { data, setData, errors } = form;

    return (
        <FormDialog
            title={area ? `Edit ${area.name}` : 'Add a service area'}
            description="A lead is in the area when its postcode or its town is listed here. Leads that already came in are not checked again."
            submitLabel={area ? 'Save' : 'Add area'}
            isProcessing={form.processing}
            onSubmit={() =>
                form.submit(area ? update(area.id) : store(), {
                    preserveScroll: true,
                    onSuccess: onClose,
                })
            }
            onClose={onClose}
            onReturnFocus={onReturnFocus}
        >
            <FormField id="area-name" label="Name" error={errors.name}>
                <Input
                    {...controlProps('area-name', errors.name)}
                    value={data.name}
                    onChange={(event) => setData('name', event.target.value)}
                    maxLength={100}
                    required
                />
            </FormField>
            <FormField
                id="area-postcodes"
                label="Postcodes"
                description="Separate them with commas or new lines. Write a range as 2000-2234."
                error={errors.postcodes}
            >
                <Textarea
                    {...controlProps('area-postcodes', errors.postcodes)}
                    className="max-h-48"
                    value={data.postcodes}
                    onChange={(event) =>
                        setData('postcodes', event.target.value)
                    }
                    spellCheck={false}
                />
            </FormField>
            <FormField
                id="area-localities"
                label="Towns or suburbs"
                description="Separate them with commas or new lines. Capitals do not matter."
                error={errors.localities}
            >
                <Textarea
                    {...controlProps('area-localities', errors.localities)}
                    className="max-h-48"
                    value={data.localities}
                    onChange={(event) =>
                        setData('localities', event.target.value)
                    }
                    spellCheck={false}
                />
            </FormField>
        </FormDialog>
    );
}

/** Loads what the area covers, which can be thousands of places, first. */
export function EditServiceAreaDialog({
    area,
    onClose,
    onReturnFocus,
}: DialogProps & { area: ServiceAreaSummary }) {
    const { data, hasFailed, load } = useLoaded<ServiceAreaPlaces>(
        show(area.id),
    );

    if (data) {
        return (
            <ServiceAreaDialog
                area={area}
                places={data}
                onClose={onClose}
                onReturnFocus={onReturnFocus}
            />
        );
    }

    return (
        <Dialog open onOpenChange={(isOpen) => !isOpen && onClose()}>
            <DialogContent
                onCloseAutoFocus={(event) => {
                    event.preventDefault();
                    onReturnFocus();
                }}
            >
                <DialogHeader>
                    <DialogTitle>Edit {area.name}</DialogTitle>
                    <DialogDescription role="status">
                        {hasFailed
                            ? 'The places of this area could not be loaded.'
                            : 'Loading its places…'}
                    </DialogDescription>
                </DialogHeader>
                {hasFailed ? (
                    <Button
                        variant="outline"
                        className="justify-self-start"
                        onClick={load}
                    >
                        Try again
                    </Button>
                ) : (
                    <Spinner />
                )}
            </DialogContent>
        </Dialog>
    );
}
