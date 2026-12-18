import { Form } from '@inertiajs/react';
import { ImageIcon } from 'lucide-react';
import {
    destroy,
    store,
} from '@/actions/App/Modules/Platform/Http/Controllers/BrandImageController';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { useBrand } from '@/hooks/use-brand';
import { cn } from '@/lib/utils';
import type { BrandImageKind } from '@/types';

/** The types the server accepts (no SVG: it can carry script). */
const ACCEPTED_TYPES = 'image/png,image/webp,image/jpeg';

type BrandImageUploadProps = {
    image: BrandImageKind;
    label: string;
    description: string;
    /** The current image, or null while none is uploaded. */
    currentUrl: string | null;
    /** The preview background: the logo is shown as it appears in that theme. */
    previewTheme?: 'light' | 'dark';
    square?: boolean;
};

/**
 * Upload or remove one brand image. It is a form of its own that posts
 * straight to the brand image endpoint (audited settings write, needs
 * `platform.settings.update`), so render it outside any other `<form>`.
 */
export function BrandImageUpload({
    image,
    label,
    description,
    currentUrl,
    previewTheme = 'light',
    square = false,
}: BrandImageUploadProps) {
    const inputId = `brand-image-${image}`;

    return (
        <div className="grid gap-3">
            <div className="grid gap-1">
                <Label htmlFor={inputId}>{label}</Label>
                <p
                    id={`${inputId}-description`}
                    className="text-sm text-muted-foreground"
                >
                    {description}
                </p>
            </div>

            <div className="flex flex-wrap items-start gap-4">
                <div
                    className={cn(
                        'flex h-20 shrink-0 items-center justify-center rounded-md border p-2',
                        square ? 'w-20' : 'w-48',
                        previewTheme === 'light'
                            ? 'border-neutral-200 bg-white'
                            : 'border-neutral-800 bg-neutral-950',
                    )}
                >
                    {currentUrl ? (
                        <img
                            src={currentUrl}
                            alt={`Current ${label.toLowerCase()}`}
                            className="max-h-full max-w-full object-contain"
                        />
                    ) : (
                        <span className="flex flex-col items-center gap-1 text-xs text-neutral-500">
                            <ImageIcon className="size-5" aria-hidden="true" />
                            None
                        </span>
                    )}
                </div>

                <div className="grid min-w-0 flex-1 gap-2">
                    <Form
                        {...store.form(image)}
                        options={{ preserveScroll: true }}
                        resetOnSuccess
                        className="flex flex-wrap items-center gap-2"
                    >
                        {({ processing, progress, errors }) => (
                            <>
                                <Input
                                    id={inputId}
                                    type="file"
                                    name="file"
                                    accept={ACCEPTED_TYPES}
                                    required
                                    aria-describedby={`${inputId}-description ${inputId}-error`}
                                    aria-invalid={
                                        errors.file ? true : undefined
                                    }
                                    className="max-w-72"
                                />
                                <Button
                                    type="submit"
                                    variant="secondary"
                                    disabled={processing}
                                >
                                    {processing ? 'Uploading...' : 'Upload'}
                                </Button>
                                {progress && (
                                    <progress
                                        value={progress.percentage}
                                        max={100}
                                        className="h-2 w-24"
                                        aria-label={`${label} upload progress`}
                                    />
                                )}
                                <InputError
                                    id={`${inputId}-error`}
                                    message={errors.file}
                                    className="basis-full"
                                />
                            </>
                        )}
                    </Form>

                    {currentUrl && (
                        <Form
                            {...destroy.form(image)}
                            options={{ preserveScroll: true }}
                            onBefore={() =>
                                window.confirm(
                                    `Remove the ${label.toLowerCase()}? The file is deleted; you can upload a new one at any time.`,
                                )
                            }
                        >
                            {({ processing }) => (
                                <Button
                                    type="submit"
                                    variant="ghost"
                                    size="sm"
                                    disabled={processing}
                                    className="text-destructive-foreground"
                                >
                                    Remove {label.toLowerCase()}
                                </Button>
                            )}
                        </Form>
                    )}
                </div>
            </div>
        </div>
    );
}

/**
 * The logo, dark-mode logo and icon uploads of the brand settings section,
 * showing the current images from the shared `brand` prop.
 */
export function BrandImageUploads() {
    const { logoUrl, logoDarkUrl, iconUrl } = useBrand();

    return (
        <div className="grid gap-8">
            <BrandImageUpload
                image="logo"
                label="Logo"
                description="Shown in the menu and on the sign-in pages. PNG, WebP or JPEG, up to 2 MB."
                currentUrl={logoUrl}
            />
            <BrandImageUpload
                image="logo_dark"
                label="Dark-mode logo"
                description="Optional. Replaces the logo in dark mode, so upload the logo first."
                currentUrl={logoDarkUrl}
                previewTheme="dark"
            />
            <BrandImageUpload
                image="icon"
                label="Icon"
                description="A square image, 512 to 2048 pixels. Used for the browser tab, the home-screen icon and the collapsed menu."
                currentUrl={iconUrl}
                square
            />
        </div>
    );
}
