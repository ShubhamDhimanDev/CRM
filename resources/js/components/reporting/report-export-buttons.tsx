import { Download } from 'lucide-react';
import { useState } from 'react';
import { toast } from 'sonner';
import { Button } from '@/components/ui/button';
import { Spinner } from '@/components/ui/spinner';
import { downloadFile } from '@/lib/download-file';

const formats = [
    { key: 'csv', label: 'CSV' },
    { key: 'pdf', label: 'PDF' },
] as const;

export type ReportFormat = (typeof formats)[number]['key'];

/** Saves the report on screen as a file. */
export function ReportExportButtons({
    urlFor,
}: {
    urlFor: (format: ReportFormat) => string;
}) {
    const [exporting, setExporting] = useState<ReportFormat | null>(null);

    async function save(format: ReportFormat) {
        if (exporting !== null) {
            return;
        }

        setExporting(format);

        try {
            await downloadFile(urlFor(format));
            toast.success('The file was downloaded.');
        } catch (error) {
            toast.error((error as Error).message);
        } finally {
            setExporting(null);
        }
    }

    return (
        <div role="group" aria-label="Export" className="flex gap-2">
            {formats.map(({ key, label }) => (
                <Button
                    key={key}
                    variant="outline"
                    onClick={() => save(key)}
                    // Not `disabled`, which would take the focus away.
                    aria-disabled={exporting !== null}
                    aria-busy={exporting === key}
                    className="aria-disabled:pointer-events-none aria-disabled:opacity-50"
                >
                    {exporting === key ? (
                        <Spinner />
                    ) : (
                        <Download aria-hidden="true" />
                    )}
                    <span className="sr-only">Export as </span>
                    {label}
                </Button>
            ))}
        </div>
    );
}
