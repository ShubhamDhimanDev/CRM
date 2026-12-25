/** Laravel's CSRF token, which it sends in a cookie that scripts can read. */
function csrfToken(): string {
    const cookie = document.cookie
        .split('; ')
        .find((part) => part.startsWith('XSRF-TOKEN='));

    return cookie ? decodeURIComponent(cookie.slice('XSRF-TOKEN='.length)) : '';
}

/** `attachment; filename=deals-2026-12-23.csv`, with or without quotes. */
function fileNameOf(response: Response): string {
    const header = response.headers.get('Content-Disposition') ?? '';

    return /filename="?([^";]+)"?/.exec(header)?.[1] ?? 'export.csv';
}

function save(file: Blob, name: string) {
    const url = URL.createObjectURL(file);
    const link = document.createElement('a');

    link.href = url;
    link.download = name;
    link.click();
    // Not at once: some browsers start reading the file a moment later.
    window.setTimeout(() => URL.revokeObjectURL(url), 10_000);
}

const FAILED = 'The file could not be made. Try again.';

/** The message of a JSON answer, a validation error's included. */
async function messageOf(response: Response): Promise<string | null> {
    const body = (await response.json().catch(() => null)) as {
        message?: string;
    } | null;

    return body?.message || null;
}

/**
 * Asks for a file with a POST and saves it. Returns the server's message
 * instead when the file comes later.
 *
 * @throws Error with a message for the user
 */
export async function downloadFile(url: string): Promise<string | null> {
    let response: Response;

    try {
        response = await fetch(url, {
            method: 'POST',
            credentials: 'same-origin',
            headers: {
                Accept: 'application/json',
                'X-Requested-With': 'XMLHttpRequest',
                'X-XSRF-TOKEN': csrfToken(),
            },
        });
    } catch {
        throw new Error('There is no connection. Try again.');
    }

    if (!response.ok) {
        const reason = response.status < 500 ? await messageOf(response) : null;

        throw new Error(reason ?? FAILED);
    }

    if (response.headers.get('Content-Disposition') === null) {
        const message = await messageOf(response);

        if (message === null) {
            throw new Error(FAILED);
        }

        return message;
    }

    save(await response.blob(), fileNameOf(response));

    return null;
}
