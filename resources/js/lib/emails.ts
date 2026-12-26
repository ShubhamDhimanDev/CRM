import type { EmailAddress } from '@/types';

/** The limits of `WriteEmailRequest`. */
export const EMAIL_LIMITS = {
    subject: 255,
    text: 100_000,
    files: 10,
    megabytes: 20,
};

/** How a person is shown in an email's header. */
export function nameOf({ name, address }: EmailAddress): string {
    return name ? `${name} (${address})` : address;
}

/** Addresses as the composer's fields hold them, between commas. */
export function toField(addresses: EmailAddress[]): string {
    return addresses
        .map(({ name, address }) => {
            // These would end the name or the address when read back.
            const plain = name
                ?.replace(/[,;<>"\r\n]+/g, ' ')
                .replace(/\s+/g, ' ')
                .trim();

            return plain ? `${plain} <${address}>` : address;
        })
        .join(', ');
}

export function fileSize(bytes: number): string {
    return bytes >= 1024 * 1024
        ? `${(bytes / 1024 / 1024).toFixed(1)} MB`
        : `${Math.max(1, Math.round(bytes / 1024))} KB`;
}
