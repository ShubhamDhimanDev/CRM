import { Download } from 'lucide-react';
import { useState } from 'react';
import { toast } from 'sonner';
import { Button } from '@/components/ui/button';
import { Spinner } from '@/components/ui/spinner';
import { downloadFile } from '@/lib/download-file';

/**
 * Saves the list as a CSV file, for the `actions` of `ListView`. The page
 * address names the filters, order, columns, search and view on screen, and
 * the export takes the same.
 */
export function ExportButton({ url }: { url: string }) {
    const [isExporting, setIsExporting] = useState(false);

    async function exportList() {
        if (isExporting) {
            return;
        }

        setIsExporting(true);

        try {
            const message = await downloadFile(url + window.location.search);

            toast.success(message ?? 'The file was downloaded.');
        } catch (error) {
            toast.error((error as Error).message);
        } finally {
            setIsExporting(false);
        }
    }

    return (
        <Button
            variant="outline"
            size="sm"
            onClick={exportList}
            // Not `disabled`, which would take the focus away.
            aria-disabled={isExporting}
            aria-busy={isExporting}
            className="aria-disabled:pointer-events-none aria-disabled:opacity-50"
        >
            {isExporting ? <Spinner /> : <Download aria-hidden="true" />}
            Export
        </Button>
    );
}
