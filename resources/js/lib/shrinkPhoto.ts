const MAX_EDGE = 2400;
const QUALITY = 0.85;

/**
 * Upright JPEG copy of a photo whose longer edge is at most 2400 pixels,
 * which keeps text legible and uploads small. A photo the browser cannot
 * decode is returned as it is.
 */
export async function shrinkPhoto(photo: File): Promise<File> {
    try {
        const bitmap = await createImageBitmap(photo, { imageOrientation: 'from-image' });
        const scale = Math.min(1, MAX_EDGE / Math.max(bitmap.width, bitmap.height));
        const canvas = document.createElement('canvas');
        canvas.width = Math.round(bitmap.width * scale);
        canvas.height = Math.round(bitmap.height * scale);
        canvas.getContext('2d')?.drawImage(bitmap, 0, 0, canvas.width, canvas.height);
        bitmap.close();

        const blob = await new Promise<Blob | null>((resolve) =>
            canvas.toBlob(resolve, 'image/jpeg', QUALITY),
        );

        return blob
            ? new File([blob], photo.name.replace(/\.\w+$/, '') + '.jpg', { type: 'image/jpeg' })
            : photo;
    } catch {
        return photo;
    }
}
