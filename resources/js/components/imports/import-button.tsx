import { Link } from '@inertiajs/react';
import { Upload } from 'lucide-react';
import { index } from '@/actions/App/Modules/Platform/Http/Controllers/ImportController';
import { Button } from '@/components/ui/button';

/** Leads from a list to the import of its records. */
export function ImportButton({ importer }: { importer: string }) {
    return (
        <Button variant="outline" asChild>
            <Link href={index({ query: { importer } })}>
                <Upload aria-hidden="true" />
                Import
            </Link>
        </Button>
    );
}
