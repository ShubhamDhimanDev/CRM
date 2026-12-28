export default function Heading({
    title,
    description,
    variant = 'default',
}: {
    title: string;
    description?: string;
    variant?: 'default' | 'small';
}) {
    // The default one is the title of the page, a small one that of a part.
    const Title = variant === 'small' ? 'h2' : 'h1';

    return (
        <header className={variant === 'small' ? '' : 'mb-8 space-y-2'}>
            <Title
                className={
                    variant === 'small'
                        ? 'mb-0.5 text-lg leading-snug font-medium'
                        : 'text-display text-4xl break-words md:text-5xl'
                }
            >
                {title}
            </Title>
            {description && (
                <p className="text-sm text-muted-foreground">{description}</p>
            )}
        </header>
    );
}
