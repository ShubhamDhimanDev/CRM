/** What the server keeps of a photo, with some room. */
const LONGEST_SIDE = 2000;

/**
 * A photo small enough to send over a phone connection. A phone takes photos
 * of several megabytes. What the browser cannot read is sent as it is, so the
 * server says what is wrong with it.
 */
export async function shrinkImage(file: File): Promise<File> {
    try {
        const bitmap = await createImageBitmap(file, {
            imageOrientation: 'from-image',
        });
        const scale = Math.min(
            1,
            LONGEST_SIDE / Math.max(bitmap.width, bitmap.height),
        );
        const canvas = document.createElement('canvas');
        canvas.width = Math.round(bitmap.width * scale);
        canvas.height = Math.round(bitmap.height * scale);

        const context = canvas.getContext('2d');

        if (!context) {
            return file;
        }

        // Transparent parts would turn black in a JPEG.
        context.fillStyle = '#ffffff';
        context.fillRect(0, 0, canvas.width, canvas.height);
        context.drawImage(bitmap, 0, 0, canvas.width, canvas.height);
        bitmap.close();

        const blob = await new Promise<Blob | null>((resolve) => {
            canvas.toBlob(resolve, 'image/jpeg', 0.85);
        });

        return blob
            ? new File([blob], 'photo.jpg', { type: 'image/jpeg' })
            : file;
    } catch {
        return file;
    }
}
