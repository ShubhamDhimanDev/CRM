import { useForm } from '@inertiajs/react';
import { RefreshCw } from 'lucide-react';
import { store } from '@/actions/App/Modules/Leads/Http/Controllers/Admin/AdFormController';
import { Button } from '@/components/ui/button';
import { Spinner } from '@/components/ui/spinner';

/** Takes over the lead forms of the connected ad platforms as sources. */
export function FetchFormsButton({ platforms }: { platforms: string[] }) {
    const form = useForm({});

    return (
        <Button
            variant="outline"
            size="sm"
            disabled={form.processing}
            onClick={() => form.submit(store(), { preserveScroll: true })}
        >
            {form.processing ? <Spinner /> : <RefreshCw aria-hidden="true" />}
            Fetch forms from {platforms.join(', ')}
        </Button>
    );
}
