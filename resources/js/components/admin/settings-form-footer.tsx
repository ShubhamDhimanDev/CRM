import { Button } from '@/components/ui/button';
import { Spinner } from '@/components/ui/spinner';

/** The save button of an admin settings form. */
export function SettingsFormFooter({ processing }: { processing: boolean }) {
    return (
        <div className="flex items-center gap-4 border-t pt-6">
            <Button type="submit" disabled={processing}>
                {processing && <Spinner />}
                Save
            </Button>
        </div>
    );
}
