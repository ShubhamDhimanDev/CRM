import { Head, Link } from '@inertiajs/react';
import { index as pipelinesAdmin } from '@/actions/App/Modules/Pipelines/Http/Controllers/Admin/PipelineController';
import { index } from '@/actions/App/Modules/Pipelines/Http/Controllers/BoardController';
import { EmptyState } from '@/components/empty-state';
import { Button } from '@/components/ui/button';

/** Shown while the install has no active pipeline. */
export default function BoardEmpty({ canManage }: { canManage: boolean }) {
    return (
        <>
            <Head title="Board" />
            <div className="w-full px-4 py-5 md:px-6">
                <EmptyState
                    title="There is no pipeline yet"
                    description={
                        canManage
                            ? 'Create a pipeline with its stages to use the board.'
                            : 'An admin creates one in the pipeline settings.'
                    }
                >
                    {canManage && (
                        <Button asChild size="sm">
                            <Link href={pipelinesAdmin()}>
                                Set up pipelines
                            </Link>
                        </Button>
                    )}
                </EmptyState>
            </div>
        </>
    );
}

BoardEmpty.layout = {
    breadcrumbs: [{ title: 'Board', href: index() }],
};
