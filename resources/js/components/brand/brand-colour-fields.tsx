import { TriangleAlert } from 'lucide-react';
import InputError from '@/components/input-error';
import { Checkbox } from '@/components/ui/checkbox';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import {
    contrastRatio,
    DARK_BACKGROUND,
    DEFAULT_PRIMARY_COLOUR,
    foregroundFor,
    formatRatio,
    isHexColour,
    LIGHT_BACKGROUND,
    MIN_TEXT_CONTRAST,
} from '@/lib/colour-contrast';
import { cn } from '@/lib/utils';
import type { BrandSettingsValues } from '@/types';

type Theme = 'light' | 'dark';

const BACKGROUNDS: Record<Theme, string> = {
    light: LIGHT_BACKGROUND,
    dark: DARK_BACKGROUND,
};

/**
 * The contrast of a colour used as text on the theme's page background,
 * or null while the value is not a complete `#RRGGBB` colour.
 */
function textContrast(colour: string, theme: Theme): number | null {
    return isHexColour(colour)
        ? contrastRatio(colour, BACKGROUNDS[theme])
        : null;
}

function ContrastWarning({
    id,
    ratio,
    theme,
    children,
}: {
    id: string;
    ratio: number;
    theme: Theme;
    children?: string;
}) {
    return (
        <p
            id={id}
            className="flex items-start gap-2 rounded-md border border-amber-300 bg-amber-50 px-3 py-2 text-sm text-amber-900 dark:border-amber-800 dark:bg-amber-950 dark:text-amber-100"
        >
            <TriangleAlert
                className="mt-0.5 size-4 shrink-0"
                aria-hidden="true"
            />
            <span>
                <span className="sr-only">Warning: </span>
                {children ??
                    `Text in this colour has a contrast of ${formatRatio(ratio)} on the ${theme} background, below the ${formatRatio(MIN_TEXT_CONTRAST)} needed to read it easily. Pick a ${theme === 'light' ? 'darker' : 'lighter'} colour.`}
            </span>
        </p>
    );
}

type BrandColourFieldProps = {
    id: string;
    label: string;
    value: string;
    onChange: (value: string) => void;
    /** The theme whose page background the colour is checked against. */
    theme: Theme;
    description?: string;
    error?: string;
    /** Form field name; defaults to `id`. */
    name?: string;
    /** Never text, only a background; then no contrast has to be reached. */
    isFillOnly?: boolean;
};

/**
 * One brand colour: a colour picker and a `#RRGGBB` text input kept in step,
 * a preview on the theme's background, and a warning while the colour is
 * hard to read as text there (WCAG 2 AA, 4.5:1). Saving is still allowed;
 * buttons always get a readable black or white label.
 */
export function BrandColourField({
    id,
    label,
    value,
    onChange,
    theme,
    description,
    error,
    name,
    isFillOnly = false,
}: BrandColourFieldProps) {
    const ratio = isFillOnly ? null : textContrast(value, theme);
    const isLowContrast = ratio !== null && ratio < MIN_TEXT_CONTRAST;
    const describedBy = [
        description ? `${id}-description` : null,
        isLowContrast ? `${id}-warning` : null,
        error ? `${id}-error` : null,
    ]
        .filter(Boolean)
        .join(' ');

    return (
        <div className="grid gap-2">
            <Label htmlFor={id}>{label}</Label>
            <div className="flex flex-wrap items-center gap-3">
                <input
                    type="color"
                    aria-label={`${label} picker`}
                    value={isHexColour(value) ? value.toLowerCase() : '#000000'}
                    onChange={(event) =>
                        onChange(event.target.value.toUpperCase())
                    }
                    className="h-9 w-12 shrink-0 cursor-pointer rounded-md border border-input bg-transparent p-1"
                />
                <Input
                    id={id}
                    name={name ?? id}
                    value={value}
                    onChange={(event) =>
                        onChange(event.target.value.trim().toUpperCase())
                    }
                    maxLength={7}
                    spellCheck={false}
                    autoComplete="off"
                    placeholder="#RRGGBB"
                    aria-describedby={describedBy || undefined}
                    aria-invalid={error ? true : undefined}
                    className="w-32 font-mono"
                />
                {isHexColour(value) && (
                    <div
                        aria-hidden="true"
                        className={cn(
                            'flex items-center gap-3 rounded-md border px-3 py-1.5 text-sm',
                            theme === 'light'
                                ? 'border-neutral-200 bg-[#F5F5F7]'
                                : 'border-neutral-800 bg-[#161618]',
                        )}
                    >
                        {!isFillOnly && (
                            <span
                                className="font-medium"
                                style={{ color: value }}
                            >
                                Text
                            </span>
                        )}
                        <span
                            className="rounded-full px-2.5 py-0.5 text-xs font-medium"
                            style={{
                                backgroundColor: value,
                                color: foregroundFor(value),
                            }}
                        >
                            {isFillOnly ? 'Highlight' : 'Button'}
                        </span>
                    </div>
                )}
            </div>
            {description && (
                <p
                    id={`${id}-description`}
                    className="text-sm text-muted-foreground"
                >
                    {description}
                </p>
            )}
            {isLowContrast && (
                <ContrastWarning
                    id={`${id}-warning`}
                    ratio={ratio}
                    theme={theme}
                />
            )}
            <InputError id={`${id}-error`} message={error} />
        </div>
    );
}

export type BrandColourValues = Pick<
    BrandSettingsValues,
    'primary_colour' | 'primary_colour_dark' | 'accent_colour'
>;

type BrandColourFieldsProps = {
    values: BrandColourValues;
    onChange: <TKey extends keyof BrandColourValues>(
        key: TKey,
        value: BrandColourValues[TKey],
    ) => void;
    errors?: Partial<Record<keyof BrandColourValues, string>>;
};

/**
 * The brand colour inputs of the `platform.brand` settings section, for a
 * form the caller owns (for example `useForm` with `setData`). They submit
 * under the settings keys `primary_colour`, `primary_colour_dark` (null
 * while dark mode uses the primary colour) and `accent_colour`.
 */
export function BrandColourFields({
    values,
    onChange,
    errors = {},
}: BrandColourFieldsProps) {
    const hasDarkColour = values.primary_colour_dark !== null;
    const darkFallbackRatio =
        !hasDarkColour &&
        values.primary_colour.toUpperCase() !== DEFAULT_PRIMARY_COLOUR
            ? textContrast(values.primary_colour, 'dark')
            : null;

    return (
        <div className="grid gap-6">
            <BrandColourField
                id="primary_colour"
                label="Primary colour"
                description="Buttons, links, focus rings and the active menu item."
                theme="light"
                value={values.primary_colour}
                onChange={(value) => onChange('primary_colour', value)}
                error={errors.primary_colour}
            />

            <div className="grid gap-3">
                <div className="flex items-center gap-2">
                    <Checkbox
                        id="primary_colour_dark_enabled"
                        checked={hasDarkColour}
                        onCheckedChange={(checked) =>
                            onChange(
                                'primary_colour_dark',
                                checked === true ? values.primary_colour : null,
                            )
                        }
                    />
                    <Label htmlFor="primary_colour_dark_enabled">
                        Use a different primary colour in dark mode
                    </Label>
                </div>

                {hasDarkColour ? (
                    <BrandColourField
                        id="primary_colour_dark"
                        label="Dark-mode primary colour"
                        theme="dark"
                        value={values.primary_colour_dark ?? ''}
                        onChange={(value) =>
                            onChange('primary_colour_dark', value)
                        }
                        error={errors.primary_colour_dark}
                    />
                ) : (
                    <>
                        {darkFallbackRatio !== null &&
                            darkFallbackRatio < MIN_TEXT_CONTRAST && (
                                <ContrastWarning
                                    id="primary_colour_dark-warning"
                                    ratio={darkFallbackRatio}
                                    theme="dark"
                                >
                                    {`Dark mode uses the primary colour, which has a contrast of ${formatRatio(darkFallbackRatio)} on the dark background. Set a lighter dark-mode colour.`}
                                </ContrastWarning>
                            )}
                        <InputError message={errors.primary_colour_dark} />
                    </>
                )}
            </div>

            <BrandColourField
                id="accent_colour"
                label="Accent colour"
                description="A background for highlights, such as the first task of the day. Text on it is black or white, whichever is easier to read."
                isFillOnly
                theme="light"
                value={values.accent_colour}
                onChange={(value) => onChange('accent_colour', value)}
                error={errors.accent_colour}
            />
        </div>
    );
}
